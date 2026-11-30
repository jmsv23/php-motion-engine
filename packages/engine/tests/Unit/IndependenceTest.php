<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The engine must stay usable on its own: nothing in it may know about the
 * composition layer (or any other package built on top of it).
 */
#[CoversNothing]
final class IndependenceTest extends TestCase
{
    public function testEngineCodeOnlyUsesItsOwnNamespaceAndItsDependencies(): void
    {
        $root = dirname(__DIR__, 2);
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src', \FilesystemIterator::SKIP_DOTS));
        $sources = [$root . '/bin/motion'];
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            $sources[] = $file->getPathname();
        }

        $offenders = [];
        foreach ($sources as $path) {
            preg_match_all('/JmFenixDev\\\\(\w+)/', (string) file_get_contents($path), $m);
            foreach (array_unique($m[1]) as $namespace) {
                if ($namespace !== 'MotionEngine') {
                    $offenders[] = substr($path, strlen($root) + 1) . ' uses JmFenixDev\\' . $namespace;
                }
            }
        }

        self::assertSame([], $offenders);

        $composer = json_decode((string) file_get_contents($root . '/composer.json'), true);
        self::assertSame(['php', 'chrome-php/chrome'], array_keys($composer['require']));
    }
}
