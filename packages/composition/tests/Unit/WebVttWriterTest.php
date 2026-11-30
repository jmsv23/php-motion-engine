<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Captions\WebVttWriter;
use JmFenixDev\MotionComposition\CaptionSettings;
use JmFenixDev\MotionComposition\Composition;
use JmFenixDev\MotionComposition\Scene;
use JmFenixDev\MotionComposition\TimingSettings;
use JmFenixDev\MotionComposition\Tests\FakeAudioProbe;
use JmFenixDev\MotionComposition\Timing\TimingResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WebVttWriter::class)]
final class WebVttWriterTest extends TestCase
{
    /**
     * @param array<string, float> $durations
     * @param list<Scene> $scenes
     * @return list<array{start: string, end: string, lines: list<string>}>
     */
    private static function cues(array $scenes, array $durations, CaptionSettings $settings = new CaptionSettings()): array
    {
        $composition = new Composition('/page', 1920, 1080, 30, new TimingSettings(), $scenes, null, $settings, []);
        $timeline = (new TimingResolver(new FakeAudioProbe($durations)))->resolve($composition);
        $vtt = (new WebVttWriter($settings))->build($timeline);

        self::assertStringStartsWith("WEBVTT\n\n1\n", $vtt);
        $cues = [];
        foreach (array_slice(explode("\n\n", trim($vtt)), 1) as $n => $block) {
            $lines = explode("\n", $block);
            self::assertSame((string) ($n + 1), $lines[0]);
            self::assertMatchesRegularExpression('/^\d\d:\d\d:\d\d\.\d{3} --> \d\d:\d\d:\d\d\.\d{3}$/', $lines[1]);
            [$start, $end] = explode(' --> ', $lines[1]);
            $cues[] = ['start' => $start, 'end' => $end, 'lines' => array_slice($lines, 2)];
        }
        return $cues;
    }

    public function testEachSentenceIsACueTimedToTheVoice(): void
    {
        $cues = self::cues(
            [new Scene('a', narration: 'Same input in. Same video out.', audio: '/a.m4a')],
            ['a.m4a' => 2.0],
        );

        self::assertCount(2, $cues);
        self::assertSame(['Same input in.'], $cues[0]['lines']);
        self::assertSame(['Same video out.'], $cues[1]['lines']);
        self::assertSame('00:00:00.300', $cues[0]['start']);
        self::assertSame($cues[0]['end'], $cues[1]['start']);
        self::assertSame('00:00:02.300', $cues[1]['end']);
    }

    public function testLongSentencesSplitIntoBalancedCuesWithoutOrphans(): void
    {
        $text = 'Every second holds thirty frames, and each one is seeked, captured and encoded on its own.';
        $cues = self::cues([new Scene('a', narration: $text, audio: '/a.m4a')], ['a.m4a' => 7.0]);

        $lines = array_merge(...array_column($cues, 'lines'));
        self::assertSame($text, implode(' ', $lines));
        foreach ($cues as $cue) {
            self::assertLessThanOrEqual(2, count($cue['lines']));
            // No cue is a single short leftover word.
            self::assertGreaterThan(20, mb_strlen(implode(' ', $cue['lines'])));
        }
        foreach ($lines as $line) {
            self::assertLessThanOrEqual(42, mb_strlen($line));
        }
    }

    public function testLinesWithinACueAreBalanced(): void
    {
        $cues = self::cues(
            [new Scene('a', narration: 'The quick brown fox jumps over the lazy dog again and again.', audio: '/a.m4a')],
            ['a.m4a' => 4.0],
        );

        self::assertCount(1, $cues);
        [$first, $second] = $cues[0]['lines'];
        self::assertLessThan(10, abs(mb_strlen($first) - mb_strlen($second)));
    }

    public function testCuesStayInsideTheirSceneAndSkipSilentScenes(): void
    {
        $cues = self::cues([
            new Scene('a', narration: 'First scene speaks', audio: '/a.m4a'),
            new Scene('quiet', duration: 2.0),
            new Scene('b', narration: 'Second scene speaks', audio: '/b.m4a'),
        ], ['a.m4a' => 1.0, 'b.m4a' => 1.0]);

        self::assertCount(2, $cues);
        self::assertSame(['First scene speaks'], $cues[0]['lines']);
        self::assertSame('00:00:01.300', $cues[0]['end']);
        self::assertSame(['Second scene speaks'], $cues[1]['lines']);
    }

    public function testLineLengthIsConfigurable(): void
    {
        $cues = self::cues(
            [new Scene('a', narration: 'Short lines for a narrow vertical video format here.', audio: '/a.m4a')],
            ['a.m4a' => 3.0],
            new CaptionSettings(maxLineChars: 20, maxLines: 1),
        );

        self::assertGreaterThanOrEqual(3, count($cues));
        foreach ($cues as $cue) {
            self::assertCount(1, $cue['lines']);
            self::assertLessThanOrEqual(20, mb_strlen($cue['lines'][0]));
        }
    }
}
