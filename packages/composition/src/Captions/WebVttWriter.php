<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Captions;

use JmFenixDev\MotionComposition\CaptionSettings;
use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionComposition\Timing\TimedWord;
use JmFenixDev\MotionComposition\Timing\Timeline;

/**
 * Builds WebVTT captions from the narration's estimated word times.
 *
 * Each sentence becomes one cue when it fits in maxLines lines of
 * maxLineChars; a longer sentence is split into the fewest cues that fit, of
 * about equal length (so no one-word orphan cue). Lines within a cue are
 * balanced the same way. A cue never crosses a scene boundary.
 */
final class WebVttWriter
{
    public function __construct(private readonly CaptionSettings $settings = new CaptionSettings())
    {
    }

    public function build(Timeline $timeline): string
    {
        $cues = [];
        foreach ($timeline->scenes as $scene) {
            foreach ($this->group($scene->words) as $group) {
                $cues[] = $group;
            }
        }

        $out = "WEBVTT\n";
        foreach ($cues as $n => [$start, $end, $lines]) {
            $next = $cues[$n + 1][0] ?? null;
            if ($next !== null && $end > $next) {
                $end = $next;
            }
            $out .= sprintf("\n%d\n%s --> %s\n%s\n", $n + 1, self::time($start), self::time($end), implode("\n", $lines));
        }
        return $out;
    }

    public function write(Timeline $timeline, string $path): void
    {
        if (@file_put_contents($path, $this->build($timeline)) === false) {
            throw new RenderException(sprintf('Could not write captions to %s', $path));
        }
    }

    /**
     * @param list<TimedWord> $words
     * @return list<array{0: float, 1: float, 2: list<string>}> [start, end, lines]
     */
    private function group(array $words): array
    {
        $max = $this->settings->maxLineChars;
        $cues = [];
        foreach (self::sentences($words) as $sentence) {
            foreach (self::balance($sentence, $max * $this->settings->maxLines) as $cue) {
                $lines = array_map(
                    static fn (array $line): string => self::text($line),
                    self::balance($cue, $max),
                );
                $cues[] = [$cue[0]->start, $cue[count($cue) - 1]->end, $lines];
            }
        }
        return $cues;
    }

    /**
     * @param list<TimedWord> $words
     * @return list<non-empty-list<TimedWord>>
     */
    private static function sentences(array $words): array
    {
        $sentences = [];
        $current = [];
        foreach ($words as $word) {
            $current[] = $word;
            if (preg_match('/[.!?…]["\'”’)\]]*$/u', $word->text) === 1) {
                $sentences[] = $current;
                $current = [];
            }
        }
        if ($current !== []) {
            $sentences[] = $current;
        }
        return $sentences;
    }

    /**
     * Splits words into the fewest pieces of at most $limit characters, with
     * piece lengths as even as possible. A single word longer than $limit
     * gets a piece of its own.
     *
     * @param non-empty-list<TimedWord> $words
     * @return list<non-empty-list<TimedWord>>
     */
    private static function balance(array $words, int $limit): array
    {
        $total = mb_strlen(self::text($words));
        $pieces = (int) max(1, ceil($total / $limit));
        $target = $total / $pieces;
        $result = [];
        $piece = [];
        $length = 0;
        foreach ($words as $word) {
            $w = mb_strlen($word->text);
            $with = $piece === [] ? $w : $length + 1 + $w;
            // Close the piece when the word would overflow the limit, or when
            // stopping here lands closer to the target than taking the word.
            $closer = $with > $target && ($with - $target) > ($target - $length);
            if ($piece !== [] && ($with > $limit || ($closer && count($result) < $pieces - 1))) {
                $result[] = $piece;
                $piece = [];
                $with = $w;
            }
            $piece[] = $word;
            $length = $with;
        }
        $result[] = $piece;
        return $result;
    }

    /**
     * @param list<TimedWord> $words
     */
    private static function text(array $words): string
    {
        return implode(' ', array_map(static fn (TimedWord $w): string => $w->text, $words));
    }

    private static function time(float $seconds): string
    {
        $ms = (int) round(max(0.0, $seconds) * 1000);
        return sprintf('%02d:%02d:%02d.%03d', intdiv($ms, 3600000), intdiv($ms, 60000) % 60, intdiv($ms, 1000) % 60, $ms % 1000);
    }
}
