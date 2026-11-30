# php-motion

Render motion-graphics video from PHP with headless Chrome and ffmpeg. Two
packages, developed together here and published separately:

| Package | What it does | Depends on |
|---|---|---|
| [`jmfenixdev/php-motion-engine`](packages/engine) | Renderer: a seekable HTML page in, an MP4 out. Frame-exact capture, parallel workers, H.264/AAC encode. | Chrome, ffmpeg |
| [`jmfenixdev/php-motion-composition`](packages/composition) | Narrated videos from a composition JSON: scene timing from voice clips, cue words, music bed with ducking, WebVTT captions; a scene kit (six scene types, themes, icons, YAML video templates) so a video is just data. | the engine, ffprobe, symfony/yaml |

The engine never depends on the composition package (a test enforces it), so an
application can install only the renderer and drive its own pages. The
composition package is one way to build those pages, not a requirement.

Inspired by [fenix-animate](https://github.com/jmsv23/fenix-animate), the same
approach on Node.js tooling.

## Layout

```
packages/
  engine/        jmfenixdev/php-motion-engine        bin/motion
  composition/   jmfenixdev/php-motion-composition   bin/motion-compose
.github/workflows/
  tests.yml      both packages: phpstan + unit + integration
  split.yml      pushes each package to its read-only repository on main and tags
```

## Development

```bash
composer install          # links both packages from packages/* (path repository)
composer test             # engine, then composition
composer test:unit        # no Chrome/ffmpeg needed
composer analyse          # phpstan level 8 on both

vendor/bin/motion render packages/engine/examples/hello /tmp/hello.mp4
vendor/bin/motion-compose render packages/composition/examples/composition/composition.json /tmp/c.mp4 --workers=4
vendor/bin/motion-compose render packages/composition/examples/kit/composition.json /tmp/kit.mp4 --workers=4
vendor/bin/motion-compose catalog                    # scene types, fields, icons
```

Changes that touch both packages land in one commit here; releases tag both
packages with the same version.

## Publishing

Packagist reads one `composer.json` per repository root, so each package is
mirrored to its own read-only repository by `split.yml`
([danharrin/monorepo-split-github-action](https://github.com/danharrin/monorepo-split-github-action)).
Set it up once:

1. Create the empty repositories `php-motion-engine` and `php-motion-composition`.
2. Add a `SPLIT_TOKEN` secret here (a token with push access to both).
3. Register both mirror repositories on Packagist.

## License

Apache License 2.0 — see [LICENSE](LICENSE) and [NOTICE](NOTICE). GSAP vendored
in the examples is under its own license.
