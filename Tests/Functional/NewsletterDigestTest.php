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
                        'topics' => [
                            'ai | 1 | 0:11:KI | 1:12:AI',
                            'ops | 2 | 0:13:Betrieb',
                            'none | 99 | 0:14:Leer',
                        ],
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
    private function collected(int $languageId, array $parents = [], array $categories = [], int $limit = 10): array
    {
        $items = $this->get(PublishedPagesDigestRepository::class)->findPublished(self::SITE, $languageId, $this->window(), $parents, $limit, $categories);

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
    public function categoriesNarrowTheCollectionToTheirPages(): void
    {
        // Category 1 is also on the old post (6, outside the window) and on
        // a content element with the uid of the about page (10): neither
        // counts.
        self::assertSame([5, 3], $this->collected(0, [], [1]));
        self::assertSame([5, 4], $this->collected(0, [], [2]));
        self::assertSame([5, 3, 4], $this->collected(0, [], [1, 2]), 'a page with two of the categories is listed once');
        self::assertSame([10], $this->collected(0, [], [3]));
        self::assertSame([], $this->collected(0, [2], [3]), 'parent pages still apply');
        self::assertSame([], $this->collected(0, [], [99]));
    }

    #[Test]
    public function theLimitCountsThePagesOfTheCategory(): void
    {
        // Newest first without categories: 5, 3, 4, 10. The limit must not
        // cut the list before the category is applied.
        self::assertSame([5, 3], $this->collected(0, [], [1, 3], 2));
        self::assertSame([10], $this->collected(0, [], [3], 1));
    }

    #[Test]
    public function aTranslationHasTheCategoriesOfItsDefaultLanguagePage(): void
    {
        // Post 3 carries category 1; its translation (13) has no relation of
        // its own to it, and a stray one to category 2.
        self::assertSame([3], $this->collected(1, [], [1]));
        self::assertSame([], $this->collected(1, [], [2]));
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
    public function withTrackingThePostLinksAreTrackedAndTheFooterIsNot(): void
    {
        $items = $this->get(PublishedPagesDigestRepository::class)->findPublished(self::SITE, 0, $this->window(), [2], 10);
        $issue = (new DigestComposer())->compose($this->window(), DigestComposerTest::edition(tracking: true), $items, '', 7);

        $rendered = $this->get(FluidDigestRenderer::class)->render($issue);

        // A bare `&` before @TrackLink: Listmonk redirects to exactly what
        // precedes the suffix, and escapes the rewritten href itself.
        self::assertStringContainsString('href="https://example.org/blog/released?utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48@TrackLink"', $rendered->html);
        self::assertStringNotContainsString('utm_campaign=digest-2026-kw48&amp;', $rendered->html);
        self::assertSame(1, substr_count($rendered->html, '{{ TrackView }}'));
        self::assertMatchesRegularExpression('/\{\{ TrackView \}\}\s*<\/body>/', $rendered->html);
        self::assertStringContainsString('href="{{ UnsubscribeURL }}"', $rendered->html);
        self::assertStringNotContainsString('impressum?utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48@TrackLink', $rendered->html);
        self::assertStringNotContainsString('TrackLink', $rendered->text);
        self::assertStringNotContainsString('TrackView', $rendered->text);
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
    public function theCommandDryRunListsTheTopicEditions(): void
    {
        GeneralUtility::makeInstance(Context::class)->setAspect('date', new DateTimeAspect(new \DateTimeImmutable('@' . self::NOW)));
        $tester = new CommandTester($this->get(NewsletterDigestCommand::class));

        $exit = $tester->execute(['--site' => self::SITE, '--dry-run' => true], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]);
        $display = $tester->getDisplay();

        self::assertSame(0, $exit, $display);
        self::assertStringContainsString('digest-2026-kw48-ai-de', $display);
        self::assertStringContainsString('digest-2026-kw48-ai-en', $display);
        self::assertStringContainsString('digest-2026-kw48-ops-de', $display);
        self::assertStringNotContainsString('digest-2026-kw48-ops-en', $display);
        self::assertMatchesRegularExpression('/digest-2026-kw48-none-de\s+nothing published, skipped/', $display);
        self::assertStringContainsString('KI, Woche 48: Post released by starttime', $display);
        self::assertStringContainsString('AI, week 48: Created this week (EN)', $display);
        self::assertStringContainsString('Betrieb, Woche 48: Post released by starttime', $display);
        self::assertStringContainsString('KI · WOCHE 48 · 2026', $display);
        self::assertStringContainsString('Das ist in den letzten 7 Tagen zum Thema Betrieb erschienen.', $display);
        self::assertStringContainsString('You are receiving this email because you subscribed to the weekly AI digest from example.org.', $display);
        self::assertStringContainsString('utm_campaign=digest-2026-kw48-ai', $display);
        self::assertStringNotContainsString('Topic entries a real run fails on', $display);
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
