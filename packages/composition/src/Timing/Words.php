<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Timing;

/**
 * Splits narration into words and estimates how long each takes to say.
 *
 * There is no forced alignment: a word's share of the clip is proportional to
 * its spoken weight (letters, with digits counting extra because "1,250" is
 * said as several words) plus a pause after punctuation. Good enough to land a
 * cue within a few hundred milliseconds and to time captions.
 */
final class Words
{
    /** Weight added after a word ending in , ; : (short pause). */
    private const SHORT_PAUSE = 3.0;

    /** Weight added after a word ending in . ! ? (sentence pause). */
    private const LONG_PAUSE = 6.0;

    /**
     * @return list<array{text: string, norm: string, weight: float}>
     *   text: the word as written (with punctuation), norm: lowercase letters
     *   and digits only, weight: relative speaking time.
     */
    public static function split(string $text): array
    {
        $words = [];
        foreach (preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $raw) {
            $norm = self::normalize($raw);
            $letters = (int) preg_match_all('/\p{L}/u', $raw);
            $digits = (int) preg_match_all('/\p{N}/u', $raw);
            $symbols = (int) preg_match_all('/[%$€£&+@#]/u', $raw);
            $weight = $letters + 3.0 * $digits + 5.0 * $symbols;
            if ($weight <= 0.0) {
                // A lone dash or symbol: a short beat, still a caption token.
                $weight = 1.0;
            } else {
                $weight += 1.0;
            }
            if (preg_match('/[.!?…]["\'”’)\]]*$/u', $raw) === 1) {
                $weight += self::LONG_PAUSE;
            } elseif (preg_match('/[,;:]["\'”’)\]]*$/u', $raw) === 1) {
                $weight += self::SHORT_PAUSE;
            }
            $words[] = ['text' => $raw, 'norm' => $norm, 'weight' => $weight];
        }
        return $words;
    }

    /**
     * Lowercase letters and digits only, so "Growth," matches the cue "growth".
     */
    public static function normalize(string $text): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $text));
    }

    /**
     * Finds the first occurrence of a word or phrase.
     *
     * @param list<array{text: string, norm: string, weight: float}> $words
     * @return int|null Index of the phrase's first word.
     */
    public static function find(array $words, string $phrase): ?int
    {
        $needle = array_values(array_filter(
            array_map(self::normalize(...), preg_split('/\s+/u', trim($phrase)) ?: []),
            static fn (string $w): bool => $w !== '',
        ));
        $n = count($needle);
        if ($n === 0) {
            return null;
        }
        for ($i = 0, $last = count($words) - $n; $i <= $last; $i++) {
            for ($j = 0; $j < $n; $j++) {
                if ($words[$i + $j]['norm'] !== $needle[$j]) {
                    continue 2;
                }
            }
            return $i;
        }
        return null;
    }

    /**
     * Spreads the words over [start, end] by weight.
     *
     * @return list<TimedWord>
     */
    public static function timed(string $text, float $start, float $end): array
    {
        $words = self::split($text);
        $total = array_sum(array_column($words, 'weight'));
        if ($total <= 0.0 || $end <= $start) {
            return [];
        }
        $span = $end - $start;
        $timed = [];
        $acc = 0.0;
        foreach ($words as $w) {
            $wStart = $start + $span * $acc / $total;
            $acc += $w['weight'];
            $timed[] = new TimedWord($w['text'], $w['norm'], $wStart, $start + $span * $acc / $total);
        }
        return $timed;
    }
}
