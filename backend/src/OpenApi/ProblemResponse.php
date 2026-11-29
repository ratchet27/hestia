<?php

declare(strict_types = 1);

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * "This action can fail with <status>": documents an `ApiProblem` body
 * (`application/problem+json`, as ApiExceptionListener sends it). Name the
 * problem `type`s in the description so the client knows what to match on:
 *
 *     #[ProblemResponse(Response::HTTP_NOT_FOUND, 'Product not found (PRODUCT_NOT_FOUND)')]
 *
 * Declare only the action's own failures. The ones every action inherits from the
 * request pipeline (401, 403, 400/422 from payload mapping) are added by
 * PipelineProblemsDescriber.
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final class ProblemResponse extends OA\Response
{
    /** The schema is declared in config/packages/nelmio_api_doc.yaml, next to SecurityError. */
    public const string SCHEMA = '#/components/schemas/ApiProblem';

    public function __construct(int $status, string $description)
    {
        parent::__construct(
            response: $status,
            description: $description,
            content: new OA\MediaType(mediaType: 'application/problem+json', schema: new OA\Schema(ref: self::SCHEMA))
        );
    }
}
