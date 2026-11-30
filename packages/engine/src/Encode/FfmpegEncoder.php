<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Encode;

use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionEngine\RenderOptions;

/**
 * Streams JPEG frames into ffmpeg's stdin and writes an H.264/AAC MP4.
 *
 * Frames never touch the disk. ffmpeg's log goes to a temp file so a full
 * stderr pipe can never block the frame writes.
 */
final class FfmpegEncoder
{
    /** @var resource|null */
    private $process = null;

    /** @var resource|null */
    private $stdin = null;

    private ?string $logPath = null;

    private string $outputPath = '';

    public function __construct(private readonly RenderOptions $options)
    {
    }

    /**
     * Builds the ffmpeg argument list (exposed for tests and debugging).
     *
     * @return list<string>
     */
    public function command(string $outputPath, float $duration): array
    {
        $o = $this->options;
        $cmd = [
            $o->ffmpegBinary, '-hide_banner', '-loglevel', 'error', '-nostdin', '-y',
            '-f', 'image2pipe', '-framerate', (string) $o->fps, '-c:v', 'mjpeg', '-i', 'pipe:0',
        ];
        if ($o->audioPath !== null) {
            array_push($cmd, '-i', $o->audioPath, '-map', '0:v:0', '-map', '1:a:0');
        }
        // Chrome's JPEGs are full-range BT.601; players expect limited-range
        // BT.709 for HD, so convert and tag it (otherwise ffmpeg keeps yuvj420p).
        array_push(
            $cmd,
            '-vf', 'scale=in_range=pc:out_range=tv:in_color_matrix=bt601:out_color_matrix=bt709,format=yuv420p',
            '-c:v', 'libx264', '-preset', $o->preset, '-crf', (string) $o->crf,
            '-pix_fmt', 'yuv420p', '-r', (string) $o->fps,
            '-colorspace', 'bt709', '-color_primaries', 'bt709', '-color_trc', 'bt709', '-color_range', 'tv',
        );
        if ($o->audioPath !== null) {
            array_push($cmd, '-c:a', 'aac', '-b:a', '192k');
        }
        array_push($cmd, '-t', sprintf('%.6F', $duration), '-movflags', '+faststart', $outputPath);
        return $cmd;
    }

    public function start(string $outputPath, float $duration): void
    {
        if ($this->process !== null) {
            throw new RenderException('Encoder already started.');
        }
        if ($this->options->audioPath !== null && !is_readable($this->options->audioPath)) {
            throw new RenderException(sprintf('Audio file not readable: %s', $this->options->audioPath));
        }

        $this->outputPath = $outputPath;
        $this->logPath = tempnam(sys_get_temp_dir(), 'motion-ffmpeg-') ?: null;
        if ($this->logPath === null) {
            throw new RenderException('Could not create the ffmpeg log file.');
        }

        $pipes = [];
        $process = proc_open(
            $this->command($outputPath, $duration),
            [0 => ['pipe', 'r'], 1 => ['file', $this->logPath, 'a'], 2 => ['file', $this->logPath, 'a']],
            $pipes,
        );
        if (!is_resource($process)) {
            throw new RenderException(sprintf('Could not start %s.', $this->options->ffmpegBinary));
        }
        $this->process = $process;
        $this->stdin = $pipes[0];
    }

    public function write(string $jpeg): void
    {
        if ($this->stdin === null) {
            throw new RenderException('Encoder is not started.');
        }
        $length = strlen($jpeg);
        $written = 0;
        while ($written < $length) {
            $n = @fwrite($this->stdin, $written === 0 ? $jpeg : substr($jpeg, $written));
            if ($n === false || $n === 0) {
                $this->abort();
                throw new RenderException('ffmpeg stopped accepting frames: ' . $this->log());
            }
            $written += $n;
        }
    }

    /**
     * Closes stdin, waits for ffmpeg, and throws if it failed.
     */
    public function finish(): void
    {
        if ($this->process === null || $this->stdin === null) {
            throw new RenderException('Encoder is not started.');
        }
        fclose($this->stdin);
        $this->stdin = null;
        $code = proc_close($this->process);
        $this->process = null;

        $log = $this->log();
        $this->removeLog();
        if ($code !== 0) {
            throw new RenderException(sprintf('ffmpeg exited with code %d: %s', $code, $log));
        }
        if (!is_file($this->outputPath) || filesize($this->outputPath) === 0) {
            throw new RenderException('ffmpeg produced no output file. ' . $log);
        }
    }

    /**
     * Stops ffmpeg without caring about the result. Safe to call any time.
     */
    public function abort(): void
    {
        if ($this->stdin !== null) {
            @fclose($this->stdin);
            $this->stdin = null;
        }
        if ($this->process !== null) {
            @proc_terminate($this->process);
            @proc_close($this->process);
            $this->process = null;
        }
        $this->removeLog();
    }

    private function log(): string
    {
        $log = $this->logPath !== null ? (string) @file_get_contents($this->logPath) : '';
        return trim($log) === '' ? '(no ffmpeg output)' : trim($log);
    }

    private function removeLog(): void
    {
        if ($this->logPath !== null) {
            @unlink($this->logPath);
            $this->logPath = null;
        }
    }
}
