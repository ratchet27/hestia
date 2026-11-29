<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Service\Time;

use App\Service\Time\AppTimezone;
use App\Service\Time\HouseholdCalendar;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class HouseholdCalendarTest extends TestCase
{
    private function calendarAt(string $utc): HouseholdCalendar
    {
        // Clock is UTC; AppTimezone converts to Asia/Almaty (+05) for "today".
        return new HouseholdCalendar(
            new MockClock(new \DateTimeImmutable($utc, new \DateTimeZone('UTC'))),
            new AppTimezone('+05:00', 'Asia/Almaty')
        );
    }

    public function testTodayUsesHouseholdTimezoneAcrossTheBoundary(): void
    {
        // 22:30Z == 03:30 on 2026-06-06 in Almaty (+05) -> local "today" is the 6th, not the 5th.
        static::assertSame('2026-06-06', $this->calendarAt('2026-06-05 22:30:00')->today()->format('Y-m-d'));
    }

    public function testDaysUntilIsZeroForLocalTodayInsideTheBoundaryWindow(): void
    {
        $calendar = $this->calendarAt('2026-06-05 22:30:00'); // local today = 2026-06-06

        static::assertSame(0, $calendar->daysUntil(new \DateTimeImmutable('2026-06-06')));
        static::assertSame(-1, $calendar->daysUntil(new \DateTimeImmutable('2026-06-05')));
        static::assertSame(2, $calendar->daysUntil(new \DateTimeImmutable('2026-06-08')));
    }

    public function testExpiryCutoffIsHouseholdTodayPlusDays(): void
    {
        static::assertSame('2026-06-13', $this->calendarAt('2026-06-05 22:30:00')->expiryCutoff(7)->format('Y-m-d'));
    }

    public function testTodayAtUtcMidnightIsStillSameDayInAlmaty(): void
    {
        // 00:00Z == 05:00 in Almaty (+05) — same calendar day, not the previous one.
        static::assertSame('2026-06-05', $this->calendarAt('2026-06-05 00:00:00')->today()->format('Y-m-d'));
    }

    public function testNoRegressionAwayFromTheBoundary(): void
    {
        // 06:00Z == 11:00 Almaty, same calendar day -> local today = 2026-06-05.
        $calendar = $this->calendarAt('2026-06-05 06:00:00');

        static::assertSame('2026-06-05', $calendar->today()->format('Y-m-d'));
        static::assertSame(0, $calendar->daysUntil(new \DateTimeImmutable('2026-06-05')));
    }

    public function testNowIsTheClockInstantInTheHouseholdZone(): void
    {
        $now = $this->calendarAt('2026-06-05 22:30:00')->now();

        static::assertEquals(new \DateTimeImmutable('2026-06-05 22:30:00 UTC'), $now);
        static::assertSame('2026-06-06 03:30', $now->format('Y-m-d H:i'));
    }

    public function testParseDateIsMidnightOfThatHouseholdDay(): void
    {
        $date = $this->calendarAt('2026-06-05 22:30:00')->parseDate('2026-06-13');

        static::assertSame('2026-06-13 00:00:00 +05:00', $date->format('Y-m-d H:i:s P'));
    }

    public function testParseDateDoesNotDependOnPhpsDefaultTimezone(): void
    {
        $default = date_default_timezone_get();
        date_default_timezone_set('Pacific/Kiritimati'); // UTC+14
        try {
            $calendar = $this->calendarAt('2026-06-05 22:30:00');

            static::assertSame('2026-06-13', $calendar->parseDate('2026-06-13')->format('Y-m-d'));
            static::assertSame(7, $calendar->daysUntil($calendar->parseDate('2026-06-13')));
        } finally {
            date_default_timezone_set($default);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function notDates(): iterable
    {
        yield 'relative' => ['tomorrow'];
        yield 'datetime' => ['2026-06-13 10:00'];
        yield 'overflowing day' => ['2026-02-30'];
        yield 'empty' => [''];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notDates')]
    public function testParseDateRejectsAnythingButAYmdDate(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->calendarAt('2026-06-05 22:30:00')->parseDate($value);
    }
}
