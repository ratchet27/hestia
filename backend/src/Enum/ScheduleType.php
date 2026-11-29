<?php

declare(strict_types = 1);

namespace App\Enum;

enum ScheduleType: string
{
    case INTERVAL = 'interval';
    case FIXED_WEEKLY = 'fixed_weekly';
    case FIXED_MONTHLY = 'fixed_monthly';

    /**
     * Largest schedule_value per type (days between runs, weekday 1-7, day of month
     * 1-28). Published in the spec as `x-maximum-by-schedule-type` on
     * SaveChoreRequest.schedule_value, which the frontend's limits test reads.
     */
    public const array MAX_VALUE = [
        'interval' => 365,
        'fixed_weekly' => 7,
        'fixed_monthly' => 28
    ];

    public function maxValue(): int
    {
        return self::MAX_VALUE[$this->value];
    }
}
