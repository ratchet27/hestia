<?php

declare(strict_types = 1);

namespace App\OpenApi;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Drops defaults that say nothing and that super-linter's OPENAPI check
 * (Spectral) rejects.
 *
 * nelmio's ReflectionReader copies every constructor default into the schema:
 *  - `default: null` for each nullable parameter. `nullable` plus not being
 *    `required` already says that, and a literal `null` node crashes Spectral
 *    ("Cannot read properties of null (reading 'enum')").
 *  - `default: []` for an array that must not be empty (`minItems >= 1`). The
 *    PHP default only exists so a missing key becomes a validation error; as a
 *    schema default it contradicts the schema (`oas3-valid-schema-example`).
 */
#[AutoconfigureTag('nelmio_api_doc.swagger.processor')]
final class InvalidDefaultProcessor
{
    public function __invoke(Analysis $analysis): void
    {
        if ($analysis->openapi instanceof OA\OpenApi) {
            self::walk($analysis->openapi);
        }
    }

    private static function walk(OA\AbstractAnnotation $annotation): void
    {
        if ($annotation instanceof OA\Schema && self::isInvalidDefault($annotation)) {
            $annotation->default = Generator::UNDEFINED;
        }

        foreach (self::children($annotation) as $child) {
            self::walk($child);
        }
    }

    private static function isInvalidDefault(OA\Schema $schema): bool
    {
        if ($schema->default === null) {
            return true;
        }

        // An unset minItems is swagger-php's UNDEFINED marker (a string), which casts to 0.
        return $schema->default === [] && (int) $schema->minItems >= 1;
    }

    /**
     * @return list<OA\AbstractAnnotation>
     */
    private static function children(OA\AbstractAnnotation $annotation): array
    {
        $properties = array_filter(
            get_object_vars($annotation),
            static fn(string $name): bool => !str_starts_with($name, '_'),
            ARRAY_FILTER_USE_KEY
        );
        $values = array_merge(...array_map(static fn(mixed $value): array => (
            is_array($value) ? array_values($value) : [$value]
        ), array_values($properties)));

        return array_values(array_filter(
            $values,
            static fn(mixed $value): bool => $value instanceof OA\AbstractAnnotation
        ));
    }
}
