<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Bundle;

use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionComposition\Timing\Timeline;

/**
 * Builds the self-contained directory Chrome renders: a copy of the page's
 * directory plus mg-data.js, which sets window.__mgData to the resolved
 * timeline (scene times, cues, fields).
 *
 * If index.html doesn't load mg-data.js itself, a <script> tag is added at
 * the top of <head> so the data exists before any page script runs.
 */
final class BundleBuilder
{
    public const DATA_FILE = 'mg-data.js';

    /**
     * @param string $page The page: a directory with index.html, or an HTML file (its directory is copied).
     * @param string|null $dir Target directory (must not exist); a temp dir when null.
     * @return string The bundle directory.
     */
    public function build(string $page, Timeline $timeline, ?string $dir = null): string
    {
        $source = is_dir($page) ? $page : dirname($page);
        $entry = is_dir($page) ? 'index.html' : basename($page);
        $dir ??= self::tempDir();
        if (file_exists($dir) && (!is_dir($dir) || (scandir($dir) ?: []) !== ['.', '..'])) {
            throw new RenderException(sprintf('Bundle directory already exists and is not empty: %s', $dir));
        }

        self::copyTree($source, $dir);
        if ($entry !== 'index.html') {
            rename($dir . '/' . $entry, $dir . '/index.html');
        }

        $json = json_encode($timeline->pageData(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        // Escape "</" so a narration can't close a <script> if the data is inlined.
        $js = "window.__mgData = " . str_replace('</', '<\/', $json) . ";\n";
        self::put($dir . '/' . self::DATA_FILE, $js);

        $index = $dir . '/index.html';
        $html = (string) file_get_contents($index);
        $loadsData = '#<script\b[^>]*\bsrc\s*=\s*["\']?(?:\./)?' . preg_quote(self::DATA_FILE, '#') . '["\'\s>]#i';
        if (preg_match($loadsData, (string) preg_replace('/<!--.*?-->/s', '', $html)) !== 1) {
            $tag = '<script src="' . self::DATA_FILE . '"></script>';
            $html = preg_match('/<head\b[^>]*>/i', $html) === 1
                ? (string) preg_replace('/<head\b[^>]*>/i', '$0' . "\n" . $tag, $html, 1)
                : $tag . "\n" . $html;
            self::put($index, $html);
        }
        return $dir;
    }

    /**
     * Deletes a bundle directory.
     */
    public static function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    public static function tempDir(string $prefix = 'motion-bundle-'): string
    {
        $base = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
        if (!@mkdir($base, 0777, true)) {
            throw new RenderException(sprintf('Could not create %s', $base));
        }
        return $base;
    }

    private static function copyTree(string $from, string $to): void
    {
        if (!is_dir($to) && !@mkdir($to, 0777, true)) {
            throw new RenderException(sprintf('Could not create %s', $to));
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $target = $to . '/' . substr($item->getPathname(), strlen($from) + 1);
            if ($item->isDir()) {
                if (!is_dir($target) && !@mkdir($target, 0777, true)) {
                    throw new RenderException(sprintf('Could not create %s', $target));
                }
            } elseif (!@copy($item->getPathname(), $target)) {
                throw new RenderException(sprintf('Could not copy %s', $item->getPathname()));
            }
        }
    }

    private static function put(string $path, string $contents): void
    {
        if (@file_put_contents($path, $contents) === false) {
            throw new RenderException(sprintf('Could not write %s', $path));
        }
    }
}
