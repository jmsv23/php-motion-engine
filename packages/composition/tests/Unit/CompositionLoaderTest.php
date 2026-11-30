<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\CompositionLoader;
use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;
use JmFenixDev\MotionComposition\Tests\TempDir;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CompositionLoader::class)]
final class CompositionLoaderTest extends TestCase
{
    use TempDir;

    protected function setUp(): void
    {
        $this->file('page/index.html', '<html><head></head><body></body></html>');
        $this->file('audio/a.m4a', 'x');
        $this->file('music.m4a', 'x');
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function valid(array $overrides = []): array
    {
        return array_replace([
            'version' => 1,
            'page' => 'page',
            'scenes' => [
                ['id' => 'intro', 'type' => 'title', 'narration' => 'Hello big world.', 'audio' => 'audio/a.m4a', 'cues' => ['w' => 'world'], 'fields' => ['title' => 'Hi']],
                ['id' => 'end', 'duration' => 2],
            ],
        ], $overrides);
    }

    public function testLoadsAValidCompositionWithDefaults(): void
    {
        $path = $this->file('comp.json', (string) json_encode($this->valid(['music' => ['file' => 'music.m4a', 'gain' => -12]])));

        $c = CompositionLoader::fromFile($path);

        self::assertSame(realpath($this->tempDir() . '/page'), $c->page);
        self::assertSame([1920, 1080, 30], [$c->width, $c->height, $c->fps]);
        self::assertSame(0.3, $c->timing->lead);
        self::assertCount(2, $c->scenes);
        self::assertSame(realpath($this->tempDir() . '/audio/a.m4a'), $c->scenes[0]->audio);
        self::assertSame(['w' => 'world'], $c->scenes[0]->cues);
        self::assertSame(['title' => 'Hi'], $c->scenes[0]->fields);
        self::assertNull($c->scenes[1]->audio);
        self::assertSame(2.0, $c->scenes[1]->duration);
        self::assertNotNull($c->music);
        self::assertSame(-12.0, $c->music->gain);
        self::assertTrue($c->music->duck);
        self::assertTrue($c->captions->enabled);
        self::assertSame(42, $c->captions->maxLineChars);
    }

    public function testCaptionsCanBeTurnedOff(): void
    {
        $c = CompositionLoader::fromArray($this->valid(['captions' => false]), $this->tempDir());

        self::assertFalse($c->captions->enabled);
    }

    public function testReportsEveryProblemAtOnce(): void
    {
        $data = $this->valid([
            'version' => 2,
            'page' => 'missing',
            'width' => 1921,
            'bogus' => true,
            'timing' => ['lead' => -1],
            'scenes' => [
                ['id' => 'a', 'narration' => 'Hello there.', 'audio' => 'audio/a.m4a', 'cues' => ['x' => 'nowhere']],
                ['id' => 'a', 'duration' => 1],
                ['id' => 'b'],
                ['id' => 'bad id!', 'audio' => 'audio/a.m4a'],
                ['id' => 'c', 'audio' => 'audio/nope.m4a', 'narration' => 'x'],
            ],
            'music' => ['file' => 'music.m4a', 'duck' => 'yes'],
        ]);

        try {
            CompositionLoader::fromArray($data, $this->tempDir());
            self::fail('Expected InvalidCompositionException');
        } catch (InvalidCompositionException $e) {
            $errors = implode("\n", $e->errors);
        }

        foreach ([
            'bogus: unknown key',
            'version: must be 1',
            'page: missing does not exist',
            'width/height: must be even',
            'timing.lead: must be a number',
            'scenes[0].cues.x: "nowhere" is not in the narration',
            'scenes[1].id: "a" is already used by scenes[0]',
            'scenes[2].duration: required when the scene has no audio',
            'scenes[3].id: required',
            'scenes[3].narration: required with audio',
            'scenes[4].audio: audio/nope.m4a does not exist',
            'music.duck: must be true or false',
        ] as $expected) {
            self::assertStringContainsString($expected, $errors);
        }
    }

    public function testRejectsAnEmptySceneList(): void
    {
        $this->expectException(InvalidCompositionException::class);
        $this->expectExceptionMessage('scenes: must be a non-empty array');

        CompositionLoader::fromArray($this->valid(['scenes' => []]), $this->tempDir());
    }

    public function testRejectsInvalidJson(): void
    {
        $this->expectException(InvalidCompositionException::class);
        $this->expectExceptionMessage('is not valid JSON');

        CompositionLoader::fromFile($this->file('broken.json', '{"version": 1,'));
    }

    public function testRejectsAPageDirectoryWithoutIndex(): void
    {
        mkdir($this->tempDir() . '/empty');

        $this->expectExceptionMessage('page: directory has no index.html');

        CompositionLoader::fromArray($this->valid(['page' => 'empty']), $this->tempDir());
    }
}
