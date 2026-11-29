<?php

declare(strict_types = 1);

namespace App\Tests\Functional\Trait;

use Nelmio\ApiDocBundle\ApiDocGenerator;

/**
 * The OpenAPI spec as `make openapi` dumps it, decoded, built once per test class.
 * For KernelTestCase subclasses; usable from static data providers.
 */
trait GeneratedSpecTrait
{
    /** @var array<string, mixed>|null */
    private static ?array $spec = null;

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
