<?php

declare(strict_types = 1);

namespace App\Request;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class ExpiringStockQuery
{
    /**
     * The "expiring soon" window of the SPA (dashboard and stock page): entries whose best-before
     * is within this many household days, plus everything already expired. The SPA calls without
     * `days` and relies on this default, which the spec carries. Not the Telegram summary's window
     * (SendDailyExpirySummaryHandler::WINDOW_DAYS) nor the SPA's colour bands.
     */
    public const int DEFAULT_DAYS = 7;

    public const int MAX_DAYS = 3650;

    public function __construct(
        #[Assert\PositiveOrZero(message: 'Days must be zero or greater.')]
        #[Assert\LessThanOrEqual(self::MAX_DAYS)]
        public int $days = self::DEFAULT_DAYS
    ) {
    }
}
