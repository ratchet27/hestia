<?php

declare(strict_types = 1);

namespace App\Response\Chore;

use App\Entity\Chore;
use App\Enum\ScheduleType;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;

final readonly class ChoreResponse
{
    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        public Uuid $id,
        public string $name,
        public ScheduleType $scheduleType,
        public int $scheduleValue,
        public ?string $assignee,
        public ?\DateTimeImmutable $lastDoneAt,
        #[OA\Property(description: 'The household calendar day the chore is next due on.', format: 'date')]
        public string $nextDueDate,
        #[OA\Property(
            description: 'Whole household calendar days from today to next_due_date: 0 = due today, negative = overdue.'
        )]
        public int $daysUntilDue,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $updatedAt
    ) {
    }

    /** $daysUntilDue comes from HouseholdCalendar::daysUntil() (the service computes it). */
    public static function fromEntity(Chore $chore, int $daysUntilDue): self
    {
        return new self(
            id: $chore->getId(),
            name: $chore->getName(),
            scheduleType: $chore->getScheduleType(),
            scheduleValue: $chore->getScheduleValue(),
            assignee: $chore->getAssignee(),
            lastDoneAt: $chore->getLastDoneAt(),
            nextDueDate: $chore->getNextDueDate()->format('Y-m-d'),
            daysUntilDue: $daysUntilDue,
            createdAt: $chore->getCreatedAt(),
            updatedAt: $chore->getUpdatedAt()
        );
    }
}
