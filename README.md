# php-motion-engine

Render HTML animation to MP4 from PHP. The engine loads a page in headless
Chrome, seeks its animation timeline to each frame's exact time, captures a JPEG
and streams it straight into ffmpeg. Because frames are seeked rather than played,
the output is exact no matter how slow capture is.

This package is only the renderer: page in, MP4 out. For narrated videos built
from scenes, voice clips, music and captions, see
[php-motion-composition](https://github.com/jmsv23/php-motion-composition), which
sits on top of it. You never need it to use the engine.

Status: early development (0.1.x-dev); the API may change before 1.0.

## Why

This project is inspired by my earlier work on
[fenix-animate](https://github.com/jmsv23/fenix-animate), a framework for narrated
motion-graphics videos built on Node.js tooling. php-motion-engine brings the same
approach to PHP: applications such as CMSs and PHP backends can render
timeline-driven HTML animations to video themselves, without depending on a Node.js
toolchain. All it needs on the server is Chrome and ffmpeg.

## Requirements

- PHP ≥ 8.2
- Chrome or Chromium (set `CHROME_PATH` or pass `--chrome`)
- ffmpeg with libx264 and aac

```bash
composer require jmfenixdev/php-motion-engine
```

## The page contract

The page must define one global:

```js
window.__mg = {
  duration: 6,          // seconds
  seek(t) { /* put the page in its state at t seconds; may return a Promise */ },
  ready: optionalPromise // awaited once before the first frame
};
```

Before the first frame the engine also waits for `document.fonts.ready` and decodes
every `<img>`.

**Only `seek()` may move the page.** No CSS `animation`/`transition`, autoplaying
`<video>`, `Date.now()`/`performance.now()`-driven motion or free-running
`requestAnimationFrame` loops: the engine can't control those clocks, so they would
render differently every time. Any animation library with a seekable timeline works
(GSAP `tl.seek(t, false)`, anime.js `seek`, Web Animations `currentTime`, or plain JS).

If the page paints on `requestAnimationFrame` (canvas, WebGL), pass `--raf` so the
engine waits one frame after each seek (≈16 ms extra per frame). DOM/SVG pages
don't need it.

## CLI

```bash
vendor/bin/motion render <bundle-dir|page.html|url> out.mp4 [--audio=narration.m4a] [--workers=4]
```

Options: `--audio`, `--duration`, `--workers` (1), `--fps` (30), `--width` (1920),
`--height` (1080), `--quality` (JPEG, 92), `--crf` (20), `--preset` (medium),
`--chrome`, `--ffmpeg`, `--raf`.

## PHP

```php
use JmFenixDev\MotionEngine\Renderer;
use JmFenixDev\MotionEngine\RenderOptions;

$result = (new Renderer())->render('path/to/bundle', '/tmp/out.mp4', new RenderOptions(
    audioPath: '/tmp/narration.m4a',
    workers: 4,
    onProgress: fn (int $frame, int $total) => printf("%d/%d\r", $frame, $total),
));
echo $result->summary(), "\n";
```

`Renderer` accepts a factory for its `FrameSource`, so frames can come from
something other than Chrome (the tests use a still JPEG).

## Parallel capture

`workers: N` (`--workers=N`) runs N Chrome processes, each capturing every Nth
frame, while frames are still encoded in order. On a 16-core machine a 1062-frame
1080p page took 53.7 s with 1 worker, 27.4 s with 2, 14.7 s with 4 and 11.0 s
with 8.

With one worker, renders are bit-identical run to run. With several, frames that
scale text or shapes can differ by sub-visual rasterisation noise (≥ 50 dB PSNR)
between worker counts and occasionally between runs, because Chrome's raster
choices depend on which frames it painted before and on load. Use one worker when
you need byte-reproducible output (caching, golden-file tests).

## Output

H.264 `yuv420p` (BT.709, limited range), CRF 20, AAC 192k, `+faststart`. Video
length is exactly `round(duration × fps)` frames; audio is trimmed to match. A
failed render throws `RenderException` and leaves no partial file behind.

## Example

`examples/hello/`: a hand-written page (title → big-number count-up, rise
transition, per-frame timecode) and `sync-beeps.m4a` (beeps at 0, 3.4 and 3.9 s,
the scene and number cuts) to check audio sync by ear.

```bash
vendor/bin/motion render vendor/jmfenixdev/php-motion-engine/examples/hello /tmp/hello.mp4 \
  --audio=vendor/jmfenixdev/php-motion-engine/examples/hello/sync-beeps.m4a
```

The example vendors GSAP 3.14.2 (`examples/hello/lib/gsap.min.js`), which is under
GSAP's own no-charge license, not this package's license. The engine itself
doesn't depend on GSAP.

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
