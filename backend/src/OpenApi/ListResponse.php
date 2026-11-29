<?php

declare(strict_types = 1);

namespace App\OpenApi;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;

/**
 * The collection envelope `{ "data": [<dto>, ...], "meta": { "total": n } }`, defined
 * once for both sides: as an attribute it documents the response, and `body()`
 * builds it at runtime.
 *
 *     #[ListResponse(ProductResponse::class, 'List of products')]
 *     ...
 *     return $this->json(ListResponse::body($dtos));
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class ListResponse extends OA\Response
{
    /**
     * @param class-string $model the DTO of each item under `data`
     */
    public function __construct(string $model, string $description)
    {
        parent::__construct(
            response: 200,
            description: $description,
            content: new OA\JsonContent(required: ['data', 'meta'], properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: new Model(type: $model))),
                new OA\Property(
                    property: 'meta',
                    required: ['total'],
                    properties: [new OA\Property(property: 'total', type: 'integer')],
                    type: 'object'
                )
            ])
        );
    }

    /**
     * @param array<array-key, object> $items
     *
     * @return array{data: list<object>, meta: array{total: int}}
     */
    public static function body(array $items): array
    {
        // array_values: `data` is documented as a JSON array, so it must never
        // serialise as an object, whatever keys the caller's array carries.
        return ['data' => array_values($items), 'meta' => ['total' => count($items)]];
    }
}
