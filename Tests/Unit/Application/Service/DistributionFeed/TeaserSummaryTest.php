<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Application\Service\DistributionFeed;

use Koh\SemanticDelivery\Application\Service\DistributionFeed\TeaserSummary;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The text of a post on a distribution target: the editor's own, otherwise
 * the abstract, otherwise the description — and never longer than the
 * target's limit (1,500 characters for Google Business Profile, used here),
 * which a platform answers with a 400 rather than a cut.
 *
 * Where it is cut matters as much as that it is cut: half a sentence reads as
 * a broken post on a business's own profile.
 */
final class TeaserSummaryTest extends TestCase
{
    private const LIMIT = 1500;

    private TeaserSummary $summary;

    protected function setUp(): void
    {
        $this->summary = new TeaserSummary();
    }

    #[Test]
    public function theEditorsOwnTextWins(): void
    {
        self::assertSame('Own text.', $this->summary->resolve('Own text.', 'Abstract.', 'Description.', self::LIMIT));
    }

    #[Test]
    public function theAbstractIsTheFirstFallback(): void
    {
        self::assertSame('Abstract.', $this->summary->resolve('', 'Abstract.', 'Description.', self::LIMIT));
    }

    #[Test]
    public function theDescriptionIsTheSecondFallback(): void
    {
        self::assertSame('Description.', $this->summary->resolve("  \n ", '', 'Description.', self::LIMIT));
    }

    #[Test]
    public function withNothingToSayThereIsNoText(): void
    {
        self::assertSame('', $this->summary->resolve('', '', '', self::LIMIT));
    }

    #[Test]
    public function markupAndEntitiesDoNotReachTheProfile(): void
    {
        self::assertSame('Fish & chips on Friday.', $this->summary->resolve('<p>Fish &amp; chips   on <b>Friday</b>.</p>', '', '', self::LIMIT));
    }

    #[Test]
    public function paragraphBreaksSurvive(): void
    {
        self::assertSame("First.\n\nSecond.", $this->summary->resolve("First.\r\n\r\n\r\n  Second.", '', '', self::LIMIT));
    }

    #[Test]
    public function aTextWithinTheLimitIsLeftAlone(): void
    {
        $text = str_repeat('a', self::LIMIT);

        self::assertSame($text, $this->summary->truncate($text, self::LIMIT));
    }

    #[Test]
    public function aLongTextIsCutAtTheLastSentenceThatFits(): void
    {
        $sentence = str_repeat('word ', 59) . 'end. '; // 300 characters with the space
        $text = str_repeat($sentence, 6); // 1,800 characters

        $cut = $this->summary->truncate($text, self::LIMIT);

        self::assertSame(rtrim(str_repeat($sentence, 5)), $cut);
        self::assertLessThanOrEqual(self::LIMIT, mb_strlen($cut));
    }

    #[Test]
    public function aSentenceEndingExactlyAtTheLimitIsKept(): void
    {
        $text = str_repeat('x', 1499) . '. More text follows here.';

        self::assertSame(str_repeat('x', 1499) . '.', $this->summary->truncate($text, self::LIMIT));
    }

    #[Test]
    public function questionAndExclamationMarksEndSentencesToo(): void
    {
        $text = 'Is it open? ' . str_repeat('word ', 400);

        self::assertSame('Is it open?', $this->summary->truncate($text, self::LIMIT));
    }

    /**
     * A full stop inside a number or a domain is not a sentence end: only a
     * terminator followed by whitespace counts.
     */
    #[Test]
    public function aDotInsideAWordIsNotASentenceEnd(): void
    {
        $text = 'Visit example.org for version 2.5 ' . str_repeat('word ', 400);

        $cut = $this->summary->truncate($text, self::LIMIT);

        self::assertStringStartsWith('Visit example.org for version 2.5 word', $cut);
        self::assertStringEndsWith('…', $cut);
    }

    #[Test]
    public function withoutASentenceThatFitsItCutsAtAWordAndMarksTheCut(): void
    {
        $text = str_repeat('word ', 400); // 2,000 characters, no sentence end

        $cut = $this->summary->truncate($text, self::LIMIT);

        self::assertLessThanOrEqual(self::LIMIT, mb_strlen($cut));
        self::assertStringEndsWith('word…', $cut);
    }

    #[Test]
    public function aSingleEndlessWordIsCutHard(): void
    {
        $cut = $this->summary->truncate(str_repeat('ä', 2000), self::LIMIT);

        self::assertSame(self::LIMIT, mb_strlen($cut));
        self::assertStringEndsWith('ä…', $cut);
    }

    #[Test]
    public function theLimitCountsCharactersNotBytes(): void
    {
        $text = str_repeat('Größe ', 250); // 1,500 characters, far more bytes

        self::assertSame($text, $this->summary->truncate($text, self::LIMIT));
    }

    #[Test]
    public function theFallbackIsCutAsWell(): void
    {
        $abstract = str_repeat('Long abstract sentence here. ', 80);

        $text = $this->summary->resolve('', $abstract, '', self::LIMIT);

        self::assertLessThanOrEqual(self::LIMIT, mb_strlen($text));
        self::assertStringEndsWith('here.', $text);
    }
}
