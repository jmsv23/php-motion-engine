<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Exception;

use JmFenixDev\MotionEngine\Exception\RenderException;

/**
 * A composition failed validation. Holds every problem found, not just the first.
 */
final class InvalidCompositionException extends RenderException
{
    /**
     * @param list<string> $errors Each prefixed with the JSON path it concerns.
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct("Invalid composition:\n  - " . implode("\n  - ", $errors));
    }
}
