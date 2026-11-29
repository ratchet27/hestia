<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Time is read in one place: the household's "now"/"today" through `HouseholdCalendar`
 * (src/Service/Time), audit instants through `new DatePoint()` (Symfony's clock, mocked in
 * tests). Anywhere else in src/ these are forbidden because they read the machine clock and
 * the machine zone (UTC) behind the household's back:
 *
 * - `new \DateTime()` / `new \DateTimeImmutable()` without arguments;
 * - `new \DateTime…('…')` or `new DatePoint('…')` with a string literal ('now', 'today',
 *   '-3 days', …): relative formats resolve against the machine zone, and an absolute literal
 *   has no business in src;
 * - `time()`, `date()`, `strtotime()`, `mktime()` and friends.
 *
 * Parsing a value is allowed (`new \DateTimeImmutable($row['earliest_expiry'])`), though
 * request dates go through `HouseholdCalendar::parseDate()`. `microtime()` (durations) is fine.
 * mago's `disallowed-functions` covers only the function calls and PHPStan has no
 * disallowed-calls extension installed, hence this test.
 */
// @mago-ignore lint:cyclomatic-complexity (a tokenizer scan: the branches are the rules listed above)
final class ClockUsageTest extends TestCase
{
    private const string ALLOWED_DIR = 'Service/Time/';

    /** Class => whether `new` without arguments is allowed (DatePoint reads the mockable clock). */
    private const array CLASSES = [
        'datetime' => false,
        'datetimeimmutable' => false,
        'datepoint' => true,
        'symfony\\component\\clock\\datepoint' => true
    ];

    private const array FUNCTIONS = [
        'time',
        'date',
        'gmdate',
        'idate',
        'getdate',
        'localtime',
        'mktime',
        'gmmktime',
        'strtotime',
        'date_create',
        'date_create_immutable'
    ];

    public function testNothingOutsideServiceTimeReadsTheMachineClock(): void
    {
        $offenders = [];
        foreach (new Finder()
            ->files()
            ->in(dirname(__DIR__, 3) . '/src')
            ->name('*.php') as $file) {
            if (str_starts_with($file->getRelativePathname(), self::ALLOWED_DIR)) {
                continue;
            }

            foreach (self::violations($file->getContents()) as $violation) {
                $offenders[] = $file->getRelativePathname() . ':' . $violation;
            }
        }

        static::assertSame(
            [],
            $offenders,
            'Read "now" via HouseholdCalendar or new DatePoint() (see ' . self::class . ').'
        );
    }

    /** @return iterable<string, array{string, bool}> */
    public static function sources(): iterable
    {
        yield 'no-arg immutable' => ['$d = new \DateTimeImmutable();', true];
        yield 'no-arg mutable, imported' => ["use DateTime;\n\$d = new DateTime();", true];
        yield 'no parentheses' => ['$d = new \DateTimeImmutable;', true];
        yield 'now literal' => ["\$d = new \\DateTimeImmutable('now');", true];
        yield 'relative literal' => ["\$d = new \\DateTimeImmutable('-3 days');", true];
        yield 'today in double quotes' => ['$d = new \DateTime("today");', true];
        yield 'relative DatePoint' => ["\$d = new DatePoint('today');", true];
        yield 'time()' => ['$t = time();', true];
        yield 'fully qualified date()' => ["\$s = \\date('Y-m-d');", true];
        yield 'strtotime()' => ["\$t = strtotime('+1 day');", true];
        yield 'parsing a variable' => ['$d = new \DateTimeImmutable($request->bestBefore);', false];
        yield 'no-arg DatePoint' => ['$d = new DatePoint();', false];
        yield 'clock' => ['$d = $this->clock->now();', false];
        yield 'method named date' => ["\$x->date('x'); Foo::time();", false];
        yield 'own function named date' => ['function date(): void {}', false];
        yield 'durations' => ['$t = microtime(true);', false];
        yield 'only in a comment' => ["// new \\DateTimeImmutable('today')\n/** time() */", false];
        yield 'modify on a clock value' => ["\$d = \$calendar->today()->modify('+3 days');", false];
    }

    #[DataProvider('sources')]
    public function testDetection(string $source, bool $violates): void
    {
        static::assertSame($violates, self::violations('<?php ' . $source) !== []);
    }

    /** @return list<string> line:construct for every forbidden clock read */
    private static function violations(string $source): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($source),
            static fn(\PhpToken $t): bool => !$t->isIgnorable()
        ));

        $violations = [];
        foreach ($tokens as $i => $current) {
            $construct = self::forbidden(
                $current,
                $tokens[$i - 1] ?? null,
                $tokens[$i + 1] ?? null,
                $tokens[$i + 2] ?? null
            );
            if ($construct !== null) {
                $violations[] = $current->line . ':' . $construct;
            }
        }

        return $violations;
    }

    private static function forbidden(
        \PhpToken $name,
        ?\PhpToken $before,
        ?\PhpToken $after,
        ?\PhpToken $afterNext
    ): ?string {
        if (!$name->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED])) {
            return null;
        }

        $lower = strtolower(ltrim($name->text, '\\'));
        $opens = $after?->text === '(';

        if ($before?->is(T_NEW) === true) {
            $noArgument = !$opens || $afterNext?->text === ')';
            $literal = $opens && $afterNext?->is(T_CONSTANT_ENCAPSED_STRING) === true;
            $forbidden = $literal || $noArgument && !( self::CLASSES[$lower] ?? true );

            return array_key_exists($lower, self::CLASSES) && $forbidden ? 'new ' . $name->text : null;
        }

        $isCall =
            $opens
            && in_array($lower, self::FUNCTIONS, true)
            && $before?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION]) !== true;

        return $isCall ? $name->text . '()' : null;
    }
}
