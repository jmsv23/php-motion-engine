<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Bundle\BundleLinter;
use JmFenixDev\MotionComposition\CompositionLoader;
use JmFenixDev\MotionComposition\Exception\InvalidCompositionException;
use JmFenixDev\MotionComposition\Kit\PageBuilder;
use JmFenixDev\MotionComposition\Kit\SceneContext;
use JmFenixDev\MotionComposition\Kit\VideoTemplate;
use JmFenixDev\MotionComposition\Tests\FakeAudioProbe;
use JmFenixDev\MotionComposition\Tests\TempDir;
use JmFenixDev\MotionComposition\Timing\TimingResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Compositions that use a theme or a template, and the pages generated from them.
 */
#[CoversClass(CompositionLoader::class)]
#[CoversClass(VideoTemplate::class)]
#[CoversClass(PageBuilder::class)]
#[CoversClass(SceneContext::class)]
final class KitCompositionTest extends TestCase
{
    use TempDir;

    private const TEMPLATE = <<<'YAML'
        id: demo
        label: Demo
        theme: default
        words: { min: 3, max: 40 }
        timing: { lead: 0.2, tail: 0.4 }
        slots:
          - id: intro
            type: chapter
            fields: { kicker: Demo, title: Default title }
          - id: stat
            type: bignum
            optional: true
            transition: zoom
          - id: end
            type: logo
            narration: false
            duration: 2
        YAML;

    /**
     * @param array<string, mixed> $data
     */
    private function load(array $data, string $template = self::TEMPLATE): \JmFenixDev\MotionComposition\Composition
    {
        $this->file('template.yml', $template);
        $this->file('a.wav');
        $this->file('b.wav');
        return CompositionLoader::fromArray($data + ['version' => 1, 'template' => 'template.yml'], $this->tempDir());
    }

    /**
     * @param array<string, mixed> $data
     * @return list<string>
     */
    private function errors(array $data, string $template = self::TEMPLATE): array
    {
        try {
            $this->load($data, $template);
        } catch (InvalidCompositionException $e) {
            return $e->errors;
        }
        self::fail('expected the composition to be invalid');
    }

    public function testTemplateOrdersScenesAndFillsSlotDefaults(): void
    {
        $c = $this->load(['scenes' => [
            ['id' => 'end'],
            ['id' => 'stat', 'narration' => 'Thirty frames a second.', 'audio' => 'b.wav', 'cues' => ['value' => 'Thirty'], 'fields' => ['value' => 30]],
            ['id' => 'intro', 'narration' => 'Hello there.', 'audio' => 'a.wav', 'fields' => ['title' => 'Hello']],
        ]]);

        self::assertNull($c->page);
        self::assertNotNull($c->kit);
        self::assertSame('Default', $c->kit->theme->name);
        self::assertSame(['intro', 'stat', 'end'], array_map(static fn ($s) => $s->id, $c->scenes));
        self::assertSame(['chapter', 'bignum', 'logo'], array_map(static fn ($s) => $s->type, $c->scenes));
        // Slot fields are defaults; the composition's win.
        self::assertSame('Demo', $c->scenes[0]->fields['kicker']);
        self::assertSame('Hello', $c->scenes[0]->fields['title']);
        // Scene type defaults are filled in by the schema.
        self::assertSame(0, $c->scenes[1]->fields['from']);
        self::assertSame('zoom', $c->scenes[1]->transition);
        self::assertSame(2.0, $c->scenes[2]->duration);
        // Template timing merges with the defaults.
        self::assertSame(0.2, $c->timing->lead);
        self::assertSame(0.4, $c->timing->tail);
        self::assertSame(0.4, $c->timing->gap);
    }

    public function testOptionalSlotsCanBeLeftOut(): void
    {
        $c = $this->load(['scenes' => [
            ['id' => 'intro', 'narration' => 'Hello there, friend.', 'audio' => 'a.wav'],
            ['id' => 'end'],
        ]]);
        self::assertSame(['intro', 'end'], array_map(static fn ($s) => $s->id, $c->scenes));
    }

    public function testTemplateRulesAreEnforced(): void
    {
        $errors = $this->errors(['scenes' => [
            ['id' => 'stat', 'type' => 'say', 'fields' => ['value' => 'many']],
            ['id' => 'end', 'narration' => 'Bye.'],
            ['id' => 'extra'],
        ]]);

        self::assertContains('scenes: "extra" is not a slot of template demo (slots: intro, stat, end)', $errors);
        self::assertContains('scenes: slot "intro" (chapter) is required by template demo', $errors);
        self::assertContains('scenes.stat.type: the template slot is a bignum, not "say"', $errors);
        self::assertContains('scenes.stat.narration: required by the template', $errors);
        self::assertContains('scenes.end.narration: this slot has no narration in the template', $errors);
        self::assertContains('scenes: the narration has 1 words; template demo needs 3 to 40', $errors);
        self::assertContains('scenes[0] (stat).fields.value: must be a number', $errors);
    }

    public function testThemeModeChecksTypesGroundsAndTransitions(): void
    {
        $this->file('x.wav');
        try {
            CompositionLoader::fromArray([
                'version' => 1,
                'theme' => 'default',
                'page' => 'page',
                'scenes' => [
                    ['id' => 'a', 'type' => 'carousel', 'duration' => 1],
                    ['id' => 'b', 'type' => 'say', 'duration' => 1, 'ground' => 'neon', 'transition' => 'spiral', 'fields' => ['text' => 'Hi', 'icon' => 'unicorn']],
                ],
            ], $this->tempDir());
            self::fail('expected the composition to be invalid');
        } catch (InvalidCompositionException $e) {
            $text = implode("\n", $e->errors);
            self::assertStringContainsString('page: not allowed with a theme or template', $text);
            self::assertStringContainsString('scenes[0] (a).type: "carousel" is not a scene type (available: bignum, chapter, logo, say, steps, takeaway)', $text);
            self::assertStringContainsString('scenes[1] (b).ground: theme Default has no ground "neon"', $text);
            self::assertStringContainsString('scenes[1] (b).transition: must be one of', $text);
            self::assertStringContainsString('scenes[1] (b).fields.icon: unknown icon "unicorn"', $text);
        }
    }

    public function testUnknownThemeIsReported(): void
    {
        try {
            CompositionLoader::fromArray(['version' => 1, 'theme' => 'nope', 'scenes' => [['id' => 'a', 'type' => 'say', 'duration' => 1]]], $this->tempDir());
            self::fail('expected the composition to be invalid');
        } catch (InvalidCompositionException $e) {
            self::assertContains('theme: "nope" is not a built-in theme or a directory with theme.json', $e->errors);
        }
    }

    public function testGeneratedPageHasOneSectionPerSceneAndPassesTheLinter(): void
    {
        $c = $this->load(['scenes' => [
            ['id' => 'intro', 'narration' => 'Rendered in PHP today.', 'audio' => 'a.wav', 'fields' => ['title' => 'Rendered in PHP', 'em' => ['PHP'], 'icon' => 'bolt']],
            ['id' => 'stat', 'narration' => 'Thirty frames a second.', 'audio' => 'b.wav', 'cues' => ['value' => 'Thirty'], 'fields' => ['value' => 1250, 'suffix' => '+', 'label' => 'frames']],
            ['id' => 'end'],
        ]]);
        $timeline = (new TimingResolver(new FakeAudioProbe(['a.wav' => 2.0, 'b.wav' => 2.0])))->resolve($c);
        $dir = (new PageBuilder())->build($timeline, $this->tempDir() . '/page');
        $html = (string) file_get_contents($dir . '/index.html');

        self::assertSame(3, substr_count($html, '<section class="kit-scene'));
        self::assertStringContainsString('id="scene-intro" data-type="chapter" data-s="0" data-next="2.6" data-end="3.1" data-tin="cut"', $html);
        self::assertStringContainsString('id="scene-stat" data-type="bignum" data-s="2.6"', $html);
        self::assertStringContainsString('data-tin="zoom"', $html, 'slot transition');
        self::assertStringContainsString('<div id="root" data-motion="lively">', $html);
        self::assertStringContainsString('<script src="mg-data.js"></script>', $html);
        // The highlighted word gets a marker; the icon is inlined.
        self::assertMatchesRegularExpression('#<span class="w em" data-in="word" data-at="[\d.]+"><span class="mk" data-in="grow"[^>]*></span>PHP</span>#', $html);
        self::assertStringContainsString('<svg class="ico" width="179" height="179"', $html);
        // The number counts up at the cue, from 0, grouped.
        self::assertMatchesRegularExpression('#data-count=\'\{"at":[\d.]+,"dur":1.2,"from":0.0,"to":1250,"dec":0,"prefix":"","suffix":"\+"\}\'>0\+</div>#', $html);
        // Theme assets: fonts, stylesheet and logo copied under assets/.
        self::assertMatchesRegularExpression('#@font-face\{font-family:"Poppins";font-weight:800;font-style:normal;font-display:block;src:url\("assets/[0-9a-f]{10}-Poppins-ExtraBold.ttf"\)\}#', $html);
        self::assertCount(4, glob($dir . '/assets/*') ?: []);
        self::assertFileExists($dir . '/kit/runtime.js');
        self::assertFileExists($dir . '/kit/lib/gsap.min.js');
        self::assertFileDoesNotExist($dir . '/scenes/steps.js', 'only scene types in use');

        self::assertSame([], (new BundleLinter())->lint($dir));
    }

    public function testImageFieldsAreCopiedIntoThePage(): void
    {
        $this->file('pics/photo.png', 'png');
        $c = CompositionLoader::fromArray([
            'version' => 1,
            'theme' => 'default',
            'scenes' => [['id' => 'a', 'type' => 'say', 'duration' => 2, 'fields' => ['text' => 'Look', 'image' => 'pics/photo.png', 'icon' => 'bolt']]],
        ], $this->tempDir());
        self::assertSame($this->tempDir() . '/pics/photo.png', $c->scenes[0]->fields['image']);

        $timeline = (new TimingResolver(new FakeAudioProbe([])))->resolve($c);
        $dir = (new PageBuilder())->build($timeline, $this->tempDir() . '/page');
        $html = (string) file_get_contents($dir . '/index.html');
        // The image wins over the icon.
        self::assertMatchesRegularExpression('#<img class="art-img" src="assets/[0-9a-f]{10}-photo.png" alt="" style="width:420px;">#', $html);
        self::assertStringNotContainsString('<svg class="ico"', $html);
    }

    public function testWordsFollowTheNarration(): void
    {
        $c = CompositionLoader::fromArray([
            'version' => 1,
            'theme' => 'default',
            'scenes' => [['id' => 'a', 'type' => 'say', 'narration' => 'One two three four five six seven eight.', 'duration' => 10, 'fields' => ['text' => 'two seven']]],
        ], $this->tempDir());
        $s = (new TimingResolver(new FakeAudioProbe([])))->resolve($c)->scenes[0];
        $x = new SceneContext($s, $c->kit ?? throw new \LogicException(), $c->scenes[0]->fields, 'paper', static fn (string $p): string => $p);

        preg_match_all('/data-at="([\d.]+)"/', $x->words('two four'), $m);
        // "two" and "four" land just before the narration says them.
        self::assertEqualsWithDelta($s->words[1]->start - 0.12, (float) $m[1][0], 0.001);
        self::assertEqualsWithDelta($s->words[3]->start - 0.12, (float) $m[1][1], 0.001);

        // A line still landing after mid-scene is compressed so it can be read.
        preg_match_all('/data-at="([\d.]+)"/', $x->words('two eight'), $m);
        self::assertGreaterThan($s->start + 5.0, $s->words[7]->start);
        self::assertEqualsWithDelta($s->start + 5.0, (float) $m[1][1], 0.001);

        // Unmatched words follow each other by $step; cues fall back to a fraction.
        preg_match_all('/data-at="([\d.]+)"/', $x->words('alpha beta', [], 1.0, 0.25), $m);
        self::assertSame(['1', '1.25'], $m[1]);
        self::assertSame($x->at(0.5), $x->cue('missing', 0.5));
        // Times stay inside the scene.
        self::assertSame(round($x->next - 0.45, 6), round($x->at(2.0), 6));
    }
}
