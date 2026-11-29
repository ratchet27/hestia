<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Messenger;

use App\Message\SendDailyExpirySummary;
use App\Service\Telegram\TelegramSender;
use App\Tests\Factory\StockEntryFactory;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerStoppedEvent;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ErrorDetailsStamp;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Notifier\ChatterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * A summary that keeps failing is retried by the worker (max_retries: 3, 1 s × 2ⁿ
 * backoff) and then parked on the `failed` transport, not dropped. Same worker,
 * listeners and retry strategy as production; only the transports are in-memory.
 */
final class FailedSummaryRetryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    public function testFailingSummaryIsRetriedThreeTimesThenMovedToFailed(): void
    {
        self::bootKernel();
        $container = static::getContainer();
        // The worker sleeps on this clock while waiting out the backoff, so no real waiting.
        $now = new \DateTimeImmutable('2026-06-05 06:00:00', new \DateTimeZone('UTC'));
        static::mockTime($now);

        // Something expires tomorrow, so the handler really tries to send.
        StockEntryFactory::createOne(['bestBefore' => $now->modify('+1 day')]);

        $chatter = $this->createStub(ChatterInterface::class);
        $chatter->method('send')->willThrowException(new \RuntimeException('Telegram is down'));
        $container->set(TelegramSender::class, new TelegramSender($chatter, new NullLogger()));

        /** @var list<bool> $willRetry */
        $willRetry = [];
        /** @var list<Envelope> $parked */
        $parked = [];
        $leftOnAsync = null;
        $dispatcher = $container->get(EventDispatcherInterface::class);
        $dispatcher->addListener(WorkerMessageFailedEvent::class, static function (WorkerMessageFailedEvent $event) use (
            &$willRetry
        ): void {
            $willRetry[] = $event->willRetry();
        });
        // Snapshot before ResetServicesListener (priority -1024) empties the in-memory transports.
        $dispatcher->addListener(WorkerStoppedEvent::class, function () use (&$parked, &$leftOnAsync): void {
            $parked = $this->transport('failed')->getSent();
            $leftOnAsync = count([...$this->transport('async')->get()]);
        });

        $container->get(MessageBusInterface::class)->dispatch(new SendDailyExpirySummary());

        new CommandTester(new Application(self::$kernel)->find('messenger:consume'))->execute([
            'receivers' => ['async'],
            '--limit' => 4,
            '--time-limit' => 30,
            // Bare --no-reset (null: the option takes an optional interval). Otherwise the
            // worker resets services after each message and the in-memory transport would
            // lose the retry it just queued (Doctrine keeps it in the table).
            '--no-reset' => null
        ]);

        static::assertSame([true, true, true, false], $willRetry, 'the first attempt plus three retries');
        static::assertSame(0, $leftOnAsync);
        static::assertCount(1, $parked);
        static::assertInstanceOf(SendDailyExpirySummary::class, $parked[0]->getMessage());
        // The failure transport adds its own RedeliveryStamp(0); the retries left theirs.
        static::assertContains(3, array_map(
            static fn(RedeliveryStamp $stamp): int => $stamp->getRetryCount(),
            $parked[0]->all(RedeliveryStamp::class)
        ));
        static::assertSame('Telegram is down', $parked[0]->last(ErrorDetailsStamp::class)?->getExceptionMessage());
    }

    private function transport(string $name): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.' . $name);
        static::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
