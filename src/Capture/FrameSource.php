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
     * Releases the browser. Safe to call more than once.
     */
    public function close(): void;
}
