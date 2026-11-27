<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Functional;

use Koh\SemanticDelivery\Application\Service\Digest\DigestComposer;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestItem;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use Koh\SemanticDelivery\Infrastructure\Command\NewsletterDigestCommand;
use Koh\SemanticDelivery\Infrastructure\Digest\FluidDigestRenderer;
use Koh\SemanticDelivery\Infrastructure\Digest\PublishedPagesDigestRepository;
use Koh\SemanticDelivery\Tests\Unit\Digest\DigestComposerTest;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\DateTimeAspect;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

/**
 * Collection against a real page tree, rendering through Fluid, and the
 * command end to end as a dry run (which calls no API).
 */
final class NewsletterDigestTest extends FunctionalTestCase
{
    private const SITE = 'digest-test';

    /** 2026-11-27 07:00 UTC, a Friday in ISO week 48. */
    private const NOW = 1795762800;

    protected array $testExtensionsToLoad = ['koh/structured-content', 'koh/semantic-delivery'];

    protected array $configurationToUseInTestInstance = [
        'SYS' => ['phpTimeZone' => 'UTC'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/DigestPages.csv');
        $this->get(SiteWriter::class)->write(self::SITE, [
            'rootPageId' => 1,
            'base' => 'https://example.org/',
            'websiteTitle' => 'Example',
            'dependencies' => ['koh/structured-content', 'koh/semantic-delivery'],
            'languages' => [
                ['languageId' => 0, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/', 'enabled' => true],
                ['languageId' => 1, 'title' => 'English', 'locale' => 'en_GB.UTF-8', 'base' => '/en/', 'enabled' => true, 'fallbackType' => 'strict'],
            ],
            'settings' => [
                'semanticDelivery' => [
                    'digest' => [
                        'enabled' => true,
                        'lists' => '0:1, 1:2',
                        'senderIdentity' => 'Example, Street 1, 12345 City',
                        'imprintPageUid' => 9,
                        'privacyPageUid' => 12,
                    ],
                ],
            ],
        ]);
    }

    private function window(): DigestWindow
    {
        return DigestWindow::endingAt(new \DateTimeImmutable('@' . self::NOW), 7);
    }

    /**
     * @return list<int>
     */
    private function collected(int $languageId, array $parents = []): array
    {
        $items = $this->get(PublishedPagesDigestRepository::class)->findPublished(self::SITE, $languageId, $this->window(), $parents, 10);

        return array_map(static fn(DigestItem $item): int => $item->pageUid, $items);
    }

    #[Test]
    public function thePostsPublishedInTheWindowAreCollectedNewestFirst(): void
    {
        // 5 by starttime (26th), 3 created (25th), 4 by lastUpdated (24th),
        // 10 created (23rd). Not: the blog index (has posts below it), the
        // root, the shortcut, the old, the hidden and the scheduled post.
        self::assertSame([5, 3, 4, 10], $this->collected(0));
    }

    #[Test]
    public function parentPagesNarrowTheCollection(): void
    {
        self::assertSame([5, 3, 4], $this->collected(0, [2]));
    }

    #[Test]
    public function anotherLanguageListsOnlyTranslatedPagesWithTheirOwnUrls(): void
    {
        $items = $this->get(PublishedPagesDigestRepository::class)->findPublished(self::SITE, 1, $this->window(), [], 10);

        self::assertCount(1, $items);
        self::assertSame(3, $items[0]->pageUid);
        self::assertSame('Created this week (EN)', $items[0]->title);
        self::assertSame('English teaser', $items[0]->teaser);
        self::assertSame('https://example.org/en/blog/created-en', $items[0]->url);
    }

    #[Test]
    public function theHtmlPartIsACompleteDocumentWithListmonkTagsAndEscapedContent(): void
    {
        $items = $this->get(PublishedPagesDigestRepository::class)->findPublished(self::SITE, 0, $this->window(), [2], 10);
        $issue = (new DigestComposer())->compose($this->window(), DigestComposerTest::edition(), $items, '', 7);

        $rendered = $this->get(FluidDigestRenderer::class)->render($issue);

        self::assertStringStartsWith('<!DOCTYPE html>', $rendered->html);
        self::assertStringContainsString('<meta charset="utf-8">', $rendered->html);
        self::assertStringContainsString('href="{{ UnsubscribeURL }}"', $rendered->html);
        self::assertStringContainsString('{{ MessageURL }}', $rendered->html);
        self::assertStringNotContainsString('TrackLink', $rendered->html);
        self::assertStringNotContainsString('TrackView', $rendered->html);
        self::assertStringContainsString('Teaser {{`{{`}} .Subscriber.Email }}', $rendered->html);
        self::assertStringNotContainsString('{{ .Subscriber', $rendered->html);
        self::assertStringContainsString('https://example.org/blog/released?utm_source=newsletter&amp;utm_medium=email&amp;utm_campaign=digest-2026-kw48', $rendered->html);
        self::assertStringContainsString('26.11.2026', $rendered->html);
        self::assertStringContainsString('Impressum', $rendered->html);
        self::assertStringNotContainsString('border-radius', $rendered->html);
        self::assertStringNotContainsString('box-shadow', $rendered->html);

        self::assertStringContainsString("Abmelden: {{ UnsubscribeURL }}\n", $rendered->text);
        self::assertStringContainsString('Impressum: https://example.org/impressum?utm_source=newsletter', $rendered->text);
        self::assertStringContainsString('Teaser {{`{{`}} .Subscriber.Email }}', $rendered->text);
        self::assertStringNotContainsString('&amp;', $rendered->text);
    }

    #[Test]
    public function theCommandDryRunListsBothLanguagesWithoutCallingTheApi(): void
    {
        GeneralUtility::makeInstance(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
        $tester = new CommandTester($this->get(NewsletterDigestCommand::class));

        $exit = $tester->execute(['--site' => self::SITE, '--dry-run' => true], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);
        $display = $tester->getDisplay();

        self::assertSame(0, $exit, $display);
        self::assertStringContainsString('digest-2026-kw48-de', $display);
        self::assertStringContainsString('digest-2026-kw48-en', $display);
        self::assertStringContainsString('Woche 48: Post released by starttime', $display);
        self::assertStringContainsString('Week 48: Created this week (EN)', $display);
        self::assertStringContainsString('Legal notice: https://example.org/en/legal-notice?utm_source=newsletter', $display);
        self::assertStringContainsString('Du bekommst diese E-Mail, weil du den Wochenrückblick von example.org abonniert hast.', $display);
    }

    #[Test]
    public function theCommandDoesNothingOnAnotherWeekday(): void
    {
        // Thursday.
        GeneralUtility::makeInstance(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . (self::NOW - 86400))));
        $tester = new CommandTester($this->get(NewsletterDigestCommand::class));

        self::assertSame(0, $tester->execute(['--site' => self::SITE]));
        self::assertStringContainsString('--force', $tester->getDisplay());
    }

    #[Test]
    public function aRealRunWithIncompleteConfigurationFails(): void
    {
        GeneralUtility::makeInstance(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
        $tester = new CommandTester($this->get(NewsletterDigestCommand::class));

        self::assertSame(1, $tester->execute(['--site' => self::SITE]));
        self::assertStringContainsString('listmonk.baseUrl', $tester->getDisplay());
    }
}
