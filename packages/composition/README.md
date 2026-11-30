# php-motion-composition

Narrated motion-graphics videos from a composition JSON: scenes in order, one
narration clip per scene, an optional music bed and captions. It times the scenes
from the clips, mixes the soundtrack, hands the page its timing data, renders it
with [php-motion-engine](https://github.com/jmsv23/php-motion-engine) and writes
WebVTT captions next to the MP4.

The same composition and clips always produce the same video: no timing is
measured while rendering, everything is derived from the clips before the first
frame.

Status: early development (0.1.x-dev); the API may change before 1.0.

## Requirements

- PHP ≥ 8.2
- Chrome or Chromium, ffmpeg and ffprobe
- [jmfenixdev/php-motion-engine](https://github.com/jmsv23/php-motion-engine) (installed with it)

```bash
composer require jmfenixdev/php-motion-composition
```

## Compositions

([schema](schema/composition.schema.json), [example](examples/composition/composition.json))

```json
{
  "version": 1,
  "page": "page",
  "timing": { "lead": 0.3, "gap": 0.4, "overlap": 0.5, "tail": 1.0 },
  "scenes": [
    { "id": "intro", "type": "title", "narration": "Rendered by PHP, one frame at a time.",
      "audio": "audio/01.m4a", "cues": { "highlight": "PHP" }, "fields": { "title": "Rendered in PHP" } },
    { "id": "end", "type": "logo", "duration": 2.5 }
  ],
  "music": { "file": "bed.m4a", "gain": -14, "duck": true },
  "captions": { "maxLineChars": 42, "maxLines": 2 }
}
```

What happens to it:

- **Timing.** Each scene lasts `lead + clip + gap` (at least `duration`), back to
  back, starts snapped to the frame grid. A scene stays on screen `overlap` seconds
  into the next one so transitions have both scenes to work with. Cue words get an
  estimated time from their position in the narration (letters, digits and
  punctuation pauses weigh the clip); no forced alignment needed. Measured against
  WhisperX on the example: 0.2 s mean error.
- **Page data.** The page directory is copied to a temp bundle with `mg-data.js`,
  which sets `window.__mgData` (duration and, per scene: `start`, `next`, `end`,
  `voiceStart`, `voiceEnd`, `cues`, `fields`, `type`, `narration`). A
  `<script src="mg-data.js">` is added at the top of `<head>` unless the page
  loads it itself. The page builds its timeline from that data and defines the
  engine's `window.__mg = { duration, seek(t) }`.
- **Lint.** Before rendering, the page is checked for CSS animations/transitions,
  `<video>` and wall-clock time (`Date.now()`, `performance.now()`, `new Date()`).
  Minified files are skipped; add globs with `"lint": {"ignore": [...]}` or render
  with `--no-lint`.
- **Audio.** Clips are placed at their voice start (`adelay` + `amix`). The bed
  loops to the video length, is normalised to −16 LUFS + `gain`, faded in/out and
  ducked by the voice (`sidechaincompress`, about 6–10 dB of extra reduction while
  someone speaks). Narration clips should already be around −16 LUFS.
- **Captions.** WebVTT next to the MP4 (`out.vtt`). One cue per sentence; long
  sentences split into balanced cues of at most `maxLines` × `maxLineChars`.

The work directory (bundle + `audio.wav`) is deleted on success and kept on
failure, so the exact page Chrome saw can be opened in a browser.

## CLI

```bash
vendor/bin/motion-compose render composition.json out.mp4 [--workers=4]
vendor/bin/motion-compose timing composition.json     # scene windows + cue times; page data as JSON
vendor/bin/motion-compose lint <page-dir>
```

Render options: `--workers`, `--quality`, `--crf`, `--preset`, `--chrome`,
`--ffmpeg`, `--ffprobe`, `--raf`, `--no-lint`, `--keep`. Size, fps and duration
come from the composition.

## PHP

```php
use JmFenixDev\MotionComposition\CompositionRenderer;
use JmFenixDev\MotionEngine\RenderOptions;

$result = (new CompositionRenderer())->render('video/composition.json', '/tmp/out.mp4', new RenderOptions(workers: 4));
echo $result->captionsPath, ' ', $result->timeline->duration, "s\n";
```

Build compositions in code with `Composition`/`Scene`/`Music` instead of JSON, or
validate JSON from elsewhere with `CompositionLoader::fromArray($data, $baseDir)`
(it reports every problem at once). `CompositionRenderer::timeline()` resolves
timing without rendering, e.g. to drive a live preview with the same data.
Pass `new FfprobeAudioProbe('/path/to/ffprobe')` to the constructor to use another
ffprobe.

## Example

`examples/composition/`: five scenes driven by `window.__mgData`, four narration
clips (generated with [Voicebox](https://github.com/jamiepine/voicebox),
Qwen3-TTS, a designed voice), a music bed synthesised with ffmpeg, cue-timed
animation and captions.

```bash
vendor/bin/motion-compose render vendor/jmfenixdev/php-motion-composition/examples/composition/composition.json /tmp/composition.mp4 --workers=4
```

The example vendors GSAP 3.14.2 (`page/lib/gsap.min.js`), which is under GSAP's
own no-charge license, not this package's license.

## Tests

```bash
composer test:unit          # no external tools
composer test:integration   # needs Chrome/Chromium (or CHROME_PATH), ffmpeg and ffprobe
composer analyse            # phpstan level 8
```

## License

Apache License 2.0 — see [LICENSE](LICENSE) and [NOTICE](NOTICE). Keep the NOTICE
file with any redistribution. GSAP in `examples/` is excluded (see above).

This package is developed in the [php-motion](https://github.com/jmsv23/php-motion)
monorepo; this repository is a read-only split. Send issues and pull requests there.
