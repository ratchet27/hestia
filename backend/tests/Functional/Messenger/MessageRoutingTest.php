<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Messenger;

use App\Message\SendDailyExpirySummary;
use App\Message\StockChangedMessage;
use App\Tests\Factory\ProductFactory;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Messenger\Stamp\SentStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * config/packages/messenger.yaml routing: the daily summary goes through the `async`
 * queue (the worker sends it), stock reconciliation stays in the request.
 */
final class MessageRoutingTest extends KernelTestCase
{
    use Factories;
    use ResetDatabase;

    public function testDailySummaryIsQueuedOnAsyncNotHandledInProcess(): void
    {
        $envelope = $this->bus()->dispatch(new SendDailyExpirySummary());

        static::assertSame('async', $envelope->last(SentStamp::class)?->getSenderAlias());
        static::assertNull($envelope->last(HandledStamp::class));
        static::assertCount(1, $this->asyncTransport()->getSent());
    }

    public function testStockChangeIsHandledSynchronouslyAndNeverQueued(): void
    {
        $product = ProductFactory::createOne();

        $envelope = $this->bus()->dispatch(new StockChangedMessage($product->getId()));

        static::assertNull($envelope->last(SentStamp::class));
        static::assertNotNull($envelope->last(HandledStamp::class));
        static::assertCount(0, $this->asyncTransport()->getSent());
    }

    private function bus(): MessageBusInterface
    {
        return static::getContainer()->get(MessageBusInterface::class);
    }

    private function asyncTransport(): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        static::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }
}
