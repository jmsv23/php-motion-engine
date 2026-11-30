<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

use JmFenixDev\MotionComposition\Timing\SceneTiming;
use JmFenixDev\MotionComposition\Timing\Words;

/**
 * $x in a scene template: the scene's fields and timing, and helpers that
 * write the motion attributes the kit runtime turns into the GSAP timeline.
 *
 * Every time is absolute (seconds from the video start). Times derived from
 * the scene stay inside it: no entrance earlier than start + 0.2 s or later
 * than 0.45 s before the next scene starts.
 *
 *   <h1 class="headline l"><?= $x->words($x->f('title'), $x->f('em', [])) ?></h1>
 *   <div class="chip" <?= $x->a('rise', $x->cue('chip', 0.7)) ?>><?= $x->e($x->f('chip')) ?></div>
 */
final class SceneContext
{
    /** Scene start. */
    public readonly float $s;

    /** Next scene's start (end of this scene's own window). */
    public readonly float $next;

    /** Until when the scene stays on screen (next + transition overlap). */
    public readonly float $end;

    /** Length of the scene's own window. */
    public readonly float $dur;

    /** Index of the scene in the video. */
    public readonly int $index;

    /** Theme ground name of this scene (paper, ink, ...). */
    public readonly string $ground;

    /**
     * @param array<string, mixed> $fields Validated fields (defaults applied, image paths absolute).
     * @param \Closure(string): string $asset Copies a file into the page, returns its relative URL.
     */
    public function __construct(
        public readonly SceneTiming $timing,
        public readonly Kit $kit,
        public readonly array $fields,
        string $ground,
        private readonly \Closure $asset,
    ) {
        $this->s = $timing->start;
        $this->next = $timing->next;
        $this->end = $timing->end;
        $this->dur = $timing->next - $timing->start;
        $this->index = $timing->index;
        $this->ground = $ground;
    }

    /**
     * A field value, or $default when the scene doesn't have it.
     */
    public function f(string $name, mixed $default = null): mixed
    {
        return $this->fields[$name] ?? $default;
    }

    /**
     * HTML-escapes text.
     */
    public function e(mixed $value): string
    {
        return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Time at fraction $frac (0–1) of the scene.
     */
    public function at(float $frac): float
    {
        return $this->clamp($this->s + 0.2 + $frac * ($this->dur - 0.2));
    }

    /**
     * When the narration says the cue's word (slightly before), or at($frac)
     * when the scene has no such cue.
     */
    public function cue(?string $name, float $frac = 0.3): float
    {
        if ($name !== null && isset($this->timing->cues[$name])) {
            return $this->clamp($this->timing->cues[$name] - 0.2);
        }
        return $this->at($frac);
    }

    public function hasCue(string $name): bool
    {
        return isset($this->timing->cues[$name]);
    }

    /**
     * Entrance attributes: pop, rise, drop, blur, word, slam, stamp, wipe,
     * wipeup, left, right, grow, growy, zoom, spin, fade, draw.
     *
     * @param array<string, scalar> $extra More data-* attributes (dur, ease).
     */
    public function a(string $preset, float $t, array $extra = []): string
    {
        $attrs = sprintf('data-in="%s" data-at="%s"', $this->e($preset), self::r3($t));
        foreach ($extra as $k => $v) {
            $attrs .= sprintf(' data-%s="%s"', $this->e($k), $this->e(is_float($v) ? self::r3($v) : $v));
        }
        return $attrs;
    }

    /**
     * Exit attributes: fade, blur, up, shrink, dim.
     */
    public function out(string $preset, float $t): string
    {
        return sprintf('data-out="%s" data-out-at="%s"', $this->e($preset), self::r3($t));
    }

    /**
     * Free tweens: [['at' => t, 'dur' => d, 'from' => [...], 'to' => [...], 'ease' => '...'], ...].
     *
     * @param list<array<string, mixed>> $tweens
     */
    public function fx(array $tweens): string
    {
        if ($tweens === []) {
            return '';
        }
        $tweens = array_map(static fn (array $k): array => ['at' => self::r3((float) $k['at'])] + $k, $tweens);
        return "data-fx='" . self::attrJson($tweens) . "'";
    }

    /**
     * A number counting from `from` to `to`: ['at', 'dur', 'from', 'to', 'dec', 'prefix', 'suffix', 'group'].
     *
     * @param array<string, mixed> $count
     */
    public function count(array $count): string
    {
        $count['at'] = self::r3((float) ($count['at'] ?? $this->s));
        return "data-count='" . self::attrJson($count) . "'";
    }

    /**
     * A slow push-in over the whole scene, so a still layout keeps moving.
     */
    public function drift(float $scale = 1.045): string
    {
        return $this->fx([['at' => $this->s + 0.2, 'dur' => max(0.5, $this->end - $this->s - 0.2), 'from' => ['scale' => 1], 'to' => ['scale' => $scale], 'ease' => 'none']]);
    }

    /**
     * Words of a headline revealed as the narration says them.
     *
     * Each display word is matched to the next narration word with the same
     * spelling (or the same first four letters) within eight words; unmatched
     * words follow the previous one by $step. The whole line lands by the
     * middle of the scene at the latest, so it can be read. Words in $em get
     * a highlight marker.
     *
     * @param list<string> $em Words or phrases to highlight.
     */
    public function words(string $text, array $em = [], ?float $min = null, float $step = 0.1): string
    {
        $min ??= $this->s + 0.25;
        $tokens = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($tokens === []) {
            return '';
        }
        $norm = array_map(Words::normalize(...), $tokens);

        $emIdx = [];
        foreach ($em as $phrase) {
            $p = array_values(array_filter(array_map(Words::normalize(...), preg_split('/\s+/u', trim((string) $phrase)) ?: []), static fn (string $w): bool => $w !== ''));
            for ($i = 0; $p !== [] && $i + count($p) <= count($tokens); $i++) {
                if (array_slice($norm, $i, count($p)) === $p) {
                    foreach (array_keys($p) as $k) {
                        $emIdx[$i + $k] = true;
                    }
                }
            }
        }

        $spoken = $this->timing->words;
        $j = 0;
        $prev = null;
        $times = [];
        foreach ($norm as $n) {
            $t = null;
            for ($k = $j, $last = min(count($spoken), $j + 8); $k < $last && $n !== ''; $k++) {
                $w = $spoken[$k]->norm;
                if ($w === $n || (mb_strlen($n) >= 4 && str_starts_with($w, mb_substr($n, 0, 4)))) {
                    $t = $spoken[$k]->start - 0.12;
                    $j = $k + 1;
                    break;
                }
            }
            $t ??= $prev === null ? $min : $prev + $step;
            $t = max($t, $min, $prev === null ? $min : $prev + 0.06);
            $times[] = $prev = $t;
        }
        $latest = max($min + 0.1, $this->s + $this->dur * 0.5);
        $first = $times[0];
        $lastT = $times[count($times) - 1];
        if ($lastT > $latest && $lastT > $first) {
            $k = ($latest - $first) / ($lastT - $first);
            foreach ($times as $i => $t) {
                $times[$i] = $first + ($t - $first) * $k;
            }
        }

        $html = [];
        foreach ($tokens as $i => $token) {
            $isEm = isset($emIdx[$i]);
            $html[] = sprintf(
                '<span class="w%s" %s>%s%s</span>',
                $isEm ? ' em' : '',
                $this->a('word', $times[$i]),
                $isEm ? '<span class="mk" ' . $this->a('grow', $times[$i] + 0.06, ['dur' => 0.26]) . '></span>' : '',
                $this->e($token),
            );
        }
        return implode(' ', $html);
    }

    /**
     * An icon from the icon set, inline.
     */
    public function icon(string $name, int $size = 64): string
    {
        return $this->kit->icons->svg($name, $size);
    }

    /**
     * An icon in a filled circle. Tone: 1–4 (theme accents), "ink" or "white".
     */
    public function badge(string $name, string|int $tone, int $size): string
    {
        return sprintf(
            '<div class="badge t-%s" style="width:%dpx;height:%dpx">%s</div>',
            $this->e($tone),
            $size,
            $size,
            $this->icon($name, (int) round($size * 0.56)),
        );
    }

    /**
     * Accent tone for the i-th item of a list (cycles 1–4).
     */
    public function tone(int $i): int
    {
        return $i % 4 + 1;
    }

    /**
     * <img> of an image file (copied into the page).
     *
     * @param int|null $width Width in px; null to size it with $style.
     */
    public function image(string $path, ?int $width = null, string $style = ''): string
    {
        $style = ($width !== null ? sprintf('width:%dpx;', $width) : '') . $style;
        return sprintf('<img class="art-img" src="%s" alt="" style="%s">', $this->e(($this->asset)($path)), $this->e($style));
    }

    /**
     * The scene's side art: the `image` field if set (wins), else the `icon`
     * field as a badge, else ''.
     */
    public function art(int $size, string|int $tone = 1, string $imageField = 'image', string $iconField = 'icon'): string
    {
        $image = $this->f($imageField);
        if (is_string($image)) {
            return $this->image($image, $size);
        }
        $icon = $this->f($iconField);
        return is_string($icon) ? $this->badge($icon, $tone, $size) : '';
    }

    /**
     * Theme brand: ['name' => ..., 'logo' => absolute path or null] (show the logo with image()).
     *
     * @return array{name: string, logo: string|null}
     */
    public function brand(): array
    {
        return $this->kit->theme->brand;
    }

    /**
     * Text a scene prints on its own (theme labels), e.g. label('takeaway', 'Key takeaway').
     */
    public function label(string $key, string $default): string
    {
        return $this->kit->theme->label($key, $default);
    }

    private function clamp(float $t): float
    {
        $lo = $this->s + 0.2;
        return min(max($t, $lo), max($lo, $this->next - 0.45));
    }

    private static function r3(float $t): float
    {
        return round($t, 3);
    }

    /**
     * JSON safe inside a single-quoted attribute.
     *
     * @param array<mixed> $value
     */
    private static function attrJson(array $value): string
    {
        return str_replace("'", '&#39;', (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
    }
}
