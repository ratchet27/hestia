<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Category;
use App\Entity\Location;
use App\Tests\Factory\CategoryFactory;
use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\StockEntryFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Category and Location are deliberately parallel resources (see backend/AGENTS.md): every scenario
 * here runs against both through the HTTP API. What counts as usage is the one intended difference;
 * the location-only cases (stock entries count as usage) are at the end.
 */
final class CategoryLocationContractTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->loginAs(UserFactory::createOne());
    }

    /** Path => [problem-type prefix, entity class, the Product field that uses one]. */
    private const array RESOURCES = [
        '/categories' => ['CATEGORY', Category::class, 'category'],
        '/locations' => ['LOCATION', Location::class, 'defaultLocation']
    ];

    /** @return iterable<string, array{string}> */
    public static function resources(): iterable
    {
        yield 'categories' => ['/categories'];
        yield 'locations' => ['/locations'];
    }

    #[DataProvider('resources')]
    public function testListIsEmptyWithoutData(string $path): void
    {
        static::assertListResponse(static::assertJsonResponse($this->apiGet($path), Response::HTTP_OK), 0);
    }

    #[DataProvider('resources')]
    public function testListIsOrderedByNameWithIdsNamesAndUsageCounts(string $path): void
    {
        $used = $this->createOne($path, 'Mango');
        $this->createOne($path, 'Zebra');
        $this->createOne($path, 'Apple');
        ProductFactory::createOne([self::RESOURCES[$path][2] => $used]);

        $data = static::assertJsonResponse($this->apiGet($path), Response::HTTP_OK);

        static::assertListResponse($data, 3);
        static::assertSame(['Apple', 'Mango', 'Zebra'], array_column($data['data'], 'name'));
        static::assertSame([0, 1, 0], array_column($data['data'], 'usage_count'));
        static::assertTrue(Uuid::isValid($data['data'][0]['id']));
    }

    #[DataProvider('resources')]
    public function testCreate(string $path): void
    {
        $data = static::assertJsonResponse($this->apiPost($path, ['name' => 'Балкон']), Response::HTTP_CREATED);

        static::assertSame('Балкон', $data['data']['name']);
        static::assertSame(0, $data['data']['usage_count']);
        $this->assertDatabaseHas(self::RESOURCES[$path][1], ['name' => 'Балкон']);
    }

    #[DataProvider('resources')]
    public function testCreateDuplicateNameConflicts(string $path): void
    {
        $this->createOne($path, 'Балкон');

        $data = static::assertErrorResponse($this->apiPost($path, ['name' => 'Балкон']), Response::HTTP_CONFLICT);

        static::assertSame(self::RESOURCES[$path][0] . '_NAME_TAKEN', $data['type']);
    }

    #[DataProvider('resources')]
    public function testCreateBlankNameIsUnprocessable(string $path): void
    {
        static::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $this->apiPost($path, ['name' => ''])->getStatusCode());
    }

    #[DataProvider('resources')]
    public function testRenameReturnsTheNewNameAndTheUsageCount(string $path): void
    {
        $resource = $this->createOne($path, 'Балкон');
        ProductFactory::createOne([self::RESOURCES[$path][2] => $resource]);
        ProductFactory::createOne(); // unrelated: must not count

        $data = static::assertJsonResponse(
            $this->apiPut($path . '/' . $resource->getId(), ['name' => 'Лоджия']),
            Response::HTTP_OK
        );

        static::assertSame('Лоджия', $data['data']['name']);
        static::assertSame(1, $data['data']['usage_count']);
        $this->assertDatabaseHas(self::RESOURCES[$path][1], ['name' => 'Лоджия']);
    }

    #[DataProvider('resources')]
    public function testRenameToTheSameNameIsANoOp(string $path): void
    {
        $resource = $this->createOne($path, 'Балкон');

        $data = static::assertJsonResponse(
            $this->apiPut($path . '/' . $resource->getId(), ['name' => 'Балкон']),
            Response::HTTP_OK
        );

        static::assertSame('Балкон', $data['data']['name']);
    }

    #[DataProvider('resources')]
    public function testRenameToAnExistingNameConflicts(string $path): void
    {
        $this->createOne($path, 'Балкон');
        $other = $this->createOne($path, 'Гараж');

        $data = static::assertErrorResponse(
            $this->apiPut($path . '/' . $other->getId(), ['name' => 'Балкон']),
            Response::HTTP_CONFLICT
        );

        static::assertSame(self::RESOURCES[$path][0] . '_NAME_TAKEN', $data['type']);
    }

    #[DataProvider('resources')]
    public function testDeleteUnused(string $path): void
    {
        $resource = $this->createOne($path, 'Балкон');

        $response = $this->apiDelete($path . '/' . $resource->getId());

        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());
        $this->assertDatabaseMissing(self::RESOURCES[$path][1], ['name' => 'Балкон']);
    }

    #[DataProvider('resources')]
    public function testDeleteInUseConflictsWithTheUsageCount(string $path): void
    {
        $resource = $this->createOne($path, 'Гараж');
        ProductFactory::createOne([self::RESOURCES[$path][2] => $resource]);

        $data = static::assertErrorResponse(
            $this->apiDelete($path . '/' . $resource->getId()),
            Response::HTTP_CONFLICT
        );

        static::assertSame(self::RESOURCES[$path][0] . '_IN_USE', $data['type']);
        static::assertSame(1, $data['usage_count']);
        $this->assertDatabaseHas(self::RESOURCES[$path][1], ['name' => 'Гараж']);
    }

    #[DataProvider('resources')]
    public function testRenameOrDeleteOfAMissingOneIsNotFound(string $path): void
    {
        $missing = $path . '/' . Uuid::v7();

        $renamed = static::assertErrorResponse($this->apiPut($missing, ['name' => 'Лоджия']), Response::HTTP_NOT_FOUND);
        $deleted = static::assertErrorResponse($this->apiDelete($missing), Response::HTTP_NOT_FOUND);

        static::assertSame(self::RESOURCES[$path][0] . '_NOT_FOUND', $renamed['type']);
        static::assertSame(self::RESOURCES[$path][0] . '_NOT_FOUND', $deleted['type']);
    }

    public function testLocationUsageCountsProductsAndStockEntries(): void
    {
        $both = LocationFactory::createOne(['name' => 'Гараж']);
        ProductFactory::createOne(['defaultLocation' => $both]);
        StockEntryFactory::createOne(['location' => $both]);
        $stockOnly = LocationFactory::createOne(['name' => 'Подвал']);
        StockEntryFactory::createOne(['location' => $stockOnly]);

        $list = static::assertJsonResponse($this->apiGet('/locations'), Response::HTTP_OK);
        $usage = array_column($list['data'], 'usage_count', 'name');
        $renamed = static::assertJsonResponse(
            $this->apiPut('/locations/' . $both->getId(), ['name' => 'Гараж']),
            Response::HTTP_OK
        );
        $blocked = static::assertErrorResponse(
            $this->apiDelete('/locations/' . $both->getId()),
            Response::HTTP_CONFLICT
        );
        $blockedByStockAlone = static::assertErrorResponse(
            $this->apiDelete('/locations/' . $stockOnly->getId()),
            Response::HTTP_CONFLICT
        );

        static::assertSame(2, $usage['Гараж']);
        static::assertSame(1, $usage['Подвал']);
        static::assertSame(2, $renamed['data']['usage_count']);
        static::assertSame(2, $blocked['usage_count']);
        static::assertSame('LOCATION_IN_USE', $blockedByStockAlone['type']);
        static::assertSame(1, $blockedByStockAlone['usage_count']);
    }

    private function createOne(string $path, string $name): Category|Location
    {
        return (
            self::RESOURCES[$path][1] === Category::class
                ? CategoryFactory::createOne(['name' => $name])
                : LocationFactory::createOne(['name' => $name])
        );
    }
}
