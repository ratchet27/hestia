<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Controller\Api\Internal\V1;

use App\Controller\Api\Internal\V1\TelegramController;
use App\Service\Telegram\TelegramConfiguration;
use App\Service\Telegram\TelegramSender;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\Notifier\ChatterInterface;
use Symfony\Component\Notifier\Exception\TransportException;
use Symfony\Contracts\HttpClient\ResponseInterface;

final class TelegramControllerTest extends TestCase
{
    // A DSN with a fake bot token: the assertions check it never reaches the client.
    // @mago-ignore lint:no-literal-password
    private const string SECRET = 'telegram://123456:SECRET-TOKEN@default?channel=42';

    public function testConfiguredSendReportsOk(): void
    {
        $chatter = $this->createMock(ChatterInterface::class);
        $chatter->expects(static::once())->method('send');

        $body = $this->decode($this->controller(self::SECRET, $chatter)->test()->getContent());

        static::assertSame(['data' => ['ok' => true, 'error' => null]], $body);
    }

    public function testUnconfiguredSendReportsNotConfiguredAndSendsNothing(): void
    {
        // null://null is "not configured": its transport would accept and drop the
        // message, so the controller must not report that as a delivery.
        $chatter = $this->createMock(ChatterInterface::class);
        $chatter->expects(static::never())->method('send');

        $body = $this->decode($this->controller('null://null', $chatter)->test()->getContent());

        static::assertSame(['data' => ['ok' => false, 'error' => 'not_configured']], $body);
    }

    public function testStatusReportsConfiguredForATelegramDsn(): void
    {
        $body = $this->decode(
            $this->controller(self::SECRET, $this->createStub(ChatterInterface::class))->status()->getContent()
        );

        static::assertTrue($body['data']['configured']);
    }

    public function testStatusReportsNotConfiguredForTheNullTransport(): void
    {
        $body = $this->decode(
            $this->controller('null://null', $this->createStub(ChatterInterface::class))->status()->getContent()
        );

        static::assertFalse($body['data']['configured']);
    }

    public function testTransportFailureIsReportedAsAFixedCode(): void
    {
        $response = $this->createStub(ResponseInterface::class);
        $response->method('getInfo')->willReturn(null);
        $body = $this->callTest(new TransportException('Unable to post to ' . self::SECRET, $response));

        static::assertFalse($body['data']['ok']);
        static::assertSame('transport_error', $body['data']['error']);
        static::assertStringNotContainsString('SECRET-TOKEN', json_encode($body, JSON_THROW_ON_ERROR));
    }

    public function testAnyOtherFailureIsReportedAsSendFailed(): void
    {
        $body = $this->callTest(new \RuntimeException('internal detail with ' . self::SECRET));

        static::assertSame('send_failed', $body['data']['error']);
        static::assertStringNotContainsString('SECRET-TOKEN', json_encode($body, JSON_THROW_ON_ERROR));
    }

    /** @return array{data: array{ok: bool, error: ?string}} */
    private function callTest(\Throwable $failure): array
    {
        // TelegramSender is final; drive the failure through the chatter it wraps.
        $chatter = $this->createStub(ChatterInterface::class);
        $chatter->method('send')->willThrowException($failure);

        /** @var array{data: array{ok: bool, error: ?string}} */
        return $this->decode($this->controller(self::SECRET, $chatter)->test()->getContent());
    }

    private function controller(string $dsn, ChatterInterface $chatter): TelegramController
    {
        $controller = new TelegramController(
            new TelegramConfiguration($dsn),
            '09:00',
            new TelegramSender($chatter, new NullLogger())
        );
        $controller->setContainer(new Container());

        return $controller;
    }

    /** @return array<string, mixed> */
    private function decode(string|false $content): array
    {
        // @mago-ignore analysis:mixed-return-statement
        return json_decode((string) $content, true, 512, JSON_THROW_ON_ERROR);
    }
}
