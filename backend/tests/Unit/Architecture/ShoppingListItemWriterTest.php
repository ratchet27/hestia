<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Architecture;

use App\Entity\ShoppingListItem;
use App\Service\ShoppingListService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * ShoppingListService is the only writer of shopping-list items (see the
 * invariants on ShoppingListItem): it alone may `new ShoppingListItem` or call
 * the repository's raw insertUnlessListed(). Anything else creating items would
 * bypass the one-item-per-product merge and turn a duplicate into a 500.
 *
 * deptrac cannot express "only this class may instantiate that one" (a type
 * hint and a `new` are the same dependency to it), hence this test. Tests and
 * factories are outside src/ and not checked.
 */
final class ShoppingListItemWriterTest extends TestCase
{
    private const string ALLOWED = 'Service/ShoppingListService.php';

    public function testOnlyShoppingListServiceCreatesShoppingListItems(): void
    {
        $offenders = [];
        foreach (new Finder()
            ->files()
            ->in(dirname(__DIR__, 3) . '/src')
            ->name('*.php') as $file) {
            if ($file->getRelativePathname() === self::ALLOWED) {
                continue;
            }

            if (self::createsItems($file->getContents())) {
                $offenders[] = $file->getRelativePathname();
            }
        }

        static::assertSame([], $offenders, 'Only ' . ShoppingListService::class . ' may create shopping-list items.');
    }

    public function testTheAllowedWriterIsTheServiceAndItIsDetected(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/src/' . self::ALLOWED);

        static::assertTrue(self::createsItems($source));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function sources(): iterable
    {
        yield 'imported' => ["use App\\Entity\\ShoppingListItem;\n\$i = new ShoppingListItem();", true];
        yield 'fully qualified' => ['$i = new \App\Entity\ShoppingListItem();', true];
        yield 'aliased' => ["use App\\Entity\\ShoppingListItem as Line;\n\$i = new Line;", true];
        yield 'raw insert' => ['$repo->insertUnlessListed($item);', true];
        yield 'type hint only' => [
            "use App\\Entity\\ShoppingListItem;\nfunction f(ShoppingListItem \$i): void {}",
            false
        ];
        yield 'other class with the prefix' => ['$r = new ShoppingListItemResponse();', false];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('sources')]
    public function testDetection(string $source, bool $creates): void
    {
        static::assertSame($creates, self::createsItems('<?php ' . $source));
    }

    private static function createsItems(string $source): bool
    {
        $names = ['ShoppingListItem', '\\\\' . preg_quote(ShoppingListItem::class, '/')];
        if (
            preg_match('/\buse\s+' . preg_quote(ShoppingListItem::class, '/') . '\s+as\s+(\w+)\s*;/', $source, $alias)
            === 1
        ) {
            $names[] = $alias[1];
        }

        return (
            preg_match('/\bnew\s+(?:' . implode('|', $names) . ')(?![\w\\\\])/', $source) === 1
            || str_contains($source, '->insertUnlessListed(')
        );
    }
}
