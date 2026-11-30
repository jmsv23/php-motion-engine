<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Timing;

/**
 * A narration word with its estimated time in the video (seconds).
 */
final class TimedWord
{
    public function __construct(
        public readonly string $text,
        public readonly string $norm,
        public readonly float $start,
        public readonly float $end,
    ) {
    }
}
