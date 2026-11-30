<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;

/**
 * A scene type: a directory named after the type with
 *
 *   scene.json  {"doc", "ground", "fields": {...}, "cues": {name: doc}}
 *   scene.php   the template: HTML of the scene, with $x (SceneContext) in scope
 *   scene.js    optional factory: MotionKit.register("<type>", function (k) {...})
 *   scene.css   optional styles, loaded once per page
 *
 * "ground" is the theme ground the scene uses unless the composition sets one.
 * "cues" documents the cue names the template reads (composition scene cues).
 */
final class SceneType
{
    /**
     * @param array<string, string> $cues Cue name => what it triggers.
     */
    public function __construct(
        public readonly string $name,
        public readonly string $dir,
        public readonly string $doc,
        public readonly string $ground,
        public readonly FieldSchema $fields,
        public readonly array $cues,
        public readonly string $template,
        public readonly ?string $script,
        public readonly ?string $style = null,
    ) {
    }

    public static function load(string $dir): self
    {
        $dir = rtrim($dir, '/');
        $name = basename($dir);
        $json = @file_get_contents($dir . '/scene.json');
        $errors = [];
        $d = null;
        if ($json === false) {
            $errors[] = sprintf('scene type %s: missing scene.json in %s', $name, $dir);
        } else {
            try {
                $d = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
            } catch (\JsonException $e) {
                $errors[] = sprintf('scene type %s: scene.json is not valid JSON: %s', $name, $e->getMessage());
            }
        }
        if (!is_file($dir . '/scene.php')) {
            $errors[] = sprintf('scene type %s: missing scene.php in %s', $name, $dir);
        }
        $d = is_array($d) ? $d : [];
        /** @var array<string, array<string, mixed>> $fields */
        $fields = is_array($d['fields'] ?? null) ? $d['fields'] : [];
        $schema = new FieldSchema($fields);
        foreach ($schema->check() as $problem) {
            $errors[] = sprintf('scene type %s: %s', $name, $problem);
        }
        if ($errors !== []) {
            throw new InvalidCompositionException($errors);
        }
        $cues = [];
        foreach (is_array($d['cues'] ?? null) ? $d['cues'] : [] as $cue => $doc) {
            $cues[(string) $cue] = is_string($doc) ? $doc : '';
        }
        return new self(
            name: $name,
            dir: $dir,
            doc: is_string($d['doc'] ?? null) ? $d['doc'] : '',
            ground: is_string($d['ground'] ?? null) ? $d['ground'] : 'paper',
            fields: $schema,
            cues: $cues,
            template: $dir . '/scene.php',
            script: is_file($dir . '/scene.js') ? $dir . '/scene.js' : null,
            style: is_file($dir . '/scene.css') ? $dir . '/scene.css' : null,
        );
    }
}
