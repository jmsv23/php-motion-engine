<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

/**
 * The icons scenes can show, by name: the kit's own set plus the theme's
 * (a theme icon with the same name replaces the kit's).
 *
 * Kit icons are 64×64 glyphs drawn in currentColor, with var(--icon-accent)
 * for details, so they recolor with the theme. Theme icons can be anything
 * (multicolor illustrations included); they are inlined as they are.
 */
final class IconSet
{
    /** @var array<string, string> name => absolute path */
    private array $files = [];

    /** @var array<string, string> name => svg markup (lazy) */
    private array $svg = [];

    /**
     * @param list<string> $dirs Directories of *.svg files, later ones override earlier ones.
     */
    public function __construct(array $dirs)
    {
        foreach ($dirs as $dir) {
            foreach (glob(rtrim($dir, '/') . '/*.svg') ?: [] as $file) {
                $this->files[basename($file, '.svg')] = $file;
            }
        }
        ksort($this->files);
    }

    public static function kitDir(): string
    {
        return dirname(__DIR__, 2) . '/resources/kit/icons';
    }

    public static function forTheme(Theme $theme): self
    {
        return new self($theme->iconDir !== null ? [self::kitDir(), $theme->iconDir] : [self::kitDir()]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->files);
    }

    public function has(string $name): bool
    {
        return isset($this->files[$name]);
    }

    /**
     * Inline <svg> of an icon at the given size (px), or an empty string.
     */
    public function svg(string $name, int $size, string $class = 'ico'): string
    {
        if (!isset($this->files[$name])) {
            return '';
        }
        if (!isset($this->svg[$name])) {
            $raw = (string) file_get_contents($this->files[$name]);
            $raw = (string) preg_replace(['/<\?xml.*?\?>/s', '/<!DOCTYPE.*?>/s', '/<!--.*?-->/s'], '', $raw);
            // Drop the root's own size so ours applies; viewBox keeps the drawing.
            $raw = (string) preg_replace_callback('/<svg\b[^>]*>/i', static function (array $m): string {
                return (string) preg_replace('/\s(?:width|height|class)\s*=\s*("[^"]*"|\'[^\']*\')/i', '', $m[0]);
            }, $raw, 1);
            // Make ids unique per icon so two inlined illustrations can't clash.
            $prefix = 'i-' . preg_replace('/[^a-z0-9]/i', '', $name) . '-';
            $raw = (string) preg_replace('/\bid="([^"]+)"/', 'id="' . $prefix . '$1"', $raw);
            $raw = (string) preg_replace('/url\(#([^)]+)\)/', 'url(#' . $prefix . '$1)', $raw);
            $raw = (string) preg_replace('/(xlink:)?href="#([^"]+)"/', '$1href="#' . $prefix . '$2"', $raw);
            $this->svg[$name] = trim($raw);
        }
        return (string) preg_replace(
            '/<svg\b/i',
            sprintf('<svg class="%s" width="%d" height="%d" aria-hidden="true"', $class, $size, $size),
            $this->svg[$name],
            1,
        );
    }
}
