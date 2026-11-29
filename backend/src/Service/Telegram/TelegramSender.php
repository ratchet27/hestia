<?php

declare(strict_types = 1);

namespace App\Service\Telegram;

use Psr\Log\LoggerInterface;
use Symfony\Component\Notifier\Bridge\Telegram\TelegramOptions;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Message\ChatMessage;

final readonly class TelegramSender
{
    public function __construct(
        private ChatterInterface $chatter,
        private LoggerInterface $logger
    ) {
    }

    public function send(string $message): void
    {
        $chatMessage = new ChatMessage($message, new TelegramOptions()->parseMode('HTML'));
        $chatMessage->transport('telegram');

        try {
            $this->chatter->send($chatMessage);
        } catch (\Throwable $throwable) {
            // http_client logs are silenced, so this ERROR is the per-attempt signal
            // (Messenger adds retry WARNINGs and a final CRITICAL). Re-throw so the
            // async retry and the failed transport still apply.
            $this->logger->error('Telegram delivery failed', [
                'exception' => $throwable,
                'length' => mb_strlen($message)
            ]);

            throw $throwable;
        }
    }
}
