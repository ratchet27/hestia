<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Entity\Product;
use App\Tests\Factory\BarcodeFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** GET /barcodes/{code} is the only barcode endpoint; barcodes are written through product save. */
class BarcodeControllerTest extends WebTestCase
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

    // ========== Lookup Tests ==========

    public function testLookupBarcodeReturnsProduct(): void
    {
        $product = $this->createProduct(['name' => 'Test Product']);
        BarcodeFactory::createOne(['barcode' => '1234567890123', 'product' => $product]);

        $response = $this->apiGet('/barcodes/1234567890123');
        $data = static::assertJsonResponse($response, Response::HTTP_OK);

        static::assertArrayHasKey('data', $data);
        static::assertSame('Test Product', $data['data']['name']);
        static::assertSame($product->getId()->toString(), $data['data']['id']);
    }

    public function testLookupBarcodeNotFound(): void
    {
        $response = $this->apiGet('/barcodes/nonexistent');
        $data = static::assertErrorResponse($response, Response::HTTP_NOT_FOUND);

        static::assertSame('Barcode not found', $data['title']);
        static::assertSame('BARCODE_NOT_FOUND', $data['type']);
    }
}
