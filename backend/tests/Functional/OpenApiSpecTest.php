<?php

declare(strict_types = 1);

namespace App\Tests\Functional;

use App\Exception\ApiProblem;
use Nelmio\ApiDocBundle\ApiDocGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Holds the generated OpenAPI spec (the one `make openapi` commits) to the rules
 * the frontend client relies on. CI separately fails when the committed file is stale.
 */
final class OpenApiSpecTest extends KernelTestCase
{
    /** Public in security.yaml `access_control` and unable to fail authentication. */
    private const array WITHOUT_401 = ['GET /api/internal/v1/auth/csrf'];

    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

    /**
     * @return iterable<string, array{string, array<int|string, array<string, mixed>>}>
     */
    public static function operations(): iterable
    {
        /** @var array<string, array<string, array{responses: array<int|string, array<string, mixed>>}>> $paths */
        $paths = self::spec()['paths'];
        foreach ($paths as $path => $operations) {
            foreach ($operations as $method => $operation) {
                $name = strtoupper($method) . ' ' . $path;

                yield $name => [$name, $operation['responses']];
            }
        }
    }

    /**
     * @param array<int|string, array<string, mixed>> $responses
     */
    #[DataProvider('operations')]
    public function testClientErrorsReferenceTheirSchema(string $name, array $responses): void
    {
        static::assertNotEmpty($responses);

        foreach (self::inRange($responses, 400) as $status => $response) {
            $status = (int) $status;
            // 401/403 come from the firewall and the CSRF subscriber as `{message}`, not as a problem document.
            [$mediaType, $schema] = in_array($status, [401, 403], true)
                ? ['application/json', '#/components/schemas/SecurityError']
                : ['application/problem+json', '#/components/schemas/ApiProblem'];

            static::assertSame(
                $schema,
                $response['content'][$mediaType]['schema']['$ref'] ?? null,
                sprintf('%s: %d must reference %s as %s', $name, $status, $schema, $mediaType)
            );
        }
    }

    /**
     * @param array<int|string, array<string, mixed>> $responses
     */
    #[DataProvider('operations')]
    public function testInternalOperationsDocument401(string $name, array $responses): void
    {
        static::assertStringContainsString(' /api/internal/v1/', $name);
        static::assertSame(!in_array($name, self::WITHOUT_401, true), array_key_exists(401, $responses));
    }

    /**
     * @param array<int|string, array<string, mixed>> $responses
     */
    #[DataProvider('operations')]
    public function testSuccessBodiesUseTheEnvelope(string $name, array $responses): void
    {
        foreach (self::inRange($responses, 200) as $status => $response) {
            $status = (int) $status;
            /** @var array{required?: list<string>, properties?: array<string, array<string, mixed>>} $schema */
            $schema = $response['content']['application/json']['schema'] ?? ['required' => []];
            $isList = ( $schema['properties']['data']['type'] ?? null ) === 'array';

            static::assertSame(
                match (true) {
                    $status === 204 => [],
                    $isList => ['data', 'meta'],
                    default => ['data']
                },
                $schema['required'] ?? [],
                sprintf('%s: %d must be 204 with no body, {data}, or {data, meta}', $name, $status)
            );
        }
    }

    /**
     * A literal `null` anywhere (e.g. nelmio's `default: null`) crashes Spectral,
     * super-linter's OPENAPI check; NullDefaultProcessor strips the known source.
     */
    public function testSpecHasNoNullValues(): void
    {
        $nulls = [];
        $spec = self::spec();
        array_walk_recursive($spec, static function (mixed $value, int|string $key) use (&$nulls): void {
            if ($value === null) {
                $nulls[] = $key;
            }
        });

        static::assertSame([], $nulls, 'Keys holding null in the spec');
    }

    public function testApiProblemSchemaRequiresWhatEveryProblemCarries(): void
    {
        /** @var array{required: list<string>, additionalProperties: bool} $schema */
        $schema = self::spec()['components']['schemas']['ApiProblem'];
        $minimal = new ApiProblem(title: 'Not found', type: 'X_NOT_FOUND', code: 404)->jsonSerialize();

        static::assertSame(array_keys($minimal), $schema['required']);
        static::assertTrue($schema['additionalProperties']);
    }

    /**
     * The responses whose status falls in the hundred starting at `$from`.
     *
     * @param array<int|string, array<string, mixed>> $responses
     *
     * @return array<int|string, array<string, mixed>>
     */
    private static function inRange(array $responses, int $from): array
    {
        return array_filter(
            $responses,
            static fn(int|string $status): bool => intdiv((int) $status, 100) === intdiv($from, 100),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function spec(): array
    {
        if (self::$spec === null) {
            self::bootKernel();
            /** @var ApiDocGenerator $generator */
            $generator = static::getContainer()->get('nelmio_api_doc.generator.default');
            /** @var array<string, mixed> $spec */
            $spec = json_decode($generator->generate()->toJson(), true, flags: JSON_THROW_ON_ERROR);
            self::$spec = $spec;
            self::ensureKernelShutdown();
        }

        return self::$spec;
    }
}
