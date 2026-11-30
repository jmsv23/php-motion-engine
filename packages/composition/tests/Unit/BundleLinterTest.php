<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Bundle\BundleLinter;
use JmFenixDev\MotionComposition\Tests\TempDir;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(BundleLinter::class)]
final class BundleLinterTest extends TestCase
{
    use TempDir;

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function violations(): iterable
    {
        yield 'css animation' => ['style.css', ".a { color: red;\n  animation: spin 1s infinite; }", 'style.css:2:'];
        yield 'keyframes' => ['style.css', '@keyframes spin { to { transform: rotate(1turn); } }', '(css-animation)'];
        yield 'css transition' => ['index.html', '<style>.b { transition: opacity .3s }</style>', '(css-transition)'];
        yield 'transition-property' => ['style.css', '.b { transition-property: opacity }', '(css-transition)'];
        yield 'video' => ['index.html', '<video src="a.mp4" autoplay></video>', '(video)'];
        yield 'Date.now' => ['app.js', 'const t = Date.now();', '(wall-clock)'];
        yield 'performance.now' => ['app.js', 'let t = performance.now ();', '(wall-clock)'];
        yield 'new Date()' => ['index.html', '<script>var d = new Date();</script>', '(wall-clock)'];
        yield 'svg animation' => ['art.svg', '<svg><style>circle { animation-name: pulse }</style></svg>', '(css-animation)'];
    }

    #[DataProvider('violations')]
    public function testFindsThingsThatAnimateOnTheirOwnClock(string $file, string $source, string $expected): void
    {
        $this->file($file, $source);

        $problems = (new BundleLinter())->lint($this->tempDir());

        self::assertCount(1, $problems);
        self::assertStringContainsString($expected, $problems[0]);
    }

    public function testAllowsWhatCannotMove(): void
    {
        $this->file('index.html', <<<'HTML'
            <!-- No CSS animation: or Date.now() here, see the docs. -->
            <style>
              .a { transition: none; animation: none; }
              /* transition: opacity 1s */
              .b { will-change: transform; }
            </style>
            <a href="http://example.com/x">link</a>
            <script>
              // Date.now() would break determinism
              var d = new Date(2024, 0, 1);
              var url = "https://cdn.example.com/lib.js";
            </script>
            HTML);
        $this->file('lib/vendor.min.js', 'var t=Date.now();');
        $this->file('app.js', "/* performance.now() */\nconst x = 1;");

        self::assertSame([], (new BundleLinter())->lint($this->tempDir()));
    }

    public function testIgnorePatternsAreRelativeToTheBundle(): void
    {
        $this->file('third-party/clock.js', 'Date.now()');
        $this->file('deep/nested/x.css', '.a{transition:all 1s}');
        $this->file('app.js', 'Date.now()');

        $problems = (new BundleLinter())->lint($this->tempDir(), ['third-party/*', 'deep/**']);

        self::assertCount(1, $problems);
        self::assertStringStartsWith('app.js:1:', $problems[0]);
    }

    public function testReportsEveryHitWithItsLine(): void
    {
        $this->file('app.js', "a();\nDate.now();\nb();\nperformance.now();\n");

        $problems = (new BundleLinter())->lint($this->tempDir());

        self::assertCount(2, $problems);
        self::assertStringStartsWith('app.js:2:', $problems[0]);
        self::assertStringStartsWith('app.js:4:', $problems[1]);
    }
}
