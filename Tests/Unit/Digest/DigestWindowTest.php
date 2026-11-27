<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Tests\Unit\Digest;

use Koh\SemanticDelivery\Domain\Model\Digest\DigestWindow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DigestWindowTest extends TestCase
{
    #[Test]
    public function theWindowEndsAtTheRunAndReachesBackTheGivenDays(): void
    {
        $end = new \DateTimeImmutable('2026-11-27 07:00:00 UTC');
        $window = DigestWindow::endingAt($end, 7);

        self::assertSame('2026-11-20 07:00:00', $window->start->format('Y-m-d H:i:s'));
        self::assertTrue($window->contains($end->getTimestamp()));
        self::assertTrue($window->contains($window->start->getTimestamp() + 1));
        self::assertFalse($window->contains($window->start->getTimestamp()), 'the start belongs to the previous run');
        self::assertFalse($window->contains($end->getTimestamp() + 1));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function isoWeeks(): array
    {
        return [
            'week 48' => ['2026-11-27', 'digest-2026-kw48'],
            'single-digit week is zero-padded' => ['2026-01-09', 'digest-2026-kw02'],
            'late December in week 1 of the next year' => ['2029-12-31', 'digest-2030-kw01'],
            'early January in week 53 of the previous year' => ['2027-01-01', 'digest-2026-kw53'],
        ];
    }

    #[Test]
    #[DataProvider('isoWeeks')]
    public function theIssueIsNamedAfterTheIsoWeekOfItsEnd(string $date, string $expected): void
    {
        self::assertSame($expected, DigestWindow::endingAt(new \DateTimeImmutable($date . ' 12:00:00'), 7)->issueKey());
    }

    #[Test]
    public function aLookbackOfLessThanOneDayIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DigestWindow::endingAt(new \DateTimeImmutable(), 0);
    }
}
