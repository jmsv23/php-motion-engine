<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;

/**
 * A theme: palette, grounds, fonts, shape, motion style and brand assets that
 * kit scenes draw with. Loaded from a directory holding theme.json.
 *
 * theme.json:
 *   name          display name
 *   colors        paper, ink, white, accent1..accent4 (any CSS color)
 *   grounds       name => {bg, fg, muted, mark, markFg, accent}; values are a
 *                 color key above or a CSS color. Scenes pick a ground by name;
 *                 paper, ink and accent are required (the kit scenes use them).
 *   fonts         [{family, weight, style?, file}] faces bundled with the page
 *   type          {display, body, displayWeight, bodyWeight} family names
 *   shape         {radius, radiusSmall, chipRadius, shadow, chipShadow}
 *   motion        "lively" (overshoot, spin) or "calm"
 *   transitions   cycle used for scenes that don't set one (cut, fade, wipe, rise, whip, zoom, iris)
 *   brand         {name, logo} the logo scene's defaults (logo: file in the theme)
 *   labels        text scenes print on their own, e.g. {"takeaway": "Key takeaway"}
 *   css           extra stylesheet (file in the theme), loaded after the kit's
 *   icons         directory of extra *.svg icons (same name overrides a kit icon)
 *   sceneDirs     extra scene type directories, relative to the theme
 */
final class Theme
{
    public const TRANSITIONS = ['cut', 'fade', 'wipe', 'rise', 'whip', 'zoom', 'iris'];

    private const KEYS = ['$schema', 'name', 'colors', 'grounds', 'fonts', 'type', 'shape', 'motion', 'transitions', 'brand', 'labels', 'css', 'icons', 'sceneDirs'];

    /**
     * @param array<string, string> $colors
     * @param array<string, array<string, string>> $grounds Ground => resolved token => CSS color.
     * @param list<array{family: string, weight: int, style: string, file: string}> $fonts Absolute font paths.
     * @param array{display: string, body: string, displayWeight: int, bodyWeight: int} $type
     * @param array{radius: int, radiusSmall: int, chipRadius: int, shadow: string, chipShadow: string} $shape
     * @param list<string> $transitions
     * @param array{name: string, logo: string|null} $brand Logo as an absolute path.
     * @param array<string, string> $labels
     * @param list<string> $sceneDirs Absolute paths.
     */
    public function __construct(
        public readonly string $dir,
        public readonly string $name,
        public readonly array $colors,
        public readonly array $grounds,
        public readonly array $fonts,
        public readonly array $type,
        public readonly array $shape,
        public readonly string $motion,
        public readonly array $transitions,
        public readonly array $brand,
        public readonly array $labels,
        public readonly ?string $css,
        public readonly ?string $iconDir,
        public readonly array $sceneDirs,
    ) {
    }

    /**
     * Directory of a theme shipped with this package.
     */
    public static function builtIn(string $name): ?string
    {
        $dir = dirname(__DIR__, 2) . '/resources/kit/themes/' . $name;
        return preg_match('/^[a-z0-9-]+$/', $name) === 1 && is_file($dir . '/theme.json') ? $dir : null;
    }

    /**
     * @param string $ref A built-in theme name or a directory (absolute, or relative to $baseDir).
     */
    public static function resolve(string $ref, string $baseDir): ?string
    {
        if (($builtIn = self::builtIn($ref)) !== null) {
            return $builtIn;
        }
        $dir = str_starts_with($ref, '/') ? $ref : rtrim($baseDir, '/') . '/' . $ref;
        $real = realpath($dir);
        return $real !== false && is_file($real . '/theme.json') ? $real : null;
    }

    public static function load(string $dir): self
    {
        $dir = rtrim($dir, '/');
        $file = $dir . '/theme.json';
        $json = @file_get_contents($file);
        if ($json === false) {
            throw new InvalidCompositionException([sprintf('theme: cannot read %s', $file)]);
        }
        try {
            $d = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidCompositionException([sprintf('theme: %s is not valid JSON: %s', $file, $e->getMessage())]);
        }
        if (!is_array($d)) {
            throw new InvalidCompositionException([sprintf('theme: %s must be a JSON object', $file)]);
        }

        $errors = [];
        foreach (array_diff(array_keys($d), self::KEYS) as $key) {
            $errors[] = sprintf('theme.%s: unknown key (allowed: %s)', $key, implode(', ', array_slice(self::KEYS, 1)));
        }
        $file = static function (mixed $rel, string $key) use ($dir, &$errors): ?string {
            if (!is_string($rel) || $rel === '') {
                $errors[] = sprintf('theme.%s: must be a file path', $key);
                return null;
            }
            $path = realpath($dir . '/' . $rel);
            if ($path === false) {
                $errors[] = sprintf('theme.%s: %s does not exist in %s', $key, $rel, $dir);
                return null;
            }
            return $path;
        };

        $colors = self::strings($d['colors'] ?? null);
        foreach (['paper', 'ink', 'white', 'accent1', 'accent2', 'accent3', 'accent4'] as $required) {
            if (!isset($colors[$required])) {
                $errors[] = sprintf('theme.colors.%s: required', $required);
            }
        }

        $grounds = [];
        foreach (is_array($d['grounds'] ?? null) ? $d['grounds'] : [] as $name => $g) {
            $g = self::strings($g);
            foreach (['bg', 'fg', 'muted', 'mark', 'markFg', 'accent'] as $token) {
                if (!isset($g[$token])) {
                    $errors[] = sprintf('theme.grounds.%s.%s: required', $name, $token);
                    continue;
                }
                $grounds[(string) $name][$token] = $colors[$g[$token]] ?? $g[$token];
            }
        }
        if (!isset($grounds['paper'], $grounds['ink'], $grounds['accent'])) {
            $errors[] = 'theme.grounds: needs at least "paper", "ink" and "accent" (the kit scenes use them)';
        }

        $fonts = [];
        foreach (is_array($d['fonts'] ?? null) ? $d['fonts'] : [] as $i => $f) {
            if (!is_array($f) || !is_string($f['family'] ?? null) || !is_int($f['weight'] ?? null)) {
                $errors[] = sprintf('theme.fonts[%d]: needs family, weight and file', $i);
                continue;
            }
            $path = $file($f['file'] ?? null, sprintf('fonts[%d].file', $i));
            if ($path !== null) {
                $fonts[] = ['family' => $f['family'], 'weight' => $f['weight'], 'style' => is_string($f['style'] ?? null) ? $f['style'] : 'normal', 'file' => $path];
            }
        }

        $type = is_array($d['type'] ?? null) ? $d['type'] : [];
        $shape = is_array($d['shape'] ?? null) ? $d['shape'] : [];
        $motion = $d['motion'] ?? 'lively';
        if (!in_array($motion, ['lively', 'calm'], true)) {
            $errors[] = 'theme.motion: must be "lively" or "calm"';
            $motion = 'lively';
        }
        $transitions = $d['transitions'] ?? ['fade'];
        if (!is_array($transitions) || !array_is_list($transitions) || $transitions === [] || array_diff($transitions, self::TRANSITIONS) !== []) {
            $errors[] = sprintf('theme.transitions: must be a list of %s', implode(', ', self::TRANSITIONS));
            $transitions = ['fade'];
        }
        $brand = is_array($d['brand'] ?? null) ? $d['brand'] : [];
        $logo = isset($brand['logo']) ? $file($brand['logo'], 'brand.logo') : null;
        $css = isset($d['css']) ? $file($d['css'], 'css') : null;
        $icons = isset($d['icons']) ? $file($d['icons'], 'icons') : null;
        $sceneDirs = [];
        foreach (is_array($d['sceneDirs'] ?? null) ? $d['sceneDirs'] : [] as $i => $rel) {
            if (($path = $file($rel, sprintf('sceneDirs[%d]', $i))) !== null) {
                $sceneDirs[] = $path;
            }
        }

        if ($errors !== []) {
            throw new InvalidCompositionException($errors);
        }

        return new self(
            dir: $dir,
            name: is_string($d['name'] ?? null) ? $d['name'] : basename($dir),
            colors: $colors,
            grounds: $grounds,
            fonts: $fonts,
            type: [
                'display' => is_string($type['display'] ?? null) ? $type['display'] : 'sans-serif',
                'body' => is_string($type['body'] ?? null) ? $type['body'] : 'sans-serif',
                'displayWeight' => is_int($type['displayWeight'] ?? null) ? $type['displayWeight'] : 800,
                'bodyWeight' => is_int($type['bodyWeight'] ?? null) ? $type['bodyWeight'] : 400,
            ],
            shape: [
                'radius' => is_int($shape['radius'] ?? null) ? $shape['radius'] : 24,
                'radiusSmall' => is_int($shape['radiusSmall'] ?? null) ? $shape['radiusSmall'] : 12,
                'chipRadius' => is_int($shape['chipRadius'] ?? null) ? $shape['chipRadius'] : 999,
                'shadow' => is_string($shape['shadow'] ?? null) ? $shape['shadow'] : '0 14px 36px rgba(0,0,0,.14)',
                'chipShadow' => is_string($shape['chipShadow'] ?? null) ? $shape['chipShadow'] : '0 6px 18px rgba(0,0,0,.14)',
            ],
            motion: $motion,
            transitions: array_map('strval', $transitions),
            brand: ['name' => is_string($brand['name'] ?? null) ? $brand['name'] : '', 'logo' => $logo],
            labels: self::strings($d['labels'] ?? null),
            css: $css,
            iconDir: $icons,
            sceneDirs: $sceneDirs,
        );
    }

    public function hasGround(string $name): bool
    {
        return isset($this->grounds[$name]);
    }

    public function label(string $key, string $default): string
    {
        return $this->labels[$key] ?? $default;
    }

    /**
     * Transition into scene $index when the scene doesn't set one.
     */
    public function transitionFor(int $index): string
    {
        return $index === 0 ? 'cut' : $this->transitions[($index - 1) % count($this->transitions)];
    }

    /**
     * CSS custom properties: palette and type on :root, one class per ground.
     */
    public function tokensCss(): string
    {
        $kebab = static fn (string $s): string => strtolower((string) preg_replace('/([a-z])([A-Z0-9])/', '$1-$2', $s));
        $vars = '';
        foreach ($this->colors as $k => $v) {
            $vars .= sprintf('--%s:%s;', $kebab($k), $v);
        }
        $vars .= sprintf(
            '--display:%s,sans-serif;--body:%s,sans-serif;--wd:%d;--wb:%d;--r:%dpx;--r-s:%dpx;--r-chip:%dpx;--sh:%s;--sh-chip:%s;',
            self::family($this->type['display']),
            self::family($this->type['body']),
            $this->type['displayWeight'],
            $this->type['bodyWeight'],
            $this->shape['radius'],
            $this->shape['radiusSmall'],
            $this->shape['chipRadius'],
            $this->shape['shadow'],
            $this->shape['chipShadow'],
        );
        $css = ':root{' . $vars . "}\n";
        foreach ($this->grounds as $name => $g) {
            $css .= sprintf(
                ".g-%s{--bg:%s;--fg:%s;--muted:%s;--mark:%s;--mark-fg:%s;--accent:%s}\n",
                $name,
                $g['bg'],
                $g['fg'],
                $g['muted'],
                $g['mark'],
                $g['markFg'],
                $g['accent'],
            );
        }
        return $css;
    }

    private static function family(string $name): string
    {
        return in_array($name, ['sans-serif', 'serif', 'monospace', 'system-ui'], true) ? $name : '"' . addcslashes($name, '"\\') . '"';
    }

    /**
     * @return array<string, string>
     */
    private static function strings(mixed $value): array
    {
        $out = [];
        foreach (is_array($value) ? $value : [] as $k => $v) {
            if (is_string($v)) {
                $out[(string) $k] = $v;
            }
        }
        return $out;
    }
}
