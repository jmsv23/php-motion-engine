<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Bundle\BundleBuilder;
use JmFenixDev\MotionComposition\CaptionSettings;
use JmFenixDev\MotionComposition\Composition;
use JmFenixDev\MotionComposition\Scene;
use JmFenixDev\MotionComposition\TimingSettings;
use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionComposition\Tests\FakeAudioProbe;
use JmFenixDev\MotionComposition\Tests\TempDir;
use JmFenixDev\MotionComposition\Timing\Timeline;
use JmFenixDev\MotionComposition\Timing\TimingResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BundleBuilder::class)]
final class BundleBuilderTest extends TestCase
{
    use TempDir;

    private static function timeline(string $narration = 'Hello.'): Timeline
    {
        $composition = new Composition('/page', 1920, 1080, 30, new TimingSettings(), [new Scene('a', narration: $narration, duration: 2.0)], null, new CaptionSettings(), []);
        return (new TimingResolver(new FakeAudioProbe([])))->resolve($composition);
    }

    /**
     * @return array<string, mixed>
     */
    private static function data(string $bundle): array
    {
        $js = (string) file_get_contents($bundle . '/mg-data.js');
        self::assertStringStartsWith('window.__mgData = ', $js);
        return json_decode(substr(rtrim($js, ";\n"), strlen('window.__mgData = ')), true, 64, JSON_THROW_ON_ERROR);
    }

    public function testCopiesThePageAndInjectsTheDataScriptFirstInHead(): void
    {
        $this->file('page/index.html', "<!doctype html><html><head><meta charset=\"utf-8\"><script src=\"app.js\"></script></head><body></body></html>");
        $this->file('page/lib/app.js', 'console.log(1);');

        $bundle = (new BundleBuilder())->build($this->tempDir() . '/page', self::timeline(), $this->tempDir() . '/bundle');

        self::assertFileExists($bundle . '/lib/app.js');
        $html = (string) file_get_contents($bundle . '/index.html');
        self::assertStringContainsString("<head>\n<script src=\"mg-data.js\"></script><meta charset", $html);
        self::assertSame('a', self::data($bundle)['scenes'][0]['id']);
        // The source page is untouched.
        self::assertStringNotContainsString('mg-data.js', (string) file_get_contents($this->tempDir() . '/page/index.html'));
    }

    public function testKeepsThePagesOwnDataScriptTag(): void
    {
        $page = "<html><head><script src=\"./mg-data.js\"></script></head></html>";
        $this->file('page/index.html', $page);

        $bundle = (new BundleBuilder())->build($this->tempDir() . '/page', self::timeline(), $this->tempDir() . '/bundle');

        self::assertSame($page, file_get_contents($bundle . '/index.html'));
    }

    public function testAMentionInACommentDoesNotCountAsLoadingTheData(): void
    {
        $this->file('page/index.html', "<html><head><!-- the engine adds mg-data.js --></head></html>");

        $bundle = (new BundleBuilder())->build($this->tempDir() . '/page', self::timeline(), $this->tempDir() . '/bundle');

        self::assertStringContainsString('<script src="mg-data.js"></script>', (string) file_get_contents($bundle . '/index.html'));
    }

    public function testAnHtmlFileBecomesTheBundleIndex(): void
    {
        $this->file('page/demo.html', '<p>no head</p>');

        $bundle = (new BundleBuilder())->build($this->tempDir() . '/page/demo.html', self::timeline(), $this->tempDir() . '/bundle');

        self::assertSame("<script src=\"mg-data.js\"></script>\n<p>no head</p>", file_get_contents($bundle . '/index.html'));
    }

    public function testNarrationCannotCloseAScriptTag(): void
    {
        $this->file('page/index.html', '<html><head></head></html>');

        $bundle = (new BundleBuilder())->build($this->tempDir() . '/page', self::timeline('Oops </script> here.'), $this->tempDir() . '/bundle');

        self::assertStringNotContainsString('</script>', (string) file_get_contents($bundle . '/mg-data.js'));
        self::assertSame('Oops </script> here.', self::data($bundle)['scenes'][0]['narration']);
    }

    public function testRefusesANonEmptyTarget(): void
    {
        $this->file('page/index.html', '<html></html>');
        $this->file('bundle/old.txt', 'x');

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('not empty');

        (new BundleBuilder())->build($this->tempDir() . '/page', self::timeline(), $this->tempDir() . '/bundle');
    }

    public function testRemoveDeletesTheTree(): void
    {
        $this->file('x/a/b/c.txt', 'x');

        BundleBuilder::remove($this->tempDir() . '/x');

        self::assertDirectoryDoesNotExist($this->tempDir() . '/x');
    }
}
