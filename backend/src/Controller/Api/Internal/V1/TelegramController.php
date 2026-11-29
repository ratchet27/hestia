<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\Response\Telegram\TelegramStatusResponse;
use App\Response\Telegram\TelegramTestResultResponse;
use App\Service\Telegram\TelegramConfiguration;
use App\Service\Telegram\TelegramSender;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Notifier\Exception\TransportExceptionInterface;
use Symfony\Component\Routing\Attribute\Route;

#[OA\Tag(name: 'Telegram')]
final class TelegramController extends AbstractController
{
    public function __construct(
        private readonly TelegramConfiguration $telegramConfiguration,
        #[Autowire(env: 'TELEGRAM_DAILY_SUMMARY_TIME')]
        private readonly string $dailySummaryTime,
        // Lazy: the chatter transport is built from TELEGRAM_DSN only when a message is
        // actually sent. Without this, merely constructing the controller (e.g. for
        // GET /telegram/status) builds the transport and 500s on a malformed DSN, which
        // status() must be able to report as "not configured".
        #[Autowire(lazy: true)]
        private readonly TelegramSender $telegramSender
    ) {
    }

    #[Route('/telegram/status', name: 'api_telegram_status', methods: ['GET'])]
    #[OA\Get(
        summary: 'Telegram status',
        description: 'Whether the bot is configured and the daily summary time. No secrets returned.'
    )]
    #[DataResponse(TelegramStatusResponse::class, 'Status')]
    public function status(): JsonResponse
    {
        return $this->json(DataResponse::body(
            new TelegramStatusResponse($this->telegramConfiguration->isConfigured(), $this->dailySummaryTime)
        ));
    }

    #[Route('/telegram/test', name: 'api_telegram_test', methods: ['POST'])]
    #[OA\Post(
        summary: 'Send Telegram test',
        description: 'Sends a real test message synchronously to the configured chat. When Telegram '
        . 'is not configured nothing is sent and the result is `ok: false`, `error: not_configured`.'
    )]
    #[DataResponse(TelegramTestResultResponse::class, 'Delivery result')]
    public function test(): JsonResponse
    {
        // Checked here, not left to the transport: the "not configured" null:// transport
        // accepts the message and drops it, which would read as a successful send.
        if (!$this->telegramConfiguration->isConfigured()) {
            return $this->json(DataResponse::body(new TelegramTestResultResponse(ok: false, error: 'not_configured')));
        }

        try {
            $this->telegramSender->send('🔔 Hestia — тестовое сообщение / test message');

            return $this->json(DataResponse::body(new TelegramTestResultResponse(ok: true)));
        } catch (TransportExceptionInterface) {
            // Fixed codes only: TelegramSender already logged the exception, and a
            // transport message could carry the bot token or Telegram's raw reply.
            return $this->json(DataResponse::body(new TelegramTestResultResponse(ok: false, error: 'transport_error')));
        } catch (\Throwable) {
            return $this->json(DataResponse::body(new TelegramTestResultResponse(ok: false, error: 'send_failed')));
        }
    }
}
