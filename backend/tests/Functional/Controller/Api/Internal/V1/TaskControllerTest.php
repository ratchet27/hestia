<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Task;
use App\Enum\TaskPriority;
use App\Tests\Factory\TaskFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TaskControllerTest extends WebTestCase
{
    use ApiTestTrait;
    use ClockSensitiveTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->loginAs(UserFactory::createOne());
    }

    public function testListReturnsEmptyWhenNoData(): void
    {
        $response = $this->apiGet('/tasks');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 0);
    }

    public function testListReturnsActiveTasks(): void
    {
        TaskFactory::createMany(2, ['done' => false]);
        TaskFactory::createOne(['done' => true]);

        $response = $this->apiGet('/tasks', ['status' => 'active']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testListReturnsCompletedTasks(): void
    {
        TaskFactory::createMany(2, ['done' => false]);
        TaskFactory::createOne(['done' => true]);

        $response = $this->apiGet('/tasks', ['status' => 'completed']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
    }

    public function testListReturnsAllTasks(): void
    {
        TaskFactory::createMany(2, ['done' => false]);
        TaskFactory::createOne(['done' => true]);

        $response = $this->apiGet('/tasks', ['status' => 'all']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 3);
    }

    public function testListRejectsAnUnknownStatus(): void
    {
        $response = $this->apiGet('/tasks', ['status' => 'archived']);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertSame('status', $data['errors'][0]['property']);
    }

    public function testShowReturnsTask(): void
    {
        $task = TaskFactory::createOne(['name' => 'Test Task']);

        $response = $this->apiGet('/tasks/' . $task->getId());
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertArrayHasKey('data', $data);
        static::assertSame('Test Task', $data['data']['name']);
    }

    public function testShowReturnsNotFoundForMissingTask(): void
    {
        $response = $this->apiGet('/tasks/' . Uuid::v7());
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('Task not found', $data['title']);
        static::assertSame('TASK_NOT_FOUND', $data['type']);
    }

    public function testCreateTask(): void
    {
        $response = $this->apiPost('/tasks', [
            'name' => 'Buy milk',
            'due_date' => '2026-02-10',
            'priority' => 'high'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertArrayHasKey('data', $data);
        static::assertSame('Buy milk', $data['data']['name']);
        static::assertSame('high', $data['data']['priority']);
        static::assertSame('2026-02-10', $data['data']['due_date']);
        static::assertFalse($data['data']['done']);

        $this->assertDatabaseHas(Task::class, ['name' => 'Buy milk']);
    }

    public function testCreateTaskWithDefaults(): void
    {
        $response = $this->apiPost('/tasks', [
            'name' => 'Simple task'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame('medium', $data['data']['priority']);
        static::assertNull($data['data']['due_date']);
    }

    public function testUpdateTask(): void
    {
        $task = TaskFactory::createOne(['name' => 'Original', 'priority' => TaskPriority::LOW]);

        $response = $this->apiPut('/tasks/' . $task->getId(), [
            'name' => 'Updated',
            'priority' => 'high',
            'due_date' => '2026-03-01'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('Updated', $data['data']['name']);
        static::assertSame('high', $data['data']['priority']);
        static::assertSame('2026-03-01', $data['data']['due_date']);

        $read = static::assertJsonResponse($this->apiGet('/tasks/' . $task->getId()), Response::HTTP_OK);
        static::assertSame('Updated', $read['data']['name']);
        static::assertSame('2026-03-01', $read['data']['due_date']);
    }

    public function testListCarriesTheDayCountOfEveryTask(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 10:00:00', new \DateTimeZone('UTC')));
        TaskFactory::createOne(['name' => 'Late', 'dueDate' => new \DateTimeImmutable('2026-06-04')]);
        TaskFactory::createOne(['name' => 'Undated', 'dueDate' => null]);

        $data = static::assertJsonResponse($this->apiGet('/tasks'), Response::HTTP_OK);
        $days = array_column($data['data'], 'days_until_due', 'name');

        static::assertSame(['Late' => -1, 'Undated' => null], [
            'Late' => $days['Late'] ?? 'missing',
            'Undated' => array_key_exists('Undated', $days) ? $days['Undated'] : 'missing'
        ]);
    }

    public function testDeleteTask(): void
    {
        $task = TaskFactory::createOne();
        $taskId = $task->getId();

        $response = $this->apiDelete('/tasks/' . $taskId);
        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $this->assertDatabaseMissing(Task::class, ['id' => $taskId]);
    }

    public function testToggleTaskDone(): void
    {
        $task = TaskFactory::createOne(['done' => false]);

        $response = $this->apiPatch('/tasks/' . $task->getId() . '/done', []);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertTrue($data['data']['done']);
        static::assertNotNull($data['data']['done_at']);

        // Toggle back
        $response = $this->apiPatch('/tasks/' . $task->getId() . '/done', []);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertFalse($data['data']['done']);
        static::assertNull($data['data']['done_at']);
    }

    /**
     * "Completed" lists tasks done within the last 72 hours of the household clock (the mocked
     * clock, not the machine's): one done 71.5 hours ago is listed, one done 72.5 hours ago is not.
     */
    public function testCompletedListsTasksDoneWithinTheLast72Hours(): void
    {
        $recent = TaskFactory::createOne(['name' => 'Recent', 'done' => false]);
        $old = TaskFactory::createOne(['name' => 'Old', 'done' => false]);

        static::mockTime(new \DateTimeImmutable('2026-06-07 11:30:00', new \DateTimeZone('UTC')));
        $this->apiPatch('/tasks/' . $old->getId() . '/done', []);
        static::mockTime(new \DateTimeImmutable('2026-06-07 12:30:00', new \DateTimeZone('UTC')));
        $this->apiPatch('/tasks/' . $recent->getId() . '/done', []);

        static::mockTime(new \DateTimeImmutable('2026-06-10 12:00:00', new \DateTimeZone('UTC')));
        $data = static::assertJsonResponse($this->apiGet('/tasks', ['status' => 'completed']), Response::HTTP_OK);

        static::assertSame(['Recent'], array_column($data['data'], 'name'));
    }

    /**
     * 20:30Z on Jun 5 is 01:30 on Jun 6 in the household: a task due on Jun 7 is 1 day away; a task
     * without a due date has no day count.
     */
    public function testDaysUntilDueCountsHouseholdCalendarDays(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 20:30:00', new \DateTimeZone('UTC')));
        $dated = TaskFactory::createOne(['dueDate' => new \DateTimeImmutable('2026-06-07')]);
        $undated = TaskFactory::createOne(['dueDate' => null]);

        $datedData = static::assertJsonResponse($this->apiGet('/tasks/' . $dated->getId()), Response::HTTP_OK);
        $undatedData = static::assertJsonResponse($this->apiGet('/tasks/' . $undated->getId()), Response::HTTP_OK);

        static::assertSame(1, $datedData['data']['days_until_due']);
        static::assertArrayHasKey('days_until_due', $undatedData['data']);
        static::assertNull($undatedData['data']['days_until_due']);
    }
}
