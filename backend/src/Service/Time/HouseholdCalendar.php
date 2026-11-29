<?php

declare(strict_types = 1);

namespace App\Service\Time;

use Symfony\Component\Clock\ClockInterface;

/**
 * Single source of truth for "what day is today" and day-deltas in the household timezone.
 *
 * The system clock is pinned to UTC; the household runs at a fixed offset (see AppTimezone).
 * Every calendar question (expiry, chore and task due days, the Telegram summary) goes through
 * here, so the SPA, the API and the summary agree on what "today" is. Instants that are only
 * stored (audit timestamps) come from the clock directly (`new DatePoint()`).
 */
final readonly class HouseholdCalendar
{
    public function __construct(
        private ClockInterface $clock,
        private AppTimezone $appTimezone
    ) {
    }

    /** The current instant, expressed in the household timezone. */
    public function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone($this->appTimezone->get());
    }

    /** Midnight today in the household timezone. */
    public function today(): \DateTimeImmutable
    {
        return $this->now()->setTime(0, 0);
    }

    /**
     * Signed whole-day difference today -> $date, date-only (negative = already past).
     *
     * The date part of $date is read in $date's own timezone; pass a date-only value
     * (e.g. a Doctrine DATE, midnight UTC) for unambiguous results.
     */
    public function daysUntil(\DateTimeImmutable $date): int
    {
        $a = new \DateTimeImmutable($this->today()->format('Y-m-d'));
        $b = new \DateTimeImmutable($date->format('Y-m-d'));

        return (int) $a->diff($b)->format('%r%a');
    }

    /**
     * A date-only request value (`Y-m-d`, already validated by the request DTO) as midnight of
     * that household day. The format and zone are fixed, so neither PHP's `date.timezone` nor a
     * relative string ("tomorrow") can move the day.
     */
    public function parseDate(string $date): \DateTimeImmutable
    {
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, $this->appTimezone->get());

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a Y-m-d date.', $date));
        }

        return $parsed;
    }

    /** Window cutoff date for "expiring within N days" queries. */
    public function expiryCutoff(int $days): \DateTimeImmutable
    {
        return $this->today()->modify(sprintf('%d days', $days));
    }
}
