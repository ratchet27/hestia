<?php

declare(strict_types = 1);

namespace App\Tests\Unit\Config;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Every environment variable the app reads must be explained in docs/deployment.md,
 * so a deployment never runs on a default nobody knew existed. "Reads" means
 * `%env(...)%` in config/**.yaml or src/, and `#[Autowire(env: ...)]` in src/.
 *
 * docs/ sits outside backend/; compose.override.yaml mounts it read-only at /docs,
 * which is where `/app/../docs` resolves inside the php container.
 */
final class EnvVarsDocumentedTest extends TestCase
{
    /**
     * Read by the app but not a deployment setting. Justify every entry.
     *
     * @var array<string, string>
     */
    private const array NOT_DEPLOYMENT_SETTINGS = [
        // config/packages/doctrine.yaml (when@test): per-worker test database suffix set
        // by ParaTest; standard recipe line, absent outside the test env.
        // @mago-ignore lint:no-literal-password
        'TEST_TOKEN' => 'test-only'
    ];

    public function testEveryEnvVarTheAppReadsIsDocumented(): void
    {
        $doc = $this->deploymentDoc();
        $read = $this->envVarsReadByTheApp();

        // Guards the scan itself: if the patterns stop matching, the test must not pass empty.
        static::assertContains('APP_SECRET', $read);
        static::assertContains('TELEGRAM_DAILY_SUMMARY_TIME', $read);

        $undocumented = array_values(array_filter(
            array_diff($read, array_keys(self::NOT_DEPLOYMENT_SETTINGS)),
            static fn(string $var): bool => !str_contains($doc, '`' . $var . '`')
        ));

        static::assertSame([], $undocumented, 'Document these in docs/deployment.md, as `NAME`.');
    }

    public function testTheAllowListHoldsNoStaleEntries(): void
    {
        static::assertSame(
            [],
            array_values(array_diff(array_keys(self::NOT_DEPLOYMENT_SETTINGS), $this->envVarsReadByTheApp())),
            'The app no longer reads these; drop them from NOT_DEPLOYMENT_SETTINGS.'
        );
    }

    /** @return list<string> */
    private function envVarsReadByTheApp(): array
    {
        $root = dirname(__DIR__, 3);
        $vars = [];

        $sources = new Finder()
            ->files()
            ->in($root . '/config')
            ->name('*.yaml')
            ->append(
                new Finder()
                    ->files()
                    ->in($root . '/src')
                    ->name('*.php')
            );
        foreach ($sources as $file) {
            $contents = $file->getContents();
            // %env(NAME)%, %env(resolve:NAME)%, %env(default::NAME)%, ...
            preg_match_all('/%env\((?:[a-z_]*:)*([A-Z][A-Z0-9_]*)\)%/', $contents, $matches);
            $vars = [...$vars, ...$matches[1]];
            preg_match_all('/Autowire\(\s*env:\s*[\'"]([A-Z][A-Z0-9_]*)[\'"]/', $contents, $matches);
            $vars = [...$vars, ...$matches[1]];
        }

        $vars = array_values(array_unique($vars));
        sort($vars);

        return $vars;
    }

    private function deploymentDoc(): string
    {
        $path = dirname(__DIR__, 4) . '/docs/deployment.md';
        static::assertFileExists(
            $path,
            'docs/deployment.md is not visible; in Docker, recreate the php container so the ../docs mount from compose.override.yaml applies.'
        );

        return (string) file_get_contents($path);
    }
}
