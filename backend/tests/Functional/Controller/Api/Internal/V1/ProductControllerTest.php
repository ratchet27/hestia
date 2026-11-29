<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Barcode;
use App\Entity\Category;
use App\Entity\Location;
use App\Entity\Product;
use App\Tests\Factory\BarcodeFactory;
use App\Tests\Factory\CategoryFactory;
use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use App\Entity\ShoppingListItem;
use App\Enum\ProductUnit;
use App\Enum\ShoppingListSource;
use App\Tests\Factory\ShoppingListItemFactory;
use App\Tests\Factory\StockEntryFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

// @mago-ignore lint:too-many-methods
class ProductControllerTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->loginAs(UserFactory::createOne());
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createProduct(array $attributes = []): Product
    {
        return ProductFactory::createOne($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCategory(array $attributes = []): Category
    {
        return CategoryFactory::createOne($attributes);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createLocation(array $attributes = []): Location
    {
        return LocationFactory::createOne($attributes);
    }

    // ========== List Tests ==========

    public function testListReturnsEmptyWhenNoData(): void
    {
        $response = $this->apiGet('/products');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 0);
    }

    public function testListReturnsProducts(): void
    {
        ProductFactory::createMany(3);

        $response = $this->apiGet('/products');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 3);
    }

    public function testListFilterByName(): void
    {
        $this->createProduct(['name' => 'Apple Juice']);
        $this->createProduct(['name' => 'Orange Juice']);
        $this->createProduct(['name' => 'Milk']);

        $response = $this->apiGet('/products', ['name' => 'Juice']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testListFilterByCategoryId(): void
    {
        $category1 = $this->createCategory(['name' => 'Beverages']);
        $category2 = $this->createCategory(['name' => 'Dairy']);

        $this->createProduct(['category' => $category1]);
        $this->createProduct(['category' => $category1]);
        $this->createProduct(['category' => $category2]);

        $response = $this->apiGet('/products', ['category_id' => $category1->getId()]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testListFilterByActive(): void
    {
        $this->createProduct(['active' => true]);
        $this->createProduct(['active' => true]);
        $this->createProduct(['active' => false]);

        $response = $this->apiGet('/products', ['active' => '1']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 2);
    }

    public function testListFilterByInactive(): void
    {
        $this->createProduct(['active' => true]);
        $this->createProduct(['active' => false]);

        $response = $this->apiGet('/products', ['active' => '0']);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
    }

    /** The snake_case query name binds to the camelCase ProductListQuery::$includeArchived. */
    public function testListIncludeArchivedBindsFromSnakeCaseQueryName(): void
    {
        $this->createProduct(['active' => true]);
        $this->createProduct(['active' => false]);

        static::assertListResponse(
            static::assertJsonResponse($this->apiGet('/products', ['include_archived' => 'true']), Response::HTTP_OK),
            2
        );
        static::assertListResponse(static::assertJsonResponse($this->apiGet('/products'), Response::HTTP_OK), 1);
    }

    public function testListCombinedFilters(): void
    {
        $category = $this->createCategory(['name' => 'Beverages']);

        $this->createProduct(['name' => 'Apple Juice', 'category' => $category, 'active' => true]);
        $this->createProduct(['name' => 'Orange Juice', 'category' => $category, 'active' => false]);
        $this->createProduct(['name' => 'Apple Cider', 'active' => true]);

        $response = $this->apiGet('/products', [
            'name' => 'Apple',
            'category_id' => $category->getId(),
            'active' => '1'
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertListResponse($data, 1);
        static::assertSame('Apple Juice', $data['data'][0]['name']);
    }

    // ========== Show Tests ==========

    public function testShowReturnsProduct(): void
    {
        $product = $this->createProduct(['name' => 'Test Product']);

        $response = $this->apiGet('/products/' . $product->getId());
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertArrayHasKey('data', $data);
        static::assertSame('Test Product', $data['data']['name']);
    }

    public function testShowReturnsNotFoundForMissingProduct(): void
    {
        $response = $this->apiGet('/products/' . Uuid::v7());
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('Product not found', $data['title']);
        static::assertSame('PRODUCT_NOT_FOUND', $data['type']);
    }

    public function testShowReturnsNotFoundForInvalidUuid(): void
    {
        $response = $this->apiGet('/products/not-a-uuid');

        static::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    public function testShowIncludesBarcodes(): void
    {
        $product = $this->createProduct(['name' => 'Test Product']);
        BarcodeFactory::createOne(['barcode' => '1234567890123', 'product' => $product]);
        BarcodeFactory::createOne(['barcode' => '9876543210987', 'product' => $product]);

        $response = $this->apiGet('/products/' . $product->getId());
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertArrayHasKey('barcodes', $data['data']);
        static::assertCount(2, $data['data']['barcodes']);
    }

    public function testShowResponseStructure(): void
    {
        $category = $this->createCategory(['name' => 'Test Category']);
        $location = $this->createLocation(['name' => 'Test Location']);
        $product = $this->createProduct([
            'name' => 'Test Product',
            'category' => $category,
            'defaultLocation' => $location,
            'defaultExpiryDays' => 30,
            'minStock' => 5,
            'active' => true
        ]);

        $response = $this->apiGet('/products/' . $product->getId());
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        $productData = $data['data'];
        static::assertArrayHasKey('id', $productData);
        static::assertArrayHasKey('name', $productData);
        static::assertArrayHasKey('category', $productData);
        static::assertArrayHasKey('default_location', $productData);
        static::assertArrayHasKey('default_expiry_days', $productData);
        static::assertArrayHasKey('min_stock', $productData);
        static::assertArrayHasKey('active', $productData);
        static::assertArrayHasKey('created_at', $productData);
        static::assertArrayHasKey('updated_at', $productData);
        static::assertArrayHasKey('barcodes', $productData);

        static::assertSame('Test Product', $productData['name']);
        static::assertSame('Test Category', $productData['category']['name']);
        static::assertSame('Test Location', $productData['default_location']['name']);
        static::assertSame(30, $productData['default_expiry_days']);
        static::assertSame(5, $productData['min_stock']);
        static::assertTrue($productData['active']);
    }

    // ========== Create Tests ==========

    public function testCreateProductWithMinimalFields(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId()
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertArrayHasKey('data', $data);
        static::assertSame('New Product', $data['data']['name']);
        static::assertSame(0, $data['data']['min_stock']);
        static::assertTrue($data['data']['active']);
        static::assertNull($data['data']['default_expiry_days']);

        $this->assertDatabaseHas(Product::class, ['name' => 'New Product']);
    }

    public function testNameFilterTreatsLikeMetacharactersLiterally(): void
    {
        $this->createProduct(['name' => '50% cream']);
        $this->createProduct(['name' => 'Milk']);
        $this->createProduct(['name' => 'Snack_bar']);

        $percent = static::assertJsonResponse($this->apiGet('/products', ['name' => '%']), Response::HTTP_OK);
        static::assertSame(['50% cream'], array_column($percent['data'], 'name'));

        $underscore = static::assertJsonResponse($this->apiGet('/products', ['name' => 'k_b']), Response::HTTP_OK);
        static::assertSame(['Snack_bar'], array_column($underscore['data'], 'name'));
    }

    public function testCreateProductRejectsIntegersBeyondTheColumnRange(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'Huge',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'min_stock' => 2 ** 31,
            'default_expiry_days' => 2 ** 31
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        $properties = array_column($data['errors'], 'property');
        static::assertContains('min_stock', $properties);
        static::assertContains('default_expiry_days', $properties);
    }

    public function testCreateProductWithAllFields(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'default_expiry_days' => 90,
            'min_stock' => 10,
            'unit' => 'kg',
            'active' => false
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame('New Product', $data['data']['name']);
        static::assertSame(90, $data['data']['default_expiry_days']);
        static::assertSame(10, $data['data']['min_stock']);
        static::assertSame('kg', $data['data']['unit']);
        static::assertFalse($data['data']['active']);
    }

    /** @return iterable<string, array{ProductUnit}> */
    public static function units(): iterable
    {
        foreach (ProductUnit::cases() as $unit) {
            yield $unit->value => [$unit];
        }
    }

    /** Every unit code is accepted, stored, and read back unchanged. */
    #[DataProvider('units')]
    public function testEveryUnitRoundTrips(ProductUnit $unit): void
    {
        $response = $this->apiPost('/products', [
            'name' => 'Unit ' . $unit->value,
            'category_id' => $this->createCategory()->getId(),
            'default_location_id' => $this->createLocation()->getId(),
            'unit' => $unit->value
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);
        static::assertSame($unit->value, $data['data']['unit']);

        $id = Uuid::fromString($data['data']['id']);
        $this->assertDatabaseHas(Product::class, ['id' => $id, 'unit' => $unit]);

        $shown = static::assertJsonResponse($this->apiGet('/products/' . $id), Response::HTTP_OK);
        static::assertSame($unit->value, $shown['data']['unit']);
    }

    /** @return iterable<string, array{string}> */
    public static function unknownUnits(): iterable
    {
        yield 'free text' => ['liters'];
        yield 'old Cyrillic code' => ['шт'];
        yield 'wrong case' => ['KG'];
        yield 'empty' => [''];
    }

    #[DataProvider('unknownUnits')]
    public function testCreateRejectsAnUnknownUnit(string $unit): void
    {
        $response = $this->apiPost('/products', [
            'name' => 'Odd unit',
            'category_id' => $this->createCategory()->getId(),
            'default_location_id' => $this->createLocation()->getId(),
            'unit' => $unit
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame(['unit'], array_values(array_unique(array_column($data['errors'], 'property'))));
        $this->assertDatabaseMissing(Product::class, ['name' => 'Odd unit']);
    }

    #[DataProvider('unknownUnits')]
    public function testUpdateRejectsAnUnknownUnitAndKeepsTheProduct(string $unit): void
    {
        $product = $this->createProduct(['unit' => ProductUnit::KG]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'unit' => $unit
        ]));
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame(['unit'], array_values(array_unique(array_column($data['errors'], 'property'))));
        $this->assertDatabaseHas(Product::class, ['id' => $product->getId(), 'unit' => ProductUnit::KG]);
    }

    public function testCreateWithoutUnitDefaultsToPiece(): void
    {
        $response = $this->apiPost('/products', [
            'name' => 'No unit',
            'category_id' => $this->createCategory()->getId(),
            'default_location_id' => $this->createLocation()->getId()
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertSame('piece', $data['data']['unit']);
        $this->assertDatabaseHas(Product::class, ['name' => 'No unit', 'unit' => ProductUnit::PIECE]);
    }

    public function testCreateProductValidationErrorMissingName(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId()
        ]);

        static::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $response->getStatusCode(),
            (string) $response->getContent()
        );
    }

    public function testCreateProductValidationErrorMissingCategoryId(): void
    {
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'default_location_id' => $location->getId()
        ]);

        static::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $response->getStatusCode(),
            (string) $response->getContent()
        );
    }

    public function testCreateProductValidationErrorMissingDefaultLocationId(): void
    {
        $category = $this->createCategory();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId()
        ]);

        static::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $response->getStatusCode(),
            (string) $response->getContent()
        );
    }

    public function testCreateProductInvalidCategory(): void
    {
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => Uuid::v7(),
            'default_location_id' => $location->getId()
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('Invalid category reference', $data['title']);
        static::assertSame('INVALID_CATEGORY_REFERENCE', $data['type']);
    }

    public function testCreateProductInvalidLocation(): void
    {
        $category = $this->createCategory();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId(),
            'default_location_id' => Uuid::v7()
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('Invalid location reference', $data['title']);
        static::assertSame('INVALID_LOCATION_REFERENCE', $data['type']);
    }

    public function testCreateProductDuplicateName(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();
        $this->createProduct(['name' => 'Existing Product']);

        $response = $this->apiPost('/products', [
            'name' => 'Existing Product',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId()
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('PRODUCT_NAME_TAKEN', $data['type']);
        static::assertSame('Existing Product', $data['name']);
        static::assertSame(
            1,
            static::getContainer()
                ->get(\App\Repository\ProductRepository::class)
                ->count([])
        );
    }

    public function testRenamingProductToATakenNameConflicts(): void
    {
        $this->createProduct(['name' => 'Milk']);
        $product = $this->createProduct(['name' => 'Kefir']);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'name' => 'Milk'
        ]));
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('PRODUCT_NAME_TAKEN', $data['type']);
        $this->assertDatabaseHas(Product::class, ['id' => $product->getId(), 'name' => 'Kefir']);
    }

    public function testKeepingItsOwnNameIsNotAConflict(): void
    {
        $product = $this->createProduct(['name' => 'Milk']);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'min_stock' => 4
        ]));

        static::assertSame('Milk', static::assertJsonResponse($response, Response::HTTP_OK)['data']['name']);
    }

    public function testBlankBarcodeIsRejected(): void
    {
        $response = $this->apiPost('/products', [
            'name' => 'Rice',
            'category_id' => $this->createCategory()->getId(),
            'default_location_id' => $this->createLocation()->getId(),
            'barcodes' => ['']
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('barcodes[0]', $data['errors'][0]['property']);
    }

    public function testCreateProductInvalidMinStock(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'min_stock' => -1
        ]);

        static::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $response->getStatusCode(),
            (string) $response->getContent()
        );
    }

    public function testCreateProductInvalidExpiryDays(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'default_expiry_days' => 0
        ]);

        static::assertSame(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            $response->getStatusCode(),
            (string) $response->getContent()
        );
    }

    // ========== Update Tests ==========

    /**
     * Build a full PUT payload from a product with optional overrides.
     *
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function buildUpdatePayload(Product $product, array $overrides = []): array
    {
        return array_merge([
            'name' => $product->getName(),
            'category_id' => (string) $product->getCategory()->getId(),
            'default_location_id' => (string) $product->getDefaultLocation()->getId(),
            'default_expiry_days' => $product->getDefaultExpiryDays(),
            'min_stock' => $product->getMinStock(),
            'unit' => $product->getUnit()->value,
            'active' => $product->isActive()
        ], $overrides);
    }

    public function testUpdateProductName(): void
    {
        $product = $this->createProduct(['name' => 'Old Name']);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'name' => 'New Name'
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('New Name', $data['data']['name']);

        $this->assertDatabaseHas(Product::class, ['name' => 'New Name']);
    }

    public function testUpdateProductCategory(): void
    {
        $oldCategory = $this->createCategory(['name' => 'Old Category']);
        $newCategory = $this->createCategory(['name' => 'New Category']);
        $product = $this->createProduct(['category' => $oldCategory]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'category_id' => (string) $newCategory->getId()
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('New Category', $data['data']['category']['name']);
    }

    public function testUpdateProductLocation(): void
    {
        $oldLocation = $this->createLocation(['name' => 'Old Location']);
        $newLocation = $this->createLocation(['name' => 'New Location']);
        $product = $this->createProduct(['defaultLocation' => $oldLocation]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'default_location_id' => (string) $newLocation->getId()
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame('New Location', $data['data']['default_location']['name']);
    }

    public function testUpdateProductMinStock(): void
    {
        $product = $this->createProduct(['minStock' => 5]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'min_stock' => 15
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(15, $data['data']['min_stock']);
    }

    public function testUpdateProductExpiryDays(): void
    {
        $product = $this->createProduct(['defaultExpiryDays' => null]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'default_expiry_days' => 60
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertSame(60, $data['data']['default_expiry_days']);
    }

    public function testUpdateProductClearExpiryDays(): void
    {
        $product = $this->createProduct(['defaultExpiryDays' => 30]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'default_expiry_days' => null
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertNull($data['data']['default_expiry_days']);
    }

    public function testUpdateProductActive(): void
    {
        $product = $this->createProduct(['active' => true]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'active' => false
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertFalse($data['data']['active']);
    }

    public function testUpdateProductNotFound(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPut('/products/' . Uuid::v7(), [
            'name' => 'New Name',
            'category_id' => (string) $category->getId(),
            'default_location_id' => (string) $location->getId(),
            'min_stock' => 0,
            'active' => true
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('Product not found', $data['title']);
        static::assertSame('PRODUCT_NOT_FOUND', $data['type']);
    }

    public function testUpdateProductNotFoundForInvalidUuid(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPut('/products/not-a-uuid', [
            'name' => 'New Name',
            'category_id' => (string) $category->getId(),
            'default_location_id' => (string) $location->getId(),
            'min_stock' => 0,
            'active' => true
        ]);

        static::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    // ========== Delete Tests ==========

    public function testDeleteProductSoftDeleteByDefault(): void
    {
        $product = $this->createProduct(['active' => true]);
        $productId = $product->getId();

        $response = $this->apiDelete('/products/' . $productId);

        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());

        // Verify product is deactivated but still exists
        $response = $this->apiGet('/products/' . $productId);
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertFalse($data['data']['active']);
    }

    public function testDeleteProductHardDelete(): void
    {
        $product = $this->createProduct();
        $productId = $product->getId();

        $response = $this->apiDelete('/products/' . $productId, ['hard' => '1']);

        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());

        // Verify product no longer exists
        $response = $this->apiGet('/products/' . $productId);
        static::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode(), (string) $response->getContent());
    }

    public function testDeleteProductNotFound(): void
    {
        $response = $this->apiDelete('/products/' . Uuid::v7());
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('Product not found', $data['title']);
        static::assertSame('PRODUCT_NOT_FOUND', $data['type']);
    }

    public function testDeleteProductNotFoundForInvalidUuid(): void
    {
        $response = $this->apiDelete('/products/not-a-uuid');

        static::assertSame(Response::HTTP_NOT_FOUND, $response->getStatusCode());
    }

    // ========== Mutation Killing Tests ==========

    /**
     * Kills mutant #1: Removes setUnit() in updateProduct.
     * Verifies unit is actually updated in the response AND database.
     */
    public function testUpdateProductPersistsUnitToDatabase(): void
    {
        $product = $this->createProduct(['unit' => ProductUnit::PIECE]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'unit' => 'kg'
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        // Verify unit is updated in response
        static::assertSame('kg', $data['data']['unit']);

        // Verify persisted to database
        $this->assertDatabaseHas(Product::class, [
            'id' => $product->getId(),
            'unit' => ProductUnit::KG
        ]);
    }

    /** PUT replaces the whole product: an omitted unit is the default, not "unchanged". */
    public function testUpdateWithoutUnitResetsItToTheDefault(): void
    {
        $product = $this->createProduct(['unit' => ProductUnit::KG]);
        $payload = $this->buildUpdatePayload($product);
        unset($payload['unit']);

        $data = static::assertJsonResponse(
            $this->apiPut('/products/' . $product->getId(), $payload),
            Response::HTTP_OK
        );

        static::assertSame('piece', $data['data']['unit']);
    }

    public function testUpdateWithDuplicateBarcodeKeepsTheProductUnchanged(): void
    {
        BarcodeFactory::createOne(['barcode' => '111', 'product' => $this->createProduct(['name' => 'Owner'])]);
        $product = $this->createProduct(['name' => 'Kefir', 'minStock' => 1]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'min_stock' => 5,
            'barcodes' => ['222', '111']
        ]));
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame(['BARCODE_ALREADY_EXISTS', '111', 'Owner'], [
            $data['type'],
            $data['barcode'],
            $data['product_name']
        ]);
        $this->assertDatabaseHas(Product::class, ['id' => $product->getId(), 'minStock' => 1]);
        $this->assertDatabaseMissing(\App\Entity\Barcode::class, ['barcode' => '222']);
    }

    // ========== Barcode Sync Tests ==========

    public function testCreateProductWithBarcodes(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'Product With Barcodes',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'barcodes' => ['1234567890123', '9876543210987']
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertArrayHasKey('barcodes', $data['data']);
        static::assertCount(2, $data['data']['barcodes']);

        $barcodeCodes = array_map(static fn($b) => $b['barcode'], $data['data']['barcodes']);
        static::assertContains('1234567890123', $barcodeCodes);
        static::assertContains('9876543210987', $barcodeCodes);
    }

    public function testCreateProductWithEmptyBarcodesArray(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'Product Without Barcodes',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'barcodes' => []
        ]);
        $data = static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertArrayHasKey('barcodes', $data['data']);
        static::assertCount(0, $data['data']['barcodes']);
    }

    public function testUpdateProductAddBarcodes(): void
    {
        $product = $this->createProduct();

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['1111111111111', '2222222222222']
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertCount(2, $data['data']['barcodes']);
    }

    public function testUpdateProductRemoveBarcodes(): void
    {
        // Create product WITHOUT barcodes first
        $product = $this->createProduct();

        // Add barcodes via update
        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['1111111111111', '2222222222222']
        ]));
        $addData = static::assertJsonResponse($response, Response::HTTP_OK);
        static::assertCount(2, $addData['data']['barcodes'], 'Expected 2 barcodes after adding');

        // Now remove one barcode
        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['1111111111111']
        ]));
        $removeData = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertCount(1, $removeData['data']['barcodes'], 'Remove response: ' . json_encode($removeData));
        static::assertSame('1111111111111', $removeData['data']['barcodes'][0]['barcode']);
    }

    public function testUpdateDroppingTheFirstBarcodeStillReturnsAJsonArray(): void
    {
        $product = $this->createProduct();
        BarcodeFactory::createOne(['barcode' => '1111111111111', 'product' => $product]);
        BarcodeFactory::createOne(['barcode' => '2222222222222', 'product' => $product]);

        // Removing the first element leaves the collection keyed [1 => ...], which
        // used to serialise as {"1": {...}}.
        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['2222222222222']
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        // {"1": {...}} decodes to [1 => ...], which is not a list.
        static::assertTrue(array_is_list($data['data']['barcodes']));
        static::assertSame('2222222222222', $data['data']['barcodes'][0]['barcode']);
    }

    public function testUpdateProductRemoveAllBarcodes(): void
    {
        $product = $this->createProduct();
        BarcodeFactory::createOne(['barcode' => '1111111111111', 'product' => $product]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => []
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertCount(0, $data['data']['barcodes']);
    }

    public function testUpdateProductKeepsExistingBarcodes(): void
    {
        $product = $this->createProduct();
        BarcodeFactory::createOne(['barcode' => '1111111111111', 'product' => $product]);

        // Update with same barcode - should not error
        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['1111111111111', '2222222222222']
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertCount(2, $data['data']['barcodes']);
    }

    public function testCreateProductWithDuplicateBarcodeReturnsConflict(): void
    {
        $existingProduct = $this->createProduct(['name' => 'Existing Product']);
        BarcodeFactory::createOne(['barcode' => '1234567890123', 'product' => $existingProduct]);

        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'New Product',
            'category_id' => $category->getId(),
            'default_location_id' => $location->getId(),
            'barcodes' => ['1234567890123']
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('Barcode already exists', $data['title']);
        static::assertSame('BARCODE_ALREADY_EXISTS', $data['type']);
        static::assertSame('1234567890123', $data['barcode']);
        static::assertSame('Existing Product', $data['product_name']);
    }

    public function testUpdateProductWithDuplicateBarcodeReturnsConflict(): void
    {
        $existingProduct = $this->createProduct(['name' => 'Existing Product']);
        BarcodeFactory::createOne(['barcode' => '1234567890123', 'product' => $existingProduct]);

        $product = $this->createProduct(['name' => 'Another Product']);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['1234567890123']
        ]));
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('Barcode already exists', $data['title']);
        static::assertSame('BARCODE_ALREADY_EXISTS', $data['type']);
        static::assertSame('Existing Product', $data['product_name']);
    }

    /**
     * Kills mutant: Removes $product->removeBarcode($barcode) in syncBarcodes.
     * Verifies barcode is actually deleted from database when removed via update.
     */
    public function testUpdateProductRemovesBarcodeFromDatabase(): void
    {
        $product = $this->createProduct();
        BarcodeFactory::createOne(['barcode' => '1111111111111', 'product' => $product]);
        BarcodeFactory::createOne(['barcode' => '2222222222222', 'product' => $product]);

        // Update product keeping only one barcode
        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'barcodes' => ['1111111111111']
        ]));
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        // Verify response shows only the kept barcode
        static::assertCount(1, $data['data']['barcodes']);
        static::assertSame('1111111111111', $data['data']['barcodes'][0]['barcode']);

        // Verify database: kept barcode exists, removed barcode is deleted
        $this->assertDatabaseHas(Barcode::class, ['barcode' => '1111111111111']);
        $this->assertDatabaseMissing(Barcode::class, ['barcode' => '2222222222222']);
    }

    // ========== Audit follow-ups (B-A1, B-A2, B-A4, SEC-4) ==========

    public function testHardDeleteWithStockEntriesReturnsConflict(): void
    {
        $product = $this->createProduct();
        StockEntryFactory::createOne(['product' => $product, 'location' => $this->createLocation()]);

        $response = $this->apiDelete('/products/' . $product->getId(), ['hard' => '1']);
        $data = static::assertErrorResponse($response, Response::HTTP_CONFLICT);

        static::assertSame('PRODUCT_IN_USE', $data['type']);
        static::assertSame('stock entries', $data['used_by']);
        $this->assertDatabaseHas(Product::class, ['id' => $product->getId()]);
    }

    public function testListRejectsMalformedCategoryId(): void
    {
        $response = $this->apiGet('/products', ['category_id' => 'not-a-uuid']);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertSame('category_id', $data['errors'][0]['property']);
    }

    public function testCreateProductRejectsDuplicateBarcodes(): void
    {
        $category = $this->createCategory();
        $location = $this->createLocation();

        $response = $this->apiPost('/products', [
            'name' => 'Milk',
            'category_id' => (string) $category->getId(),
            'default_location_id' => (string) $location->getId(),
            'barcodes' => ['4600000000001', '4600000000001']
        ]);
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertSame('barcodes', $data['errors'][0]['property']);
    }

    public function testSoftDeleteRemovesAutoShoppingItem(): void
    {
        $product = $this->createProduct(['minStock' => 3, 'active' => true]);
        ShoppingListItemFactory::createOne([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::AUTO
        ]);

        $response = $this->apiDelete('/products/' . $product->getId());
        static::assertSame(Response::HTTP_NO_CONTENT, $response->getStatusCode(), (string) $response->getContent());

        $this->assertDatabaseMissing(ShoppingListItem::class, ['product' => $product->getId()]);
    }

    /**
     * Creating a product reconciles the shopping list like every other write to
     * the deficit inputs: a new product with min_stock and no stock is already short.
     */
    public function testCreatingProductWithMinStockAddsAutoItemInRequest(): void
    {
        $response = $this->apiPost('/products', [
            'name' => 'Rice',
            'category_id' => $this->createCategory()->getId(),
            'default_location_id' => $this->createLocation()->getId(),
            'min_stock' => 3
        ]);
        static::assertJsonResponse($response, Response::HTTP_CREATED);

        $data = static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK);
        static::assertListResponse($data, 1);
        static::assertSame('Rice', $data['data'][0]['name']);
        static::assertSame('auto', $data['data'][0]['source']);
        static::assertSame(3, $data['data'][0]['amount']);
    }

    public function testCreatingArchivedProductWithMinStockAddsNoShoppingItem(): void
    {
        $response = $this->apiPost('/products', [
            'name' => 'Rice',
            'category_id' => $this->createCategory()->getId(),
            'default_location_id' => $this->createLocation()->getId(),
            'min_stock' => 3,
            'active' => false
        ]);
        static::assertJsonResponse($response, Response::HTTP_CREATED);

        static::assertListResponse(static::assertJsonResponse($this->apiGet('/shopping-list'), Response::HTTP_OK), 0);
    }

    public function testDeactivatingViaUpdateRemovesAutoShoppingItem(): void
    {
        $product = $this->createProduct(['minStock' => 3, 'active' => true]);
        ShoppingListItemFactory::createOne([
            'product' => $product,
            'amount' => 3,
            'source' => ShoppingListSource::AUTO
        ]);

        $response = $this->apiPut('/products/' . $product->getId(), $this->buildUpdatePayload($product, [
            'active' => false
        ]));
        static::assertJsonResponse($response, Response::HTTP_OK);

        $this->assertDatabaseMissing(ShoppingListItem::class, ['product' => $product->getId()]);
    }
}
