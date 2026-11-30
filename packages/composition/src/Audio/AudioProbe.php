<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Audio;

/**
 * Measures audio file lengths.
 */
interface AudioProbe
{
    /**
     * @return float Duration in seconds.
     *
     * @throws \JmFenixDev\MotionEngine\Exception\RenderException When the file can't be read.
     */
    public function duration(string $path): float;
}
