<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

/**
 * What a kit composition draws with: the theme, the scene types and the icons.
 * When a composition has a Kit, its page is generated from the scenes instead
 * of being written by hand.
 */
final class Kit
{
    public function __construct(
        public readonly Theme $theme,
        public readonly SceneLibrary $scenes,
        public readonly IconSet $icons,
        public readonly ?VideoTemplate $template = null,
    ) {
    }

    /**
     * @param list<string> $sceneDirs Extra scene type directories (after the theme's).
     */
    public static function forTheme(Theme $theme, array $sceneDirs = [], ?VideoTemplate $template = null): self
    {
        return new self($theme, SceneLibrary::with([...$theme->sceneDirs, ...$sceneDirs]), IconSet::forTheme($theme), $template);
    }

    public static function resourcesDir(): string
    {
        return dirname(__DIR__, 2) . '/resources/kit';
    }
}
