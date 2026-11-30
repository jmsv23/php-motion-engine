<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Audio;

use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionComposition\Process;

/**
 * Reads audio durations with ffprobe (first audio stream, falling back to the container).
 */
final class FfprobeAudioProbe implements AudioProbe
{
    /** @var array<string, float> */
    private array $cache = [];

    public function __construct(private readonly string $ffprobeBinary = 'ffprobe')
    {
    }

    public function duration(string $path): float
    {
        if (isset($this->cache[$path])) {
            return $this->cache[$path];
        }
        if (!is_readable($path)) {
            throw new RenderException(sprintf('Audio file not readable: %s', $path));
        }
        $out = Process::run([
            $this->ffprobeBinary, '-v', 'error', '-select_streams', 'a:0',
            '-show_entries', 'stream=duration:format=duration', '-of', 'json', $path,
        ], 'ffprobe');
        $info = json_decode($out, true);
        $duration = $info['streams'][0]['duration'] ?? $info['format']['duration'] ?? null;
        if (!is_numeric($duration) || (float) $duration <= 0) {
            throw new RenderException(sprintf('Could not read the duration of %s (no audio stream?).', $path));
        }
        return $this->cache[$path] = (float) $duration;
    }
}
