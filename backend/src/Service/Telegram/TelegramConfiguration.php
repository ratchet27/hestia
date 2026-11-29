<?php

declare(strict_types = 1);

namespace App\Service\Telegram;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Notifier\Exception\InvalidArgumentException;
use Symfony\Component\Notifier\Transport\Dsn;

/**
 * The one definition of "Telegram is configured".
 *
 * Not configured is spelled `TELEGRAM_DSN=null://null` everywhere (the default in
 * `.env`, `.env.test` and compose.prod.yaml): the null transport accepts and drops
 * every message, so sending "succeeds" without reaching anyone. Configured means a
 * `telegram://` DSN that carries a bot token.
 */
final readonly class TelegramConfiguration
{
    public function __construct(
        #[Autowire(env: 'TELEGRAM_DSN')]
        private string $dsn
    ) {
    }

    public function isConfigured(): bool
    {
        try {
            $dsn = new Dsn($this->dsn);
        } catch (InvalidArgumentException) {
            return false;
        }

        return $dsn->getScheme() === 'telegram' && $dsn->getUser() !== null;
    }
}
