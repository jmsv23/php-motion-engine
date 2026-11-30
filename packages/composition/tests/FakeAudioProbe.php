<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests;

use JmFenixDev\MotionComposition\Audio\AudioProbe;

/**
 * Returns preset durations by file name.
 */
final class FakeAudioProbe implements AudioProbe
{
    /**
     * @param array<string, float> $durations basename => seconds
     */
    public function __construct(private readonly array $durations)
    {
    }

    public function duration(string $path): float
    {
        return $this->durations[basename($path)] ?? throw new \LogicException('No fake duration for ' . $path);
    }
}
