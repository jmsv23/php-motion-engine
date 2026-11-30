<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

/**
 * Validates a scene's fields against the "fields" schema of its scene.json.
 *
 * Field specs:
 *   {"type": "text", "required": true, "maxLength": 80}
 *   {"type": "number"}  {"type": "bool"}
 *   {"type": "enum", "values": ["m", "l", "xl"]}
 *   {"type": "icon"}                      a name from the icon set
 *   {"type": "image"}                     a file path (relative to the composition)
 *   {"type": "list", "of": <spec>, "min": 2, "max": 4}
 *   {"type": "object", "fields": {name: <spec>, ...}}
 * Every spec may have "doc" (shown by the catalog) and "default".
 *
 * Validation also normalises: defaults are filled in and image paths become
 * absolute, so the scene template gets ready-to-use values.
 */
final class FieldSchema
{
    public const TYPES = ['text', 'number', 'bool', 'enum', 'icon', 'image', 'list', 'object'];

    /**
     * @param array<string, array<string, mixed>> $fields
     */
    public function __construct(public readonly array $fields)
    {
    }

    /**
     * Problems with the schema itself (for scene type authors).
     *
     * @return list<string>
     */
    public function check(string $prefix = 'fields'): array
    {
        $errors = [];
        foreach ($this->fields as $name => $spec) {
            $errors = [...$errors, ...self::checkSpec($spec, $prefix . '.' . $name)];
        }
        return $errors;
    }

    /**
     * @param array<string, mixed> $values
     * @param \Closure(string): ?string $resolvePath Absolute path of an image value, or null if missing.
     * @param list<string> $errors Problems are appended, prefixed with $prefix.
     * @return array<string, mixed> Normalised values.
     */
    public function validate(array $values, IconSet $icons, \Closure $resolvePath, string $prefix, array &$errors): array
    {
        $out = [];
        foreach (array_diff(array_keys($values), array_keys($this->fields)) as $unknown) {
            $errors[] = sprintf('%s.%s: unknown field (fields: %s)', $prefix, $unknown, implode(', ', array_keys($this->fields)));
        }
        foreach ($this->fields as $name => $spec) {
            if (array_key_exists($name, $values) && $values[$name] !== null) {
                $out[$name] = self::value($values[$name], $spec, $icons, $resolvePath, $prefix . '.' . $name, $errors);
            } elseif (array_key_exists('default', $spec)) {
                $out[$name] = $spec['default'];
            } elseif (($spec['required'] ?? false) === true) {
                $errors[] = sprintf('%s.%s: required', $prefix, $name);
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $spec
     * @param \Closure(string): ?string $resolvePath
     * @param list<string> $errors
     */
    private static function value(mixed $v, array $spec, IconSet $icons, \Closure $resolvePath, string $path, array &$errors): mixed
    {
        switch ($spec['type'] ?? null) {
            case 'text':
                if (!is_string($v) || trim($v) === '') {
                    $errors[] = $path . ': must be non-empty text';
                    return null;
                }
                if (isset($spec['maxLength']) && is_int($spec['maxLength']) && mb_strlen($v) > $spec['maxLength']) {
                    $errors[] = sprintf('%s: %d characters, at most %d', $path, mb_strlen($v), $spec['maxLength']);
                }
                return $v;
            case 'number':
                if (!is_int($v) && !is_float($v)) {
                    $errors[] = $path . ': must be a number';
                    return null;
                }
                return $v;
            case 'bool':
                if (!is_bool($v)) {
                    $errors[] = $path . ': must be true or false';
                    return null;
                }
                return $v;
            case 'enum':
                $values = is_array($spec['values'] ?? null) ? $spec['values'] : [];
                if (!in_array($v, $values, true)) {
                    $errors[] = sprintf('%s: must be one of %s', $path, implode(', ', array_map(static fn ($x): string => json_encode($x) ?: '', $values)));
                    return null;
                }
                return $v;
            case 'icon':
                if (!is_string($v) || !$icons->has($v)) {
                    $errors[] = sprintf('%s: unknown icon %s (see motion-compose catalog)', $path, json_encode($v));
                    return null;
                }
                return $v;
            case 'image':
                if (!is_string($v) || $v === '') {
                    $errors[] = $path . ': must be an image path';
                    return null;
                }
                $abs = $resolvePath($v);
                if ($abs === null) {
                    $errors[] = sprintf('%s: %s does not exist', $path, $v);
                    return null;
                }
                if (preg_match('/\.(png|jpe?g|gif|webp|svg|avif)$/i', $abs) !== 1) {
                    $errors[] = sprintf('%s: %s is not an image (png, jpg, gif, webp, svg, avif)', $path, $v);
                }
                return $abs;
            case 'list':
                if (!is_array($v) || !array_is_list($v)) {
                    $errors[] = $path . ': must be a list';
                    return null;
                }
                $min = is_int($spec['min'] ?? null) ? $spec['min'] : 0;
                $max = is_int($spec['max'] ?? null) ? $spec['max'] : PHP_INT_MAX;
                if (count($v) < $min || count($v) > $max) {
                    $errors[] = $max === PHP_INT_MAX
                        ? sprintf('%s: needs at least %d items, has %d', $path, $min, count($v))
                        : sprintf('%s: needs %d to %d items, has %d', $path, $min, $max, count($v));
                }
                /** @var array<string, mixed> $of */
                $of = is_array($spec['of'] ?? null) ? $spec['of'] : ['type' => 'text'];
                $items = [];
                foreach ($v as $i => $item) {
                    $items[] = self::value($item, $of, $icons, $resolvePath, sprintf('%s[%d]', $path, $i), $errors);
                }
                return $items;
            case 'object':
                if (!is_array($v) || (array_is_list($v) && $v !== [])) {
                    $errors[] = $path . ': must be an object';
                    return null;
                }
                /** @var array<string, array<string, mixed>> $fields */
                $fields = is_array($spec['fields'] ?? null) ? $spec['fields'] : [];
                /** @var array<string, mixed> $v */
                return (new self($fields))->validate($v, $icons, $resolvePath, $path, $errors);
        }
        return $v;
    }

    /**
     * @param mixed $spec
     * @return list<string>
     */
    private static function checkSpec(mixed $spec, string $path): array
    {
        if (!is_array($spec) || !in_array($spec['type'] ?? null, self::TYPES, true)) {
            return [sprintf('%s: needs "type", one of %s', $path, implode(', ', self::TYPES))];
        }
        $errors = [];
        if ($spec['type'] === 'enum' && (!is_array($spec['values'] ?? null) || $spec['values'] === [])) {
            $errors[] = $path . ': enum needs "values"';
        }
        if ($spec['type'] === 'list' && isset($spec['of'])) {
            $errors = [...$errors, ...self::checkSpec($spec['of'], $path . '[]')];
        }
        if ($spec['type'] === 'object') {
            foreach (is_array($spec['fields'] ?? null) ? $spec['fields'] : [] as $name => $sub) {
                $errors = [...$errors, ...self::checkSpec($sub, $path . '.' . $name)];
            }
        }
        return $errors;
    }

    /**
     * One line per field for the catalog, e.g. "items  list of object (2–4), required — ...".
     *
     * @return list<string>
     */
    public function describe(string $indent = '  '): array
    {
        $lines = [];
        foreach ($this->fields as $name => $spec) {
            $lines[] = rtrim(sprintf('%s%-10s %s%s', $indent, $name, self::typeLabel($spec), isset($spec['doc']) && is_string($spec['doc']) ? ' — ' . $spec['doc'] : ''));
            if (($spec['type'] ?? null) === 'list' && is_array($spec['of'] ?? null) && ($spec['of']['type'] ?? null) === 'object') {
                /** @var array<string, array<string, mixed>> $sub */
                $sub = is_array($spec['of']['fields'] ?? null) ? $spec['of']['fields'] : [];
                $lines = [...$lines, ...(new self($sub))->describe($indent . '    ')];
            }
        }
        return $lines;
    }

    /**
     * @param array<string, mixed> $spec
     */
    private static function typeLabel(array $spec): string
    {
        $type = (string) ($spec['type'] ?? '?');
        $label = match ($type) {
            'enum' => 'one of ' . implode('|', array_map('strval', is_array($spec['values'] ?? null) ? $spec['values'] : [])),
            'list' => 'list of ' . (is_array($spec['of'] ?? null) ? (string) ($spec['of']['type'] ?? 'text') : 'text')
                . (isset($spec['min']) || isset($spec['max']) ? sprintf(' (%s–%s)', $spec['min'] ?? 0, $spec['max'] ?? '∞') : ''),
            'text' => 'text' . (isset($spec['maxLength']) ? sprintf(' ≤%d', $spec['maxLength']) : ''),
            default => $type,
        };
        if (($spec['required'] ?? false) === true) {
            $label .= ', required';
        }
        if (array_key_exists('default', $spec)) {
            $label .= ', default ' . json_encode($spec['default'], JSON_UNESCAPED_UNICODE);
        }
        return $label;
    }
}
