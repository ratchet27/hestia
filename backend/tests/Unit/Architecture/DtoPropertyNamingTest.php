<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Request and Response DTO properties are camelCase in PHP; the wire is snake_case
 * because the serializer's name converter (framework.serializer.name_converter)
 * translates both ways, for payloads, query strings, responses, the OpenAPI spec and
 * validation-error `property` names. A snake_case PHP property would still work,
 * which is how two styles crept in; this keeps it to one.
 */
final class DtoPropertyNamingTest extends TestCase
{
    public function testRequestAndResponseDtoPropertiesAreCamelCase(): void
    {
        $offenders = [];
        $src = dirname(__DIR__, 3) . '/src';
        $files = new Finder()
            ->files()
            ->in([$src . '/Request', $src . '/Response'])
            ->name('*.php');
        static::assertGreaterThan(20, iterator_count($files));

        foreach ($files as $file) {
            $class = 'App\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($src) + 1));
            foreach (new \ReflectionClass($class)->getProperties(\ReflectionProperty::IS_PUBLIC) as $property) {
                if (!str_contains($property->getName(), '_')) {
                    continue;
                }

                $offenders[] = $class . '::$' . $property->getName();
            }
        }

        static::assertSame([], $offenders, 'Use camelCase; the name converter makes the wire snake_case.');
    }
}
