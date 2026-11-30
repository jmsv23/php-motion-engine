<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Timing;

use JmFenixDev\MotionComposition\Scene;

/**
 * Where one scene sits in the video (all times in seconds from the video start).
 *
 * start..next is the scene's own window; the next scene starts at `next`.
 * start..end is how long it stays on screen (next + overlap, for transitions).
 */
final class SceneTiming
{
    /**
     * @param array<string, float> $cues Cue name => estimated time of the cue word.
     * @param list<TimedWord> $words Narration words with estimated times.
     */
    public function __construct(
        public readonly Scene $scene,
        public readonly int $index,
        public readonly float $start,
        public readonly float $next,
        public readonly float $end,
        public readonly ?float $voiceStart,
        public readonly ?float $voiceEnd,
        public readonly array $cues,
        public readonly array $words,
    ) {
    }
}
