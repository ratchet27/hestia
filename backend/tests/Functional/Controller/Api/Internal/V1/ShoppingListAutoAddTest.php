<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Category;
use App\Entity\Location;
use App\Entity\Product;
use App\Entity\ShoppingListItem;
use App\Enum\ShoppingListSource;
use App\Tests\Factory\CategoryFactory;
use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\ShoppingListItemFactory;
use App\Tests\Factory\StockEntryFactory;
use App\Tests\Factory\UserFactory;
use App\Repository\StockEntryRepository;
use App\Service\ShoppingListService;
use App\Tests\Functional\Trait\ApiTestTrait;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

// @mago-ignore lint:too-many-methods
class ShoppingListAutoAddTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    private ShoppingListService $shoppingListService;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->loginAs(UserFactory::createOne());
        $this->shoppingListService = static::getContainer()->get(ShoppingListService::class);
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

    /** @param array<string, mixed> $attributes */
    private function createItem(array $attributes = []): ShoppingListItem
    {
        return ShoppingListItemFactory::createOne($attributes);
    }

    /**
     * Drive a product's stock to an absolute count.
     * $location is used only when creating entries (increase path); the decrease
     * path removes entries across all locations for the product.
     */
    private function setStockLevel(Product $product, Location $location, int $target): void
    {
        /** @var StockEntryRepository $repo */
        $repo = static::getContainer()->get(StockEntryRepository::class);
        $current = $repo->countByProduct($product->getId());

        if ($target > $current) {
            StockEntryFactory::createMany($target - $current, [
                'product' => $product,
                'location' => $location
            ]);

            return;
        }

        if ($target < $current) {
            /** @var EntityManagerInterface $em */
            $em = static::getContainer()->get(EntityManagerInterface::class);
            $entries = $repo->findBy(['product' => $product]);
            foreach (array_slice($entries, 0, $current - $target) as $entry) {
                $em->remove($entry);
            }

            $em->flush();
        }
    }

    public function testAutoAddWhenStockBelowMinimum(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        // Simulate stock level: 2 entries (deficit 5 - 2 = 3)
        $this->setStockLevel($product, $location, 2);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame('Test Product', $data['data'][0]['name']);
        static::assertSame(3, $data['data'][0]['amount']);
        static::assertSame('auto', $data['data'][0]['source']);
    }

    public function testAutoAddIncreasesAmountWhenDeficitGrows(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);

        // First: stock is 8, deficit is 2
        $this->setStockLevel($product, $location, 8);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertSame(2, $data['data'][0]['amount']);

        // Second: stock is 3, deficit is 7
        $this->setStockLevel($product, $location, 3);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertSame(7, $data['data'][0]['amount']);
    }

    public function testAutoAddTracksCurrentDeficit(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);

        // First: stock is 2, deficit is 8
        $this->setStockLevel($product, $location, 2);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertSame(8, $data['data'][0]['amount']);

        // Second: stock is 5, deficit is 5 (user bought 3)
        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        // Now tracks current deficit, not historical max
        static::assertSame(5, $data['data'][0]['amount']);
    }

    public function testAutoRemoveWhenStockReachesMinimum(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::AUTO
        ]);

        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }

    public function testAutoRemoveWhenStockExceedsMinimum(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::AUTO
        ]);

        $this->setStockLevel($product, $location, 10);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }

    public function testManualItemNotRemovedWhenStockReachesMinimum(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::MANUAL
        ]);

        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('manual', $data['data'][0]['source']);
    }

    public function testRecipeItemNotRemovedWhenStockReachesMinimum(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::RECIPE
        ]);

        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('recipe', $data['data'][0]['source']);
    }

    public function testNoActionForProductWithoutMinStock(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 0
        ]);

        // Stock change on product with no minStock (setStockLevel with 0 is a no-op)
        $this->setStockLevel($product, $location, 0);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }

    public function testInactiveProductRemovesAutoItemButKeepsManualItem(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $archived = $this->createProduct([
            'name' => 'Archived Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5,
            'active' => false
        ]);
        $wanted = $this->createProduct([
            'name' => 'Still Wanted',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5,
            'active' => false
        ]);
        $this->createItem(['product' => $archived, 'amount' => 5, 'source' => ShoppingListSource::AUTO]);
        $this->createItem(['product' => $wanted, 'amount' => 2, 'source' => ShoppingListSource::MANUAL]);

        $this->shoppingListService->handleStockChange($archived->getId());
        $this->shoppingListService->handleStockChange($wanted->getId());

        // The AUTO item for the archived product is gone; the household's MANUAL item survives.
        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('Still Wanted', $data['data'][0]['name']);
        static::assertSame('manual', $data['data'][0]['source']);
    }

    public function testInactiveProductNeverGetsAutoItem(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Inactive Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5,
            'active' => false
        ]);

        $this->setStockLevel($product, $location, 0);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }

    public function testNoActionForNonExistentProduct(): void
    {
        $fakeId = Uuid::v7();

        // Should not throw, just silently return
        $this->shoppingListService->handleStockChange($fakeId);

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }

    public function testAutoAddWithExactlyZeroDeficit(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        // Stock equals minStock - no deficit
        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }

    public function testAutoAddWithDeficitOfOne(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        // Stock is 4, minStock is 5 - deficit of exactly 1
        $this->setStockLevel($product, $location, 4);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame(1, $data['data'][0]['amount']);
    }

    public function testAutoAddWhenDeficitEqualsCurrent(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 5,
            'source' => ShoppingListSource::AUTO
        ]);

        // Stock change results in deficit of exactly 5 (same as current)
        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertSame(5, $data['data'][0]['amount']);
    }

    public function testManualItemNotOverwrittenByAutoAdd(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 5,
            'source' => ShoppingListSource::MANUAL
        ]);

        // Stock would suggest deficit of 8 (minStock 10 - stock 2 = 8)
        $this->setStockLevel($product, $location, 2);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame(5, $data['data'][0]['amount']);
        static::assertSame('manual', $data['data'][0]['source']);
    }

    public function testHandleStockChangeIsIdempotentAcrossRepeatedCalls(): void
    {
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct(['name' => 'Eggs', 'defaultLocation' => $location, 'minStock' => 5]);
        $this->setStockLevel($product, $location, 2); // deficit 3

        $this->shoppingListService->handleStockChange($product->getId());
        $this->shoppingListService->handleStockChange($product->getId());
        $this->shoppingListService->handleStockChange($product->getId());

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1); // exactly one auto item despite repeated calls
        static::assertSame(3, $data['data'][0]['amount']);
    }

    public function testConsumeBelowMinReconcilesInRequestWithoutWorker(): void
    {
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct(['name' => 'Milk', 'defaultLocation' => $location, 'minStock' => 5]);

        for ($i = 0; $i < 6; $i++) {
            StockEntryFactory::createOne(['product' => $product, 'location' => $location]);
        }

        // Consume 3 (6 -> 3, below min of 5). No messenger:consume is run by this test.
        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 3
        ]);
        static::assertJsonResponse($response, Response::HTTP_OK);

        // Reconciliation already happened in-request — the auto item exists now.
        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(2, $data['data'][0]['amount']); // deficit 5 - 3
    }

    public function testConsumeStockReconcilesInRequest(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        for ($i = 0; $i < 6; $i++) {
            StockEntryFactory::createOne(['product' => $product, 'location' => $location]);
        }

        // Consume 3 entries (6 -> 3, below minStock of 5)
        $response = $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 3
        ]);
        static::assertJsonResponse($response, Response::HTTP_OK);

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(2, $data['data'][0]['amount']); // min 5 - remaining 3
    }

    public function testAddStockReconcilesInRequest(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $response = $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 3
        ]);
        static::assertJsonResponse($response, Response::HTTP_CREATED);

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(2, $data['data'][0]['amount']); // min 5 - stock 3
    }

    public function testMinStockZeroNeverCreatesItem(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Zero MinStock Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 0
        ]);

        $this->setStockLevel($product, $location, 0);
        $this->shoppingListService->handleStockChange($product->getId());

        $this->assertDatabaseMissing(ShoppingListItem::class, [
            'product' => $product
        ]);
    }

    /** min_stock 0 means "no threshold", so an existing auto item is stale and goes. */
    public function testMinStockChangedToZeroCleansUpAutoItems(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $autoItem = $this->createItem([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::AUTO
        ]);
        $autoItemId = $autoItem->getId();

        $product->setMinStock(0);
        /** @var \Doctrine\ORM\EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');
        $em->flush();

        $this->setStockLevel($product, $location, 10);
        $this->shoppingListService->handleStockChange($product->getId());

        $this->assertDatabaseMissing(ShoppingListItem::class, ['id' => $autoItemId]);
    }

    /** When stock exceeds min_stock the deficit is 0, not negative. */
    public function testNoAutoAddWhenStockExceedsMinStock(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $this->setStockLevel($product, $location, 10);
        $this->shoppingListService->handleStockChange($product->getId());

        $this->assertDatabaseMissing(ShoppingListItem::class, [
            'product' => $product
        ]);
    }

    public function testAutoAddUpdatesToCurrentDeficit(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);

        $item = $this->createItem([
            'product' => $product,
            'amount' => 5,
            'source' => ShoppingListSource::AUTO
        ]);
        $itemId = $item->getId();

        // Stock is 7, minStock is 10 - deficit is 3 (less than current 5)
        $this->setStockLevel($product, $location, 7);
        $this->shoppingListService->handleStockChange($product->getId());

        $this->assertDatabaseHas(ShoppingListItem::class, [
            'id' => $itemId,
            'amount' => 3
        ]);
    }

    public function testUpsertAutoItemDoesNotDuplicateOnNoUpdate(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 10
        ]);

        $this->createItem([
            'product' => $product,
            'amount' => 8,
            'source' => ShoppingListSource::AUTO
        ]);

        // Trigger with lower deficit (5) - should not create new item
        $this->setStockLevel($product, $location, 5);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
    }

    public function testAddStockNoDeficitAtMin(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        for ($i = 0; $i < 3; $i++) {
            StockEntryFactory::createOne(['product' => $product, 'location' => $location]);
        }

        $this->apiPost('/stocks/add', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 2
        ]);

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 0); // 5 == min, nothing to buy
    }

    public function testDeleteStockReconcilesInRequest(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        $entries = [];
        for ($i = 0; $i < 5; $i++) {
            $entries[] = StockEntryFactory::createOne(['product' => $product, 'location' => $location]);
        }

        $this->apiDelete('/stocks/entries/' . $entries[0]->getId());

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(1, $data['data'][0]['amount']); // min 5 - stock 4
    }

    public function testConsumeStockReconcilesOnceInRequest(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        for ($i = 0; $i < 5; $i++) {
            StockEntryFactory::createOne(['product' => $product, 'location' => $location]);
        }

        $this->apiPost('/stocks/consume', [
            'product_id' => (string) $product->getId(),
            'location_id' => (string) $location->getId(),
            'quantity' => 2
        ]);

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1); // exactly one item, not duplicated
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(2, $data['data'][0]['amount']);
    }

    public function testMinStockIncreaseCreatesAutoItem(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 2
        ]);

        // Create 3 stock entries - above minStock, no deficit
        for ($i = 0; $i < 3; $i++) {
            StockEntryFactory::createOne(['product' => $product, 'location' => $location]);
        }

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);

        // Update minStock to 5 - now deficit is 2
        $this->apiPut('/products/' . $product->getId(), [
            'name' => 'Test Product',
            'category_id' => (string) $category->getId(),
            'default_location_id' => (string) $location->getId(),
            'min_stock' => 5,
            'active' => true
        ]);

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame(2, $data['data'][0]['amount']);
        static::assertSame('auto', $data['data'][0]['source']);
    }

    public function testRaisingMinStockViaApiAddsAutoItemInRequest(): void
    {
        $location = $this->createLocation(['name' => 'Kitchen']);
        $category = $this->createCategory(['name' => 'Dairy']);
        $product = $this->createProduct([
            'name' => 'Butter',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 1
        ]);
        $this->setStockLevel($product, $location, 2); // at min 1, no deficit

        // Raise min to 5 -> deficit 3, reconciled in the same request.
        $response = $this->apiPut('/products/' . $product->getId(), [
            'name' => 'Butter',
            'category_id' => (string) $category->getId(),
            'default_location_id' => (string) $location->getId(),
            'min_stock' => 5,
            'active' => true
        ]);
        static::assertJsonResponse($response, Response::HTTP_OK);

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(3, $data['data'][0]['amount']);
    }

    public function testMinStockDecreaseRemovesAutoItem(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Kitchen']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'minStock' => 5
        ]);

        // Seed 3 stock entries - below minStock, deficit is 2
        $this->setStockLevel($product, $location, 3);
        $this->shoppingListService->handleStockChange($product->getId());

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame(2, $data['data'][0]['amount']);

        // Update minStock to 3 - now stock equals minStock, no deficit
        $this->apiPut('/products/' . $product->getId(), [
            'name' => 'Test Product',
            'category_id' => (string) $category->getId(),
            'default_location_id' => (string) $location->getId(),
            'min_stock' => 3,
            'active' => true
        ]);

        $response = $this->apiGet('/shopping-list');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertListResponse($data, 0);
    }
}
