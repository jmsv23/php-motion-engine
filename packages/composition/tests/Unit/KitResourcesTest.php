<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Bundle\BundleLinter;
use JmFenixDev\MotionComposition\Kit\IconSet;
use JmFenixDev\MotionComposition\Kit\Kit;
use JmFenixDev\MotionComposition\Kit\SceneLibrary;
use JmFenixDev\MotionComposition\Kit\Theme;
use JmFenixDev\MotionComposition\Tests\TempDir;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The kit's own scene types, theme, icons and runtime.
 */
#[CoversClass(SceneLibrary::class)]
#[CoversClass(Theme::class)]
#[CoversClass(IconSet::class)]
final class KitResourcesTest extends TestCase
{
    use TempDir;

    public function testShipsTheSixSceneTypesWithValidSchemas(): void
    {
        $library = SceneLibrary::with([]);
        self::assertSame(['bignum', 'chapter', 'logo', 'say', 'steps', 'takeaway'], $library->names());
        foreach ($library->names() as $name) {
            $type = $library->get($name);
            self::assertNotSame('', $type->doc, $name);
            self::assertSame([], $type->fields->check(), $name);
            self::assertFileExists($type->template);
        }
        self::assertNotNull($library->get('steps')->script);
        self::assertNotNull($library->get('steps')->style);
    }

    public function testExtraDirectoriesAddAndReplaceSceneTypes(): void
    {
        $this->file('scenes/say/scene.json', '{"doc": "mine", "fields": {}}');
        $this->file('scenes/say/scene.php', '<p>mine</p>');
        $this->file('scenes/quote/scene.json', '{"doc": "a quote", "fields": {"text": {"type": "text"}}}');
        $this->file('scenes/quote/scene.php', '<p></p>');
        $library = SceneLibrary::with([$this->tempDir() . '/scenes']);

        self::assertSame('mine', $library->get('say')->doc);
        self::assertTrue($library->has('quote'));
        self::assertTrue($library->has('chapter'));
    }

    public function testBrokenSceneSchemaIsReported(): void
    {
        $this->file('scenes/bad/scene.json', '{"fields": {"x": {"type": "colour"}, "y": {"type": "enum"}}}');
        $library = new SceneLibrary([$this->tempDir() . '/scenes']);

        try {
            $library->get('bad');
            self::fail('expected an exception');
        } catch (\JmFenixDev\MotionComposition\Exception\InvalidCompositionException $e) {
            $text = implode("\n", $e->errors);
            self::assertStringContainsString('missing scene.php', $text);
            self::assertStringContainsString('fields.x: needs "type"', $text);
            self::assertStringContainsString('fields.y: enum needs "values"', $text);
        }
    }

    public function testKitFilesPassTheLinter(): void
    {
        self::assertSame([], (new BundleLinter())->lint(Kit::resourcesDir()));
    }

    public function testDefaultTheme(): void
    {
        $theme = Theme::load((string) Theme::builtIn('default'));
        self::assertSame('Default', $theme->name);
        self::assertTrue($theme->hasGround('accent'));
        self::assertCount(2, $theme->fonts);
        self::assertFileExists($theme->fonts[0]['file']);

        $css = $theme->tokensCss();
        self::assertStringContainsString('--accent-1:#1F5FBF;', $css);
        self::assertStringContainsString('--display:"Poppins",sans-serif;', $css);
        // Ground values that name a palette color are resolved.
        self::assertStringContainsString('.g-ink{--bg:#102A43;--fg:#FFFFFF;', $css);

        self::assertSame('cut', $theme->transitionFor(0));
        self::assertSame(['rise', 'wipe', 'whip', 'fade', 'rise'], array_map($theme->transitionFor(...), [1, 2, 3, 4, 5]));
    }

    public function testThemeErrorsAreCollected(): void
    {
        $this->file('t/theme.json', (string) json_encode([
            'colors' => ['paper' => '#fff'],
            'grounds' => ['paper' => ['bg' => 'paper']],
            'motion' => 'bouncy',
            'transitions' => ['dissolve'],
            'brand' => ['logo' => 'missing.svg'],
            'colour' => 'x',
        ]));

        try {
            Theme::load($this->tempDir() . '/t');
            self::fail('expected an exception');
        } catch (\JmFenixDev\MotionComposition\Exception\InvalidCompositionException $e) {
            $text = implode("\n", $e->errors);
            self::assertStringContainsString('theme.colour: unknown key', $text);
            self::assertStringContainsString('theme.colors.ink: required', $text);
            self::assertStringContainsString('theme.grounds.paper.fg: required', $text);
            self::assertStringContainsString('needs at least "paper", "ink" and "accent"', $text);
            self::assertStringContainsString('theme.motion', $text);
            self::assertStringContainsString('theme.transitions', $text);
            self::assertStringContainsString('theme.brand.logo: missing.svg does not exist', $text);
        }
    }

    public function testIconsInlineAtTheRequestedSizeAndThemeIconsWin(): void
    {
        $this->file('icons/check.svg', '<?xml version="1.0"?><svg viewBox="0 0 24 24" width="24" height="24"><defs><linearGradient id="g"/></defs><path fill="url(#g)" d="M0 0h1"/></svg>');
        $this->file('icons/extra.svg', '<svg viewBox="0 0 10 10"><use href="#g"/></svg>');
        $icons = new IconSet([IconSet::kitDir(), $this->tempDir() . '/icons']);

        self::assertTrue($icons->has('bolt'));
        self::assertTrue($icons->has('extra'));
        $svg = $icons->svg('check', 80);
        self::assertStringStartsWith('<svg class="ico" width="80" height="80" aria-hidden="true" viewBox="0 0 24 24">', $svg);
        self::assertStringNotContainsString('<?xml', $svg);
        // ids are namespaced per icon so two inlined icons can't collide.
        self::assertStringContainsString('id="i-check-g"', $svg);
        self::assertStringContainsString('url(#i-check-g)', $svg);
        self::assertStringContainsString('href="#i-extra-g"', $icons->svg('extra', 10));
        self::assertSame('', $icons->svg('nope', 10));
    }
}
