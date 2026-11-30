<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

use JmFenixDev\MotionComposition\Timing\Timeline;
use JmFenixDev\MotionEngine\RenderResult;

/**
 * What a composition render produced.
 */
final class CompositionResult
{
    /**
     * @param string|null $captionsPath The .vtt file, or null when captions are off or there's no narration.
     * @param string|null $workDir The kept work directory (bundle/, audio.wav), or null when it was deleted.
     */
    public function __construct(
        public readonly Timeline $timeline,
        public readonly RenderResult $render,
        public readonly ?string $captionsPath,
        public readonly ?string $workDir,
        public readonly float $mixSeconds,
        public readonly float $elapsedSeconds,
    ) {
    }
}
