<?php

declare(strict_types = 1);

namespace App\Response\Task;

use OpenApi\Attributes as OA;
use App\Entity\Task;
use App\Enum\TaskPriority;
use Symfony\Component\Uid\Uuid;

final readonly class TaskResponse
{
    // @mago-ignore lint:excessive-parameter-list
    public function __construct(
        public Uuid $id,
        public string $name,
        #[OA\Property(format: 'date')]
        public ?string $dueDate,
        #[OA\Property(
            description: 'Whole household calendar days from today to due_date: 0 = due today, negative = overdue; null without a due date.'
        )]
        public ?int $daysUntilDue,
        public TaskPriority $priority,
        public bool $done,
        public ?\DateTimeImmutable $doneAt,
        public \DateTimeImmutable $createdAt
    ) {
    }

    /** $daysUntilDue comes from HouseholdCalendar::daysUntil() (the service computes it). */
    public static function fromEntity(Task $task, ?int $daysUntilDue): self
    {
        return new self(
            id: $task->getId(),
            name: $task->getName(),
            dueDate: $task->getDueDate()?->format('Y-m-d'),
            daysUntilDue: $daysUntilDue,
            priority: $task->getPriority(),
            done: $task->isDone(),
            doneAt: $task->getDoneAt(),
            createdAt: $task->getCreatedAt()
        );
    }
}
