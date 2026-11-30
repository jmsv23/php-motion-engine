<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Tests\Unit;

use JmFenixDev\MotionEngine\RenderOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RenderOptions::class)]
final class RenderOptionsTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalid(): iterable
    {
        yield 'odd width' => [['width' => 1921], 'even'];
        yield 'zero fps' => [['fps' => 0], 'fps'];
        yield 'negative duration' => [['duration' => -1.0], 'duration'];
        yield 'jpeg quality' => [['jpegQuality' => 101], 'jpegQuality'];
        yield 'workers' => [['workers' => 0], 'workers'];
    }

    /**
     * @param array<string, mixed> $args
     */
    #[DataProvider('invalid')]
    public function testRejectsInvalidValues(array $args, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        new RenderOptions(...$args);
    }

    public function testWithReturnsAChangedCopy(): void
    {
        $options = new RenderOptions(fps: 25);

        $copy = $options->with(['workers' => 4, 'duration' => 2.5]);

        self::assertSame(1, $options->workers);
        self::assertSame([4, 2.5, 25], [$copy->workers, $copy->duration, $copy->fps]);
    }

    public function testWithRejectsUnknownOptions(): void
    {
        $this->expectExceptionMessage('Unknown render option "speed"');

        (new RenderOptions())->with(['speed' => 2]);
    }

    public function testCliProgressPrintsEveryTenPercentWhenNotATerminal(): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $progress = RenderOptions::cliProgress($stream);

        for ($frame = 1; $frame <= 20; $frame++) {
            $progress($frame, 20);
        }

        rewind($stream);
        $lines = explode("\n", trim((string) stream_get_contents($stream)));
        self::assertSame('frame 2/20 (10%)', $lines[0]);
        self::assertSame('frame 20/20 (100%)', end($lines));
        self::assertCount(10, $lines);
    }
}
