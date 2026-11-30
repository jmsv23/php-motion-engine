<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

/**
 * One scene of a composition.
 *
 * The engine only times scenes; what a scene shows is up to the page, which
 * receives the type and fields untouched.
 */
final class Scene
{
    /**
     * @param string $id Unique within the composition.
     * @param string|null $type Free-form scene type for the page.
     * @param string|null $narration Narration text (captions and cue times come from it).
     * @param string|null $audio Absolute path of the narration clip for this scene.
     * @param float|null $duration Minimum scene length in seconds (required without audio).
     * @param array<string, string> $cues Cue name => word or phrase of the narration.
     * @param array<string, mixed> $fields Passed to the page as-is.
     */
    public function __construct(
        public readonly string $id,
        public readonly ?string $type = null,
        public readonly ?string $narration = null,
        public readonly ?string $audio = null,
        public readonly ?float $duration = null,
        public readonly array $cues = [],
        public readonly array $fields = [],
    ) {
    }
}
