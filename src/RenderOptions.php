<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine;

/**
 * Settings for one render. Immutable; use the with*() methods to change one.
 */
final class RenderOptions
{
    /**
     * @param int $width Frame width in pixels.
     * @param int $height Frame height in pixels.
     * @param int $fps Frames per second of the output video.
     * @param float|null $duration Seconds to render; null reads window.__mg.duration.
     * @param string|null $audioPath Audio file muxed under the video, or null for silent.
     * @param int $jpegQuality Quality of the captured frames (1-100).
     * @param int $crf x264 constant rate factor (lower is better quality).
     * @param string $preset x264 preset.
     * @param string $chromeBinary Chrome/Chromium executable.
     * @param string $ffmpegBinary ffmpeg executable.
     * @param int $readyTimeoutMs Max wait for the page to expose window.__mg and load fonts/images.
     * @param bool $waitAnimationFrame Wait one requestAnimationFrame after each seek
     *   (needed only when the page paints on rAF, e.g. canvas/WebGL; costs ~16 ms/frame).
     * @param (\Closure(int, int): void)|null $onProgress Called after each frame with (frame, total).
     * @param int $workers Chrome processes capturing in parallel (1 = in-process, no workers).
     */
    public function __construct(
        public readonly int $width = 1920,
        public readonly int $height = 1080,
        public readonly int $fps = 30,
        public readonly ?float $duration = null,
        public readonly ?string $audioPath = null,
        public readonly int $jpegQuality = 92,
        public readonly int $crf = 20,
        public readonly string $preset = 'medium',
        public readonly string $chromeBinary = 'chromium',
        public readonly string $ffmpegBinary = 'ffmpeg',
        public readonly int $readyTimeoutMs = 15000,
        public readonly bool $waitAnimationFrame = false,
        public readonly ?\Closure $onProgress = null,
        public readonly int $workers = 1,
    ) {
        if ($width < 2 || $height < 2 || $width % 2 !== 0 || $height % 2 !== 0) {
            throw new \InvalidArgumentException('Width and height must be even numbers of at least 2 (yuv420p).');
        }
        if ($fps < 1 || $fps > 120) {
            throw new \InvalidArgumentException('fps must be between 1 and 120.');
        }
        if ($duration !== null && $duration <= 0) {
            throw new \InvalidArgumentException('duration must be positive.');
        }
        if ($workers < 1 || $workers > 64) {
            throw new \InvalidArgumentException('workers must be between 1 and 64.');
        }
        if ($jpegQuality < 1 || $jpegQuality > 100) {
            throw new \InvalidArgumentException('jpegQuality must be between 1 and 100.');
        }
    }

    /**
     * A progress callback that prints "frame n/N (p%)" to a terminal stream:
     * one updating line on a TTY, a line every 10% otherwise (logs, CI).
     *
     * @param resource $stream
     * @return \Closure(int, int): void
     */
    public static function cliProgress($stream): \Closure
    {
        $isTty = function_exists('posix_isatty') && @posix_isatty($stream);
        $lastPercent = -1;
        return static function (int $frame, int $total) use ($stream, $isTty, &$lastPercent): void {
            $percent = intdiv($frame * 100, $total);
            if ($percent === $lastPercent && $frame !== $total) {
                return;
            }
            $lastPercent = $percent;
            $line = sprintf('frame %d/%d (%d%%)', $frame, $total, $percent);
            if ($isTty) {
                fwrite($stream, "\r" . $line . ($frame === $total ? "\n" : ''));
            } elseif ($percent % 10 === 0) {
                fwrite($stream, $line . "\n");
            }
        };
    }

    /**
     * Returns a copy with the given named properties replaced.
     *
     * @param array<string, mixed> $changes
     */
    public function with(array $changes): self
    {
        $values = get_object_vars($this);
        foreach ($changes as $name => $value) {
            if (!array_key_exists($name, $values)) {
                throw new \InvalidArgumentException(sprintf('Unknown render option "%s".', $name));
            }
            $values[$name] = $value;
        }
        return new self(...$values);
    }
}
