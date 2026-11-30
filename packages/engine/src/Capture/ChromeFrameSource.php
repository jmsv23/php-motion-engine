<?php

declare(strict_types=1);

namespace JmFenixDev\MotionEngine\Capture;

use HeadlessChromium\Browser;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Communication\Message;
use HeadlessChromium\Page;
use JmFenixDev\MotionEngine\Exception\RenderException;
use JmFenixDev\MotionEngine\RenderOptions;

/**
 * Captures frames from headless Chrome over the DevTools protocol.
 *
 * Page contract: the page defines window.__mg = { duration, seek(t) } where
 * seek() may return a Promise, and optionally window.__mg.ready (a Promise
 * the engine awaits before the first frame). Nothing on the page may animate
 * on its own clock; only seek() moves it.
 */
final class ChromeFrameSource implements FrameSource
{
    /**
     * Chrome flags that keep frames deterministic and the process container-friendly.
     */
    private const FLAGS = [
        '--hide-scrollbars',
        '--mute-audio',
        '--allow-file-access-from-files',
        '--font-render-hinting=none',
        '--force-color-profile=srgb',
        '--disable-dev-shm-usage',
        '--disable-background-timer-throttling',
        '--disable-backgrounding-occluded-windows',
        '--disable-renderer-backgrounding',
        '--disable-extensions',
        '--no-first-run',
        '--no-default-browser-check',
    ];

    private const READY_JS = <<<'JS'
(async () => {
  const deadline = Date.now() + %d;
  while (!window.__mg) {
    if (Date.now() > deadline) throw new Error('window.__mg is not defined');
    await new Promise((r) => setTimeout(r, 20));
  }
  if (window.__mg.ready) await window.__mg.ready;
  await document.fonts.ready;
  await Promise.all(Array.from(document.images).map((img) => img.decode().catch(() => null)));
  const d = Number(window.__mg.duration);
  if (!(d > 0)) throw new Error('window.__mg.duration must be a positive number');
  return d;
})()
JS;

    /**
     * Seek, optionally followed by one requestAnimationFrame for pages that
     * paint on rAF (canvas/WebGL). DOM/SVG pages don't need it: the screenshot
     * itself produces a fresh frame from the current DOM.
     */
    private const SEEK_JS = <<<'JS'
(async () => {
  await window.__mg.seek(%s);
  if (%s) await new Promise((r) => requestAnimationFrame(() => r()));
  return true;
})()
JS;

    private ?Browser $browser = null;
    private ?Page $page = null;

    public function __construct(private readonly RenderOptions $options)
    {
    }

    public function open(string $url): float
    {
        $this->close();
        try {
            $factory = new BrowserFactory($this->options->chromeBinary);
            $this->browser = $factory->createBrowser([
                'headless' => true,
                'noSandbox' => true,
                'windowSize' => [$this->options->width, $this->options->height],
                'customFlags' => self::FLAGS,
                'sendSyncDefaultTimeout' => $this->options->readyTimeoutMs,
            ]);
            $this->page = $this->browser->createPage();
            $this->send('Emulation.setDeviceMetricsOverride', [
                'width' => $this->options->width,
                'height' => $this->options->height,
                'deviceScaleFactor' => 1,
                'mobile' => false,
            ]);
            $this->page->navigate($url)->waitForNavigation(Page::LOAD, $this->options->readyTimeoutMs);

            $duration = $this->evaluate(
                sprintf(self::READY_JS, $this->options->readyTimeoutMs),
                $this->options->readyTimeoutMs + 1000,
            );
            if (!is_int($duration) && !is_float($duration)) {
                throw new RenderException('window.__mg.duration did not return a number.');
            }
        } catch (RenderException $e) {
            $this->close();
            throw $e;
        } catch (\Throwable $e) {
            $this->close();
            throw new RenderException(sprintf('Could not open %s in Chrome: %s', $url, $e->getMessage()), 0, $e);
        }

        return (float) $duration;
    }

    public function frameAt(float $seconds): string
    {
        if ($this->page === null) {
            throw new RenderException('Frame source is not open.');
        }
        try {
            // JSON keeps the float exact and locale-independent.
            $this->evaluate(sprintf(
                self::SEEK_JS,
                json_encode($seconds),
                $this->options->waitAnimationFrame ? 'true' : 'false',
            ));
            $data = $this->send('Page.captureScreenshot', [
                'format' => 'jpeg',
                'quality' => $this->options->jpegQuality,
                'optimizeForSpeed' => true,
            ])->getResultData('data');
        } catch (\Throwable $e) {
            throw new RenderException(sprintf('Frame at %.3fs failed: %s', $seconds, $e->getMessage()), 0, $e);
        }

        $jpeg = is_string($data) ? base64_decode($data, true) : false;
        if ($jpeg === false || $jpeg === '') {
            throw new RenderException(sprintf('Chrome returned no image for the frame at %.3fs.', $seconds));
        }
        return $jpeg;
    }

    public function frames(array $times): \Generator
    {
        foreach ($times as $i => $t) {
            yield $i => $this->frameAt($t);
        }
    }

    public function close(): void
    {
        $this->page = null;
        if ($this->browser !== null) {
            try {
                $this->browser->close();
            } catch (\Throwable) {
                // Chrome is already gone; nothing to release.
            }
            $this->browser = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    /**
     * Evaluates an expression, awaiting promises, and returns its JSON value.
     *
     * chrome-php's Page::evaluate() ignores exceptionDetails when a promise
     * rejects, which would hide page errors, so this checks it explicitly.
     */
    private function evaluate(string $expression, ?int $timeoutMs = null): mixed
    {
        $response = $this->send('Runtime.evaluate', [
            'expression' => $expression,
            'awaitPromise' => true,
            'returnByValue' => true,
        ], $timeoutMs);

        $details = $response->getResultData('exceptionDetails');
        if (is_array($details)) {
            $message = $details['exception']['description'] ?? $details['text'] ?? 'unknown error';
            throw new RenderException('Page script error: ' . strtok((string) $message, "\n"));
        }
        $result = $response->getResultData('result');
        return is_array($result) ? ($result['value'] ?? null) : null;
    }

    /**
     * Sends a raw DevTools command on the page session and checks the response.
     *
     * @param array<string, mixed> $params
     */
    private function send(
        string $method,
        array $params,
        ?int $timeoutMs = null,
    ): \HeadlessChromium\Communication\Response {
        if ($this->page === null) {
            throw new RenderException('Frame source is not open.');
        }
        $response = $this->page->getSession()->sendMessageSync(new Message($method, $params), $timeoutMs);
        if (!$response->isSuccessful()) {
            throw new RenderException(sprintf('%s failed: %s', $method, $response->getErrorMessage()));
        }
        return $response;
    }
}
