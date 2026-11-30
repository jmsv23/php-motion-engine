<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Bundle;

/**
 * Finds things in a bundle that animate on their own clock, which the engine
 * can't seek: CSS animations and transitions, <video>, and wall-clock time in
 * scripts. Such pages would render differently on every run.
 *
 * Comments are ignored. Minified files (*.min.js, *.min.css) are skipped by
 * default since they're third-party libraries whose clocks the page doesn't
 * drive (GSAP reads the time, but a paused timeline ignores it).
 */
final class BundleLinter
{
    public const DEFAULT_IGNORE = ['*.min.js', '*.min.css'];

    /** @var array<string, array{0: string, 1: list<string>, 2: string}> id => [regex, extensions, message] */
    private const RULES = [
        'css-animation' => [
            '/(?<![\w-])(animation(?:-name)?\s*:\s*+(?!none\b|initial\b|unset\b)[^;}"\']+|@keyframes\b)/i',
            ['css', 'html', 'htm', 'svg'],
            'CSS animation runs on its own clock; animate it in the seekable timeline instead',
        ],
        'css-transition' => [
            '/(?<![\w-])transition(?:-property)?\s*:\s*+(?!none\b|initial\b|unset\b)[^;}"\']+/i',
            ['css', 'html', 'htm', 'svg'],
            'CSS transition runs on its own clock; animate it in the seekable timeline instead',
        ],
        'video' => [
            '/<video\b/i',
            ['html', 'htm', 'svg'],
            '<video> plays on its own clock and can\'t be seeked frame-exactly',
        ],
        'wall-clock' => [
            '/\b(?:Date\.now|performance\.now)\s*\(|\bnew\s+Date\s*\(\s*\)/',
            ['js', 'mjs', 'html', 'htm', 'svg'],
            'wall-clock time makes frames depend on capture speed; derive everything from seek(t)',
        ],
    ];

    /**
     * @param list<string> $ignore Extra glob patterns, relative to the bundle root.
     * @return list<string> Problems as "file:line: message (rule)".
     */
    public function lint(string $dir, array $ignore = []): array
    {
        $ignore = [...self::DEFAULT_IGNORE, ...$ignore];
        $problems = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        $paths = [];
        foreach ($files as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isFile()) {
                $paths[] = substr($file->getPathname(), strlen(rtrim($dir, '/')) + 1);
            }
        }
        sort($paths);
        foreach ($paths as $relative) {
            if (self::ignored($relative, $ignore)) {
                continue;
            }
            $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
            $rules = array_filter(self::RULES, static fn (array $r): bool => in_array($ext, $r[1], true));
            if ($rules === []) {
                continue;
            }
            $source = self::stripComments((string) file_get_contents($dir . '/' . $relative), $ext);
            foreach ($rules as $id => [$regex, , $message]) {
                if (preg_match_all($regex, $source, $m, PREG_OFFSET_CAPTURE) > 0) {
                    foreach ($m[0] as [$match, $offset]) {
                        $line = substr_count($source, "\n", 0, $offset) + 1;
                        $problems[] = sprintf('%s:%d: %s — "%s" (%s)', $relative, $line, $message, trim(mb_strimwidth($match, 0, 60, '…')), $id);
                    }
                }
            }
        }
        return $problems;
    }

    /**
     * @param list<string> $patterns
     */
    private static function ignored(string $relative, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            $regex = self::globRegex($pattern);
            if (preg_match($regex, $relative) === 1 || preg_match($regex, basename($relative)) === 1) {
                return true;
            }
        }
        return false;
    }

    /**
     * Glob to regex: "**" crosses directories, "*" and "?" don't.
     */
    private static function globRegex(string $glob): string
    {
        $regex = strtr(preg_quote($glob, '#'), ['\\*\\*' => '.*', '\\*' => '[^/]*', '\\?' => '[^/]']);
        return '#^' . $regex . '$#';
    }

    /**
     * Blanks comments but keeps newlines, so line numbers stay right.
     */
    private static function stripComments(string $source, string $ext): string
    {
        $blank = static fn (array $m): string => (string) preg_replace('/[^\n]/', ' ', $m[0]);
        if (in_array($ext, ['html', 'htm', 'svg'], true)) {
            $source = (string) preg_replace_callback('/<!--.*?-->/s', $blank, $source);
        }
        $source = (string) preg_replace_callback('#/\*.*?\*/#s', $blank, $source);
        if ($ext !== 'css') {
            // Line comments: "//" at line start or after whitespace/;{}( (not "http://").
            $source = (string) preg_replace_callback('#(?<=^|[\s;{}(])//[^\n]*#m', $blank, $source);
        }
        return $source;
    }
}
