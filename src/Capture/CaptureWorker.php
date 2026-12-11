<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Capture;

use JmFenixDev\MotionEngine\RenderOptions;

/**
 * The child side of ParallelFrameSource (`motion worker`).
 *
 * Line protocol over stdin/stdout:
 *   in:  {"url": ..., "options": {...}}   out: READY <duration> | ERROR <message>
 *   in:  <seconds>                         out: FRAME <bytes>\n<jpeg> | ERROR <message>
 *   in:  QUIT (or EOF)                     exits
 *
 * @internal
 */
final class CaptureWorker
{
    private const OPTION_KEYS = ['width', 'height', 'jpegQuality', 'chromeBinary', 'readyTimeoutMs', 'waitAnimationFrame'];

    /**
     * The RenderOptions a worker needs, as plain values.
     *
     * @return array<string, mixed>
     */
    public static function exportOptions(RenderOptions $options): array
    {
        $values = get_object_vars($options);
        return array_intersect_key($values, array_flip(self::OPTION_KEYS));
    }

    /**
     * @param resource $in
     * @param resource $out
     * @return int Exit code.
     */
    public static function run($in, $out): int
    {
        $init = fgets($in);
        if ($init === false) {
            return 0;
        }
        $source = null;
        try {
            $data = json_decode($init, true, 8, JSON_THROW_ON_ERROR);
            $options = array_intersect_key((array) ($data['options'] ?? []), array_flip(self::OPTION_KEYS));
            $source = new ChromeFrameSource((new RenderOptions())->with($options));
            $duration = $source->open((string) ($data['url'] ?? ''));
            self::write($out, 'READY ' . json_encode($duration) . "\n");
        } catch (\Throwable $e) {
            self::write($out, 'ERROR ' . self::oneLine($e->getMessage()) . "\n");
            $source?->close();
            return 1;
        }

        while (($line = fgets($in)) !== false) {
            $line = trim($line);
            if ($line === 'QUIT') {
                break;
            }
            try {
                $jpeg = $source->frameAt((float) $line);
                self::write($out, 'FRAME ' . strlen($jpeg) . "\n" . $jpeg);
            } catch (\Throwable $e) {
                self::write($out, 'ERROR ' . self::oneLine($e->getMessage()) . "\n");
            }
        }
        $source->close();
        return 0;
    }

    /**
     * @param resource $out
     */
    private static function write($out, string $data): void
    {
        $length = strlen($data);
        for ($written = 0; $written < $length;) {
            $n = fwrite($out, substr($data, $written));
            if ($n === false || $n === 0) {
                throw new \RuntimeException('parent closed the pipe');
            }
            $written += $n;
        }
        fflush($out);
    }

    private static function oneLine(string $message): string
    {
        return str_replace(["\r", "\n"], ' ', $message);
    }
}
