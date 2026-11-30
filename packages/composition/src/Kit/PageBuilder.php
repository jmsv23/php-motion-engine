<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Kit;

use JmFenixDev\MotionComposition\Bundle\BundleBuilder;
use JmFenixDev\MotionComposition\Timing\Timeline;
use JmFenixDev\MotionEngine\Exception\RenderException;

/**
 * Generates the page of a kit composition: each scene's template rendered
 * with its fields and timing, the theme's tokens, fonts and stylesheet, the
 * scene factories and the kit runtime. BundleBuilder then adds mg-data.js.
 *
 *   index.html          sections, one per scene (times baked into attributes)
 *   kit/                runtime, base CSS, GSAP
 *   scenes/<type>.js    factories (and <type>.css styles) of the scene types in use
 *   assets/             fonts, theme CSS, logo and images, renamed by content hash
 */
final class PageBuilder
{
    /** @var array<string, string> source path => URL in the page */
    private array $assets = [];

    private string $dir = '';

    /**
     * @param string $dir Target directory (created; must not exist or be empty).
     * @return string The page directory.
     */
    public function build(Timeline $timeline, string $dir): string
    {
        $c = $timeline->composition;
        $kit = $c->kit ?? throw new RenderException('The composition has no theme or template; it renders its own page.');
        if (file_exists($dir) && (scandir($dir) ?: []) !== ['.', '..']) {
            throw new RenderException(sprintf('Page directory already exists and is not empty: %s', $dir));
        }
        $this->dir = rtrim($dir, '/');
        $this->assets = [];
        self::mkdir($this->dir . '/kit/lib');
        self::mkdir($this->dir . '/scenes');
        self::mkdir($this->dir . '/assets');

        $res = Kit::resourcesDir();
        foreach (['runtime.js', 'motionkit.js', 'kit.css', 'lib/gsap.min.js'] as $file) {
            self::copy($res . '/' . $file, $this->dir . '/kit/' . $file);
        }

        $asset = $this->asset(...);
        $sections = [];
        $scripts = [];
        $styles = [];
        foreach ($timeline->scenes as $s) {
            $scene = $s->scene;
            $type = $kit->scenes->get((string) $scene->type);
            $ground = $scene->ground ?? $type->ground;
            $x = new SceneContext($s, $kit, $scene->fields, $ground, $asset);
            $html = self::renderTemplate($type->template, $x);
            $sections[] = sprintf(
                "<section class=\"kit-scene g-%s\" id=\"scene-%s\" data-type=\"%s\" data-s=\"%s\" data-next=\"%s\" data-end=\"%s\" data-tin=\"%s\" style=\"z-index:%d\">\n<div class=\"stage\">%s</div>\n</section>",
                $x->e($ground),
                $x->e($scene->id),
                $x->e($type->name),
                round($s->start, 3),
                round($s->next, 3),
                round($s->end, 3),
                $x->e($scene->transition ?? $kit->theme->transitionFor($s->index)),
                $s->index + 1,
                rtrim($html),
            );
            if ($type->script !== null && !isset($scripts[$type->name])) {
                self::copy($type->script, $this->dir . '/scenes/' . $type->name . '.js');
                $scripts[$type->name] = 'scenes/' . $type->name . '.js';
            }
            if ($type->style !== null && !isset($styles[$type->name])) {
                self::copy($type->style, $this->dir . '/scenes/' . $type->name . '.css');
                $styles[$type->name] = 'scenes/' . $type->name . '.css';
            }
        }

        $theme = $kit->theme;
        $fontFaces = '';
        foreach ($theme->fonts as $f) {
            $fontFaces .= sprintf(
                "@font-face{font-family:\"%s\";font-weight:%d;font-style:%s;font-display:block;src:url(\"%s\")}\n",
                addcslashes($f['family'], '"\\'),
                $f['weight'],
                $f['style'],
                $this->asset($f['file']),
            );
        }
        $sceneCss = implode("\n", array_map(static fn (string $href): string => sprintf('<link rel="stylesheet" href="%s">', $href), $styles));
        $themeCss = $theme->css !== null ? sprintf('<link rel="stylesheet" href="%s">', $this->asset($theme->css)) : '';
        $scriptTags = implode("\n", array_map(static fn (string $src): string => sprintf('<script src="%s"></script>', $src), $scripts));

        $html = <<<HTML
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>{$this->esc($kit->template !== null ? $kit->template->label : $theme->name)}</title>
<script src="mg-data.js"></script>
<style>
{$fontFaces}{$theme->tokensCss()}html,body,#root{width:{$c->width}px;height:{$c->height}px}
</style>
<link rel="stylesheet" href="kit/kit.css">
{$sceneCss}
{$themeCss}
</head>
<body>
<div id="root" data-motion="{$this->esc($theme->motion)}">
{$this->join($sections)}
</div>
<script src="kit/lib/gsap.min.js"></script>
<script src="kit/motionkit.js"></script>
{$scriptTags}
<script src="kit/runtime.js"></script>
</body>
</html>

HTML;
        if (@file_put_contents($this->dir . '/index.html', $html) === false) {
            throw new RenderException(sprintf('Could not write %s/index.html', $this->dir));
        }
        return $this->dir;
    }

    /**
     * Copies a file into assets/ once (named by content hash) and returns its URL.
     */
    private function asset(string $path): string
    {
        if (isset($this->assets[$path])) {
            return $this->assets[$path];
        }
        $hash = substr((string) hash_file('sha1', $path), 0, 10);
        $name = $hash . '-' . preg_replace('/[^A-Za-z0-9._-]/', '_', basename($path));
        self::copy($path, $this->dir . '/assets/' . $name);
        return $this->assets[$path] = 'assets/' . $name;
    }

    private static function renderTemplate(string $file, SceneContext $x): string
    {
        $level = ob_get_level();
        ob_start();
        try {
            (static function (string $__file, SceneContext $x): void {
                include $__file;
            })($file, $x);
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw new RenderException(sprintf('Scene template %s failed for scene "%s": %s', $file, $x->timing->scene->id, $e->getMessage()), 0, $e);
        }
    }

    /**
     * @param list<string> $parts
     */
    private function join(array $parts): string
    {
        return implode("\n", $parts);
    }

    private function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function mkdir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0777, true)) {
            throw new RenderException(sprintf('Could not create %s', $dir));
        }
    }

    private static function copy(string $from, string $to): void
    {
        if (!@copy($from, $to)) {
            throw new RenderException(sprintf('Could not copy %s', $from));
        }
    }

    /**
     * Builds the page in a temp directory (for callers that bundle it next).
     */
    public static function tempPage(Timeline $timeline): string
    {
        $dir = BundleBuilder::tempDir('motion-page-');
        return (new self())->build($timeline, $dir);
    }
}
