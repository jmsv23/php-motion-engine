<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;

/**
 * The scene types available to a composition: the kit's own
 * (chapter, say, steps, bignum, takeaway, logo) plus any extra directories,
 * where a type with the same name replaces the kit's.
 */
final class SceneLibrary
{
    /** @var array<string, string> name => directory */
    private array $dirs = [];

    /** @var array<string, SceneType> */
    private array $loaded = [];

    /**
     * @param list<string> $roots Directories whose subdirectories are scene types; later ones win.
     */
    public function __construct(array $roots)
    {
        foreach ($roots as $root) {
            foreach (glob(rtrim($root, '/') . '/*/scene.json') ?: [] as $file) {
                $this->dirs[basename(dirname($file))] = dirname($file);
            }
        }
        ksort($this->dirs);
    }

    public static function kitDir(): string
    {
        return dirname(__DIR__, 2) . '/resources/kit/scenes';
    }

    /**
     * @param list<string> $extra
     */
    public static function with(array $extra): self
    {
        return new self([self::kitDir(), ...$extra]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->dirs);
    }

    public function has(string $name): bool
    {
        return isset($this->dirs[$name]);
    }

    public function get(string $name): SceneType
    {
        if (!isset($this->dirs[$name])) {
            throw new InvalidCompositionException([sprintf('unknown scene type "%s" (available: %s)', $name, implode(', ', $this->names()))]);
        }
        return $this->loaded[$name] ??= SceneType::load($this->dirs[$name]);
    }
}
