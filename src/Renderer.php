<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine;

use JmFenixDev\MotionEngine\Capture\ChromeFrameSource;
use JmFenixDev\MotionEngine\Capture\FrameSource;
use JmFenixDev\MotionEngine\Capture\ParallelFrameSource;
use JmFenixDev\MotionEngine\Encode\FfmpegEncoder;
use JmFenixDev\MotionEngine\Exception\RenderException;

/**
 * Renders a seekable HTML page to an MP4.
 *
 * For each frame i it seeks the page to i / fps, captures a JPEG and streams
 * it to ffmpeg, so the output is exact no matter how slow capture is.
 */
final class Renderer
{
    /** @var \Closure(RenderOptions): FrameSource */
    private \Closure $frameSourceFactory;

    /**
     * @param (callable(RenderOptions): FrameSource)|null $frameSourceFactory
     *   Builds the frame source; defaults to headless Chrome.
     */
    public function __construct(?callable $frameSourceFactory = null)
    {
        $this->frameSourceFactory = $frameSourceFactory !== null
            ? \Closure::fromCallable($frameSourceFactory)
            : static fn (RenderOptions $o): FrameSource => $o->workers > 1
                ? new ParallelFrameSource($o)
                : new ChromeFrameSource($o);
    }

    /**
     * @param string $page A bundle directory containing index.html, an HTML file, or a URL.
     * @param string $outputPath Where the MP4 is written.
     */
    public function render(string $page, string $outputPath, RenderOptions $options = new RenderOptions()): RenderResult
    {
        $url = self::pageUrl($page);
        $outDir = dirname($outputPath);
        if (!is_dir($outDir) || !is_writable($outDir)) {
            throw new RenderException(sprintf('Output directory is not writable: %s', $outDir));
        }

        $started = microtime(true);
        $source = ($this->frameSourceFactory)($options);
        $encoder = new FfmpegEncoder($options);
        $captureSeconds = 0.0;
        $writeSeconds = 0.0;
        $encoding = false;

        try {
            $declared = $source->open($url);
            $duration = $options->duration ?? $declared;
            $frames = max(1, (int) round($duration * $options->fps));
            // Encode exactly the frames we capture.
            $duration = $frames / $options->fps;

            $encoder->start($outputPath, $duration);
            $encoding = true;
            $times = array_map(static fn (int $i): float => $i / $options->fps, range(0, $frames - 1));
            $t0 = microtime(true);
            foreach ($source->frames($times) as $i => $jpeg) {
                $t1 = microtime(true);
                $encoder->write($jpeg);
                $captureSeconds += $t1 - $t0;
                $t0 = microtime(true);
                $writeSeconds += $t0 - $t1;
                if ($options->onProgress !== null) {
                    ($options->onProgress)($i + 1, $frames);
                }
            }
            $source->close();
            $encoder->finish();
        } catch (\Throwable $e) {
            $source->close();
            $encoder->abort();
            if ($encoding && is_file($outputPath)) {
                // Never leave a truncated video where a finished one is expected.
                @unlink($outputPath);
            }
            throw $e instanceof RenderException ? $e : new RenderException($e->getMessage(), 0, $e);
        }

        return new RenderResult(
            outputPath: $outputPath,
            frames: $frames,
            duration: $duration,
            elapsedSeconds: microtime(true) - $started,
            captureSeconds: $captureSeconds,
            encodeWriteSeconds: $writeSeconds,
        );
    }

    /**
     * Turns a bundle directory or HTML file into a file:// URL; passes URLs through.
     */
    public static function pageUrl(string $page): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $page) === 1) {
            return $page;
        }
        $path = is_dir($page) ? rtrim($page, '/') . '/index.html' : $page;
        $real = realpath($path);
        if ($real === false || !is_file($real)) {
            throw new RenderException(sprintf('Page not found: %s', $path));
        }
        return 'file://' . str_replace('%2F', '/', rawurlencode($real));
    }
}
