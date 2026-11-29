<?php

declare(strict_types = 1);

namespace App\Schedule;

use App\Message\SendDailyExpirySummary;
use App\Service\Time\AppTimezone;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Scheduler\Attribute\AsSchedule;
use Symfony\Component\Scheduler\RecurringMessage;
use Symfony\Component\Scheduler\Schedule;
use Symfony\Component\Scheduler\ScheduleProviderInterface;

#[AsSchedule('main')]
final readonly class MainSchedule implements ScheduleProviderInterface
{
    private int $hour;

    private int $minute;

    /** @throws \InvalidArgumentException when the send time is not HH:MM (24-hour) */
    public function __construct(
        #[Autowire(env: 'TELEGRAM_DAILY_SUMMARY_TIME')]
        string $dailySummaryTime,
        private AppTimezone $appTimezone
    ) {
        // Fail when the worker builds the schedule, not with a silently wrong cron:
        // "8.30" or "08:30:00" would otherwise become a different time or midnight.
        $matches = [];
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/D', $dailySummaryTime, $matches) !== 1) {
            throw new \InvalidArgumentException(sprintf(
                'TELEGRAM_DAILY_SUMMARY_TIME must be HH:MM in 24-hour time (e.g. "08:30"), got "%s".',
                $dailySummaryTime
            ));
        }

        $this->hour = (int) $matches[1];
        $this->minute = (int) $matches[2];
    }

    public function getSchedule(): Schedule
    {
        $cron = sprintf('%d %d * * *', $this->minute, $this->hour);

        return new Schedule()->add(RecurringMessage::cron(
            $cron,
            new SendDailyExpirySummary(),
            $this->appTimezone->get()
        ));
    }
}
