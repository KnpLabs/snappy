<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Backend\HeadlessChrome\Tests;

use HeadlessChromium\BrowserFactory;
use KNPLabs\Snappy\Backend\HeadlessChrome\HeadlessChromeFactory;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Backend\Options\PageOrientation;
use KNPLabs\Snappy\Core\Exception\GenerationFailedException;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;

/**
 * @internal
 */
#[CoversNothing]
final class HeadlessChromeAdapterTest extends TestCase
{
    private const BINARY = 'chromium';

    /**
     * @var resource
     */
    private static $server;

    private static string $serverUri;

    private Psr17Factory $psr17;

    private Options $options;

    public static function setUpBeforeClass(): void
    {
        $address = '127.0.0.1:'.random_int(20000, 40000);
        $server = proc_open(
            [PHP_BINARY, '-S', $address, '-t', __DIR__.'/files'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        self::assertIsResource($server);

        self::$server = $server;
        self::$serverUri = 'http://'.$address;

        for ($attempt = 0; $attempt < 50 && false === @fsockopen('tcp://'.$address); ++$attempt) {
            usleep(100_000);
        }
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
    }

    protected function setUp(): void
    {
        $this->psr17 = new Psr17Factory();
        $this->options = Options::create()->withExtraOptions(['browser' => ['noSandbox' => true]]);
    }

    public function testGenerateFromHtml(): void
    {
        $adapter = (new HeadlessChromeFactory($this->psr17, self::BINARY))->create($this->options);

        $pdf = $adapter->generateFromHtml('<h1>Hello from Chrome</h1>');

        self::assertSame([612, 792], $this->pageSize($pdf));
    }

    public function testGenerateFromUri(): void
    {
        $adapter = (new HeadlessChromeFactory($this->psr17, self::BINARY))->create($this->options);

        $pdf = $adapter->generateFromUri($this->psr17->createUri(self::$serverUri.'/page.html'));

        self::assertSame([612, 792], $this->pageSize($pdf));
    }

    public function testLandscapeOrientation(): void
    {
        $adapter = (new HeadlessChromeFactory($this->psr17, self::BINARY))
            ->create($this->options->withPageOrientation(PageOrientation::Landscape))
        ;

        self::assertSame([792, 612], $this->pageSize($adapter->generateFromHtml('<h1>Landscape</h1>')));
    }

    public function testPdfExtraOptionsArePassedToChrome(): void
    {
        $adapter = (new HeadlessChromeFactory($this->psr17, self::BINARY))->create(
            Options::create()->withExtraOptions([
                'browser' => ['noSandbox' => true],
                'pdf' => ['paperWidth' => 4, 'paperHeight' => 6],
            ]),
        );

        self::assertSame([288, 432], $this->pageSize($adapter->generateFromHtml('<h1>4x6</h1>')));
    }

    public function testRemoteBrowserIsLeftRunning(): void
    {
        $browser = (new BrowserFactory(self::BINARY))->createBrowser(['noSandbox' => true]);

        try {
            $adapter = (new HeadlessChromeFactory($this->psr17, remoteUri: $browser->getSocketUri()))
                ->create(Options::create())
            ;

            self::assertSame([612, 792], $this->pageSize($adapter->generateFromHtml('<h1>Remote</h1>')));
            self::assertSame([612, 792], $this->pageSize($adapter->generateFromHtml('<h1>Again</h1>')));
        } finally {
            $browser->close();
        }
    }

    public function testGenerateFromUriRejectsNonHttpSchemes(): void
    {
        $adapter = (new HeadlessChromeFactory($this->psr17, self::BINARY))->create($this->options);

        $this->expectException(GenerationFailedException::class);
        $this->expectExceptionMessage('Unsupported URI scheme "file"');

        $adapter->generateFromUri($this->psr17->createUri('file:///etc/passwd'));
    }

    public function testChromeFailureIsWrapped(): void
    {
        $adapter = (new HeadlessChromeFactory($this->psr17, '/nonexistent/chrome'))->create($this->options);

        try {
            $adapter->generateFromHtml('<h1>Nope</h1>');
            self::fail('Expected GenerationFailedException.');
        } catch (GenerationFailedException $exception) {
            self::assertInstanceOf(\Exception::class, $exception->getPrevious());
        }
    }

    /**
     * @return array{int, int}
     */
    private function pageSize(StreamInterface $pdf): array
    {
        $content = (string) $pdf;

        self::assertStringStartsWith('%PDF-', $content);
        self::assertSame(1, preg_match('#/MediaBox\s*\[\s*0 0 ([\d.]+) ([\d.]+)\s*\]#', $content, $matches));

        return [(int) round((float) $matches[1]), (int) round((float) $matches[2])];
    }
}
