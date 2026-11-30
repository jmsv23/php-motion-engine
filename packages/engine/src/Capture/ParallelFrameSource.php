<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Capture;

use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionEngine\RenderOptions;

/**
 * Captures with several Chrome processes at once.
 *
 * Each worker is a `motion worker` child process running its own
 * ChromeFrameSource. Frame i goes to worker i % N; every worker always has
 * one request in flight, so N frames are captured concurrently while frames
 * are still yielded strictly in order. Seeking is absolute, so workers don't
 * need neighbouring frames.
 */
final class ParallelFrameSource implements FrameSource
{
    /** @var list<array{process: resource, in: resource, out: resource, log: string}> */
    private array $workers = [];

    public function __construct(private readonly RenderOptions $options)
    {
    }

    public function open(string $url): float
    {
        $this->close();
        $init = json_encode([
            'url' => $url,
            'options' => CaptureWorker::exportOptions($this->options),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";

        try {
            for ($i = 0; $i < $this->options->workers; $i++) {
                $this->workers[] = $this->spawn();
            }
            // All workers start Chrome at the same time; then collect their answers.
            foreach ($this->workers as $w) {
                $this->send($w, $init);
            }
            $duration = null;
            foreach ($this->workers as $i => $w) {
                $line = $this->readLine($w, $i);
                if (!str_starts_with($line, 'READY ')) {
                    throw new RenderException(self::workerError($line));
                }
                $duration ??= (float) substr($line, 6);
            }
        } catch (\Throwable $e) {
            $this->close();
            throw $e instanceof RenderException ? $e : new RenderException($e->getMessage(), 0, $e);
        }
        return (float) $duration;
    }

    public function frameAt(float $seconds): string
    {
        foreach ($this->frames([$seconds]) as $jpeg) {
            return $jpeg;
        }
        throw new RenderException('No frame captured.');
    }

    public function frames(array $times): \Generator
    {
        if ($this->workers === []) {
            throw new RenderException('Frame source is not open.');
        }
        $n = count($this->workers);
        $count = count($times);
        $sent = 0;
        for ($i = 0; $i < $count; $i++) {
            // Keep one request in flight per worker.
            for (; $sent < $count && $sent < $i + $n; $sent++) {
                $this->send($this->workers[$sent % $n], json_encode($times[$sent], JSON_THROW_ON_ERROR) . "\n");
            }
            yield $i => $this->readFrame($i % $n, $times[$i]);
        }
    }

    public function close(): void
    {
        foreach ($this->workers as $w) {
            @fwrite($w['in'], "QUIT\n");
            @fclose($w['in']);
            @fclose($w['out']);
            // Give the worker a moment to close Chrome cleanly, then make sure it's gone.
            $deadline = microtime(true) + 5;
            while (proc_get_status($w['process'])['running'] && microtime(true) < $deadline) {
                usleep(20000);
            }
            if (proc_get_status($w['process'])['running']) {
                @proc_terminate($w['process'], 9);
            }
            @proc_close($w['process']);
            @unlink($w['log']);
        }
        $this->workers = [];
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * @return array{process: resource, in: resource, out: resource, log: string}
     */
    private function spawn(): array
    {
        $log = tempnam(sys_get_temp_dir(), 'motion-worker-');
        if ($log === false) {
            throw new RenderException('Could not create a worker log file.');
        }
        $env = getenv();
        $autoload = self::autoloader();
        if ($autoload !== null) {
            $env['MOTION_AUTOLOAD'] = $autoload;
        }
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, dirname(__DIR__, 2) . '/bin/motion', 'worker'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', $log, 'a']],
            $pipes,
            null,
            $env,
        );
        if (!is_resource($process)) {
            @unlink($log);
            throw new RenderException('Could not start a capture worker.');
        }
        return ['process' => $process, 'in' => $pipes[0], 'out' => $pipes[1], 'log' => $log];
    }

    /**
     * @param array{process: resource, in: resource, out: resource, log: string} $w
     */
    private function send(array $w, string $line): void
    {
        if (@fwrite($w['in'], $line) !== strlen($line)) {
            throw new RenderException('A capture worker stopped: ' . self::log($w));
        }
    }

    private function readFrame(int $index, float $seconds): string
    {
        $w = $this->workers[$index];
        $line = $this->readLine($w, $index);
        if (!str_starts_with($line, 'FRAME ')) {
            throw new RenderException(sprintf('Frame at %.3fs failed: %s', $seconds, self::workerError($line)));
        }
        $length = (int) substr($line, 6);
        $jpeg = '';
        while (strlen($jpeg) < $length) {
            $chunk = fread($w['out'], max(1, $length - strlen($jpeg)));
            if ($chunk === false || ($chunk === '' && feof($w['out']))) {
                throw new RenderException(sprintf('Capture worker %d died mid-frame: %s', $index, self::log($w)));
            }
            $jpeg .= $chunk;
        }
        return $jpeg;
    }

    /**
     * @param array{process: resource, in: resource, out: resource, log: string} $w
     */
    private function readLine(array $w, int $index): string
    {
        $line = fgets($w['out']);
        if ($line === false) {
            throw new RenderException(sprintf('Capture worker %d exited: %s', $index, self::log($w)));
        }
        return rtrim($line, "\n");
    }

    private static function workerError(string $line): string
    {
        return str_starts_with($line, 'ERROR ') ? substr($line, 6) : 'unexpected worker reply: ' . substr($line, 0, 200);
    }

    /**
     * @param array{process: resource, in: resource, out: resource, log: string} $w
     */
    private static function log(array $w): string
    {
        $log = trim((string) @file_get_contents($w['log']));
        return $log !== '' ? $log : '(no worker output)';
    }

    /**
     * The Composer autoloader this process uses, so workers load the same classes.
     */
    private static function autoloader(): ?string
    {
        if (!class_exists(\Composer\Autoload\ClassLoader::class, false)) {
            return null;
        }
        $file = (new \ReflectionClass(\Composer\Autoload\ClassLoader::class))->getFileName();
        $autoload = $file !== false ? dirname($file, 2) . '/autoload.php' : null;
        return $autoload !== null && is_file($autoload) ? $autoload : null;
    }
}
