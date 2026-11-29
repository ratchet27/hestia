<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Schedule;

use App\Message\SendDailyExpirySummary;
use App\Schedule\MainSchedule;
use App\Service\Time\AppTimezone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\RecurringMessage;

final class MainScheduleTest extends TestCase
{
    public function testScheduleHasDailySummaryAtConfiguredTime(): void
    {
        $schedule = new MainSchedule('08:30', new AppTimezone('+05:00', 'Asia/Almaty'))->getSchedule();

        $messages = $schedule->getRecurringMessages();
        static::assertCount(1, $messages);

        $recurring = $messages[0];
        static::assertInstanceOf(RecurringMessage::class, $recurring);

        static::assertStringContainsString('30 8 * * *', (string) $recurring->getTrigger());

        $payloads = [...$recurring->getMessages($this->contextFor($recurring))];
        static::assertCount(1, $payloads);
        static::assertInstanceOf(SendDailyExpirySummary::class, $payloads[0]);
    }

    public function testSingleDigitHourIsAccepted(): void
    {
        $schedule = new MainSchedule('7:05', $this->timezone())->getSchedule();

        static::assertStringContainsString('5 7 * * *', (string) $schedule->getRecurringMessages()[0]->getTrigger());
    }

    public function testLastMinuteOfTheDayIsAccepted(): void
    {
        $schedule = new MainSchedule('23:59', $this->timezone())->getSchedule();

        static::assertStringContainsString('59 23 * * *', (string) $schedule->getRecurringMessages()[0]->getTrigger());
    }

    #[DataProvider('malformedTimes')]
    public function testMalformedTimeFailsFastWithTheVariableName(string $value): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage(sprintf(
            'TELEGRAM_DAILY_SUMMARY_TIME must be HH:MM in 24-hour time (e.g. "08:30"), got "%s".',
            $value
        ));

        new MainSchedule($value, $this->timezone());
    }

    /** @return iterable<string, array{string}> */
    public static function malformedTimes(): iterable
    {
        yield 'empty' => [''];
        yield 'dot separator' => ['8.30'];
        yield 'with seconds' => ['08:30:00'];
        yield 'hour 24' => ['24:00'];
        yield 'minute 60' => ['08:60'];
        yield 'single-digit minute' => ['08:5'];
        yield 'am/pm' => ['8:30am'];
        yield 'leading space' => [' 08:30'];
        yield 'trailing newline' => ["08:30\n"];
        yield 'words' => ['morning'];
    }

    private function timezone(): AppTimezone
    {
        return new AppTimezone('+05:00', 'Asia/Almaty');
    }

    private function contextFor(RecurringMessage $recurring): MessageContext
    {
        return new MessageContext('main', $recurring->getId(), $recurring->getTrigger(), new \DateTimeImmutable());
    }
}
