<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Audio;

use JmFenixDev\MotionComposition\Process;
use JmFenixDev\MotionComposition\Timing\Timeline;

/**
 * Mixes the soundtrack: each scene's narration clip at its voice start, plus
 * an optional music bed, into one 48 kHz stereo WAV exactly as long as the video.
 *
 * The bed is looped to cover the video, normalised to VOICE_LUFS + gain,
 * faded in and out, and (with duck) compressed by the narration through
 * sidechaincompress, about 18 dB of reduction while someone speaks. Narration
 * clips are expected to be loudness-normalised already (around VOICE_LUFS).
 */
final class AudioMixer
{
    /** Loudness the narration is assumed to have; the music gain is relative to it. */
    public const VOICE_LUFS = -16.0;

    private const FORMAT = 'aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo';

    public function __construct(private readonly string $ffmpegBinary = 'ffmpeg')
    {
    }

    /**
     * Writes the mix to $wavPath.
     *
     * @return bool False when the composition has neither narration nor music
     *   (nothing is written; the video is silent).
     */
    public function mix(Timeline $timeline, string $wavPath): bool
    {
        $command = $this->command($timeline, $wavPath);
        if ($command === null) {
            return false;
        }
        Process::run($command, 'ffmpeg (audio mix)');
        return true;
    }

    /**
     * Builds the ffmpeg command, or null when there is nothing to mix.
     *
     * @return list<string>|null
     */
    public function command(Timeline $timeline, string $wavPath): ?array
    {
        $total = self::num($timeline->duration);
        $inputs = [];
        $filters = [];
        $voices = [];
        foreach ($timeline->scenes as $scene) {
            if ($scene->scene->audio === null || $scene->voiceStart === null) {
                continue;
            }
            $k = count($inputs) / 2;
            array_push($inputs, '-i', $scene->scene->audio);
            $delay = (int) round($scene->voiceStart * 1000);
            $filters[] = sprintf('[%d:a]%s,adelay=delays=%d:all=1[v%d]', $k, self::FORMAT, $delay, $k);
            $voices[] = sprintf('[v%d]', $k);
        }

        $music = $timeline->composition->music;
        if ($voices === [] && $music === null) {
            return null;
        }

        if ($voices !== []) {
            $filters[] = count($voices) === 1
                ? $voices[0] . 'anull[vmix]'
                : implode('', $voices) . sprintf('amix=inputs=%d:normalize=0:duration=longest[vmix]', count($voices));
            $filters[] = sprintf('[vmix]apad=whole_dur=%s,atrim=0:%s[voice]', $total, $total);
        }

        if ($music !== null) {
            $m = count($inputs) / 2;
            // -stream_loop -1 repeats the file; atrim makes the stream finite again.
            array_push($inputs, '-stream_loop', '-1', '-i', $music->file);
            $fadeOutStart = max(0.0, $timeline->duration - $music->fadeOut);
            $filters[] = sprintf(
                '[%d:a]atrim=0:%s,asetpts=N/SR/TB,%s,loudnorm=I=%s:TP=-3:LRA=11,%s,afade=t=in:d=%s,afade=t=out:st=%s:d=%s[bed]',
                $m,
                $total,
                self::FORMAT,
                self::num(self::VOICE_LUFS + $music->gain),
                self::FORMAT,
                self::num($music->fadeIn),
                self::num($fadeOutStart),
                self::num($music->fadeOut),
            );
        }

        if ($voices !== [] && $music !== null) {
            if ($music->duck) {
                $filters[] = '[voice]asplit=2[vo][sc]';
                $filters[] = '[bed][sc]sidechaincompress=threshold=0.03:ratio=4:attack=60:release=600:makeup=1[ducked]';
                $filters[] = '[vo][ducked]amix=inputs=2:normalize=0:duration=first[pre]';
            } else {
                $filters[] = '[voice][bed]amix=inputs=2:normalize=0:duration=first[pre]';
            }
        } else {
            $filters[] = ($voices !== [] ? '[voice]' : '[bed]') . 'anull[pre]';
        }
        // Keep summed peaks below 0 dBFS (-1 dB ceiling); latency=1 removes the
        // limiter's look-ahead delay. The filters drop a few ms at the end, so
        // pad back to the exact video length.
        $filters[] = sprintf(
            '[pre]alimiter=limit=0.89:level=false:latency=1,%s,asetpts=N/SR/TB,apad=whole_dur=%s,atrim=0:%s[out]',
            self::FORMAT,
            $total,
            $total,
        );

        return [
            $this->ffmpegBinary, '-hide_banner', '-loglevel', 'error', '-nostdin', '-y',
            ...$inputs,
            '-filter_complex', implode(';', $filters),
            '-map', '[out]', '-t', $total, '-c:a', 'pcm_s16le', '-ar', '48000', '-ac', '2',
            $wavPath,
        ];
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }
}
