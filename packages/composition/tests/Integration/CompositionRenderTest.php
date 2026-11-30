<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Integration;

use JmFenixDev\MotionComposition\Bundle\BundleBuilder;
use JmFenixDev\MotionComposition\CompositionRenderer;
use JmFenixDev\MotionComposition\Exception\LintException;
use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionEngine\RenderOptions;
use JmFenixDev\MotionComposition\Tests\TempDir;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Renders a real 1-second composition through Chrome and ffmpeg.
 */
#[CoversClass(CompositionRenderer::class)]
final class CompositionRenderTest extends TestCase
{
    use TempDir;

    private static string $chrome;

    public static function setUpBeforeClass(): void
    {
        $chrome = getenv('CHROME_PATH') ?: self::which('chromium') ?? self::which('google-chrome') ?? self::which('chromium-browser');
        if ($chrome === null || self::which('ffmpeg') === null || self::which('ffprobe') === null) {
            self::markTestSkipped('Needs Chrome/Chromium (or CHROME_PATH), ffmpeg and ffprobe.');
        }
        self::$chrome = $chrome;
    }

    private static function which(string $binary): ?string
    {
        $path = trim((string) shell_exec('command -v ' . escapeshellarg($binary) . ' 2>/dev/null'));
        return $path !== '' ? $path : null;
    }

    /**
     * Writes the composition: scene "a" narrates a 0.5 s tone (0.1 lead + 0.1 gap
     * = 0.7 s), scene "b" is a silent 0.3 s card; a 0.3 s music loop plays under both.
     */
    private function composition(string $page = 'page'): string
    {
        $dir = $this->tempDir();
        if ($page === 'page') {
            mkdir($dir . '/page');
            copy(__DIR__ . '/../fixtures/one-second/page/index.html', $dir . '/page/index.html');
        }
        exec(sprintf('ffmpeg -v error -y -f lavfi -i sine=frequency=440:duration=0.5 -ac 1 %s', escapeshellarg($dir . '/tone.wav')), $_, $code);
        exec(sprintf('ffmpeg -v error -y -f lavfi -i sine=frequency=220:duration=0.3 -ac 2 %s', escapeshellarg($dir . '/loop.wav')), $_, $code2);
        self::assertSame([0, 0], [$code, $code2], 'ffmpeg could not create the test audio');

        return $this->file('composition.json', (string) json_encode([
            'version' => 1,
            'page' => $page,
            'width' => 320,
            'height' => 180,
            'fps' => 30,
            'timing' => ['lead' => 0.1, 'gap' => 0.1, 'overlap' => 0.1, 'tail' => 0, 'minScene' => 0],
            'scenes' => [
                ['id' => 'a', 'narration' => 'Beep now.', 'audio' => 'tone.wav'],
                ['id' => 'b', 'duration' => 0.3],
            ],
            'music' => ['file' => 'loop.wav', 'fadeIn' => 0.1, 'fadeOut' => 0.1],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private static function probe(string $file): array
    {
        $json = (string) shell_exec(sprintf(
            'ffprobe -v error -count_frames -show_entries stream=codec_type,codec_name,width,height,nb_read_frames,duration,sample_rate -of json %s',
            escapeshellarg($file),
        ));
        $streams = [];
        foreach (json_decode($json, true)['streams'] ?? [] as $stream) {
            $streams[$stream['codec_type']] = $stream;
        }
        return $streams;
    }

    /**
     * Mean RGB of one decoded frame.
     *
     * @return list<int>
     */
    private static function color(string $file, int $frame): array
    {
        $raw = (string) shell_exec(sprintf(
            'ffmpeg -v error -i %s -vf "select=eq(n\,%d),scale=1:1:flags=area" -frames:v 1 -f rawvideo -pix_fmt rgb24 -',
            escapeshellarg($file),
            $frame,
        ));
        self::assertSame(3, strlen($raw));
        return array_values((array) unpack('C3', $raw));
    }

    public function testRendersAOneSecondCompositionWithAudioAndCaptions(): void
    {
        $out = $this->tempDir() . '/out.mp4';

        $result = (new CompositionRenderer())->render($this->composition(), $out, new RenderOptions(chromeBinary: self::$chrome, preset: 'ultrafast'));

        self::assertSame(1.0, $result->timeline->duration);
        self::assertSame(30, $result->render->frames);
        self::assertNull($result->workDir, 'the work directory is removed on success');

        $streams = self::probe($out);
        self::assertSame('h264', $streams['video']['codec_name']);
        self::assertSame([320, 180], [$streams['video']['width'], $streams['video']['height']]);
        self::assertSame('30', $streams['video']['nb_read_frames']);
        self::assertEqualsWithDelta(1.0, (float) $streams['video']['duration'], 0.001);
        self::assertSame('aac', $streams['audio']['codec_name']);
        self::assertSame('48000', $streams['audio']['sample_rate']);
        self::assertEqualsWithDelta(1.0, (float) $streams['audio']['duration'], 0.025);

        // Scene a is red until 0.7 s (frame 21), then scene b is blue.
        [$r, , $b] = self::color($out, 5);
        self::assertGreaterThan($b + 80, $r);
        [$r, , $b] = self::color($out, 25);
        self::assertGreaterThan($r + 80, $b);

        self::assertSame($this->tempDir() . '/out.vtt', $result->captionsPath);
        self::assertSame("WEBVTT\n\n1\n00:00:00.100 --> 00:00:00.600\nBeep now.\n", file_get_contents((string) $result->captionsPath));
    }

    public function testAMissingOutputDirectoryFailsBeforeAnyWork(): void
    {
        $before = glob(sys_get_temp_dir() . '/motion-render-*') ?: [];

        try {
            (new CompositionRenderer())->render($this->composition(), $this->tempDir() . '/missing/out.mp4', new RenderOptions(chromeBinary: self::$chrome));
            self::fail('Expected RenderException');
        } catch (RenderException $e) {
            self::assertStringContainsString('Output directory does not exist', $e->getMessage());
            self::assertStringNotContainsString('Work directory kept', $e->getMessage());
        }
        // No work directory was created.
        self::assertSame($before, glob(sys_get_temp_dir() . '/motion-render-*') ?: []);
    }

    public function testRefusesAPageThatAnimatesOnItsOwnClock(): void
    {
        $this->file('bad/index.html', '<style>div { animation: spin 1s infinite; }</style>');
        $out = $this->tempDir() . '/bad.mp4';

        try {
            (new CompositionRenderer())->render($this->composition('bad'), $out, new RenderOptions(chromeBinary: self::$chrome));
            self::fail('Expected LintException');
        } catch (LintException $e) {
            // Line numbers refer to the author's file, not the bundle copy.
            self::assertStringStartsWith('index.html:1:', $e->problems[0]);
        }
        self::assertFileDoesNotExist($out);
    }

    public function testAFailedRenderKeepsTheWorkDirectory(): void
    {
        $this->file('throws/index.html', '<script>window.__mg = { duration: 1, seek: function () { throw new Error("boom"); } };</script>');
        $out = $this->tempDir() . '/fail.mp4';

        try {
            (new CompositionRenderer())->render($this->composition('throws'), $out, new RenderOptions(chromeBinary: self::$chrome));
            self::fail('Expected RenderException');
        } catch (RenderException $e) {
            self::assertStringContainsString('boom', $e->getMessage());
            self::assertSame(1, preg_match('/Work directory kept for debugging: (\S+)/', $e->getMessage(), $m));
            self::assertFileExists($m[1] . '/bundle/mg-data.js');
            self::assertFileExists($m[1] . '/audio.wav');
            BundleBuilder::remove($m[1]);
        }
        self::assertFileDoesNotExist($out);
    }

    private function kitComposition(): string
    {
        return $this->file('kit.json', (string) json_encode([
            'version' => 1,
            'theme' => 'default',
            'fps' => 5,
            'timing' => ['overlap' => 0, 'tail' => 0, 'minScene' => 0],
            'scenes' => [
                ['id' => 'light', 'type' => 'say', 'duration' => 1, 'fields' => ['text' => 'Light ground', 'icon' => 'bolt']],
                ['id' => 'dark', 'type' => 'takeaway', 'duration' => 1, 'transition' => 'cut', 'fields' => ['text' => 'Dark ground']],
            ],
        ]));
    }

    public function testRendersAKitCompositionFromItsTheme(): void
    {
        $out = $this->tempDir() . '/kit.mp4';

        $result = (new CompositionRenderer())->render($this->kitComposition(), $out, new RenderOptions(chromeBinary: self::$chrome, preset: 'ultrafast'));

        self::assertSame(10, $result->render->frames);
        self::assertNull($result->captionsPath, 'no narration, no captions');
        // say on the paper ground (light), then takeaway on the ink ground (dark).
        self::assertGreaterThan(200, array_sum(self::color($out, 3)) / 3);
        self::assertLessThan(80, array_sum(self::color($out, 8)) / 3);
    }

    public function testBundleWritesThePageWithoutRendering(): void
    {
        $dir = $this->tempDir() . '/bundle';

        $timeline = (new CompositionRenderer())->bundle($this->kitComposition(), $dir);

        self::assertSame(2.0, $timeline->duration);
        self::assertFileExists($dir . '/index.html');
        self::assertStringContainsString('window.__mgData', (string) file_get_contents($dir . '/mg-data.js'));
        self::assertFileExists($dir . '/kit/runtime.js');
        self::assertFileDoesNotExist($dir . '/audio.wav', 'nothing to mix');
    }
}
