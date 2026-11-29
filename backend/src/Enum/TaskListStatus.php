<?php

declare(strict_types = 1);

namespace App\Enum;

/** Which tasks GET /tasks returns. */
enum TaskListStatus: string
{
    /** Not done. */
    case ACTIVE = 'active';

    /** Done within the last TaskService::COMPLETED_VISIBLE_HOURS hours. */
    case COMPLETED = 'completed';

    case ALL = 'all';
}
