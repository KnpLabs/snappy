<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Backend\Dompdf;

use Dompdf;
use KNPLabs\Snappy\Core\Backend\Adapter\DOMDocumentToPdf;
use KNPLabs\Snappy\Core\Backend\Adapter\HtmlFileToPdf;
use KNPLabs\Snappy\Core\Backend\Adapter\HtmlToPdf;
use KNPLabs\Snappy\Core\Backend\Adapter\Reconfigurable;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Backend\Options\PageOrientation;
use KNPLabs\Snappy\Core\Exception\FileNotFoundException;
use KNPLabs\Snappy\Core\Exception\GenerationFailedException;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

final readonly class DompdfAdapter implements DOMDocumentToPdf, HtmlFileToPdf, HtmlToPdf
{
    /**
     * @use Reconfigurable<self>
     */
    use Reconfigurable;

    public function __construct(DompdfFactory $factory, Options $options, private StreamFactoryInterface $streamFactory)
    {
        $this->factory = $factory;
        $this->options = $options;
    }

    public function generateFromDOMDocument(\DOMDocument $document): StreamInterface
    {
        return $this->generate(static fn (Dompdf\Dompdf $dompdf) => $dompdf->loadDOM($document));
    }

    public function generateFromHtmlFile(\SplFileInfo $file): StreamInterface
    {
        if (false === $file->getRealPath()) {
            throw new FileNotFoundException(\sprintf('File not found: %s.', $file->getPathname()));
        }

        return $this->generate(static fn (Dompdf\Dompdf $dompdf) => $dompdf->loadHtmlFile($file->getPathname()));
    }

    public function generateFromHtml(string $html): StreamInterface
    {
        return $this->generate(static fn (Dompdf\Dompdf $dompdf) => $dompdf->loadHtml($html));
    }

    private function buildDompdf(): Dompdf\Dompdf
    {
        return new Dompdf\Dompdf($this->compileConstructOptions());
    }

    private function compileConstructOptions(): Dompdf\Options
    {
        $options = new Dompdf\Options(
            \is_array($this->options->extraOptions['construct'] ?? null)
                ? $this->options->extraOptions['construct']
                : null
        );

        if ($this->options->pageOrientation instanceof PageOrientation) {
            $options->setDefaultPaperOrientation(
                strtolower(
                    $this->options->pageOrientation->name
                )
            );
        }

        return $options;
    }

    /**
     * @return array<mixed, mixed>
     */
    private function compileOutputOptions(): array
    {
        $options = $this->options->extraOptions['output'] ?? null;

        if (false === \is_array($options)) {
            return [];
        }

        return $options;
    }

    /**
     * @param \Closure(Dompdf\Dompdf): mixed $load
     */
    private function generate(\Closure $load): StreamInterface
    {
        $dompdf = $this->buildDompdf();

        try {
            $load($dompdf);
            $dompdf->render();
        } catch (Dompdf\Exception $exception) {
            throw new GenerationFailedException($exception);
        }

        $output = $dompdf->output($this->compileOutputOptions());

        return $this
            ->streamFactory
            ->createStream($output ?: '')
        ;
    }
}
