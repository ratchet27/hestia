<?php

declare(strict_types = 1);

namespace App\Controller\Api\Internal\V1;

use App\OpenApi\DataResponse;
use App\OpenApi\ListResponse;
use App\OpenApi\ProblemResponse;
use App\Request\SaveTaskRequest;
use App\Response\Task\TaskResponse;
use App\Service\TaskService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\ObjectMapper\ObjectMapperInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Uid\Uuid;

#[OA\Tag(name: 'Tasks')]
final class TaskController extends AbstractController
{
    public function __construct(
        private readonly TaskService $taskService,
        private readonly ObjectMapperInterface $mapper
    ) {
    }

    #[Route('/tasks', name: 'api_tasks_list', methods: ['GET'])]
    #[OA\Get(description: 'Returns a list of tasks.', summary: 'List tasks')]
    #[OA\Parameter(
        name: 'status',
        description: 'Filter by status: active, completed, all',
        in: 'query',
        schema: new OA\Schema(type: 'string', default: 'active')
    )]
    #[ListResponse(TaskResponse::class, 'List of tasks')]
    public function list(Request $request): JsonResponse
    {
        $status = $request->query->getString('status', 'active');
        $tasks = $this->taskService->listTasks($status);

        $data = array_map(fn($task) => $this->mapper->map($task, TaskResponse::class), $tasks);

        return $this->json(ListResponse::body($data));
    }

    #[Route('/tasks/{uuid}', name: 'api_tasks_show', requirements: ['uuid' => Requirement::UUID_V7], methods: ['GET'])]
    #[OA\Get(description: 'Returns a single task by its UUID.', summary: 'Get task')]
    #[DataResponse(TaskResponse::class, 'Task details')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Task not found (TASK_NOT_FOUND)')]
    public function show(Uuid $uuid): JsonResponse
    {
        $task = $this->taskService->getTask($uuid);

        return $this->json(DataResponse::body($this->mapper->map($task, TaskResponse::class)));
    }

    #[Route('/tasks', name: 'api_tasks_create', methods: ['POST'])]
    #[OA\Post(description: 'Creates a new task.', summary: 'Create task')]
    #[DataResponse(TaskResponse::class, 'Task created', Response::HTTP_CREATED)]
    public function create(
        #[MapRequestPayload]
        SaveTaskRequest $request
    ): JsonResponse {
        $task = $this->taskService->createTask($request);

        return $this->json(DataResponse::body($this->mapper->map($task, TaskResponse::class)), Response::HTTP_CREATED);
    }

    #[Route(
        '/tasks/{uuid}',
        name: 'api_tasks_update',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PUT']
    )]
    #[OA\Put(description: 'Updates an existing task.', summary: 'Update task')]
    #[DataResponse(TaskResponse::class, 'Task updated')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Task not found (TASK_NOT_FOUND)')]
    public function update(
        Uuid $uuid,
        #[MapRequestPayload]
        SaveTaskRequest $request
    ): JsonResponse {
        $task = $this->taskService->updateTask($uuid, $request);

        return $this->json(DataResponse::body($this->mapper->map($task, TaskResponse::class)));
    }

    #[Route(
        '/tasks/{uuid}',
        name: 'api_tasks_delete',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['DELETE']
    )]
    #[OA\Delete(description: 'Deletes a task.', summary: 'Delete task')]
    #[OA\Response(response: 204, description: 'Task deleted')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Task not found (TASK_NOT_FOUND)')]
    public function delete(Uuid $uuid): JsonResponse
    {
        $this->taskService->deleteTask($uuid);

        return $this->json(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(
        '/tasks/{uuid}/done',
        name: 'api_tasks_toggle_done',
        requirements: ['uuid' => Requirement::UUID_V7],
        methods: ['PATCH']
    )]
    #[OA\Patch(description: 'Toggles task done status.', summary: 'Toggle task done')]
    #[DataResponse(TaskResponse::class, 'Task status toggled')]
    #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Task not found (TASK_NOT_FOUND)')]
    public function toggleDone(Uuid $uuid): JsonResponse
    {
        $task = $this->taskService->toggleTaskDone($uuid);

        return $this->json(DataResponse::body($this->mapper->map($task, TaskResponse::class)));
    }
}
