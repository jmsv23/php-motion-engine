<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * A video template (YAML): the fixed shape of a kind of video. It sets the
 * theme, timing, music and the ordered slot list; a composition that uses it
 * only fills the slots (narration, fields, cues).
 *
 *   id: report-highlights
 *   label: Report highlights
 *   theme: ../themes/acme           # built-in name or directory (relative to this file)
 *   words: { min: 120, max: 200 }   # narration budget over all slots
 *   timing: { gap: 0.5 }            # composition defaults; the composition can override
 *   music: { file: bed.m4a, gain: -16 }
 *   slots:
 *     - id: intro
 *       type: chapter
 *       doc: The report title       # what goes here (for editors and prompts)
 *       fields: { kicker: Report }  # defaults; the composition's fields win
 *     - id: stat
 *       type: bignum
 *       optional: true
 *       transition: zoom
 *       ground: ink
 */
final class VideoTemplate
{
    private const KEYS = ['id', 'label', 'description', 'theme', 'sceneDirs', 'width', 'height', 'fps', 'timing', 'music', 'captions', 'words', 'slots'];
    private const SLOT_KEYS = ['id', 'type', 'doc', 'optional', 'fields', 'transition', 'ground', 'duration', 'narration'];

    /**
     * @param list<array{id: string, type: string, doc: string, optional: bool, fields: array<string, mixed>, transition: ?string, ground: ?string, duration: ?float, narration: bool}> $slots
     *   narration: false for slots without a voice (e.g. a closing logo).
     * @param array<string, mixed> $defaults Composition keys the template sets (width, height, fps, timing, music, captions), paths absolute.
     * @param array{min: int, max: int}|null $words Narration word budget.
     * @param list<string> $sceneDirs Absolute paths.
     */
    public function __construct(
        public readonly string $file,
        public readonly string $id,
        public readonly string $label,
        public readonly string $description,
        public readonly string $theme,
        public readonly array $sceneDirs,
        public readonly array $slots,
        public readonly array $defaults,
        public readonly ?array $words,
    ) {
    }

    public static function load(string $file): self
    {
        $real = realpath($file);
        if ($real === false || !is_file($real)) {
            throw new InvalidCompositionException([sprintf('template: %s does not exist', $file)]);
        }
        try {
            $d = Yaml::parseFile($real);
        } catch (ParseException $e) {
            throw new InvalidCompositionException([sprintf('template: %s', $e->getMessage())]);
        }
        if (!is_array($d)) {
            throw new InvalidCompositionException([sprintf('template: %s must be a mapping', $real)]);
        }
        $dir = dirname($real);
        $errors = [];
        foreach (array_diff(array_keys($d), self::KEYS) as $key) {
            $errors[] = sprintf('template.%s: unknown key (allowed: %s)', $key, implode(', ', self::KEYS));
        }
        $id = $d['id'] ?? null;
        if (!is_string($id) || preg_match('/^[a-z0-9][a-z0-9_-]*$/', $id) !== 1) {
            $errors[] = 'template.id: required; lowercase letters, digits, "-" and "_"';
            $id = basename($real, '.yml');
        }

        $theme = $d['theme'] ?? null;
        $themeDir = is_string($theme) ? Theme::resolve($theme, $dir) : null;
        if ($themeDir === null) {
            $errors[] = sprintf('template.theme: %s is not a built-in theme or a directory with theme.json', json_encode($theme));
        }

        $sceneDirs = [];
        foreach (is_array($d['sceneDirs'] ?? null) ? $d['sceneDirs'] : [] as $i => $rel) {
            $path = is_string($rel) ? realpath($dir . '/' . $rel) : false;
            if ($path === false) {
                $errors[] = sprintf('template.sceneDirs[%d]: %s does not exist', $i, json_encode($rel));
            } else {
                $sceneDirs[] = $path;
            }
        }

        $words = null;
        if (isset($d['words'])) {
            $w = $d['words'];
            if (!is_array($w) || !is_int($w['min'] ?? null) || !is_int($w['max'] ?? null) || $w['min'] > $w['max']) {
                $errors[] = 'template.words: must be { min: <int>, max: <int> }';
            } else {
                $words = ['min' => $w['min'], 'max' => $w['max']];
            }
        }

        $slots = [];
        $ids = [];
        $raw = $d['slots'] ?? null;
        if (!is_array($raw) || !array_is_list($raw) || $raw === []) {
            $errors[] = 'template.slots: must be a non-empty list';
            $raw = [];
        }
        foreach ($raw as $i => $slot) {
            $p = sprintf('template.slots[%d]', $i);
            if (!is_array($slot)) {
                $errors[] = $p . ': must be a mapping';
                continue;
            }
            foreach (array_diff(array_keys($slot), self::SLOT_KEYS) as $key) {
                $errors[] = sprintf('%s.%s: unknown key (allowed: %s)', $p, $key, implode(', ', self::SLOT_KEYS));
            }
            $sid = $slot['id'] ?? null;
            if (!is_string($sid) || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $sid) !== 1) {
                $errors[] = $p . '.id: required; letters, digits, "-" and "_"';
                continue;
            }
            if (isset($ids[$sid])) {
                $errors[] = sprintf('%s.id: "%s" is used twice', $p, $sid);
            }
            $ids[$sid] = true;
            if (!is_string($slot['type'] ?? null)) {
                $errors[] = $p . '.type: required';
                continue;
            }
            $fields = $slot['fields'] ?? [];
            if (!is_array($fields)) {
                $errors[] = $p . '.fields: must be a mapping';
                $fields = [];
            }
            $transition = $slot['transition'] ?? null;
            if ($transition !== null && !in_array($transition, Theme::TRANSITIONS, true)) {
                $errors[] = sprintf('%s.transition: must be one of %s', $p, implode(', ', Theme::TRANSITIONS));
                $transition = null;
            }
            $duration = $slot['duration'] ?? null;
            if ($duration !== null && (!is_int($duration) && !is_float($duration) || $duration <= 0)) {
                $errors[] = $p . '.duration: must be a positive number';
                $duration = null;
            }
            /** @var array<string, mixed> $fields */
            $slots[] = [
                'id' => $sid,
                'type' => $slot['type'],
                'doc' => is_string($slot['doc'] ?? null) ? $slot['doc'] : '',
                'optional' => ($slot['optional'] ?? false) === true,
                'fields' => $fields,
                'transition' => is_string($transition) ? $transition : null,
                'ground' => is_string($slot['ground'] ?? null) ? $slot['ground'] : null,
                'duration' => $duration !== null ? (float) $duration : null,
                'narration' => ($slot['narration'] ?? true) !== false,
            ];
        }

        $defaults = [];
        foreach (['width', 'height', 'fps', 'timing', 'captions'] as $key) {
            if (array_key_exists($key, $d)) {
                $defaults[$key] = $d[$key];
            }
        }
        if (isset($d['music'])) {
            $music = $d['music'];
            if (is_array($music) && is_string($music['file'] ?? null) && !str_starts_with($music['file'], '/')) {
                $music['file'] = $dir . '/' . $music['file'];
            }
            $defaults['music'] = $music;
        }

        if ($errors !== []) {
            throw new InvalidCompositionException($errors);
        }
        /** @var string $themeDir */
        return new self(
            file: $real,
            id: $id,
            label: is_string($d['label'] ?? null) ? $d['label'] : $id,
            description: is_string($d['description'] ?? null) ? $d['description'] : '',
            theme: $themeDir,
            sceneDirs: $sceneDirs,
            slots: $slots,
            defaults: $defaults,
            words: $words,
        );
    }

    /**
     * @return array{id: string, type: string, doc: string, optional: bool, fields: array<string, mixed>, transition: ?string, ground: ?string, duration: ?float, narration: bool}|null
     */
    public function slot(string $id): ?array
    {
        foreach ($this->slots as $slot) {
            if ($slot['id'] === $id) {
                return $slot;
            }
        }
        return null;
    }
}
