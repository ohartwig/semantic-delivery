<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Application\Service\Digest\DigestComposer;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestEdition;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestItem;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestLabels;
use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DigestComposerTest extends TestCase
{
    public static function labels(): DigestLabels
    {
        return new DigestLabels(
            subject: 'Woche {week}: {title}',
            kicker: 'Woche {week} · {year}',
            headline: 'Neu diese Woche.',
            intro: 'Das ist in den letzten {days} Tagen erschienen.',
            readMore: 'Weiterlesen',
            reason: 'Du bekommst diese E-Mail, weil du den Wochenrückblick von {site} abonniert hast.',
            unsubscribe: 'Abmelden',
            viewInBrowser: 'Im Browser ansehen',
            imprint: 'Impressum',
            privacy: 'Datenschutz',
        );
    }

    public static function edition(): DigestEdition
    {
        return new DigestEdition(
            languageId: 0,
            languageCode: 'de',
            listId: 1,
            labels: self::labels(),
            siteTitle: 'Example',
            siteHost: 'example.org',
            homeUrl: 'https://example.org/',
            senderIdentity: 'Example GmbH, Musterstraße 1, 12345 Musterstadt',
            imprintUrl: 'https://example.org/impressum',
            privacyUrl: 'https://example.org/datenschutz',
        );
    }

    private static function window(): DigestWindow
    {
        return DigestWindow::endingAt(new \DateTimeImmutable('2026-11-27 07:00:00'), 7);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function campaignUrls(): array
    {
        return [
            'plain' => ['https://example.org/blog/post', 'https://example.org/blog/post?utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48'],
            'keeps other parameters' => ['https://example.org/a?page=2', 'https://example.org/a?page=2&utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48'],
            'replaces existing utm values' => ['https://example.org/a?utm_source=x&b=1&UTM_CAMPAIGN=y', 'https://example.org/a?b=1&utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48'],
            'keeps the fragment last' => ['https://example.org/a#part', 'https://example.org/a?utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48#part'],
        ];
    }

    #[Test]
    #[DataProvider('campaignUrls')]
    public function everySiteLinkCarriesTheCampaignParameters(string $url, string $expected): void
    {
        self::assertSame($expected, DigestComposer::withCampaignParameters($url, 'digest-2026-kw48'));
    }

    #[Test]
    public function templateSyntaxIsEscapedSoListmonkPrintsItLiterally(): void
    {
        self::assertSame('a {{`{{`}} .Subscriber.Email }} b', DigestComposer::escapeTemplate('a {{ .Subscriber.Email }} b'));
        self::assertSame('{{`{{`}}{', DigestComposer::escapeTemplate('{{{'));
        self::assertSame('only }} closing', DigestComposer::escapeTemplate('only }} closing'));
        self::assertStringNotContainsString('"', DigestComposer::escapeTemplate('{{'), 'quotes would be HTML-escaped and break the action');
    }

    #[Test]
    public function theSubjectFillsWeekAndFirstTitleInOnePass(): void
    {
        self::assertSame('Woche 48: Title with {week}', DigestComposer::subject('Woche {week}: {title}', self::window(), "Title with\n {week}", 3));
        self::assertSame('KW 48/2026 (3) – x {{`{{`}} y', DigestComposer::subject('KW {week2}/{year} ({count}) – {title}', self::window(), 'x {{ y', 3));

        $early = DigestWindow::endingAt(new \DateTimeImmutable('2026-01-09 07:00:00'), 7);
        self::assertSame('Week 2 / 02', DigestComposer::subject('Week {week} / {week2}', $early, 't', 1));
    }

    #[Test]
    public function aLongTeaserIsCutAtAWordBoundary(): void
    {
        $teaser = DigestComposer::teaser('<p>' . str_repeat('word ', 100) . '</p>', 40);

        self::assertLessThanOrEqual(41, mb_strlen($teaser));
        self::assertStringEndsWith('word…', $teaser);
        self::assertSame('Short &amp; plain', DigestComposer::teaser('Short &amp;amp; plain'));
        self::assertSame('Short & plain', DigestComposer::teaser("Short &amp;\n plain"));
    }

    #[Test]
    public function composingEscapesContentAndTagsEveryLink(): void
    {
        $items = [
            new DigestItem(10, 'Newest {{ x }}', 'Teaser {{ y }}', 'https://example.org/blog/newest', 200),
            new DigestItem(11, 'Older', '', 'https://example.org/blog/older', 100),
        ];

        $issue = (new DigestComposer())->compose(self::window(), self::edition(), $items, '', 7);

        self::assertSame('Woche 48: Newest {{`{{`}} x }}', $issue->subject);
        self::assertSame('Woche 48 · 2026', $issue->kicker);
        self::assertSame('Das ist in den letzten 7 Tagen erschienen.', $issue->intro);
        self::assertSame('Du bekommst diese E-Mail, weil du den Wochenrückblick von example.org abonniert hast.', $issue->reason);
        self::assertSame('Newest {{`{{`}} x }}', $issue->items[0]->title);
        self::assertSame('Teaser {{`{{`}} y }}', $issue->items[0]->teaser);
        foreach ([$issue->items[0]->url, $issue->items[1]->url, $issue->edition->homeUrl, $issue->edition->imprintUrl, $issue->edition->privacyUrl] as $url) {
            self::assertStringContainsString('utm_source=newsletter&utm_medium=email&utm_campaign=digest-2026-kw48', $url);
        }
    }

    #[Test]
    public function aConfiguredSubjectPatternWins(): void
    {
        $issue = (new DigestComposer())->compose(self::window(), self::edition(), [new DigestItem(1, 'T', '', 'https://example.org/t', 1)], 'Rückblick {week}', 7);

        self::assertSame('Rückblick 48', $issue->subject);
    }

    #[Test]
    public function campaignNamesCarryTheLanguage(): void
    {
        self::assertSame('digest-2026-kw48-en', (new DigestComposer())->campaignName(self::window(), 'EN'));
    }

    #[Test]
    public function aDigestWithoutItemsIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new DigestComposer())->compose(self::window(), self::edition(), [], '', 7);
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function teasers(): array
    {
        return [
            'cut at the last space' => ['aaaa bbbb cccc dddd', 12, 'aaaa bbbb…'],
            'a late space' => ['aaaaaaaaaa bb', 12, 'aaaaaaaaaa…'],
            'a space at half the length is too early' => ['aaaaaa bbbbbbbbbb', 12, 'aaaaaa bbbbb…'],
            'exactly the length' => ['aaaa bbbb cc', 12, 'aaaa bbbb cc'],
            'punctuation before the ellipsis is dropped' => ['aaaa, bbbb', 7, 'aaaa…'],
            'multibyte characters count once' => ['äöü äöü äöü', 8, 'äöü äöü…'],
            'outer whitespace' => ["  x \n ", 10, 'x'],
        ];
    }

    #[Test]
    #[DataProvider('teasers')]
    public function teasersAreCutLikeThis(string $text, int $length, string $expected): void
    {
        self::assertSame($expected, DigestComposer::teaser($text, $length));
    }

    #[Test]
    public function anEmptyDigestNamesItsErrorCode(): void
    {
        $this->expectExceptionCode(1764230101);
        (new DigestComposer())->compose(self::window(), self::edition(), [], '', 7);
    }

    #[Test]
    public function aParameterValueContainingEqualsSignsIsKept(): void
    {
        self::assertSame(
            'https://example.org/a?x=a=b&utm_source=newsletter&utm_medium=email&utm_campaign=c',
            DigestComposer::withCampaignParameters('https://example.org/a?x=a=b&utm_medium=old=x', 'c'),
        );
    }
}
