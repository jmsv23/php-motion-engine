<?php

declare(strict_types=1);

namespace JmFenixDev\MotionComposition;

use JmFenixDev\MotionComposition\Audio\AudioMixer;
use JmFenixDev\MotionComposition\Audio\AudioProbe;
use JmFenixDev\MotionComposition\Audio\FfprobeAudioProbe;
use JmFenixDev\MotionComposition\Bundle\BundleBuilder;
use JmFenixDev\MotionComposition\Bundle\BundleLinter;
use JmFenixDev\MotionComposition\Captions\WebVttWriter;
use JmFenixDev\MotionComposition\Exception\LintException;
use JmFenixDev\MotionComposition\Timing\Timeline;
use JmFenixDev\MotionComposition\Timing\TimingResolver;
use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionEngine\RenderOptions;
use JmFenixDev\MotionEngine\Renderer;

/**
 * Renders a composition: resolves scene timing from the narration clips,
 * mixes the soundtrack, builds and lints the bundle, captures it to MP4 and
 * writes WebVTT captions next to the video.
 *
 * The page is linted first (see BundleLinter). Work then happens in a temp
 * directory (bundle/ + audio.wav), deleted on success and kept on failure so
 * the page can be opened and debugged; the exception message names it.
 */
final class CompositionRenderer
{
    private readonly Renderer $renderer;

    private readonly AudioProbe $probe;

    /**
     * @param Renderer|null $renderer The engine renderer; a default one when null.
     * @param AudioProbe|null $probe Measures narration clips; ffprobe from PATH when null
     *   (pass new FfprobeAudioProbe('/path/to/ffprobe') to use another binary).
     */
    public function __construct(?Renderer $renderer = null, ?AudioProbe $probe = null)
    {
        $this->renderer = $renderer ?? new Renderer();
        $this->probe = $probe ?? new FfprobeAudioProbe();
    }

    /**
     * Loads a composition and resolves its timeline without rendering.
     */
    public function timeline(Composition|string $composition): Timeline
    {
        $composition = is_string($composition) ? CompositionLoader::fromFile($composition) : $composition;
        return (new TimingResolver($this->probe))->resolve($composition);
    }

    /**
     * @param Composition|string $composition A Composition or the path of a composition JSON file.
     * @param string $outputPath The MP4 to write; captions go to the same path with .vtt.
     * @param RenderOptions $options Width, height, fps and duration come from the composition.
     * @param bool $lint Refuse pages that animate on their own clock (see BundleLinter).
     * @param bool $keepWorkDir Keep the bundle and audio mix even on success.
     */
    public function render(
        Composition|string $composition,
        string $outputPath,
        RenderOptions $options = new RenderOptions(),
        bool $lint = true,
        bool $keepWorkDir = false,
    ): CompositionResult {
        $started = microtime(true);
        // Fail before any work (timing, lint, bundle, audio mix) if the video can't be written.
        $outDir = dirname($outputPath);
        if (!is_dir($outDir) || !is_writable($outDir)) {
            throw new RenderException(sprintf('Output directory does not exist or is not writable: %s', $outDir));
        }
        $timeline = $this->timeline($composition);
        $c = $timeline->composition;

        if ($lint) {
            // Lint the author's page, not the bundle: line numbers then match
            // their files, and narration text in mg-data.js can't trip a rule.
            $problems = (new BundleLinter())->lint(is_dir($c->page) ? $c->page : dirname($c->page), $c->lintIgnore);
            if ($problems !== []) {
                throw new LintException($problems);
            }
        }

        $workDir = BundleBuilder::tempDir('motion-render-');
        try {
            $bundle = (new BundleBuilder())->build($c->page, $timeline, $workDir . '/bundle');

            $mixStarted = microtime(true);
            $audioPath = $workDir . '/audio.wav';
            $hasAudio = (new AudioMixer($options->ffmpegBinary))->mix($timeline, $audioPath);
            $mixSeconds = microtime(true) - $mixStarted;

            $render = $this->renderer->render($bundle, $outputPath, $options->with([
                'width' => $c->width,
                'height' => $c->height,
                'fps' => $c->fps,
                'duration' => $timeline->duration,
                'audioPath' => $hasAudio ? $audioPath : null,
            ]));

            $captionsPath = null;
            if ($c->captions->enabled && array_filter($timeline->scenes, static fn ($s): bool => $s->words !== []) !== []) {
                $captionsPath = (string) preg_replace('/\.[^.\/]+$/', '', $outputPath) . '.vtt';
                (new WebVttWriter($c->captions))->write($timeline, $captionsPath);
            }
        } catch (\Throwable $e) {
            throw new RenderException($e->getMessage() . "\nWork directory kept for debugging: " . $workDir, 0, $e);
        }

        if (!$keepWorkDir) {
            BundleBuilder::remove($workDir);
        }
        return new CompositionResult(
            timeline: $timeline,
            render: $render,
            captionsPath: $captionsPath,
            workDir: $keepWorkDir ? $workDir : null,
            mixSeconds: $mixSeconds,
            elapsedSeconds: microtime(true) - $started,
        );
    }
}
