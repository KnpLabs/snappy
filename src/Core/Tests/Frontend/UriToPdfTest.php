<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Core\Tests\Frontend;

use KNPLabs\Snappy\Core\Backend\Adapter;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Backend\Options\PageOrientation;
use KNPLabs\Snappy\Core\Exception\FrontendUnsupportedBackendException;
use KNPLabs\Snappy\Core\Frontend\UriToPdf;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

/**
 * @internal
 */
#[CoversNothing]
final class UriToPdfTest extends TestCase
{
    private StreamInterface $output;

    private StreamFactoryInterface $streamFactory;

    private UriInterface $uri;

    protected function setUp(): void
    {
        $factory = new Psr17Factory();

        $this->output = self::createStub(StreamInterface::class);
        $this->streamFactory = $factory;
        $this->uri = $factory->createUri('https://example.com');
    }

    public function testWithUriToPdf(): void
    {
        $backend = $this->createMock(Adapter\UriToPdf::class);
        $frontend = new UriToPdf($backend, $this->streamFactory);

        $backend
            ->expects(self::once())
            ->method('generateFromUri')
            ->with($this->uri)
            ->willReturn($this->output)
        ;

        self::assertSame(
            $frontend->generateFromUri($this->uri),
            $this->output,
        );
    }

    public function testWithUnsupportedBackend(): void
    {
        $backend = self::createStub(Adapter\HtmlToPdf::class);
        $frontend = new UriToPdf($backend, $this->streamFactory);

        $this->expectException(FrontendUnsupportedBackendException::class);

        $frontend->generateFromUri($this->uri);
    }

    public function testWithOptions(): void
    {
        $options = Options::create()->withPageOrientation(PageOrientation::Landscape);
        $backend = $this->createMock(Adapter\UriToPdf::class);
        $configuredBackend = $this->createMock(Adapter\UriToPdf::class);
        $frontend = new UriToPdf($backend, $this->streamFactory);

        $backend
            ->expects(self::once())
            ->method('withOptions')
            ->with($options)
            ->willReturn($configuredBackend)
        ;

        $configuredBackend
            ->expects(self::once())
            ->method('generateFromUri')
            ->with($this->uri)
            ->willReturn($this->output)
        ;

        self::assertSame(
            $frontend->withOptions($options)->generateFromUri($this->uri),
            $this->output,
        );
    }
}
