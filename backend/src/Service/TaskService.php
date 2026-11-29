<?php

declare(strict_types = 1);

namespace App\Service;

use App\Entity\Task;
use App\Enum\TaskListStatus;
use App\Enum\TaskPriority;
use App\Exception\Task\TaskNotFoundException;
use App\Repository\TaskRepository;
use App\Request\SaveTaskRequest;
use App\Response\Task\TaskResponse;
use App\Service\Time\HouseholdCalendar;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

class TaskService
{
    /**
     * A done task stays in the "completed" list for this long after it was ticked off: a rolling
     * window of elapsed time (72 hours), not "today and the two days before".
     */
    public const int COMPLETED_VISIBLE_HOURS = 72;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly TaskRepository $taskRepository,
        private readonly HouseholdCalendar $calendar
    ) {
    }

    /**
     * @return TaskResponse[]
     */
    public function listTasks(TaskListStatus $status = TaskListStatus::ACTIVE): array
    {
        $completedSince = $this->calendar->now()->modify(sprintf('-%d hours', self::COMPLETED_VISIBLE_HOURS));

        return array_map($this->toResponse(...), $this->taskRepository->findByStatus($status, $completedSince));
    }

    public function showTask(Uuid $id): TaskResponse
    {
        return $this->toResponse($this->getTask($id));
    }

    public function createTask(SaveTaskRequest $request): TaskResponse
    {
        $task = new Task();
        $task->setName($request->name);
        $task->setPriority(TaskPriority::from($request->priority));
        $task->setDueDate($this->dueDate($request));

        $this->em->persist($task);
        $this->em->flush();

        return $this->toResponse($task);
    }

    public function updateTask(Uuid $id, SaveTaskRequest $request): TaskResponse
    {
        $task = $this->getTask($id);
        $task->setName($request->name);
        $task->setPriority(TaskPriority::from($request->priority));
        $task->setDueDate($this->dueDate($request));

        $this->em->flush();

        return $this->toResponse($task);
    }

    public function deleteTask(Uuid $id): void
    {
        $this->em->remove($this->getTask($id));
        $this->em->flush();
    }

    public function toggleTaskDone(Uuid $id): TaskResponse
    {
        $task = $this->getTask($id);
        $task->setDone(!$task->isDone());

        $this->em->flush();

        return $this->toResponse($task);
    }

    private function getTask(Uuid $id): Task
    {
        return $this->taskRepository->find($id) ?? throw new TaskNotFoundException($id);
    }

    private function dueDate(SaveTaskRequest $request): ?\DateTimeImmutable
    {
        return $request->dueDate !== null ? $this->calendar->parseDate($request->dueDate) : null;
    }

    private function toResponse(Task $task): TaskResponse
    {
        $dueDate = $task->getDueDate();

        return TaskResponse::fromEntity($task, $dueDate !== null ? $this->calendar->daysUntil($dueDate) : null);
    }
}
