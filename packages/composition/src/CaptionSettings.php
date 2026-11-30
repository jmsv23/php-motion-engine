<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

/**
 * WebVTT caption settings.
 */
final class CaptionSettings
{
    public function __construct(
        public readonly bool $enabled = true,
        public readonly int $maxLineChars = 42,
        public readonly int $maxLines = 2,
    ) {
    }
}
