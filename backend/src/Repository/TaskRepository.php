<?php

declare(strict_types = 1);

namespace App\Repository;

use App\Entity\Task;
use App\Enum\TaskListStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Task>
 */
class TaskRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Task::class);
    }

    /**
     * @param \DateTimeImmutable $completedSince COMPLETED lists only tasks done at or after this instant
     *
     * @return Task[]
     */
    public function findByStatus(TaskListStatus $status, \DateTimeImmutable $completedSince): array
    {
        $qb = $this->createQueryBuilder('t');

        match ($status) {
            TaskListStatus::ACTIVE => $qb->where('t.done = false'),
            TaskListStatus::COMPLETED => $qb
                ->where('t.done = true')
                ->andWhere('t.doneAt >= :since')
                ->setParameter('since', $completedSince),
            TaskListStatus::ALL => $qb
        };

        // @mago-ignore analysis:mixed-return-statement
        return $qb->orderBy('t.createdAt', 'DESC')->getQuery()->getResult();
    }
}
