<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Application\Configuration\DigestConfiguration;
use Koh\SemanticDelivery\Application\Service\Digest\DigestComposer;
use Koh\SemanticDelivery\Application\Service\Digest\DigestService;
use Koh\SemanticDelivery\Domain\Contract\CampaignGatewayInterface;
use Koh\SemanticDelivery\Domain\Contract\DigestRendererInterface;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestCampaign;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestEdition;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestItem;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestIssue;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestOutcome;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestTopic;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use Koh\SemanticDelivery\Domain\Model\Digest\RenderedDigest;
use Koh\SemanticDelivery\Domain\Repository\DigestItemRepositoryInterface;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DigestServiceTest extends TestCase
{
    /** @var array<int, list<DigestItem>> */
    private array $itemsByLanguage = [];

    /** @var array<string, list<DigestItem>> "<languageId>:<categoryUid>,..." => items of a topic */
    private array $itemsByCategories = [];

    /** @var list<DigestCampaign> */
    private array $created = [];

    /** @var list<string> */
    private array $existing = [];

    private function service(): DigestService
    {
        $repository = $this->createStub(DigestItemRepositoryInterface::class);
        $repository->method('findPublished')->willReturnCallback(
            fn(string $site, int $languageId, DigestWindow $window, array $parents, int $limit, array $categoryUids = []): array => [] === $categoryUids
                ? $this->itemsByLanguage[$languageId] ?? []
                : $this->itemsByCategories[$languageId . ':' . implode(',', $categoryUids)] ?? [],
        );
        $renderer = $this->createStub(DigestRendererInterface::class);
        $renderer->method('render')->willReturnCallback(
            static fn(DigestIssue $issue): RenderedDigest => new RenderedDigest('<html>' . $issue->subject . '</html>', 'text ' . $issue->subject),
        );

        return new DigestService($repository, $renderer, new DigestComposer());
    }

    private function gateway(): CampaignGatewayInterface
    {
        $gateway = $this->createStub(CampaignGatewayInterface::class);
        $gateway->method('campaignExists')->willReturnCallback(fn(string $name): bool => \in_array($name, $this->existing, true));
        $gateway->method('createDraft')->willReturnCallback(function (DigestCampaign $campaign): int {
            $this->created[] = $campaign;

            return 40 + \count($this->created);
        });

        return $gateway;
    }

    /**
     * @return list<DigestEdition>
     */
    private function editions(): array
    {
        $german = DigestComposerTest::edition();

        return [
            $german,
            new DigestEdition(1, 'en', 2, DigestComposerTest::labels(), 'Example', 'example.org', 'https://example.org/en/'),
        ];
    }

    private function configuration(): DigestConfiguration
    {
        return new DigestConfiguration(enabled: true, listIds: [0 => 1, 1 => 2], templateId: 100, subjectPatterns: ['en' => 'Week {week}: {title}']);
    }

    private function window(): DigestWindow
    {
        return DigestWindow::endingAt(new \DateTimeImmutable('2026-11-27 07:00:00'), 7);
    }

    #[Test]
    public function oneDraftPerLanguageWithItems(): void
    {
        $this->itemsByLanguage = [
            0 => [new DigestItem(1, 'Neu', 'T', 'https://example.org/neu', 5)],
            1 => [new DigestItem(1, 'New', 'T', 'https://example.org/en/new', 5)],
        ];

        $outcomes = $this->service()->run($this->configuration(), 'site', $this->editions(), $this->window(), $this->gateway());

        self::assertSame([DigestOutcome::CREATED, DigestOutcome::CREATED], array_map(static fn(DigestOutcome $o): string => $o->status, $outcomes));
        self::assertSame(['digest-2026-kw48-de', 'digest-2026-kw48-en'], array_map(static fn(DigestCampaign $c): string => $c->name, $this->created));
        self::assertSame('Woche 48: Neu', $this->created[0]->subject);
        self::assertSame('Week 48: New', $this->created[1]->subject);
        self::assertSame([1, 2], [$this->created[0]->listId, $this->created[1]->listId]);
        self::assertSame(100, $this->created[0]->templateId);
        self::assertSame(['digest'], $this->created[0]->tags);
        self::assertSame('text Woche 48: Neu', $this->created[0]->textBody);
        self::assertSame(42, $outcomes[1]->campaignId);
    }

    #[Test]
    public function aLanguageWithoutItemsGetsNoCampaign(): void
    {
        $this->itemsByLanguage = [0 => [new DigestItem(1, 'Neu', '', 'https://example.org/neu', 5)]];

        $outcomes = $this->service()->run($this->configuration(), 'site', $this->editions(), $this->window(), $this->gateway());

        self::assertSame(DigestOutcome::EMPTY, $outcomes[1]->status);
        self::assertCount(1, $this->created);
    }

    #[Test]
    public function anExistingCampaignIsNotCreatedAgain(): void
    {
        $this->itemsByLanguage = [0 => [new DigestItem(1, 'Neu', '', 'https://example.org/neu', 5)]];
        $this->existing = ['digest-2026-kw48-de'];

        $outcomes = $this->service()->run($this->configuration(), 'site', $this->editions(), $this->window(), $this->gateway());

        self::assertSame(DigestOutcome::EXISTS, $outcomes[0]->status);
        self::assertSame([], $this->created);
    }

    #[Test]
    public function aDryRunCallsNoGateway(): void
    {
        $this->itemsByLanguage = [0 => [new DigestItem(1, 'Neu', '', 'https://example.org/neu', 5)]];
        $gateway = $this->createMock(CampaignGatewayInterface::class);
        $gateway->expects(self::never())->method('campaignExists');
        $gateway->expects(self::never())->method('createDraft');

        $outcomes = $this->service()->run($this->configuration(), 'site', $this->editions(), $this->window(), $gateway, true);

        self::assertSame(DigestOutcome::DRY_RUN, $outcomes[0]->status);
        self::assertSame('<html>Woche 48: Neu</html>', $outcomes[0]->rendered?->html);
        self::assertSame(1, $outcomes[0]->itemCount);
    }

    private function configurationWithTopics(): DigestConfiguration
    {
        return new DigestConfiguration(
            enabled: true,
            listIds: [0 => 1, 1 => 2],
            templateId: 100,
            topics: [
                new DigestTopic('ai', [12, 13], [0 => 5, 1 => 6], [0 => 'KI', 1 => 'AI']),
                new DigestTopic('commerce', [7], [0 => 8], [0 => 'Handel']),
            ],
            topicSubjectPatterns: ['en' => '{topic} weekly: {title}'],
        );
    }

    /**
     * @param list<DigestOutcome> $outcomes
     *
     * @return list<string>
     */
    private static function summary(array $outcomes): array
    {
        return array_map(static fn(DigestOutcome $o): string => $o->campaignName . ' ' . $o->topicKey . ' ' . $o->status, $outcomes);
    }

    #[Test]
    public function everyTopicGetsItsOwnDraftPerLanguageNextToTheGeneralDigest(): void
    {
        $this->itemsByLanguage = [
            0 => [new DigestItem(1, 'Neu', '', 'https://example.org/neu', 5), new DigestItem(2, 'KI-Post', '', 'https://example.org/ki', 4)],
            1 => [new DigestItem(2, 'AI post', '', 'https://example.org/en/ai', 4)],
        ];
        $this->itemsByCategories = [
            '0:12,13' => [new DigestItem(2, 'KI-Post', '', 'https://example.org/ki', 4)],
            '1:12,13' => [new DigestItem(2, 'AI post', '', 'https://example.org/en/ai', 4)],
            '0:7' => [new DigestItem(3, 'Shop', '', 'https://example.org/shop', 3)],
        ];

        $outcomes = $this->service()->run($this->configurationWithTopics(), 'site', $this->editions(), $this->window(), $this->gateway());

        self::assertSame([
            'digest-2026-kw48-de  created',
            'digest-2026-kw48-ai-de ai created',
            'digest-2026-kw48-commerce-de commerce created',
            'digest-2026-kw48-en  created',
            'digest-2026-kw48-ai-en ai created',
        ], self::summary($outcomes));
        self::assertSame([1, 5, 8, 2, 6], array_map(static fn(DigestCampaign $c): int => $c->listId, $this->created));
        self::assertSame(
            ['Woche 48: Neu', 'KI, Woche 48: KI-Post', 'Handel, Woche 48: Shop', 'Woche 48: AI post', 'AI weekly: AI post'],
            array_map(static fn(DigestCampaign $c): string => $c->subject, $this->created),
        );
        self::assertSame(['digest'], $this->created[0]->tags);
        self::assertSame(['digest', 'digest-ai'], $this->created[1]->tags);
        self::assertSame(1, $outcomes[1]->itemCount);
    }

    #[Test]
    public function aTopicWithoutPagesInTheWindowGetsNoCampaign(): void
    {
        $this->itemsByLanguage = [0 => [new DigestItem(1, 'Neu', '', 'https://example.org/neu', 5)]];
        $this->itemsByCategories = ['0:7' => [new DigestItem(3, 'Shop', '', 'https://example.org/shop', 3)]];

        $outcomes = $this->service()->run($this->configurationWithTopics(), 'site', [DigestComposerTest::edition()], $this->window(), $this->gateway());

        self::assertSame([
            'digest-2026-kw48-de  created',
            'digest-2026-kw48-ai-de ai empty',
            'digest-2026-kw48-commerce-de commerce created',
        ], self::summary($outcomes));
        self::assertCount(2, $this->created);
    }

    #[Test]
    public function idempotencyHoldsPerTopic(): void
    {
        $this->itemsByLanguage = [0 => [new DigestItem(1, 'Neu', '', 'https://example.org/neu', 5)]];
        $this->itemsByCategories = [
            '0:12,13' => [new DigestItem(2, 'KI-Post', '', 'https://example.org/ki', 4)],
            '0:7' => [new DigestItem(3, 'Shop', '', 'https://example.org/shop', 3)],
        ];
        $this->existing = ['digest-2026-kw48-de', 'digest-2026-kw48-ai-de'];

        $outcomes = $this->service()->run($this->configurationWithTopics(), 'site', [DigestComposerTest::edition()], $this->window(), $this->gateway());

        self::assertSame([
            'digest-2026-kw48-de  exists',
            'digest-2026-kw48-ai-de ai exists',
            'digest-2026-kw48-commerce-de commerce created',
        ], self::summary($outcomes));
        self::assertSame(['digest-2026-kw48-commerce-de'], array_map(static fn(DigestCampaign $c): string => $c->name, $this->created));
    }

    #[Test]
    public function aLanguageWithoutAGeneralListOnlyGetsItsTopics(): void
    {
        $this->itemsByLanguage = [1 => [new DigestItem(2, 'AI post', '', 'https://example.org/en/ai', 4)]];
        $this->itemsByCategories = ['1:12,13' => [new DigestItem(2, 'AI post', '', 'https://example.org/en/ai', 4)]];
        $english = new DigestEdition(1, 'en', 0, DigestComposerTest::labels(), 'Example', 'example.org', 'https://example.org/en/');

        $outcomes = $this->service()->run($this->configurationWithTopics(), 'site', [$english], $this->window(), null, true);

        self::assertSame(['digest-2026-kw48-ai-en ai dry-run'], self::summary($outcomes));
        self::assertSame('<html>AI weekly: AI post</html>', $outcomes[0]->rendered?->html);
    }

    #[Test]
    public function creatingWithoutAGatewayIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->service()->run($this->configuration(), 'site', $this->editions(), $this->window(), null);
    }
}
