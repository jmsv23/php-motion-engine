<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;
use JmFenixDev\MotionComposition\Kit\Kit;
use JmFenixDev\MotionComposition\Kit\Theme;
use JmFenixDev\MotionComposition\Kit\VideoTemplate;
use JmFenixDev\MotionComposition\Timing\Words;

/**
 * Reads and validates composition JSON (see schema/composition.schema.json).
 *
 * Validation collects every problem before throwing, so one run shows the
 * whole list. Relative paths resolve against the composition file's directory.
 *
 * Three ways to say what the video looks like:
 *   page      a hand-written page that reads window.__mgData
 *   theme     a kit theme: scenes are kit scene types, the page is generated
 *   template  a video template (YAML): theme, timing, music and the slot list;
 *             the composition's scenes fill the slots by id
 */
final class CompositionLoader
{
    public const VERSION = 1;

    private const TOP_KEYS = ['$schema', 'version', 'page', 'template', 'theme', 'sceneDirs', 'width', 'height', 'fps', 'timing', 'scenes', 'music', 'captions', 'lint'];
    private const SCENE_KEYS = ['id', 'type', 'narration', 'audio', 'duration', 'cues', 'fields', 'transition', 'ground'];
    private const TIMING_KEYS = ['lead', 'gap', 'overlap', 'tail', 'minScene'];
    private const MUSIC_KEYS = ['file', 'gain', 'duck', 'fadeIn', 'fadeOut'];
    private const CAPTION_KEYS = ['enabled', 'maxLineChars', 'maxLines'];

    /** @var list<string> */
    private array $errors = [];

    private string $baseDir = '';

    public static function fromFile(string $path): Composition
    {
        $json = @file_get_contents($path);
        if ($json === false) {
            throw new InvalidCompositionException([sprintf('cannot read %s', $path)]);
        }
        try {
            $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new InvalidCompositionException([sprintf('%s is not valid JSON: %s', $path, $e->getMessage())]);
        }
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new InvalidCompositionException(['the composition must be a JSON object']);
        }
        return self::fromArray($data, dirname((string) realpath($path)));
    }

    /**
     * @param array<mixed> $data Decoded composition JSON.
     * @param string $baseDir Directory relative paths resolve against.
     */
    public static function fromArray(array $data, string $baseDir): Composition
    {
        return (new self())->load($data, $baseDir);
    }

    /**
     * @param array<mixed> $data
     */
    private function load(array $data, string $baseDir): Composition
    {
        $this->errors = [];
        $this->baseDir = rtrim($baseDir, '/');

        $this->unknownKeys($data, self::TOP_KEYS, '');
        if (($data['version'] ?? null) !== self::VERSION) {
            $this->errors[] = sprintf('version: must be %d', self::VERSION);
        }

        $template = null;
        if (isset($data['template'])) {
            $file = $this->path($data['template'], 'template', required: true);
            if ($file !== null) {
                try {
                    $template = VideoTemplate::load($file);
                    $data = $this->applyTemplate($template, $data);
                } catch (InvalidCompositionException $e) {
                    $this->errors = [...$this->errors, ...$e->errors];
                }
            }
        }

        $page = null;
        $theme = null;
        $kitMode = isset($data['template']) || isset($data['theme']);
        if ($kitMode) {
            if (isset($data['page'])) {
                $this->errors[] = 'page: not allowed with a theme or template (the page is generated)';
            }
            $themeRef = $data['theme'] ?? $template?->theme;
            if ($themeRef !== null) {
                $themeDir = is_string($themeRef) ? Theme::resolve($themeRef, $this->baseDir) : null;
                if ($themeDir === null) {
                    $this->errors[] = sprintf('theme: %s is not a built-in theme or a directory with theme.json', json_encode($themeRef));
                } else {
                    try {
                        $theme = Theme::load($themeDir);
                    } catch (InvalidCompositionException $e) {
                        $this->errors = [...$this->errors, ...$e->errors];
                    }
                }
            }
        } else {
            if (isset($data['sceneDirs'])) {
                $this->errors[] = 'sceneDirs: only used with a theme or template';
            }
            $page = $this->path($data['page'] ?? null, 'page', required: true);
            if ($page !== null && is_dir($page) && !is_file($page . '/index.html')) {
                $this->errors[] = 'page: directory has no index.html';
            }
        }

        $width = $this->int($data, 'width', '', 1920, 2, 7680);
        $height = $this->int($data, 'height', '', 1080, 2, 7680);
        if ($width % 2 !== 0 || $height % 2 !== 0) {
            $this->errors[] = 'width/height: must be even (yuv420p)';
        }
        $fps = $this->int($data, 'fps', '', 30, 1, 120);

        $timing = $this->timing($data['timing'] ?? []);
        $scenes = $this->scenes($data['scenes'] ?? null);
        $music = isset($data['music']) ? $this->music($data['music']) : null;
        $captions = $this->captions($data['captions'] ?? true);
        $lintIgnore = $this->lintIgnore($data['lint'] ?? []);

        $kit = null;
        if ($theme !== null) {
            $sceneDirs = [...($template->sceneDirs ?? []), ...$this->dirs($data['sceneDirs'] ?? [], 'sceneDirs')];
            $kit = Kit::forTheme($theme, $sceneDirs, $template);
            $scenes = $this->kitScenes($kit, $scenes);
        }

        if ($this->errors !== []) {
            throw new InvalidCompositionException($this->errors);
        }
        return new Composition($page, $width, $height, $fps, $timing, $scenes, $music, $captions, $lintIgnore, $kit);
    }

    /**
     * Fills the template's defaults in and turns the scenes into its slots:
     * template order, slot type, slot fields as defaults.
     *
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private function applyTemplate(VideoTemplate $template, array $data): array
    {
        foreach ($template->defaults as $key => $value) {
            if (!array_key_exists($key, $data)) {
                $data[$key] = $value;
            } elseif ($key === 'timing' && is_array($value) && is_array($data[$key])) {
                $data[$key] = [...$value, ...$data[$key]];
            }
        }

        $given = [];
        foreach (is_array($data['scenes'] ?? null) && array_is_list($data['scenes']) ? $data['scenes'] : [] as $i => $scene) {
            if (is_array($scene) && is_string($scene['id'] ?? null)) {
                $given[$scene['id']] = $scene;
            } else {
                $this->errors[] = sprintf('scenes[%d].id: required, the id of a template slot', $i);
            }
        }
        foreach (array_diff(array_keys($given), array_column($template->slots, 'id')) as $unknown) {
            $this->errors[] = sprintf('scenes: "%s" is not a slot of template %s (slots: %s)', $unknown, $template->id, implode(', ', array_column($template->slots, 'id')));
        }

        $scenes = [];
        $words = 0;
        foreach ($template->slots as $slot) {
            $scene = $given[$slot['id']] ?? null;
            if ($scene === null) {
                if (!$slot['optional']) {
                    $this->errors[] = sprintf('scenes: slot "%s" (%s) is required by template %s', $slot['id'], $slot['type'], $template->id);
                }
                continue;
            }
            $p = sprintf('scenes.%s', $slot['id']);
            if (isset($scene['type']) && $scene['type'] !== $slot['type']) {
                $this->errors[] = sprintf('%s.type: the template slot is a %s, not %s', $p, $slot['type'], json_encode($scene['type']));
            }
            $scene['type'] = $slot['type'];
            $fields = is_array($scene['fields'] ?? null) ? $scene['fields'] : [];
            $scene['fields'] = [...$slot['fields'], ...$fields];
            $scene['transition'] ??= $slot['transition'];
            $scene['ground'] ??= $slot['ground'];
            if ($slot['duration'] !== null && !isset($scene['duration'])) {
                $scene['duration'] = $slot['duration'];
            }
            $hasNarration = is_string($scene['narration'] ?? null);
            if ($slot['narration'] && !$hasNarration) {
                $this->errors[] = $p . '.narration: required by the template';
            } elseif (!$slot['narration'] && $hasNarration) {
                $this->errors[] = $p . '.narration: this slot has no narration in the template';
            }
            if ($hasNarration) {
                $words += count(Words::split((string) $scene['narration']));
            }
            $scenes[] = array_filter($scene, static fn ($v): bool => $v !== null);
        }
        if ($template->words !== null && ($words < $template->words['min'] || $words > $template->words['max'])) {
            $this->errors[] = sprintf('scenes: the narration has %d words; template %s needs %d to %d', $words, $template->id, $template->words['min'], $template->words['max']);
        }
        $data['scenes'] = $scenes;
        return $data;
    }

    /**
     * Checks kit scenes (type, ground, transition) and validates their fields
     * against the scene type schema (defaults filled, image paths absolute).
     *
     * @param list<Scene> $scenes
     * @return list<Scene>
     */
    private function kitScenes(Kit $kit, array $scenes): array
    {
        $out = [];
        foreach ($scenes as $i => $scene) {
            $p = sprintf('scenes[%d] (%s)', $i, $scene->id);
            if ($scene->type === null || !$kit->scenes->has($scene->type)) {
                $this->errors[] = sprintf('%s.type: %s is not a scene type (available: %s)', $p, json_encode($scene->type), implode(', ', $kit->scenes->names()));
                continue;
            }
            try {
                $type = $kit->scenes->get($scene->type);
            } catch (InvalidCompositionException $e) {
                $this->errors = [...$this->errors, ...$e->errors];
                continue;
            }
            $ground = $scene->ground ?? $type->ground;
            if (!$kit->theme->hasGround($ground)) {
                $this->errors[] = sprintf('%s.ground: theme %s has no ground "%s" (grounds: %s)', $p, $kit->theme->name, $ground, implode(', ', array_keys($kit->theme->grounds)));
            }
            if ($scene->transition !== null && !in_array($scene->transition, Theme::TRANSITIONS, true)) {
                $this->errors[] = sprintf('%s.transition: must be one of %s', $p, implode(', ', Theme::TRANSITIONS));
            }
            $resolve = function (string $path): ?string {
                $real = realpath(str_starts_with($path, '/') ? $path : $this->baseDir . '/' . $path);
                return $real !== false && is_file($real) ? $real : null;
            };
            $fields = $type->fields->validate($scene->fields, $kit->icons, $resolve, $p . '.fields', $this->errors);
            $out[] = new Scene($scene->id, $scene->type, $scene->narration, $scene->audio, $scene->duration, $scene->cues, $fields, $scene->transition, $scene->ground);
        }
        return $out;
    }

    /**
     * @return list<string>
     */
    private function dirs(mixed $value, string $key): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            $this->errors[] = $key . ': must be a list of directories';
            return [];
        }
        $dirs = [];
        foreach ($value as $i => $dir) {
            $path = $this->path($dir, sprintf('%s[%d]', $key, $i), required: true);
            if ($path !== null) {
                $dirs[] = $path;
            }
        }
        return $dirs;
    }

    private function timing(mixed $value): TimingSettings
    {
        if (!is_array($value)) {
            $this->errors[] = 'timing: must be an object';
            return new TimingSettings();
        }
        $this->unknownKeys($value, self::TIMING_KEYS, 'timing.');
        $d = new TimingSettings();
        return new TimingSettings(
            lead: $this->float($value, 'lead', 'timing.', $d->lead, 0, 10),
            gap: $this->float($value, 'gap', 'timing.', $d->gap, 0, 10),
            overlap: $this->float($value, 'overlap', 'timing.', $d->overlap, 0, 10),
            tail: $this->float($value, 'tail', 'timing.', $d->tail, 0, 30),
            minScene: $this->float($value, 'minScene', 'timing.', $d->minScene, 0, 60),
        );
    }

    /**
     * @return list<Scene>
     */
    private function scenes(mixed $value): array
    {
        if (!is_array($value) || !array_is_list($value) || $value === []) {
            $this->errors[] = 'scenes: must be a non-empty array';
            return [];
        }
        $scenes = [];
        $ids = [];
        foreach ($value as $i => $raw) {
            $p = sprintf('scenes[%d].', $i);
            if (!is_array($raw) || (array_is_list($raw) && $raw !== [])) {
                $this->errors[] = rtrim($p, '.') . ': must be an object';
                continue;
            }
            $this->unknownKeys($raw, self::SCENE_KEYS, $p);

            $id = $raw['id'] ?? null;
            if (!is_string($id) || preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $id) !== 1) {
                $this->errors[] = $p . 'id: required; letters, digits, "-" and "_"';
                $id = (string) $i;
            } elseif (isset($ids[$id])) {
                $this->errors[] = $p . sprintf('id: "%s" is already used by scenes[%d]', $id, $ids[$id]);
            }
            $ids[$id] = $i;

            $type = $raw['type'] ?? null;
            if ($type !== null && (!is_string($type) || $type === '')) {
                $this->errors[] = $p . 'type: must be a non-empty string';
                $type = null;
            }
            $narration = $raw['narration'] ?? null;
            if ($narration !== null && (!is_string($narration) || trim($narration) === '')) {
                $this->errors[] = $p . 'narration: must be a non-empty string';
                $narration = null;
            }
            $audio = $this->path($raw['audio'] ?? null, $p . 'audio', required: false);
            $duration = null;
            if (array_key_exists('duration', $raw)) {
                $duration = $this->float($raw, 'duration', $p, 0, 0.01, 600);
            }
            if ($audio === null && $duration === null && !array_key_exists('audio', $raw)) {
                $this->errors[] = $p . 'duration: required when the scene has no audio';
            }
            if ($audio !== null && $narration === null) {
                $this->errors[] = $p . 'narration: required with audio (captions and cues come from it)';
            }

            $cues = $this->cues($raw['cues'] ?? [], $p, $narration);
            $fields = $raw['fields'] ?? [];
            if (!is_array($fields) || (array_is_list($fields) && $fields !== [])) {
                $this->errors[] = $p . 'fields: must be an object';
                $fields = [];
            }

            $transition = $raw['transition'] ?? null;
            $ground = $raw['ground'] ?? null;
            foreach (['transition' => $transition, 'ground' => $ground] as $key => $v) {
                if ($v !== null && !is_string($v)) {
                    $this->errors[] = $p . $key . ': must be a string';
                }
            }

            /** @var array<string, mixed> $fields */
            $scenes[] = new Scene($id, $type, $narration, $audio, $duration, $cues, $fields, is_string($transition) ? $transition : null, is_string($ground) ? $ground : null);
        }
        return $scenes;
    }

    /**
     * @return array<string, string>
     */
    private function cues(mixed $value, string $p, ?string $narration): array
    {
        if (!is_array($value) || (array_is_list($value) && $value !== [])) {
            $this->errors[] = $p . 'cues: must be an object of name => word';
            return [];
        }
        $cues = [];
        $words = $narration !== null ? Words::split($narration) : [];
        foreach ($value as $name => $phrase) {
            if (!is_string($phrase) || trim($phrase) === '') {
                $this->errors[] = sprintf('%scues.%s: must be a word or phrase of the narration', $p, $name);
                continue;
            }
            if ($narration === null) {
                $this->errors[] = sprintf('%scues.%s: the scene has no narration', $p, $name);
                continue;
            }
            if (Words::find($words, $phrase) === null) {
                $this->errors[] = sprintf('%scues.%s: "%s" is not in the narration', $p, $name, $phrase);
                continue;
            }
            $cues[(string) $name] = $phrase;
        }
        return $cues;
    }

    private function music(mixed $value): ?Music
    {
        if (!is_array($value)) {
            $this->errors[] = 'music: must be an object or null';
            return null;
        }
        $this->unknownKeys($value, self::MUSIC_KEYS, 'music.');
        $file = $this->path($value['file'] ?? null, 'music.file', required: true);
        $d = new Music('');
        $duck = $value['duck'] ?? $d->duck;
        if (!is_bool($duck)) {
            $this->errors[] = 'music.duck: must be true or false';
            $duck = $d->duck;
        }
        $music = new Music(
            file: (string) $file,
            gain: $this->float($value, 'gain', 'music.', $d->gain, -60, 0),
            duck: $duck,
            fadeIn: $this->float($value, 'fadeIn', 'music.', $d->fadeIn, 0, 30),
            fadeOut: $this->float($value, 'fadeOut', 'music.', $d->fadeOut, 0, 30),
        );
        return $file !== null ? $music : null;
    }

    private function captions(mixed $value): CaptionSettings
    {
        if (is_bool($value)) {
            return new CaptionSettings(enabled: $value);
        }
        if (!is_array($value)) {
            $this->errors[] = 'captions: must be true, false or an object';
            return new CaptionSettings();
        }
        $this->unknownKeys($value, self::CAPTION_KEYS, 'captions.');
        $enabled = $value['enabled'] ?? true;
        if (!is_bool($enabled)) {
            $this->errors[] = 'captions.enabled: must be true or false';
            $enabled = true;
        }
        $d = new CaptionSettings();
        return new CaptionSettings(
            enabled: $enabled,
            maxLineChars: $this->int($value, 'maxLineChars', 'captions.', $d->maxLineChars, 10, 200),
            maxLines: $this->int($value, 'maxLines', 'captions.', $d->maxLines, 1, 4),
        );
    }

    /**
     * @return list<string>
     */
    private function lintIgnore(mixed $value): array
    {
        $ignore = is_array($value) ? ($value['ignore'] ?? []) : null;
        if (!is_array($value) || array_diff(array_keys($value), ['ignore']) !== []
            || !is_array($ignore) || !array_is_list($ignore)
            || array_filter($ignore, static fn ($g): bool => !is_string($g)) !== []) {
            $this->errors[] = 'lint: must be { "ignore": ["glob", ...] }';
            return [];
        }
        /** @var list<string> $ignore */
        return $ignore;
    }

    /**
     * Resolves a path against the composition directory and checks it exists.
     */
    private function path(mixed $value, string $key, bool $required): ?string
    {
        if ($value === null && !$required) {
            return null;
        }
        if (!is_string($value) || $value === '') {
            $this->errors[] = $key . ': must be a file path';
            return null;
        }
        $path = str_starts_with($value, '/') ? $value : $this->baseDir . '/' . $value;
        $real = realpath($path);
        if ($real === false) {
            $this->errors[] = sprintf('%s: %s does not exist', $key, $value);
            return null;
        }
        return $real;
    }

    /**
     * @param array<mixed> $data
     */
    private function int(array $data, string $key, string $prefix, int $default, int $min, int $max): int
    {
        if (!array_key_exists($key, $data)) {
            return $default;
        }
        $v = $data[$key];
        if (!is_int($v) || $v < $min || $v > $max) {
            $this->errors[] = sprintf('%s%s: must be an integer from %d to %d', $prefix, $key, $min, $max);
            return $default;
        }
        return $v;
    }

    /**
     * @param array<mixed> $data
     */
    private function float(array $data, string $key, string $prefix, float $default, float $min, float $max): float
    {
        if (!array_key_exists($key, $data)) {
            return $default;
        }
        $v = $data[$key];
        if ((!is_int($v) && !is_float($v)) || $v < $min || $v > $max) {
            $this->errors[] = sprintf('%s%s: must be a number from %s to %s', $prefix, $key, $min, $max);
            return $default;
        }
        return (float) $v;
    }

    /**
     * @param array<mixed> $data
     * @param list<string> $allowed
     */
    private function unknownKeys(array $data, array $allowed, string $prefix): void
    {
        foreach (array_diff(array_keys($data), $allowed) as $key) {
            $this->errors[] = sprintf('%s%s: unknown key (allowed: %s)', $prefix, $key, implode(', ', $allowed));
        }
    }
}
