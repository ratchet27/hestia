<?php

declare(strict_types = 1);

namespace App\Request;

use App\Enum\TaskListStatus;

/** Query string for GET /tasks. An unknown status is a 422, not a silent "all". */
final readonly class TaskListQuery
{
    public function __construct(
        public TaskListStatus $status = TaskListStatus::ACTIVE
    ) {
    }
}
