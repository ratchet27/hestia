<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Service;

use App\Entity\Chore;
use App\Enum\ScheduleType;
use App\Repository\ChoreRepository;
use App\Request\SaveChoreRequest;
use App\Service\ChoreService;
use App\Service\Time\AppTimezone;
use App\Service\Time\HouseholdCalendar;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Uuid;

class ChoreServiceTest extends TestCase
{
    public function testMarkChoreDoneAnchorsToAlmatyCalendarDay(): void
    {
        // 21:00 UTC on Jun 1 == 02:00 Almaty (+05) on Jun 2.
        $chore = new Chore()
            ->setName('Test')
            ->setScheduleType(ScheduleType::INTERVAL)
            ->setScheduleValue(7);

        $result = $this->serviceWith($chore, '2026-06-01 21:00:00')->markChoreDone(Uuid::v7());

        // Almaty "today" is Jun 2, so +7 days = Jun 9 (NOT Jun 8 from UTC), 7 days away.
        static::assertSame('2026-06-09', $result->nextDueDate);
        static::assertSame(7, $result->daysUntilDue);
        static::assertEquals(new \DateTimeImmutable('2026-06-01 21:00:00 UTC'), $result->lastDoneAt);
    }

    public function testDaysUntilDueIsCountedInHouseholdDays(): void
    {
        // 20:30 UTC on Jun 5 == 01:30 Almaty on Jun 6: a chore due Jun 7 is due tomorrow.
        $chore = new Chore()
            ->setName('Test')
            ->setScheduleType(ScheduleType::INTERVAL)
            ->setScheduleValue(7);
        $chore->setNextDueDate(new \DateTimeImmutable('2026-06-07'));

        $result = $this->serviceWith($chore, '2026-06-05 20:30:00')->showChore(Uuid::v7());

        static::assertSame(1, $result->daysUntilDue);
    }

    public function testCreateChoreSchedulesFromTheHouseholdDay(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects($this->once())->method('persist')->with(static::isInstanceOf(Chore::class));
        $em->expects($this->once())->method('flush');

        $service = new ChoreService(
            $em,
            $this->createStub(ChoreRepository::class),
            $this->calendarAt('2026-06-05 22:30:00')
        );

        $result = $service->createChore(new SaveChoreRequest('Water plants', 'interval', 7, 'Pavel'));

        static::assertSame('Water plants', $result->name);
        static::assertSame(ScheduleType::INTERVAL, $result->scheduleType);
        static::assertSame(7, $result->scheduleValue);
        static::assertSame('Pavel', $result->assignee);
        static::assertSame('2026-06-13', $result->nextDueDate);
        static::assertSame(7, $result->daysUntilDue);
        static::assertNull($result->lastDoneAt);
    }

    public function testUpdateChoreRecomputesNextDueDateFromNowWhenScheduleChanges(): void
    {
        $chore = new Chore()
            ->setName('Old name')
            ->setScheduleType(ScheduleType::INTERVAL)
            ->setScheduleValue(14);
        $chore->initializeNextDueDate(new \DateTimeImmutable('2026-01-01'));

        $request = new SaveChoreRequest('Old name', 'interval', 2);
        $result = $this->serviceWith($chore, '2026-06-06 10:00:00')->updateChore(Uuid::v7(), $request);

        // Anchored to "now" (Jun 6) + 2 days = Jun 8, not from the stale Jan next-due.
        static::assertSame('2026-06-08', $result->nextDueDate);
    }

    public function testUpdateChoreRecomputesWhenOnlyTheScheduleTypeChanges(): void
    {
        $chore = new Chore()
            ->setName('Chore')
            ->setScheduleType(ScheduleType::INTERVAL)
            ->setScheduleValue(1);
        $chore->initializeNextDueDate(new \DateTimeImmutable('2026-01-01'));

        // 2026-06-06 is a Saturday; weekly on Monday (1) is Jun 8.
        $request = new SaveChoreRequest('Chore', 'fixed_weekly', 1);
        $result = $this->serviceWith($chore, '2026-06-06 10:00:00')->updateChore(Uuid::v7(), $request);

        static::assertSame(ScheduleType::FIXED_WEEKLY, $result->scheduleType);
        static::assertSame('2026-06-08', $result->nextDueDate);
    }

    public function testUpdateChoreLeavesNextDueDateUnchangedWhenOnlyNameOrAssigneeChanges(): void
    {
        $chore = new Chore()
            ->setName('Old name')
            ->setScheduleType(ScheduleType::INTERVAL)
            ->setScheduleValue(14);
        $chore->initializeNextDueDate(new \DateTimeImmutable('2026-01-01'));

        // Same schedule, new name + assignee → next-due must not move.
        $request = new SaveChoreRequest('New name', 'interval', 14, 'Pavel');
        $result = $this->serviceWith($chore, '2026-06-06 10:00:00')->updateChore(Uuid::v7(), $request);

        static::assertSame('New name', $result->name);
        static::assertSame('Pavel', $result->assignee);
        static::assertSame('2026-01-15', $result->nextDueDate);
    }

    private function serviceWith(Chore $chore, string $utcNow): ChoreService
    {
        $repository = $this->createStub(ChoreRepository::class);
        $repository->method('find')->willReturn($chore);

        return new ChoreService(
            $this->createStub(EntityManagerInterface::class),
            $repository,
            $this->calendarAt($utcNow)
        );
    }

    private function calendarAt(string $utcNow): HouseholdCalendar
    {
        return new HouseholdCalendar(
            new MockClock(new \DateTimeImmutable($utcNow, new \DateTimeZone('UTC'))),
            new AppTimezone('+05:00', 'Asia/Almaty')
        );
    }
}
