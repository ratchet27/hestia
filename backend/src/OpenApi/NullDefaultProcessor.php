<?php

declare(strict_types = 1);

namespace App\OpenApi;

use OpenApi\Analysis;
use OpenApi\Annotations as OA;
use OpenApi\Generator;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Drops `default: null` from every schema in the spec.
 *
 * nelmio's ReflectionReader writes `nullable: true, default: null` for each
 * constructor parameter that defaults to null. The default says nothing that
 * `nullable` plus not being `required` doesn't already say, and a literal `null`
 * node crashes Spectral (super-linter's OPENAPI check: "Cannot read properties
 * of null (reading 'enum')").
 */
#[AutoconfigureTag('nelmio_api_doc.swagger.processor')]
final class NullDefaultProcessor
{
    public function __invoke(Analysis $analysis): void
    {
        if ($analysis->openapi instanceof OA\OpenApi) {
            self::walk($analysis->openapi);
        }
    }

    private static function walk(OA\AbstractAnnotation $annotation): void
    {
        if ($annotation instanceof OA\Schema && $annotation->default === null) {
            $annotation->default = Generator::UNDEFINED;
        }

        foreach (self::children($annotation) as $child) {
            self::walk($child);
        }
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
