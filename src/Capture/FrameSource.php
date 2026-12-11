<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Capture;

/**
 * Produces still frames of a seekable page.
 */
interface FrameSource
{
    /**
     * Loads the page and waits until it is ready to seek.
     *
     * @return float The duration the page declares in window.__mg.duration, in seconds.
     */
    public function open(string $url): float;

    /**
     * Seeks the page to $seconds and returns the frame as JPEG bytes.
     */
    public function frameAt(float $seconds): string;

    /**
     * Yields the frames for $times in order, as JPEG bytes.
     *
     * Implementations may capture ahead (in parallel) since they know the
     * whole schedule; the yielded order always matches $times.
     *
     * @param list<float> $times Seconds.
     * @return \Generator<int, string>
     */
    public function frames(array $times): \Generator;

    /**
     * Releases the browser. Safe to call more than once.
     */
    public function close(): void;
}
