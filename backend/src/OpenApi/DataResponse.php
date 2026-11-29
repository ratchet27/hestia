<?php

declare(strict_types = 1);

namespace App\OpenApi;

use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\Response;

/**
 * The single-resource envelope `{ "data": <dto> }`, defined once for both sides:
 * as an attribute it documents the response, and `body()` builds it at runtime.
 *
 *     #[DataResponse(ProductResponse::class, 'Product details')]
 *     ...
 *     return $this->json(DataResponse::body($dto));
 */
#[\Attribute(\Attribute::TARGET_METHOD)]
final class DataResponse extends OA\Response
{
    /**
     * @param class-string $model the DTO under `data`
     */
    public function __construct(string $model, string $description, int $status = Response::HTTP_OK)
    {
        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\JsonContent(required: ['data'], properties: [new OA\Property(
                property: 'data',
                ref: new Model(type: $model)
            )])
        );
    }

    /**
     * @return array{data: object}
     */
    public static function body(object $data): array
    {
        return ['data' => $data];
    }
}
