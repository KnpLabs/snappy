<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Backend\HeadlessChrome;

use HeadlessChromium\Browser;
use HeadlessChromium\BrowserFactory;
use HeadlessChromium\Page;
use KNPLabs\Snappy\Core\Backend\Adapter\HtmlToPdf;
use KNPLabs\Snappy\Core\Backend\Adapter\Reconfigurable;
use KNPLabs\Snappy\Core\Backend\Adapter\UriToPdf;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Backend\Options\PageOrientation;
use KNPLabs\Snappy\Core\Exception\GenerationFailedException;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

final readonly class HeadlessChromeAdapter implements HtmlToPdf, UriToPdf
{
    /**
     * @use Reconfigurable<self>
     */
    use Reconfigurable;

    private const ALLOWED_URI_SCHEMES = ['http', 'https'];

    /**
     * @param positive-int $timeout seconds
     */
    public function __construct(
        HeadlessChromeFactory $factory,
        Options $options,
        private StreamFactoryInterface $streamFactory,
        private ?string $binary = null,
        private ?string $remoteUri = null,
        private int $timeout = 30,
    ) {
        $this->factory = $factory;
        $this->options = $options;
    }

    public function generateFromHtml(string $html): StreamInterface
    {
        return $this->generate(fn (Page $page) => $page->setHtml($html, $this->timeoutInMilliseconds()));
    }

    public function generateFromUri(UriInterface $url): StreamInterface
    {
        if (!\in_array(strtolower($url->getScheme()), self::ALLOWED_URI_SCHEMES, true)) {
            throw new GenerationFailedException(
                new \InvalidArgumentException(
                    \sprintf('Unsupported URI scheme "%s", expected one of: %s.', $url->getScheme(), implode(', ', self::ALLOWED_URI_SCHEMES)),
                ),
            );
        }

        return $this->generate(
            fn (Page $page) => $page
                ->navigate((string) $url)
                ->waitForNavigation(Page::LOAD, $this->timeoutInMilliseconds())
        );
    }

    /**
     * @param \Closure(Page): mixed $load
     */
    private function generate(\Closure $load): StreamInterface
    {
        $browser = null;
        $page = null;

        try {
            $browser = $this->openBrowser();
            $page = $browser->createPage();
            $load($page);

            $pdf = $page
                ->pdf($this->compilePdfOptions())
                ->getRawBinary($this->timeoutInMilliseconds())
            ;
        } catch (\Exception $exception) {
            throw new GenerationFailedException($exception);
        } finally {
            $this->release($browser, $page);
        }

        return $this
            ->streamFactory
            ->createStream($pdf)
        ;
    }

    private function openBrowser(): Browser
    {
        $options = [
            'sendSyncDefaultTimeout' => $this->timeoutInMilliseconds(),
            ...$this->compileBrowserOptions(),
        ];

        if (null !== $this->remoteUri) {
            return BrowserFactory::connectToBrowser($this->remoteUri, $options);
        }

        return (new BrowserFactory($this->binary))->createBrowser($options);
    }

    private function release(?Browser $browser, ?Page $page): void
    {
        if (null === $browser) {
            return;
        }

        if (null === $this->remoteUri) {
            $browser->close();

            return;
        }

        $page?->close();
        $browser->getConnection()->disconnect();
    }

    /**
     * @return array<mixed>
     */
    private function compileBrowserOptions(): array
    {
        $options = $this->options->extraOptions['browser'] ?? [];

        return \is_array($options) ? $options : [];
    }

    /**
     * @return array<mixed>
     */
    private function compilePdfOptions(): array
    {
        $options = $this->options->extraOptions['pdf'] ?? [];

        return [
            'landscape' => PageOrientation::Landscape === $this->options->pageOrientation,
            ...(\is_array($options) ? $options : []),
        ];
    }

    private function timeoutInMilliseconds(): int
    {
        return $this->timeout * 1000;
    }
}
