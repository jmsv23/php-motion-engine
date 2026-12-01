<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Audio\AudioMixer;
use JmFenixDev\MotionComposition\CaptionSettings;
use JmFenixDev\MotionComposition\Composition;
use JmFenixDev\MotionComposition\Music;
use JmFenixDev\MotionComposition\Scene;
use JmFenixDev\MotionComposition\TimingSettings;
use JmFenixDev\MotionComposition\Tests\FakeAudioProbe;
use JmFenixDev\MotionComposition\Timing\Timeline;
use JmFenixDev\MotionComposition\Timing\TimingResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(AudioMixer::class)]
final class AudioMixerTest extends TestCase
{
    /**
     * @param list<Scene> $scenes
     */
    private static function timeline(array $scenes, ?Music $music): Timeline
    {
        $composition = new Composition('/page', 1920, 1080, 30, new TimingSettings(tail: 0.0), $scenes, $music, new CaptionSettings(), []);
        return (new TimingResolver(new FakeAudioProbe(['a.m4a' => 2.0, 'b.m4a' => 3.0])))->resolve($composition);
    }

    /**
     * @param list<string> $command
     */
    private static function filter(array $command): string
    {
        return $command[array_search('-filter_complex', $command, true) + 1];
    }

    public function testPlacesEachClipAtItsVoiceStartAndDucksTheBed(): void
    {
        $timeline = self::timeline(
            [new Scene('a', narration: 'x', audio: '/a.m4a'), new Scene('mid', duration: 2.0), new Scene('b', narration: 'y', audio: '/b.m4a')],
            new Music('/bed.m4a', gain: -12.0),
        );

        $command = (new AudioMixer('ffmpeg'))->command($timeline, '/out.wav');

        self::assertNotNull($command);
        self::assertSame(['-i', '/a.m4a', '-i', '/b.m4a', '-stream_loop', '-1', '-i', '/bed.m4a'], array_slice($command, 6, 8));
        $filter = self::filter($command);
        // Scene a starts at 0 (+0.3 lead); b at 2.7 + 2.0 = 4.7 (+0.3 lead).
        self::assertStringContainsString('[0:a]aresample=48000,aformat=sample_fmts=fltp:channel_layouts=stereo,adelay=delays=300:all=1[v0]', $filter);
        self::assertStringContainsString('adelay=delays=5000:all=1[v1]', $filter);
        self::assertStringContainsString('[v0][v1]amix=inputs=2:normalize=0', $filter);
        // Bed: trimmed to the video, normalised to -16 - 12 LUFS, faded, ducked.
        $duration = (string) $timeline->duration;
        self::assertStringContainsString('[2:a]atrim=0:' . $duration, $filter);
        self::assertStringContainsString('loudnorm=I=-28:', $filter);
        self::assertStringContainsString('afade=t=in:d=1.5', $filter);
        self::assertStringContainsString('[bed][sc]sidechaincompress=', $filter);
        self::assertStringEndsWith('apad=whole_dur=' . $duration . ',atrim=0:' . $duration . '[out]', $filter);
        self::assertSame(['-map', '[out]', '-t', $duration], array_slice($command, -11, 4));
        self::assertSame('/out.wav', end($command));
    }

    public function testWithoutDuckTheBedIsMixedStraight(): void
    {
        $timeline = self::timeline([new Scene('a', narration: 'x', audio: '/a.m4a')], new Music('/bed.m4a', duck: false));

        $filter = self::filter((array) (new AudioMixer())->command($timeline, '/out.wav'));

        self::assertStringNotContainsString('sidechaincompress', $filter);
        self::assertStringContainsString('[voice][bed]amix=inputs=2', $filter);
    }

    public function testNarrationOnlyAndMusicOnly(): void
    {
        $voiceOnly = self::filter((array) (new AudioMixer())->command(
            self::timeline([new Scene('a', narration: 'x', audio: '/a.m4a')], null),
            '/out.wav',
        ));
        self::assertStringContainsString('[v0]anull[vmix]', $voiceOnly);
        self::assertStringNotContainsString('[bed]', $voiceOnly);

        $musicOnly = self::filter((array) (new AudioMixer())->command(
            self::timeline([new Scene('a', duration: 3.0)], new Music('/bed.m4a')),
            '/out.wav',
        ));
        self::assertStringContainsString('[bed]anull[pre]', $musicOnly);
        self::assertStringNotContainsString('[voice]', $musicOnly);
    }

    public function testNothingToMixIsSilent(): void
    {
        $timeline = self::timeline([new Scene('a', duration: 3.0)], null);

        self::assertNull((new AudioMixer())->command($timeline, '/out.wav'));
        self::assertFalse((new AudioMixer())->mix($timeline, '/out.wav'));
    }

    public function testNarrationIsMeasuredAndBroughtToTheVoiceTarget(): void
    {
        $timeline = self::timeline([new Scene('a', narration: 'x', audio: '/a.m4a')], new Music('/bed.m4a'));

        $measure = self::filter((array) (new AudioMixer())->measureCommand($timeline));
        self::assertStringEndsWith('[voice]ebur128=metadata=1,ametadata=mode=print:key=lavfi.r128.I:file=-[m]', $measure);
        self::assertNull((new AudioMixer())->measureCommand(self::timeline([new Scene('a', duration: 3.0)], null)));

        self::assertSame(-21.2, AudioMixer::lastLoudness("frame:1\nlavfi.r128.I=-70.0\nframe:2\nlavfi.r128.I=-21.2\n"));
        self::assertNull(AudioMixer::lastLoudness('lavfi.r128.I=-70.0'), 'Silence: nothing to correct.');
        self::assertNull(AudioMixer::lastLoudness(''));
        self::assertSame(15.0, AudioMixer::clampGain(40.0));
        self::assertSame(-15.0, AudioMixer::clampGain(-40.0));

        $gained = self::filter((array) (new AudioMixer())->command($timeline, '/out.wav', 5.2));
        self::assertStringContainsString(',volume=5.2dB[voice]', $gained);
        $unchanged = self::filter((array) (new AudioMixer())->command($timeline, '/out.wav', 0.01));
        self::assertStringNotContainsString('volume=', $unchanged);
    }
}
