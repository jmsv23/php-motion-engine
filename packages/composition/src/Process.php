<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

use JmFenixDev\MotionEngine\Exception\RenderException;

/**
 * Runs a short external command (ffprobe, an ffmpeg mix) and returns stdout.
 *
 * @internal
 */
final class Process
{
    /**
     * @param list<string> $command
     * @param string $label Name used in error messages.
     */
    public static function run(array $command, string $label): string
    {
        $pipes = [];
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($process)) {
            throw new RenderException(sprintf('Could not start %s (%s).', $label, $command[0]));
        }
        // Drain both pipes together so neither can fill up and block the child.
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $stdout = '';
        $stderr = '';
        while (!feof($pipes[1]) || !feof($pipes[2])) {
            $read = array_filter([$pipes[1], $pipes[2]], static fn ($p): bool => !feof($p));
            $write = $except = null;
            if (@stream_select($read, $write, $except, 1) === false) {
                break;
            }
            foreach ($read as $pipe) {
                $chunk = (string) fread($pipe, 65536);
                if ($pipe === $pipes[1]) {
                    $stdout .= $chunk;
                } else {
                    $stderr .= $chunk;
                }
            }
        }
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);
        if ($code !== 0) {
            $message = trim($stderr) !== '' ? trim($stderr) : 'no error output';
            throw new RenderException(sprintf('%s exited with code %d: %s', $label, $code, $message));
        }
        return $stdout;
    }
}
