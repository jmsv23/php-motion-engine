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

    /**
     * Two-line human summary for CLIs and logs.
     */
    public function summary(): string
    {
        return sprintf(
            "%s\n  %d frames, %.3fs of video in %.1fs (%.1f frames/s; capture %.1fs, encoder writes %.1fs)",
            $this->outputPath,
            $this->frames,
            $this->duration,
            $this->elapsedSeconds,
            $this->framesPerSecond(),
            $this->captureSeconds,
            $this->encodeWriteSeconds,
        );
    }
}
