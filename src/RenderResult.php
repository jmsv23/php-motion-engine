<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine;

/**
 * What a finished render produced, plus timing for performance tracking.
 */
final class RenderResult
{
    public function __construct(
        public readonly string $outputPath,
        public readonly int $frames,
        public readonly float $duration,
        public readonly float $elapsedSeconds,
        public readonly float $captureSeconds,
        public readonly float $encodeWriteSeconds,
    ) {
    }

    /**
     * Rendered frames per wall-clock second.
     */
    public function framesPerSecond(): float
    {
        return $this->elapsedSeconds > 0 ? $this->frames / $this->elapsedSeconds : 0.0;
    }
}
