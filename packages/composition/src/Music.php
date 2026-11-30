<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

/**
 * Background music bed: looped or trimmed to the video, faded, ducked under the voice.
 */
final class Music
{
    /**
     * @param string $file Absolute path of the music file.
     * @param float $gain Loudness of the bed relative to the voice target, in LU (negative = quieter).
     * @param bool $duck Lower the bed further while the narration speaks.
     * @param float $fadeIn Fade-in length in seconds.
     * @param float $fadeOut Fade-out length in seconds, ending at the end of the video.
     */
    public function __construct(
        public readonly string $file,
        public readonly float $gain = -14.0,
        public readonly bool $duck = true,
        public readonly float $fadeIn = 1.5,
        public readonly float $fadeOut = 2.0,
    ) {
    }
}
