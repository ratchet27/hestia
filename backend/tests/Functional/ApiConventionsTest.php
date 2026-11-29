<?php

declare(strict_types = 1);

namespace App\Tests\Functional;

use App\Tests\Functional\Trait\GeneratedSpecTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The controller conventions in backend/AGENTS.md that the generated spec can show:
 * the route-name scheme and PUT-vs-PATCH.
 */
final class ApiConventionsTest extends KernelTestCase
{
    use GeneratedSpecTrait;

    /**
     * Route names (hence operationIds and generated function names) are
     * `api_<resource>_<action>`: the resource is the path below /api/internal/v1
     * without its parameters, and a CRUD action agrees with the HTTP method.
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function routeNames(): iterable
    {
        /** @var array<string, array<string, array{operationId: string}>> $paths */
        $paths = self::spec()['paths'];
        foreach ($paths as $path => $operations) {
            foreach ($operations as $method => $operation) {
                yield strtoupper($method) . ' ' . $path => [$method, $path, $operation['operationId']];
            }
        }
    }

    #[DataProvider('routeNames')]
    public function testRouteNameFollowsTheScheme(string $method, string $path, string $operationId): void
    {
        $segments = array_filter(
            explode('/', substr($path, strlen('/api/internal/v1/'))),
            static fn(string $segment): bool => !str_starts_with($segment, '{')
        );
        $resource = 'api_' . str_replace('-', '_', implode('_', $segments));

        static::assertStringStartsWith($method . '_', $operationId);
        $name = substr($operationId, strlen($method) + 1);
        static::assertMatchesRegularExpression('/^' . preg_quote($resource, '/') . '(_[a-z]+)*$/', $name);

        $action = substr($name, strlen($resource) + 1);
        $endsWithParameter = str_ends_with($path, '}');
        $expected = match ($action) {
            'list' => ['get', false],
            'show' => ['get', true],
            'create' => ['post', false],
            'update' => [$method === 'patch' ? 'patch' : 'put', true],
            'delete' => ['delete', true],
            default => [$method, $endsWithParameter]
        };
        static::assertSame($expected, [$method, $endsWithParameter], sprintf('"%s" does not fit %s', $action, $method));
    }

    /**
     * PATCH is for partial updates only: its body must not require any field.
     * A full replacement is a PUT.
     */
    public function testPatchBodiesAreAllOptional(): void
    {
        /** @var array<string, array<string, array<string, mixed>>> $paths */
        $paths = self::spec()['paths'];
        /** @var array<string, array<string, mixed>> $schemas */
        $schemas = self::spec()['components']['schemas'];

        $checked = 0;
        foreach ($paths as $path => $operations) {
            /** @var string|null $ref */
            $ref = $operations['patch']['requestBody']['content']['application/json']['schema']['$ref'] ?? null;
            if ($ref === null) {
                continue;
            }

            $schema = $schemas[substr($ref, strlen('#/components/schemas/'))];
            static::assertSame(
                [],
                $schema['required'] ?? [],
                sprintf('PATCH %s requires fields: make it a PUT', $path)
            );
            $checked++;
        }

        static::assertGreaterThan(0, $checked);
    }

    /**
     * A `default: []` on an array with `minItems >= 1` contradicts its own schema
     * and fails Spectral's oas3-valid-schema-example.
     */
    public function testNoDefaultViolatesMinItems(): void
    {
        $offenders = [];
        $walk = static function (array $node, string $path) use (&$walk, &$offenders): void {
            $default = $node['default'] ?? null;
            $minItems = $node['minItems'] ?? null;
            if (is_array($default) && is_int($minItems) && count($default) < $minItems) {
                $offenders[] = $path;
            }

            foreach ($node as $key => $child) {
                if (is_array($child) && $key !== 'default') {
                    $walk($child, $path . '/' . $key);
                }
            }
        };
        $walk(self::spec(), '');

        static::assertSame([], $offenders, 'Schemas whose default has fewer items than minItems');
    }
}
