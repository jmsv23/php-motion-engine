<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Timing;

use JmFenixDev\MotionComposition\Audio\AudioProbe;
use JmFenixDev\MotionComposition\Composition;

/**
 * Places scenes back to back from their narration clip lengths.
 *
 * A scene with audio lasts lead + clip + gap (at least `duration` and
 * `minScene`); one without lasts `duration`. Scene starts are snapped to the
 * frame grid so transitions begin on a whole frame. Deterministic: the same
 * composition and clips always give the same timeline.
 */
final class TimingResolver
{
    public function __construct(private readonly AudioProbe $probe)
    {
    }

    public function resolve(Composition $composition): Timeline
    {
        $t = $composition->timing;
        $fps = $composition->fps;
        $snap = static fn (float $s): float => ceil(round($s * $fps, 6)) / $fps;

        /** @var list<array{0: \JmFenixDev\MotionComposition\Scene, 1: float, 2: float, 3: ?float, 4: ?float}> $windows */
        $windows = [];
        $cursor = 0.0;
        foreach ($composition->scenes as $scene) {
            $start = $cursor;
            $voiceStart = $voiceEnd = null;
            $length = max($t->minScene, $scene->duration ?? 0.0);
            if ($scene->audio !== null) {
                $clip = $this->probe->duration($scene->audio);
                $voiceStart = round($start + $t->lead, 6);
                $voiceEnd = round($voiceStart + $clip, 6);
                $length = max($length, $t->lead + $clip + $t->gap);
            }
            $next = $snap($start + $length);
            $windows[] = [$scene, $start, $next, $voiceStart, $voiceEnd];
            $cursor = $next;
        }
        $duration = $snap($cursor + $t->tail);

        $scenes = [];
        $last = count($windows) - 1;
        foreach ($windows as $i => [$scene, $start, $next, $voiceStart, $voiceEnd]) {
            $end = $i === $last ? $duration : min($duration, $next + $t->overlap);
            $words = [];
            $cues = [];
            if ($scene->narration !== null) {
                // Without audio the narration is spread over the scene window
                // (lead to gap), so captions and cues still work.
                $from = $voiceStart ?? $start + min($t->lead, ($next - $start) / 4);
                $to = $voiceEnd ?? max($from, $next - min($t->gap, ($next - $start) / 4));
                $words = Words::timed($scene->narration, $from, $to);
                $split = Words::split($scene->narration);
                foreach ($scene->cues as $name => $phrase) {
                    $index = Words::find($split, $phrase);
                    if ($index !== null && isset($words[$index])) {
                        $cues[$name] = round($words[$index]->start, 3);
                    }
                }
            }
            $scenes[] = new SceneTiming(
                $scene,
                $i,
                round($start, 6),
                round($next, 6),
                round($end, 6),
                $voiceStart,
                $voiceEnd,
                $cues,
                $words,
            );
        }

        return new Timeline($composition, $scenes, round($duration, 6));
    }
}
