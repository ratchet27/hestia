<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Chore;
use App\Enum\ScheduleType;
use App\Tests\Factory\ChoreFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ChoreControllerTest extends WebTestCase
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
        $response = $this->apiGet('/chores');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 0);
    }

    public function testListReturnsChores(): void
    {
        ChoreFactory::createMany(3);

        $response = $this->apiGet('/chores');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 3);
    }

    public function testShowReturnsChore(): void
    {
        $chore = ChoreFactory::createOne(['name' => 'Test Chore']);

        $response = $this->apiGet('/chores/' . $chore->getId());
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertArrayHasKey('data', $data);
        static::assertSame('Test Chore', $data['data']['name']);
    }

    public function testShowReturnsNotFoundForMissingChore(): void
    {
        $response = $this->apiGet('/chores/' . Uuid::v7());
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('Chore not found', $data['title']);
        static::assertSame('CHORE_NOT_FOUND', $data['type']);
    }

    public function testCreateChore(): void
    {
        $response = $this->apiPost('/chores', [
            'name' => 'Clean kitchen',
            'schedule_type' => 'interval',
            'schedule_value' => 7,
            'assignee' => 'Pavel'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertArrayHasKey('data', $data);
        static::assertSame('Clean kitchen', $data['data']['name']);
        static::assertSame('interval', $data['data']['schedule_type']);
        static::assertSame(7, $data['data']['schedule_value']);
        static::assertSame('Pavel', $data['data']['assignee']);

        $this->assertDatabaseHas(Chore::class, ['name' => 'Clean kitchen']);
    }

    public function testCreateChoreValidation(): void
    {
        $response = $this->apiPost('/chores', [
            'name' => '',
            'schedule_type' => 'invalid',
            'schedule_value' => 0
        ]);
        static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testCreateChoreRejectsWeekdayOutOfRange(): void
    {
        $response = $this->apiPost('/chores', [
            'name' => 'Bad weekly',
            'schedule_type' => 'fixed_weekly',
            'schedule_value' => 8
        ]);
        static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testCreateChoreRejectsMonthDayOutOfRange(): void
    {
        $response = $this->apiPost('/chores', [
            'name' => 'Bad monthly',
            'schedule_type' => 'fixed_monthly',
            'schedule_value' => 31
        ]);
        static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testUpdateChoreRejectsWeekdayOutOfRange(): void
    {
        $chore = ChoreFactory::createOne([
            'name' => 'Original',
            'scheduleType' => ScheduleType::INTERVAL,
            'scheduleValue' => 7
        ]);

        $response = $this->apiPut('/chores/' . $chore->getId(), [
            'name' => 'Updated',
            'schedule_type' => 'fixed_weekly',
            'schedule_value' => 8
        ]);
        static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    public function testUpdateChore(): void
    {
        $chore = ChoreFactory::createOne([
            'name' => 'Original',
            'scheduleType' => ScheduleType::INTERVAL,
            'scheduleValue' => 7
        ]);

        $response = $this->apiPut('/chores/' . $chore->getId(), [
            'name' => 'Updated',
            'schedule_type' => 'fixed_weekly',
            'schedule_value' => 1,
            'assignee' => null
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('Updated', $data['data']['name']);
        static::assertSame('fixed_weekly', $data['data']['schedule_type']);

        $read = static::assertJsonResponse($this->apiGet('/chores/' . $chore->getId()), Response::HTTP_OK);
        static::assertSame('Updated', $read['data']['name']);
        static::assertSame('fixed_weekly', $read['data']['schedule_type']);
    }

    public function testListCarriesTheDayCountOfEveryChore(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 10:00:00', new \DateTimeZone('UTC')));
        ChoreFactory::createOne(['nextDueDate' => new \DateTimeImmutable('2026-06-03')]);
        ChoreFactory::createOne(['nextDueDate' => new \DateTimeImmutable('2026-06-09')]);

        $data = static::assertJsonResponse($this->apiGet('/chores'), Response::HTTP_OK);

        static::assertSame([-2, 4], array_column($data['data'], 'days_until_due'));
    }

    public function testDeleteChore(): void
    {
        $chore = ChoreFactory::createOne();
        $choreId = $chore->getId();

        $response = $this->apiDelete('/chores/' . $choreId);
        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $this->assertDatabaseMissing(Chore::class, ['id' => $choreId]);
    }

    public function testMarkChoreDone(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 10:00:00', new \DateTimeZone('UTC')));
        $chore = ChoreFactory::createOne([
            'scheduleType' => ScheduleType::INTERVAL,
            'scheduleValue' => 7,
            'nextDueDate' => new \DateTimeImmutable('2026-07-05')
        ]);

        $response = $this->apiPost('/chores/' . $chore->getId() . '/done', []);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('2026-06-05T10:00:00+00:00', $data['data']['last_done_at']);
        // Seven household days from today, not the old Jul 5.
        static::assertSame('2026-06-12', $data['data']['next_due_date']);
        static::assertSame(7, $data['data']['days_until_due']);
    }

    /**
     * 22:30Z on Jun 5 is 03:30 on Jun 6 in the household (+05). A write response and a later read
     * of the same chore must carry the same instants: the create/done responses and the GET (a fresh
     * kernel, so a fresh EntityManager reading the row back) are compared value for value.
     */
    public function testChoreTimestampsAreTheSameInstantWhenWrittenAndReadBack(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 22:30:00', new \DateTimeZone('UTC')));

        $created = static::assertJsonResponse(
            $this->apiPost('/chores', [
                'name' => 'Water plants',
                'schedule_type' => 'interval',
                'schedule_value' => 7
            ]),
            Response::HTTP_CREATED
        )['data'];
        $done = static::assertJsonResponse(
            $this->apiPost('/chores/' . $created['id'] . '/done', []),
            Response::HTTP_OK
        )['data'];
        $read = static::assertJsonResponse($this->apiGet('/chores/' . $created['id']), Response::HTTP_OK)['data'];

        // Household today is Jun 6, so every 7 days is due Jun 13 (not Jun 12 from the UTC date).
        static::assertSame('2026-06-13', $created['next_due_date']);
        static::assertSame('2026-06-05T22:30:00+00:00', $done['last_done_at']);
        static::assertSame($done['last_done_at'], $read['last_done_at']);
        static::assertSame($done['next_due_date'], $read['next_due_date']);
        static::assertSame($done['created_at'], $read['created_at']);
        static::assertSame('2026-06-05T22:30:00+00:00', $read['created_at']);
    }

    /**
     * 20:30Z on Jun 5 is 01:30 on Jun 6 in the household: a chore due on Jun 7 is due "tomorrow"
     * (1 day), whatever the timezone of the server or of the browser.
     */
    public function testDaysUntilDueCountsHouseholdCalendarDays(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 20:30:00', new \DateTimeZone('UTC')));
        $chore = ChoreFactory::createOne(['nextDueDate' => new \DateTimeImmutable('2026-06-07')]);

        $data = static::assertJsonResponse($this->apiGet('/chores/' . $chore->getId()), Response::HTTP_OK)['data'];

        static::assertSame('2026-06-07', $data['next_due_date']);
        static::assertSame(1, $data['days_until_due']);
    }
}
