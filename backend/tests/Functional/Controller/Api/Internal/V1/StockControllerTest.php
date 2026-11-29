<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Category;
use App\Entity\Location;
use App\Entity\Product;
use App\Entity\StockEntry;
use App\Tests\Factory\CategoryFactory;
use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\StockEntryFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

// @mago-ignore lint:too-many-methods
class StockControllerTest extends WebTestCase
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

    /** @param array<string, mixed> $attributes */
    private function createEntry(array $attributes = []): StockEntry
    {
        return StockEntryFactory::createOne($attributes);
    }

    /** @param array<string, mixed> $attributes */
    private function createProduct(array $attributes = []): Product
    {
        return ProductFactory::createOne($attributes);
    }

    /** @param array<string, mixed> $attributes */
    private function createCategory(array $attributes = []): Category
    {
        return CategoryFactory::createOne($attributes);
    }

    /** @param array<string, mixed> $attributes */
    private function createLocation(array $attributes = []): Location
    {
        return LocationFactory::createOne($attributes);
    }

    public function testSummaryReturnsEmptyArray(): void
    {
        $response = $this->apiGet('/stocks');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 0);
    }

    public function testSummaryReturnsAggregatedData(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry(['product' => $product, 'location' => $location]);
        $this->createEntry(['product' => $product, 'location' => $location]);
        $this->createEntry(['product' => $product, 'location' => $location]);

        $response = $this->apiGet('/stocks');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame(3, $data['data'][0]['total_quantity']);
        static::assertSame('Test Product', $data['data'][0]['product']['name']);
    }

    public function testSummaryFiltersLowStock(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $productLow = $this->createProduct([
            'name' => 'Low Stock Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);
        $productOk = $this->createProduct([
            'name' => 'OK Stock Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 2
        ]);

        // Low stock: 3 entries, min is 10
        $this->createEntry(['product' => $productLow, 'location' => $location]);
        $this->createEntry(['product' => $productLow, 'location' => $location]);
        $this->createEntry(['product' => $productLow, 'location' => $location]);

        // OK stock: 5 entries, min is 2
        for ($i = 0; $i < 5; $i++) {
            $this->createEntry(['product' => $productOk, 'location' => $location]);
        }

        $response = $this->apiGet('/stocks', ['low_stock' => 'true']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame('Low Stock Product', $data['data'][0]['product']['name']);
    }

    /**
     * "Low" is measured from the product, not from its entries: a product with no
     * stock entry at all is the most urgent low-stock case and must be reported.
     */
    public function testLowStockIncludesProductWithNoStockEntries(): void
    {
        $this->createProduct(['name' => 'Milk', 'minStock' => 2]);

        $data = static::assertJsonResponse($this->apiGet('/stocks', ['low_stock' => 'true']), Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame('Milk', $data['data'][0]['product']['name']);
        static::assertSame(0, $data['data'][0]['total_quantity']);
        static::assertSame(2, $data['data'][0]['min_stock']);
        static::assertSame(2, $data['data'][0]['deficit']);
        static::assertSame([], $data['data'][0]['locations']);
    }

    public function testLowStockExcludesArchivedProducts(): void
    {
        $location = $this->createLocation();
        $archived = $this->createProduct(['name' => 'Archived', 'minStock' => 5, 'active' => false]);
        $this->createEntry(['product' => $archived, 'location' => $location]);

        $data = static::assertJsonResponse($this->apiGet('/stocks', ['low_stock' => 'true']), Response::HTTP_OK);

        static::assertListResponse($data, 0);
    }

    public function testSummaryReportsMinStockAndDeficitForEveryActiveProduct(): void
    {
        $location = $this->createLocation(['name' => 'Kitchen']);
        $low = $this->createProduct(['name' => 'A low', 'minStock' => 3]);
        $ok = $this->createProduct(['name' => 'B ok', 'minStock' => 1]);
        $this->createProduct(['name' => 'C archived', 'minStock' => 0, 'active' => false]);
        $this->createEntry(['product' => $low, 'location' => $location, 'bestBefore' => null]);
        $this->createEntry([
            'product' => $ok,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-09-01')
        ]);
        $this->createEntry([
            'product' => $ok,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-08-15')
        ]);

        $data = static::assertJsonResponse($this->apiGet('/stocks'), Response::HTTP_OK);

        static::assertListResponse($data, 2);
        static::assertSame(
            ['A low', 'B ok'],
            array_map(static fn(array $row): string => $row['product']['name'], $data['data'])
        );
        static::assertSame([1, 3, 2], [
            $data['data'][0]['total_quantity'],
            $data['data'][0]['min_stock'],
            $data['data'][0]['deficit']
        ]);
        static::assertSame([2, 1, 0], [
            $data['data'][1]['total_quantity'],
            $data['data'][1]['min_stock'],
            $data['data'][1]['deficit']
        ]);
        static::assertNull($data['data'][0]['earliest_expiry']);
        static::assertSame('2026-08-15', $data['data'][1]['earliest_expiry']);
        static::assertSame(
            [['name' => 'Kitchen', 'quantity' => 2]],
            array_map(static fn(array $loc): array => [
                'name' => $loc['name'],
                'quantity' => $loc['quantity']
            ], $data['data'][1]['locations'])
        );
    }

    public function testLowStockIsBelowMinimumNotAtIt(): void
    {
        $location = $this->createLocation();
        $atMin = $this->createProduct(['name' => 'At min', 'minStock' => 1]);
        $this->createEntry(['product' => $atMin, 'location' => $location]);
        $this->createProduct(['name' => 'No min', 'minStock' => 0]);

        $data = static::assertJsonResponse($this->apiGet('/stocks', ['low_stock' => 'true']), Response::HTTP_OK);

        static::assertListResponse($data, 0);
    }

    public function testListEntriesReturnsAll(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry(['product' => $product, 'location' => $location]);
        $this->createEntry(['product' => $product, 'location' => $location]);

        $response = $this->apiGet('/stocks/entries');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testListEntriesFiltersByLocation(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location1 = $this->createLocation(['name' => 'Kitchen']);
        $location2 = $this->createLocation(['name' => 'Pantry']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location1
        ]);

        $this->createEntry(['product' => $product, 'location' => $location1]);
        $this->createEntry(['product' => $product, 'location' => $location1]);
        $this->createEntry(['product' => $product, 'location' => $location2]);

        $response = $this->apiGet('/stocks/entries', ['location' => (string) $location1->getId()]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testListEntriesFiltersByProduct(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product1 = $this->createProduct([
            'name' => 'Product 1',
            'category' => $category,
            'defaultLocation' => $location
        ]);
        $product2 = $this->createProduct([
            'name' => 'Product 2',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry(['product' => $product1, 'location' => $location]);
        $this->createEntry(['product' => $product2, 'location' => $location]);
        $this->createEntry(['product' => $product2, 'location' => $location]);

        $response = $this->apiGet('/stocks/entries', ['product' => (string) $product2->getId()]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    /**
     * Between 00:00 and 05:00 Almaty the API must report the household day, not UTC: at 22:30Z
     * (03:30 on 2026-06-06 Almaty) an item dated 2026-06-06 is "today" (0), not "tomorrow" (1).
     */
    public function testListEntriesDaysUntilExpiryUsesHouseholdTimezone(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 22:30:00', new \DateTimeZone('UTC')));

        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-06-06')
        ]);

        $response = $this->apiGet('/stocks/entries');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame(0, $data['data'][0]['days_until_expiry']);
    }

    public function testAddStockCreatesEntries(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 5
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame(5, $data['data']['created']);
        static::assertCount(5, $data['data']['entries']);
    }

    public function testAddStockWithBestBefore(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 2,
            'best_before' => '2026-02-15'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame('2026-02-15', $data['data']['entries'][0]['best_before']);
    }

    public function testAddStockRejectsQuantityAboveLimit(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 51
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertNotEmpty($data['errors']);
        static::assertSame('quantity', $data['errors'][0]['property']);
    }

    public function testAddStockAcceptsQuantityAtLimit(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 50
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame(50, $data['data']['created']);
    }

    public function testAddStockFailsWithInvalidProduct(): void
    {
        $location = $this->createLocation(['name' => 'Kitchen']);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => '01936f00-0000-7000-8000-000000000000',
            'location_id' => (string) $location->getId(),
            'quantity' => 5
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('INVALID_PRODUCT_REFERENCE', $data['type']);
    }

    public function testAddStockToAnArchivedProductIsAConflict(): void
    {
        $product = $this->createProduct(['name' => 'Old', 'active' => false]);
        $location = $this->createLocation(['name' => 'Kitchen']);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 1
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('PRODUCT_NOT_ACTIVE', $data['type']);
    }

    public function testConsumeWithUnknownProductIsAnInvalidReference(): void
    {
        $location = $this->createLocation(['name' => 'Kitchen']);

        $response = $this->apiPost('/stocks/consume', [
            'product_id' => '01936f00-0000-7000-8000-000000000000',
            'location_id' => (string) $location->getId(),
            'quantity' => 1
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('INVALID_PRODUCT_REFERENCE', $data['type']);
    }

    public function testAddStockFailsWithInvalidLocation(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => '01936f00-0000-7000-8000-000000000000',
            'quantity' => 5
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('INVALID_LOCATION_REFERENCE', $data['type']);
    }

    public function testConsumeStockDeletesEntriesFifo(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-01-20')
        ]);
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-01-25')
        ]);
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-01-30')
        ]);

        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 2
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(2, $data['data']['consumed']);
        static::assertCount(2, $data['data']['deleted_entries']);
        static::assertSame(1, $data['data']['remaining_at_location']);
    }

    public function testConsumeStockFailsWithInsufficientStock(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry(['product' => $product, 'location' => $location]);
        $this->createEntry(['product' => $product, 'location' => $location]);

        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 5
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('INSUFFICIENT_STOCK', $data['type']);
    }

    public function testUpdateEntryChangesLocation(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location1 = $this->createLocation(['name' => 'Kitchen']);
        $location2 = $this->createLocation(['name' => 'Pantry']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location1
        ]);

        $entry = $this->createEntry(['product' => $product, 'location' => $location1]);

        $response = $this->apiPatch('/stocks/entries/' . $entry->getId(), [
            'location_id' => (string) $location2->getId()
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('Pantry', $data['data']['location']['name']);
    }

    public function testUpdateEntryChangesBestBefore(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $entry = $this->createEntry(['product' => $product, 'location' => $location]);

        $response = $this->apiPatch('/stocks/entries/' . $entry->getId(), [
            'best_before' => '2026-03-15'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('2026-03-15', $data['data']['best_before']);
    }

    public function testDeleteEntryRemovesEntry(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $entry = $this->createEntry(['product' => $product, 'location' => $location]);

        $response = $this->apiDelete('/stocks/entries/' . $entry->getId());
        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode());

        $response = $this->apiGet('/stocks/entries/' . $entry->getId());
        static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);
    }

    public function testDeleteEntryReturns404ForMissing(): void
    {
        $response = $this->apiDelete('/stocks/entries/01936f00-0000-7000-8000-000000000000');
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('STOCK_ENTRY_NOT_FOUND', $data['type']);
    }

    public function testExpiringReturnsEntriesWithinDays(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        // Expiring in 3 days
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable()->modify('+3 days')
        ]);
        // Expiring in 10 days (outside default 7)
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable()->modify('+10 days')
        ]);
        // No expiry date
        $this->createEntry(['product' => $product, 'location' => $location, 'bestBefore' => null]);

        $response = $this->apiGet('/stocks/expiring', ['days' => '7']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertArrayHasKey('days_until_expiry', $data['data'][0]);
    }

    public function testExpiringIncludesAlreadyExpiredItems(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('yesterday')
        ]);

        $response = $this->apiGet('/stocks/expiring', ['days' => '7']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertLessThan(0, $data['data'][0]['days_until_expiry']);
    }

    public function testExpiringRejectsNegativeDays(): void
    {
        $response = $this->apiGet('/stocks/expiring', ['days' => '-5']);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertNotEmpty($data['errors']);
        static::assertSame('days', $data['errors'][0]['property']);
    }

    public function testExpiringAllowsZeroDays(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        // Already expired (yesterday) — must be included by a days=0 cutoff of "today".
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('yesterday')
        ]);

        $response = $this->apiGet('/stocks/expiring', ['days' => '0']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
    }

    /**
     * Between 00:00 and 05:00 Almaty the API must report the household day, not UTC: at 22:30Z
     * (03:30 on 2026-06-06 Almaty) an item dated 2026-06-06 is "today" (0), not "tomorrow" (1).
     */
    public function testExpiringDaysUntilExpiryUsesHouseholdTimezone(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 22:30:00', new \DateTimeZone('UTC')));

        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-06-06')
        ]);

        $response = $this->apiGet('/stocks/expiring', ['days' => '7']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame(0, $data['data'][0]['days_until_expiry']);
    }

    /**
     * Locks the cutoff inclusivity (findExpiring uses `bestBefore <= cutoff`, cutoff bound as DATE):
     * at 22:30Z (= 2026-06-06 Almaty), days=7 -> cutoff 2026-06-13. An item dated exactly on the
     * cutoff is included (delta 7); an item one day past it is excluded.
     */
    public function testExpiringIncludesItemExactlyOnCutoffAndExcludesBeyond(): void
    {
        static::mockTime(new \DateTimeImmutable('2026-06-05 22:30:00', new \DateTimeZone('UTC')));

        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);
        // Exactly on the cutoff (today + 7 = 2026-06-13) -> included.
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-06-13')
        ]);
        // One day past the cutoff -> excluded.
        $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-06-14')
        ]);

        $response = $this->apiGet('/stocks/expiring', ['days' => '7']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame('2026-06-13', $data['data'][0]['best_before']);
        static::assertSame(7, $data['data'][0]['days_until_expiry']);
    }

    public function testConsumeFifoNullBestBeforeConsumedLast(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $entryNull = $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => null
        ]);
        $entryDated = $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => new \DateTimeImmutable('2026-02-15')
        ]);

        // Consume 1 - should consume the dated one first
        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 1
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(1, $data['data']['consumed']);
        static::assertContains((string) $entryDated->getId(), $data['data']['deleted_entries']);
        static::assertNotContains((string) $entryNull->getId(), $data['data']['deleted_entries']);
    }

    public function testConsumeFifoTiebreakByCreatedAt(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $sameBestBefore = new \DateTimeImmutable('2026-02-15');

        static::mockTime(new \DateTimeImmutable('2026-01-01 10:00:00'));
        $entryOlder = $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => $sameBestBefore
        ]);

        static::mockTime(new \DateTimeImmutable('2026-01-01 12:00:00'));
        $entryNewer = $this->createEntry([
            'product' => $product,
            'location' => $location,
            'bestBefore' => $sameBestBefore
        ]);

        // Consume 1 - should consume the older created_at first
        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 1
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(1, $data['data']['consumed']);
        static::assertContains((string) $entryOlder->getId(), $data['data']['deleted_entries']);
        static::assertNotContains((string) $entryNewer->getId(), $data['data']['deleted_entries']);
    }

    public function testAddStockAutoCalculatesBestBeforeFromProduct(): void
    {
        // 22:30Z == 03:30 on 2026-06-06 Almaty -> "today" is the 6th; +14d = 2026-06-20.
        static::mockTime(new \DateTimeImmutable('2026-06-05 22:30:00', new \DateTimeZone('UTC')));

        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'defaultExpiryDays' => 14
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 1
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame('2026-06-20', $data['data']['entries'][0]['best_before']);
    }

    public function testAddStockWithoutExpiryGetsNullBestBefore(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'No Expiry Product',
            'category' => $category,
            'defaultLocation' => $location,
            'defaultExpiryDays' => null
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 1
            // No best_before provided
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertNull($data['data']['entries'][0]['best_before']);
    }

    public function testListEntriesReturnsNullBestBeforeCorrectly(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'No Expiry Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $this->createEntry(['product' => $product, 'location' => $location, 'bestBefore' => null]);

        $response = $this->apiGet('/stocks/entries');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertNull($data['data'][0]['best_before']);
        static::assertNull($data['data'][0]['days_until_expiry']);
    }

    public function testAddStockPersistsEntriesToDatabase(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Persistence Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 3
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        foreach ($data['data']['entries'] as $entry) {
            $this->assertDatabaseHas(StockEntry::class, [
                'id' => $entry['id']
            ]);
        }
    }

    public function testConsumeExactlyAvailableQuantitySucceeds(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->createEntry(['product' => $product, 'location' => $location]);
        }

        // Consume exactly 5 - should succeed (available == quantity)
        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 5
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(5, $data['data']['consumed']);
        static::assertSame(0, $data['data']['remaining_at_location']);
    }

    public function testUpdateEntryPersistsToDatabase(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location1 = $this->createLocation(['name' => 'Kitchen']);
        $location2 = $this->createLocation(['name' => 'Pantry']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location1
        ]);

        $entry = $this->createEntry([
            'product' => $product,
            'location' => $location1,
            'bestBefore' => new \DateTimeImmutable('2026-01-15')
        ]);

        $this->apiPatch('/stocks/entries/' . $entry->getId(), [
            'location_id' => (string) $location2->getId(),
            'best_before' => '2026-06-15'
        ]);

        $this->assertDatabaseHas(StockEntry::class, [
            'id' => $entry->getId(),
            'location' => $location2
        ]);
    }

    public function testSummaryDefaultReturnsAllProducts(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);

        // Product with adequate stock (10 entries, minStock = 5)
        $productOk = $this->createProduct([
            'name' => 'OK Stock Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);
        for ($i = 0; $i < 10; $i++) {
            $this->createEntry(['product' => $productOk, 'location' => $location]);
        }

        // Product with low stock (2 entries, minStock = 5)
        $productLow = $this->createProduct([
            'name' => 'Low Stock Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);
        $this->createEntry(['product' => $productLow, 'location' => $location]);
        $this->createEntry(['product' => $productLow, 'location' => $location]);

        // Default call (no low_stock param) should return BOTH products
        $response = $this->apiGet('/stocks');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testSummaryReturnsAllProductsWithCorrectStructure(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);

        for ($i = 1; $i <= 3; $i++) {
            $product = $this->createProduct([
                'name' => 'Product ' . $i,
                'category' => $category,
                'defaultLocation' => $location
            ]);
            $this->createEntry(['product' => $product, 'location' => $location]);
        }

        $response = $this->apiGet('/stocks');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 3);

        foreach ($data['data'] as $item) {
            static::assertArrayHasKey('locations', $item);
            static::assertIsArray($item['locations']);
            if ($item['locations'] !== []) {
                static::assertArrayHasKey('id', $item['locations'][0]);
                static::assertArrayHasKey('name', $item['locations'][0]);
                static::assertArrayHasKey('quantity', $item['locations'][0]);
            }
        }
    }

    public function testListEntriesRejectsMalformedLocation(): void
    {
        $response = $this->apiGet('/stocks/entries', ['location' => 'not-a-uuid']);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertSame('location', $data['errors'][0]['property']);
    }

    public function testListEntriesRejectsMalformedProduct(): void
    {
        $response = $this->apiGet('/stocks/entries', ['product' => '123']);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertSame('product', $data['errors'][0]['property']);
    }
}
