<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Backend\Dompdf\Tests;

use Dompdf\Exception;
use KNPLabs\Snappy\Backend\Dompdf\DompdfFactory;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Exception\FileNotFoundException;
use KNPLabs\Snappy\Core\Exception\GenerationFailedException;
use KNPLabs\Snappy\Core\Filesystem\SplResourceInfo;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

/**
 * @internal
 */
#[CoversNothing]
final class DomAdapterTest extends TestCase
{
    private DompdfFactory $factory;

    private Options $options;

    protected function setUp(): void
    {
        $this->factory = new DompdfFactory(new Psr17Factory());
        $this->options = Options::create()
            ->withExtraOptions(
                [
                    'construct' => [
                        'chroot' => __DIR__,
                    ],
                ]
            )
        ;
    }

    public function testGenerateFromDOMDocument(): void
    {
        $document = new \DOMDocument();
        $document->loadHTMLFile(__DIR__.'/files/order.html');

        $domPdfAdapter = $this->factory->create($this->options);
        $stream = $domPdfAdapter->generateFromDOMDocument($document);

        $this->assertPdfStreamEqualsFile($stream, __DIR__.'/files/order.pdf');
    }

    public function testGenerateFromHtmlFile(): void
    {
        $file = new \SplFileInfo(__DIR__.'/files/order.html');

        $domPdfAdapter = $this->factory->create($this->options);
        $stream = $domPdfAdapter->generateFromHtmlFile($file);

        $this->assertPdfStreamEqualsFile($stream, __DIR__.'/files/order.pdf');
    }

    public function testGenerateFromHtml(): void
    {
        $html = file_get_contents(__DIR__.'/files/order.html');

        self::assertNotFalse($html);

        $domPdfAdapter = $this->factory->create($this->options);
        $stream = $domPdfAdapter->generateFromHtml($html);

        $this->assertPdfStreamEqualsFile($stream, __DIR__.'/files/order.pdf');
    }

    public function testGenerateFromHtmlFileThrowsWhenFileIsMissing(): void
    {
        $domPdfAdapter = $this->factory->create($this->options);

        $this->expectException(FileNotFoundException::class);
        $this->expectExceptionMessage('File not found:');

        $domPdfAdapter->generateFromHtmlFile(new \SplFileInfo(__DIR__.'/files/missing.html'));
    }

    public function testGenerateFromHtmlFileThrowsWhenDompdfFails(): void
    {
        $outsideChroot = SplResourceInfo::fromTmpFile();
        $domPdfAdapter = $this->factory->create($this->options);

        try {
            $domPdfAdapter->generateFromHtmlFile($outsideChroot);
            self::fail('Expected GenerationFailedException.');
        } catch (GenerationFailedException $exception) {
            $previous = $exception->getPrevious();

            self::assertInstanceOf(Exception::class, $previous);
            self::assertStringContainsString($previous->getMessage(), $exception->getMessage());
        }
    }

    private function assertPdfStreamEqualsFile(StreamInterface $stream, string $file): void
    {
        $to = SplResourceInfo::fromTmpFile();
        $from = $stream->detach();

        self::assertNotNull($from);

        stream_copy_to_stream($from, $to->resource);

        $path = $to->getPathname();

        $controlDocument = new \Imagick();
        $compareDocument = new \Imagick();

        $controlDocument->readImage($file);
        $compareDocument->readImage($path);

        [$diffDocument, $diffPixels] = $controlDocument
            ->compareImages($compareDocument, \Imagick::METRIC_ABSOLUTEERRORMETRIC)
        ;

        if (0.0 !== $diffPixels) {
            file_put_contents($file.'.diff.pdf', $diffDocument);
        }

        self::assertSame(0.0, $diffPixels);
    }
}
