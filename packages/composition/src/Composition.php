<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

/**
 * A validated composition: the page to render, its scenes, audio and captions.
 *
 * All file paths are absolute. Build one with CompositionLoader.
 */
final class Composition
{
    /**
     * @param string $page Absolute path of the page: a bundle directory or an HTML file.
     * @param list<Scene> $scenes
     * @param list<string> $lintIgnore Glob patterns (relative to the bundle) the linter skips.
     */
    public function __construct(
        public readonly string $page,
        public readonly int $width,
        public readonly int $height,
        public readonly int $fps,
        public readonly TimingSettings $timing,
        public readonly array $scenes,
        public readonly ?Music $music,
        public readonly CaptionSettings $captions,
        public readonly array $lintIgnore,
    ) {
    }
}
