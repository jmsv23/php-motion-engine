<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\CaptionSettings;
use JmFenixDev\MotionComposition\Composition;
use JmFenixDev\MotionComposition\Scene;
use JmFenixDev\MotionComposition\TimingSettings;
use JmFenixDev\MotionComposition\Tests\FakeAudioProbe;
use JmFenixDev\MotionComposition\Timing\Timeline;
use JmFenixDev\MotionComposition\Timing\TimingResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimingResolver::class)]
#[CoversClass(Timeline::class)]
final class TimingResolverTest extends TestCase
{
    /**
     * @param list<Scene> $scenes
     */
    private static function composition(array $scenes, TimingSettings $timing = new TimingSettings(), int $fps = 30): Composition
    {
        return new Composition('/page', 1920, 1080, $fps, $timing, $scenes, null, new CaptionSettings(), []);
    }

    public function testScenesFollowTheirClipsWithLeadGapAndOverlap(): void
    {
        $timing = new TimingSettings(lead: 0.3, gap: 0.4, overlap: 0.5, tail: 1.0, minScene: 1.5);
        $composition = self::composition([
            new Scene('a', narration: 'One two.', audio: '/a.m4a'),
            new Scene('b', narration: 'Three four five.', audio: '/b.m4a'),
        ], $timing);

        $timeline = (new TimingResolver(new FakeAudioProbe(['a.m4a' => 2.0, 'b.m4a' => 3.0])))->resolve($composition);

        [$a, $b] = $timeline->scenes;
        self::assertSame([0.0, 2.7, 3.2], [$a->start, $a->next, $a->end]);
        self::assertSame([0.3, 2.3], [$a->voiceStart, $a->voiceEnd]);
        self::assertSame([2.7, 3.0, 6.0], [$b->start, $b->voiceStart, $b->voiceEnd]);
        // 2.7 + 0.3 + 3 + 0.4 = 6.4; the last scene stays until the end of the tail.
        self::assertSame(6.4, $b->next);
        self::assertSame(7.4, $b->end);
        self::assertSame(7.4, $timeline->duration);
        self::assertSame(222, $timeline->frames());
    }

    public function testSceneStartsSnapToTheFrameGrid(): void
    {
        $composition = self::composition(
            [new Scene('a', audio: '/a.m4a', narration: 'Hi.'), new Scene('b', duration: 1.0)],
            new TimingSettings(lead: 0.0, gap: 0.0, tail: 0.0, minScene: 0.0),
            fps: 25,
        );

        $timeline = (new TimingResolver(new FakeAudioProbe(['a.m4a' => 1.01])))->resolve($composition);

        // 1.01 s rounds up to the next 1/25 s frame.
        self::assertSame(1.04, $timeline->scenes[1]->start);
        self::assertSame(2.04, $timeline->duration);
        // The narration itself is not snapped: it starts exactly at lead.
        self::assertSame(0.0, $timeline->scenes[0]->voiceStart);
        self::assertSame(1.01, $timeline->scenes[0]->voiceEnd);
    }

    public function testDurationAndMinSceneAreLowerBounds(): void
    {
        $composition = self::composition([
            new Scene('short', audio: '/a.m4a', narration: 'Hi.', duration: 4.0),
            new Scene('tiny', duration: 0.5),
        ], new TimingSettings(lead: 0.3, gap: 0.4, overlap: 0.5, tail: 0.0, minScene: 1.5));

        $timeline = (new TimingResolver(new FakeAudioProbe(['a.m4a' => 1.0])))->resolve($composition);

        self::assertSame(4.0, $timeline->scenes[0]->next);
        self::assertSame(5.5, $timeline->scenes[1]->next);
        self::assertNull($timeline->scenes[1]->voiceStart);
    }

    public function testCuesLandOnTheirWordInsideTheVoiceWindow(): void
    {
        $composition = self::composition([
            new Scene('a', narration: 'Revenue grew to ninety percent this year.', audio: '/a.m4a', cues: ['num' => 'ninety percent', 'first' => 'revenue']),
        ]);

        $timeline = (new TimingResolver(new FakeAudioProbe(['a.m4a' => 3.0])))->resolve($composition);
        $scene = $timeline->scenes[0];

        self::assertSame(0.3, $scene->cues['first']);
        self::assertGreaterThan(0.3 + 1.0, $scene->cues['num']);
        self::assertLessThan(0.3 + 2.0, $scene->cues['num']);
        // "ninety" is word 3; the cue is its start, rounded to the millisecond.
        self::assertSame(round($scene->words[3]->start, 3), $scene->cues['num']);
    }

    public function testNarrationWithoutAudioIsSpreadOverTheSceneWindow(): void
    {
        $composition = self::composition([new Scene('a', narration: 'Silent words here.', duration: 4.0)]);

        $timeline = (new TimingResolver(new FakeAudioProbe([])))->resolve($composition);
        $words = $timeline->scenes[0]->words;

        self::assertCount(3, $words);
        self::assertSame(0.3, $words[0]->start);
        self::assertEqualsWithDelta(3.6, $words[2]->end, 1e-9);
    }

    public function testPageDataCarriesTimesCuesAndFields(): void
    {
        $composition = self::composition([
            new Scene('a', type: 'title', narration: 'Hello world.', audio: '/a.m4a', cues: ['w' => 'world'], fields: ['title' => 'Hi']),
            new Scene('b', duration: 2.0),
        ]);

        $data = (new TimingResolver(new FakeAudioProbe(['a.m4a' => 1.0])))->resolve($composition)->pageData();
        $json = json_decode((string) json_encode($data), true);

        self::assertSame(1, $json['version']);
        self::assertSame(30, $json['fps']);
        self::assertSame('title', $json['scenes'][0]['type']);
        self::assertSame(['title' => 'Hi'], $json['scenes'][0]['fields']);
        self::assertArrayHasKey('w', $json['scenes'][0]['cues']);
        // Empty cues/fields encode as JSON objects, not arrays.
        self::assertStringContainsString('"cues":{},"fields":{}', (string) json_encode($data));
        self::assertNull($json['scenes'][1]['voiceStart']);
    }
}
