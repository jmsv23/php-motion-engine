# php-motion-engine

Render HTML motion graphics to MP4 from PHP. The engine loads a page in headless
Chrome, seeks its animation timeline to each frame's exact time, captures a JPEG
and streams it straight into ffmpeg. Because frames are seeked rather than played,
the output is exact no matter how slow capture is.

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
vendor/bin/motion render <bundle-dir|page.html|url> out.mp4 [--audio=narration.m4a]
```

Options: `--duration`, `--fps` (30), `--width` (1920), `--height` (1080),
`--quality` (JPEG, 92), `--crf` (20), `--preset` (medium), `--chrome`, `--ffmpeg`, `--raf`.

## PHP

```php
use JmFenixDev\MotionEngine\Renderer;
use JmFenixDev\MotionEngine\RenderOptions;

$result = (new Renderer())->render('path/to/bundle', '/tmp/out.mp4', new RenderOptions(
    audioPath: '/tmp/narration.m4a',
    onProgress: fn (int $frame, int $total) => printf("%d/%d\r", $frame, $total),
));
echo $result->frames, ' frames in ', round($result->elapsedSeconds, 1), "s\n";
```

## Output

H.264 `yuv420p` (BT.709, limited range), CRF 20, AAC 192k, `+faststart`. Video
length is exactly `round(duration × fps)` frames; audio is trimmed to match. A failed
render throws `RenderException` and leaves no partial file behind.

## Example

`examples/hello/` — two scenes (title → big-number count-up) with a rise
transition, a per-frame timecode overlay and `sync-beeps.m4a` (beeps at 0, 3.4 and
3.9 s, the scene and number cuts) to check audio sync by ear.

```bash
vendor/bin/motion render packages/php-motion-engine/examples/hello /tmp/hello.mp4 \
  --audio=packages/php-motion-engine/examples/hello/sync-beeps.m4a
```

The example vendors GSAP 3.14.2 (`examples/hello/lib/gsap.min.js`), which is under
GSAP's own no-charge license, not this package's license.

## License

Apache License 2.0 — see [LICENSE](LICENSE) and [NOTICE](NOTICE). Keep the NOTICE
file with any redistribution. GSAP in `examples/` is excluded (see above).
