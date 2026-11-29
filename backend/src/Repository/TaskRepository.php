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
     * @return Task[]
     */
    public function findByStatus(TaskListStatus $status): array
    {
        $qb = $this->createQueryBuilder('t');

        match ($status) {
            TaskListStatus::ACTIVE => $qb->where('t.done = false'),
            TaskListStatus::COMPLETED => $qb
                ->where('t.done = true')
                ->andWhere('t.doneAt >= :since')
                ->setParameter('since', new \DateTimeImmutable('-3 days')),
            TaskListStatus::ALL => $qb
        };

        // @mago-ignore analysis:mixed-return-statement
        return $qb->orderBy('t.createdAt', 'DESC')->getQuery()->getResult();
    }
}
