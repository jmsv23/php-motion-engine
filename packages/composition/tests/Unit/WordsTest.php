<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Tests\Unit;

use JmFenixDev\MotionComposition\Timing\Words;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Words::class)]
final class WordsTest extends TestCase
{
    public function testSplitNormalizesAndWeights(): void
    {
        $words = Words::split("Growth, up 95% — again.");

        self::assertSame(['Growth,', 'up', '95%', '—', 'again.'], array_column($words, 'text'));
        self::assertSame(['growth', 'up', '95', '', 'again'], array_column($words, 'norm'));
        // "Growth," = 6 letters + 1 + short pause 3.
        self::assertSame(10.0, $words[0]['weight']);
        // Digits and symbols weigh more than letters: "95%" = 2*3 + 5 + 1.
        self::assertSame(12.0, $words[2]['weight']);
        // A lone dash is a short beat.
        self::assertSame(1.0, $words[3]['weight']);
        // Sentence end adds the long pause: 5 + 1 + 6.
        self::assertSame(12.0, $words[4]['weight']);
    }

    public function testFindIsCaseAndPunctuationInsensitive(): void
    {
        $words = Words::split('First the engine seeks the timeline. Then Chrome captures it.');

        self::assertSame(3, Words::find($words, 'Seeks'));
        self::assertSame(6, Words::find($words, 'then chrome'));
        self::assertSame(1, Words::find($words, 'the'));
        self::assertNull(Words::find($words, 'seeks timeline'));
        self::assertNull(Words::find($words, '  '));
    }

    public function testTimedSpreadsWordsOverTheWindowInOrder(): void
    {
        $timed = Words::timed('One two three four.', 2.0, 4.0);

        self::assertCount(4, $timed);
        self::assertSame(2.0, $timed[0]->start);
        self::assertEqualsWithDelta(4.0, $timed[3]->end, 1e-9);
        for ($i = 1; $i < 4; $i++) {
            self::assertEqualsWithDelta($timed[$i - 1]->end, $timed[$i]->start, 1e-9);
            self::assertGreaterThan($timed[$i]->start, $timed[$i]->end);
        }
        // "four." carries the sentence pause, so it is the longest.
        self::assertGreaterThan($timed[0]->end - $timed[0]->start, $timed[3]->end - $timed[3]->start);
    }

    public function testTimedWithEmptyWindowOrTextIsEmpty(): void
    {
        self::assertSame([], Words::timed('', 0.0, 1.0));
        self::assertSame([], Words::timed('Hello', 1.0, 1.0));
    }
}
