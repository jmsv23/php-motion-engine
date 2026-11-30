<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests;

use JmFenixDev\MotionComposition\Bundle\BundleBuilder;
use PHPUnit\Framework\Attributes\After;

/**
 * A per-test temp directory, removed after the test.
 */
trait TempDir
{
    private ?string $tempDir = null;

    protected function tempDir(): string
    {
        return $this->tempDir ??= BundleBuilder::tempDir('motion-test-');
    }

    /**
     * Writes a file under the temp dir (creating directories) and returns its path.
     */
    protected function file(string $relative, string $contents = ''): string
    {
        $path = $this->tempDir() . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, $contents);
        return $path;
    }

    #[After]
    protected function removeTempDir(): void
    {
        if ($this->tempDir !== null) {
            BundleBuilder::remove($this->tempDir);
            $this->tempDir = null;
        }
    }
}
