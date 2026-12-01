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
 * sidechaincompress, about 18 dB of reduction while someone speaks.
 *
 * The narration is measured first (integrated loudness of all clips in place)
 * and one fixed gain brings it to VOICE_LUFS, so the bed sits where its gain
 * says whatever level the TTS delivered, and the dynamics of the voice are
 * untouched. Clips already at VOICE_LUFS get (about) no gain.
 */
final class AudioMixer
{
    /** Loudness the narration is brought to; the music gain is relative to it. */
    public const VOICE_LUFS = -16.0;

    /** Largest correction applied to the narration, in dB either way. */
    public const MAX_VOICE_GAIN = 15.0;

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
        $command = $this->command($timeline, $wavPath, $this->voiceGain($timeline));
        if ($command === null) {
            return false;
        }
        Process::run($command, 'ffmpeg (audio mix)');
        return true;
    }

    /**
     * The gain that brings the narration to VOICE_LUFS, in dB (0 without narration).
     */
    public function voiceGain(Timeline $timeline): float
    {
        $command = $this->measureCommand($timeline);
        if ($command === null) {
            return 0.0;
        }
        $loudness = self::lastLoudness(Process::run($command, 'ffmpeg (narration loudness)'));
        return $loudness === null ? 0.0 : self::clampGain(self::VOICE_LUFS - $loudness);
    }

    /**
     * Command printing the narration's running integrated loudness to stdout,
     * or null without narration.
     *
     * @return list<string>|null
     */
    public function measureCommand(Timeline $timeline): ?array
    {
        [$inputs, $filters] = $this->voiceBus($timeline);
        if ($filters === []) {
            return null;
        }
        $filters[] = '[voice]ebur128=metadata=1,ametadata=mode=print:key=lavfi.r128.I:file=-[m]';
        return [
            $this->ffmpegBinary, '-hide_banner', '-loglevel', 'error', '-nostdin',
            ...$inputs,
            '-filter_complex', implode(';', $filters),
            '-map', '[m]', '-f', 'null', '-',
        ];
    }

    /**
     * The last "lavfi.r128.I=" value ffmpeg printed (the whole narration's loudness).
     */
    public static function lastLoudness(string $output): ?float
    {
        if (preg_match_all('/lavfi\.r128\.I=(-?[0-9.]+)/', $output, $m) === 0 || $m[1] === []) {
            return null;
        }
        $value = (float) end($m[1]);
        // -70 is ebur128's floor: silence, nothing to correct.
        return $value <= -69.9 ? null : $value;
    }

    public static function clampGain(float $gain): float
    {
        return max(-self::MAX_VOICE_GAIN, min(self::MAX_VOICE_GAIN, $gain));
    }

    /**
     * Builds the ffmpeg command, or null when there is nothing to mix.
     *
     * @param float $voiceGain dB applied to the narration (see voiceGain()).
     * @return list<string>|null
     */
    public function command(Timeline $timeline, string $wavPath, float $voiceGain = 0.0): ?array
    {
        $total = self::num($timeline->duration);
        [$inputs, $filters] = $this->voiceBus($timeline, $voiceGain);
        $voices = $filters;

        $music = $timeline->composition->music;
        if ($voices === [] && $music === null) {
            return null;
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

    /**
     * Inputs and filters ending in [voice]: every clip at its voice start,
     * summed and padded to the video length. Empty without narration.
     *
     * @return array{list<string>, list<string>}
     */
    private function voiceBus(Timeline $timeline, float $gain = 0.0): array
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
        if ($voices === []) {
            return [[], []];
        }
        $filters[] = count($voices) === 1
            ? $voices[0] . 'anull[vmix]'
            : implode('', $voices) . sprintf('amix=inputs=%d:normalize=0:duration=longest[vmix]', count($voices));
        $volume = abs($gain) >= 0.05 ? sprintf(',volume=%sdB', self::num(round($gain, 2))) : '';
        $filters[] = sprintf('[vmix]apad=whole_dur=%s,atrim=0:%s%s[voice]', $total, $total, $volume);
        return [$inputs, $filters];
    }

    private static function num(float $value): string
    {
        return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
    }
}
