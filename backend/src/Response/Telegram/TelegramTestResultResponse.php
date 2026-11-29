<?php

declare(strict_types = 1);

namespace App\Response\Telegram;

use OpenApi\Attributes as OA;

final readonly class TelegramTestResultResponse
{
    public function __construct(
        public bool $ok,
        #[OA\Property(description: 'Why the message was not delivered; null when `ok` is true. `not_configured`: '
        . 'TELEGRAM_DSN is not a telegram:// DSN, nothing was sent. `transport_error`: Telegram or the '
        . 'network rejected the message. `send_failed`: any other failure.', enum: [
            'not_configured',
            'transport_error',
            'send_failed'
        ])]
        public ?string $error = null
    ) {
    }
}
