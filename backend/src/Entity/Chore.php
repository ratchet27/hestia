<?php

declare(strict_types = 1);

namespace App\Entity;

use App\Enum\ScheduleType;
use App\Repository\ChoreRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Clock\DatePoint;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: ChoreRepository::class)]
#[ORM\Table(name: 'chores')]
#[ORM\HasLifecycleCallbacks]
class Chore
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    #[ORM\Column(length: 255)]
    private string $name;

    #[ORM\Column(type: Types::STRING, enumType: ScheduleType::class)]
    private ScheduleType $scheduleType;

    #[ORM\Column(type: Types::INTEGER)]
    private int $scheduleValue;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $assignee = null;

    /** The instant the chore was last done (stored as UTC like every timestamp). */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastDoneAt = null;

    /**
     * The household calendar day the chore is next due on: a date, not an instant. The recurrence
     * rules ("every Monday", "on the 5th") are about household days, so the day is computed in the
     * household zone (see calculateNextDueDate) and stored as a plain DATE.
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $nextDueDate;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new DatePoint();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function getScheduleType(): ScheduleType
    {
        return $this->scheduleType;
    }

    public function setScheduleType(ScheduleType $scheduleType): static
    {
        $this->scheduleType = $scheduleType;
        return $this;
    }

    public function getScheduleValue(): int
    {
        return $this->scheduleValue;
    }

    public function setScheduleValue(int $scheduleValue): static
    {
        $this->scheduleValue = $scheduleValue;
        return $this;
    }

    public function getAssignee(): ?string
    {
        return $this->assignee;
    }

    public function setAssignee(?string $assignee): static
    {
        $this->assignee = $assignee;
        return $this;
    }

    public function getLastDoneAt(): ?\DateTimeImmutable
    {
        return $this->lastDoneAt;
    }

    public function setLastDoneAt(?\DateTimeImmutable $lastDoneAt): static
    {
        $this->lastDoneAt = $lastDoneAt;
        return $this;
    }

    public function getNextDueDate(): \DateTimeImmutable
    {
        return $this->nextDueDate;
    }

    public function setNextDueDate(\DateTimeImmutable $nextDueDate): static
    {
        $this->nextDueDate = $nextDueDate;
        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    #[ORM\PreUpdate]
    public function updateTimestamp(): void
    {
        $this->updatedAt = new DatePoint();
    }

    /**
     * $now everywhere below is the current instant in the household timezone
     * (HouseholdCalendar::now()): its date part is the household's "today".
     */
    public function initializeNextDueDate(\DateTimeImmutable $now): static
    {
        $this->nextDueDate = $this->calculateNextDueDate($now);
        return $this;
    }

    public function markDone(\DateTimeImmutable $now): static
    {
        $this->lastDoneAt = $now;
        $this->nextDueDate = $this->calculateNextDueDate($now);
        return $this;
    }

    /**
     * Apply a new schedule and restart the next-due day from $now.
     *
     * Anchored to $now (not lastDoneAt): an explicit schedule edit means "from now on,
     * this cadence", so it never lands in the past. lastDoneAt (completion history) is
     * deliberately left untouched.
     */
    public function reschedule(ScheduleType $type, int $value, \DateTimeImmutable $now): static
    {
        $this->scheduleType = $type;
        $this->scheduleValue = $value;
        $this->nextDueDate = $this->calculateNextDueDate($now);
        return $this;
    }

    private function calculateNextDueDate(\DateTimeImmutable $from): \DateTimeImmutable
    {
        // Day arithmetic only (modify/setDate keep the time of day); the time is dropped at the end.
        $result = match ($this->scheduleType) {
            ScheduleType::INTERVAL => $from->modify(sprintf('+%d days', $this->scheduleValue)),
            ScheduleType::FIXED_WEEKLY => $this->nextWeekday($from, $this->scheduleValue),
            ScheduleType::FIXED_MONTHLY => $this->nextMonthDay($from, $this->scheduleValue)
        };

        return $result->setTime(0, 0);
    }

    private function nextWeekday(\DateTimeImmutable $from, int $targetWeekday): \DateTimeImmutable
    {
        $currentWeekday = (int) $from->format('N');
        $daysUntil = $targetWeekday - $currentWeekday;
        if ($daysUntil <= 0) {
            $daysUntil += 7;
        }

        return $from->modify(sprintf('+%d days', $daysUntil));
    }

    private function nextMonthDay(\DateTimeImmutable $from, int $targetDay): \DateTimeImmutable
    {
        $currentDay = (int) $from->format('j');
        $anchor = $currentDay < $targetDay ? $from : $from->modify('first day of next month');

        $lastDay = (int) $anchor->format('t');
        $day = min($targetDay, $lastDay);

        // If clamping reproduced $from (month too short to reach the target day),
        // advance one more month and clamp again so the chore never stays on today.
        if ($anchor === $from && $day === $currentDay) {
            $anchor = $from->modify('first day of next month');
            $lastDay = (int) $anchor->format('t');
            $day = min($targetDay, $lastDay);
        }

        return $anchor->setDate((int) $anchor->format('Y'), (int) $anchor->format('m'), $day);
    }
}
