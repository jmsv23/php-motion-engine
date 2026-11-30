<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Exception;

use JmFenixDev\MotionEngine\Exception\RenderException;

/**
 * The page contains things that animate on their own clock (see BundleLinter).
 */
final class LintException extends RenderException
{
    /**
     * @param list<string> $problems
     */
    public function __construct(public readonly array $problems)
    {
        parent::__construct("The page animates outside seek(t):\n  - " . implode("\n  - ", $problems));
    }
}
