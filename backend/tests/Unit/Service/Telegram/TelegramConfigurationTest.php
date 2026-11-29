<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Service\Telegram;

use App\Service\Telegram\TelegramConfiguration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TelegramConfigurationTest extends TestCase
{
    public function testTelegramDsnWithABotTokenIsConfigured(): void
    {
        static::assertTrue(
            new TelegramConfiguration('telegram://123456:ABC-def@default?channel=-1001')->isConfigured()
        );
    }

    #[DataProvider('notConfigured')]
    public function testAnythingElseIsNotConfigured(string $dsn): void
    {
        static::assertFalse(new TelegramConfiguration($dsn)->isConfigured());
    }

    /** @return iterable<string, array{string}> */
    public static function notConfigured(): iterable
    {
        yield 'the null transport (the default)' => ['null://null'];
        yield 'empty' => [''];
        yield 'telegram without a token' => ['telegram://default?channel=-1001'];
        yield 'another transport' => ['slack://xoxb-token@default?channel=general'];
        yield 'no scheme' => ['123456:ABC-def@default'];
    }
}
