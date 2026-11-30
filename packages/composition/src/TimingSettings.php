<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

/**
 * How scene windows are built around their narration clips (seconds).
 *
 *   |-lead-|---- narration clip ----|-gap-|  next scene starts here
 *                                          |-overlap-|  old scene still visible
 */
final class TimingSettings
{
    /**
     * @param float $lead Silence between a scene's start and its narration (lets the transition land).
     * @param float $gap Silence after the narration before the next scene starts.
     * @param float $overlap How long a scene stays visible under the next one, for transitions.
     * @param float $tail Hold after the last scene's window.
     * @param float $minScene Shortest allowed scene window.
     */
    public function __construct(
        public readonly float $lead = 0.3,
        public readonly float $gap = 0.4,
        public readonly float $overlap = 0.5,
        public readonly float $tail = 1.0,
        public readonly float $minScene = 1.5,
    ) {
    }
}
