<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Controller\Api\Internal\V1;

use App\Tests\Factory\LocationFactory;
use App\Tests\Factory\ProductFactory;
use App\Tests\Factory\ShoppingListItemFactory;
use App\Tests\Factory\UserFactory;
use App\Tests\Functional\Trait\ApiTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Every integer a client sends has an upper bound, so a huge number is a 422 on the
 * field instead of an INT-column overflow (500).
 */
class IntegerUpperBoundsTest extends WebTestCase
{
    use ApiTestTrait;
    use Factories;
    use ResetDatabase;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->loginAs(UserFactory::createOne());
    }

    /** @return iterable<string, array{int}> */
    public static function tooBig(): iterable
    {
        yield 'just over the bound' => [10_001];
        yield 'beyond a 32-bit column' => [3_000_000_000];
    }

    #[DataProvider('tooBig')]
    public function testShoppingAmount(int $amount): void
    {
        $this->assertFieldRejected(
            $this->apiPost('/shopping-list', ['custom_name' => 'Rice', 'amount' => $amount]),
            'amount'
        );
    }

    #[DataProvider('tooBig')]
    public function testShoppingAmountOnUpdate(int $amount): void
    {
        $item = ShoppingListItemFactory::createOne();

        $this->assertFieldRejected(
            $this->apiPatch('/shopping-list/' . $item->getId(), ['amount' => $amount]),
            'amount'
        );
    }

    #[DataProvider('tooBig')]
    public function testConsumeQuantity(int $quantity): void
    {
        $this->assertFieldRejected(
            $this->apiPost('/stocks/consume', [
                'product_id' => (string) ProductFactory::createOne()->getId(),
                'location_id' => (string) LocationFactory::createOne()->getId(),
                'quantity' => $quantity
            ]),
            'quantity'
        );
    }

    #[DataProvider('tooBig')]
    public function testRecipeRequiredCount(int $count): void
    {
        $this->assertFieldRejected(
            $this->apiPost('/recipes', [
                'name' => 'Feast',
                'ingredients' => [[
                    'product_id' => (string) ProductFactory::createOne()->getId(),
                    'required_count' => $count
                ]]
            ]),
            'ingredients[0].required_count'
        );
    }

    public function testExpiringDays(): void
    {
        $this->assertFieldRejected($this->apiGet('/stocks/expiring', ['days' => '3651']), 'days');
    }

    public function testTheBoundItselfIsAccepted(): void
    {
        $response = $this->apiPost('/shopping-list', ['custom_name' => 'Rice', 'amount' => 10_000]);

        static::assertSame(10_000, static::assertJsonResponse($response, Response::HTTP_CREATED)['data']['amount']);
        static::assertJsonResponse($this->apiGet('/stocks/expiring', ['days' => '3650']), Response::HTTP_OK);
    }

    private function assertFieldRejected(Response $response, string $property): void
    {
        $data = static::assertErrorResponse($response, Response::HTTP_UNPROCESSABLE_ENTITY);

        static::assertSame('VALIDATION_ERROR', $data['type']);
        static::assertSame([$property], array_column($data['errors'], 'property'));
    }
}
