<?php

declare(strict_types=1);

namespace Koh\SemanticDelivery\Domain\Model\Digest;

/**
 * The period a digest covers: the $days days ending at $end.
 *
 * The issue is named after the ISO week of $end, so a run on the Friday of
 * week 48 is the week-48 digest whatever the lookback is.
 */
final readonly class DigestWindow
{
    public function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
        if ($start > $end) {
            throw new \InvalidArgumentException('The digest window must not end before it starts', 1764230001);
        }
    }

    public static function endingAt(\DateTimeImmutable $end, int $days): self
    {
        if ($days < 1) {
            throw new \InvalidArgumentException('The lookback must be at least one day', 1764230002);
        }

        return new self($end->sub(new \DateInterval('P' . $days . 'D')), $end);
    }

    public function contains(int $timestamp): bool
    {
        return $timestamp > $this->start->getTimestamp() && $timestamp <= $this->end->getTimestamp();
    }

    /**
     * The ISO-8601 week-numbering year, which differs from the calendar year
     * around New Year (31 December 2029 is in week 1 of 2030).
     */
    public function isoYear(): int
    {
        return (int) $this->end->format('o');
    }

    public function isoWeek(): int
    {
        return (int) $this->end->format('W');
    }

    /**
     * `digest-2026-kw48`: the utm_campaign value, and the stem of the
     * campaign names.
     */
    public function issueKey(): string
    {
        return \sprintf('digest-%04d-kw%02d', $this->isoYear(), $this->isoWeek());
    }
}
