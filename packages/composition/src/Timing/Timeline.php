<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition\Timing;

use JmFenixDev\MotionComposition\Composition;

/**
 * A composition with every scene placed in time.
 */
final class Timeline
{
    /**
     * @param list<SceneTiming> $scenes
     * @param float $duration Video length in seconds (a whole number of frames).
     */
    public function __construct(
        public readonly Composition $composition,
        public readonly array $scenes,
        public readonly float $duration,
    ) {
    }

    public function frames(): int
    {
        return (int) round($this->duration * $this->composition->fps);
    }

    /**
     * The data the page receives as window.__mgData.
     *
     * @return array<string, mixed>
     */
    public function pageData(): array
    {
        $c = $this->composition;
        return [
            'version' => 1,
            'width' => $c->width,
            'height' => $c->height,
            'fps' => $c->fps,
            'duration' => $this->duration,
            'scenes' => array_map(static fn (SceneTiming $s): array => [
                'id' => $s->scene->id,
                'index' => $s->index,
                'type' => $s->scene->type,
                'start' => $s->start,
                'next' => $s->next,
                'end' => $s->end,
                'voiceStart' => $s->voiceStart,
                'voiceEnd' => $s->voiceEnd,
                'narration' => $s->scene->narration,
                'cues' => (object) $s->cues,
                'fields' => (object) $s->scene->fields,
            ], $this->scenes),
        ];
    }
}
