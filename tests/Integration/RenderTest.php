<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Tests\Integration;

use JmFenixDev\MotionEngine\Capture\FrameSource;
use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionEngine\RenderOptions;
use JmFenixDev\MotionEngine\Renderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Renders real pages through Chrome and ffmpeg (skipped when they're missing).
 */
#[CoversClass(Renderer::class)]
final class RenderTest extends TestCase
{
    private static string $chrome;

    private string $dir;

    public static function setUpBeforeClass(): void
    {
        $chrome = getenv('CHROME_PATH') ?: self::which('chromium') ?? self::which('google-chrome') ?? self::which('chromium-browser');
        if ($chrome === null || self::which('ffmpeg') === null || self::which('ffprobe') === null) {
            self::markTestSkipped('Needs Chrome/Chromium (or CHROME_PATH), ffmpeg and ffprobe.');
        }
        self::$chrome = $chrome;
    }

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/motion-engine-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    private static function which(string $binary): ?string
    {
        $path = trim((string) shell_exec('command -v ' . escapeshellarg($binary) . ' 2>/dev/null'));
        return $path !== '' ? $path : null;
    }

    private function options(array $changes = []): RenderOptions
    {
        return (new RenderOptions(width: 320, height: 180, chromeBinary: self::$chrome, preset: 'ultrafast'))->with($changes);
    }

    private static function page(): string
    {
        return __DIR__ . '/../fixtures/color-page';
    }

    /**
     * @return list<int> Mean RGB of one decoded frame.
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

    private static function frameHash(string $file): string
    {
        return md5((string) shell_exec(sprintf('ffmpeg -v error -i %s -map 0:v -f framemd5 - | grep -v "^#"', escapeshellarg($file))));
    }

    public function testRendersEveryFrameAtItsExactTime(): void
    {
        $out = $this->dir . '/out.mp4';
        $progress = [];

        $result = (new Renderer())->render(self::page(), $out, $this->options([
            'onProgress' => function (int $frame, int $total) use (&$progress): void {
                $progress[] = [$frame, $total];
            },
        ]));

        self::assertSame(30, $result->frames);
        self::assertSame(1.0, $result->duration);
        self::assertSame([1, 30], $progress[0]);
        self::assertSame([30, 30], end($progress));
        $probe = json_decode((string) shell_exec(sprintf(
            'ffprobe -v error -count_frames -show_entries stream=width,height,nb_read_frames,duration,pix_fmt -of json %s',
            escapeshellarg($out),
        )), true)['streams'][0];
        self::assertSame([320, 180, '30', 'yuv420p'], [$probe['width'], $probe['height'], $probe['nb_read_frames'], $probe['pix_fmt']]);
        self::assertEqualsWithDelta(1.0, (float) $probe['duration'], 0.001);

        // Frame 14 is t=0.467 (red), frame 15 is t=0.5 (blue).
        [$r, , $b] = self::color($out, 14);
        self::assertGreaterThan($b + 80, $r);
        [$r, , $b] = self::color($out, 15);
        self::assertGreaterThan($r + 80, $b);
    }

    public function testParallelWorkersGiveTheSameFrames(): void
    {
        (new Renderer())->render(self::page(), $this->dir . '/one.mp4', $this->options());
        $result = (new Renderer())->render(self::page(), $this->dir . '/three.mp4', $this->options(['workers' => 3]));

        self::assertSame(30, $result->frames);
        self::assertSame(self::frameHash($this->dir . '/one.mp4'), self::frameHash($this->dir . '/three.mp4'));
    }

    public function testDurationOptionOverridesThePage(): void
    {
        $result = (new Renderer())->render(self::page(), $this->dir . '/short.mp4', $this->options(['duration' => 0.5, 'fps' => 10]));

        self::assertSame(5, $result->frames);
    }

    public function testPageErrorsFailWithoutLeavingAFile(): void
    {
        file_put_contents($this->dir . '/throws.html', '<script>window.__mg = { duration: 1, seek: function (t) { if (t > 0.2) throw new Error("boom at " + t); } };</script>');
        $out = $this->dir . '/fail.mp4';

        try {
            (new Renderer())->render($this->dir . '/throws.html', $out, $this->options(['workers' => 2]));
            self::fail('Expected RenderException');
        } catch (RenderException $e) {
            self::assertStringContainsString('boom at', $e->getMessage());
        }
        self::assertFileDoesNotExist($out);
    }

    public function testAPageWithoutTheContractFails(): void
    {
        file_put_contents($this->dir . '/plain.html', '<p>no __mg</p>');

        $this->expectException(RenderException::class);
        $this->expectExceptionMessage('window.__mg is not defined');

        (new Renderer())->render($this->dir . '/plain.html', $this->dir . '/x.mp4', $this->options(['readyTimeoutMs' => 500]));
    }

    public function testACustomFrameSourceCanReplaceChrome(): void
    {
        // Any FrameSource works: here a still JPEG made by ffmpeg, no browser.
        $jpeg = (string) shell_exec('ffmpeg -v error -f lavfi -i color=c=green:s=320x180 -frames:v 1 -f mjpeg -');
        $source = new class ($jpeg) implements FrameSource {
            /** @var list<float> */
            public array $seen = [];

            public function __construct(private readonly string $jpeg)
            {
            }

            public function open(string $url): float
            {
                return 0.4;
            }

            public function frameAt(float $seconds): string
            {
                $this->seen[] = $seconds;
                return $this->jpeg;
            }

            public function frames(array $times): \Generator
            {
                foreach ($times as $i => $t) {
                    yield $i => $this->frameAt($t);
                }
            }

            public function close(): void
            {
            }
        };

        $result = (new Renderer(static fn (): FrameSource => $source))->render(self::page(), $this->dir . '/green.mp4', $this->options(['fps' => 10]));

        self::assertSame(4, $result->frames);
        self::assertSame([0.0, 0.1, 0.2, 0.3], $source->seen);
        [$r, $g] = self::color($this->dir . '/green.mp4', 2);
        self::assertGreaterThan($r + 50, $g);
    }
}
