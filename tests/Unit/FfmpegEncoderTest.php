<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Tests\Unit;

use JmFenixDev\MotionEngine\Encode\FfmpegEncoder;
use JmFenixDev\MotionEngine\RenderOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FfmpegEncoder::class)]
final class FfmpegEncoderTest extends TestCase
{
    public function testSilentCommandReadsJpegsFromStdin(): void
    {
        $command = (new FfmpegEncoder(new RenderOptions(fps: 25, crf: 18, preset: 'slow', ffmpegBinary: '/opt/ffmpeg')))
            ->command('/out/video.mp4', 2.0);
        $line = implode(' ', $command);

        self::assertSame('/opt/ffmpeg', $command[0]);
        self::assertStringContainsString('-f image2pipe -framerate 25 -c:v mjpeg -i pipe:0', $line);
        self::assertStringContainsString('-c:v libx264 -preset slow -crf 18 -pix_fmt yuv420p -r 25', $line);
        // Full-range BT.601 JPEGs become limited-range BT.709, tagged.
        self::assertStringContainsString('out_range=tv', $line);
        self::assertStringContainsString('-colorspace bt709', $line);
        self::assertStringNotContainsString('-c:a', $line);
        self::assertSame(['-t', '2.000000', '-movflags', '+faststart', '/out/video.mp4'], array_slice($command, -5));
    }

    public function testAudioIsMappedAndEncodedAsAac(): void
    {
        $line = implode(' ', (new FfmpegEncoder(new RenderOptions(audioPath: '/a/voice.wav')))->command('/out.mp4', 1.5));

        self::assertStringContainsString('-i pipe:0 -i /a/voice.wav -map 0:v:0 -map 1:a:0', $line);
        self::assertStringContainsString('-c:a aac -b:a 192k', $line);
        self::assertStringContainsString('-t 1.500000', $line);
    }
}
