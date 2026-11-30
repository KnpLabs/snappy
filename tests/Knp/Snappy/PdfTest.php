<?php

namespace Tests\Knp\Snappy;

use Knp\Snappy\Pdf;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use FilesystemIterator;
use CallbackFilterIterator;
use DirectoryIterator;
use ReflectionMethod;
use RuntimeException;
use PharData;

class PdfTest extends TestCase
{
    const SHELL_ARG_QUOTE_REGEX = '(?:"|\')'; // escapeshellarg produces double quotes on Windows, single quotes otherwise

    public function tearDown(): void
    {
        $directory = __DIR__ . '/i-dont-exist';

        if (\file_exists($directory)) {
            $iterator = new RecursiveDirectoryIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS | FilesystemIterator::UNIX_PATHS
            );

            foreach ($iterator as $item) {
                \unlink((string) $item);
            }

            \rmdir($directory);
        }

        $htmlFiles = new CallbackFilterIterator(
            new DirectoryIterator(__DIR__),
            function ($filename) {
                return \preg_match('/\.html$/', $filename) === 1;
            }
        );

        foreach ($htmlFiles as $file) {
            \unlink($file->getPathname());
        }
    }

    public function testCreateInstance(): void
    {
        $testObject = new Pdf();
        $this->assertEquals('pdf', $testObject->getDefaultExtension());
    }

    public function testThatSomethingUsingTmpFolder(): void
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;
        $testObject = new PdfSpy();
        $testObject->setTemporaryFolder(__DIR__);

        $testObject->getOutputFromHtml('<html></html>', ['footer-html' => 'footer']);
        $this->assertMatchesRegularExpression('/emptyBinary --lowquality --footer-html ' . $q . '.*' . $q . ' ' . $q . '.*' . $q . ' ' . $q . '.*' . $q . '/', $testObject->getLastCommand());
    }

    public function testThatSomethingUsingNonexistentTmpFolder(): void
    {
        $temporaryFolder = \sys_get_temp_dir() . '/i-dont-exist';

        $testObject = new PdfSpy();
        $testObject->setTemporaryFolder($temporaryFolder);

        $testObject->getOutputFromHtml('<html></html>', ['footer-html' => 'footer']);

        $this->assertDirectoryExists($temporaryFolder);
    }

    public function testRemovesLocalFilesOnError(): void
    {
        $pdf = new PdfSpy();
        $method = new ReflectionMethod($pdf, 'createTemporaryFile');
        $method->invoke($pdf, 'test', $pdf->getDefaultExtension());
        $this->assertEquals(1, \count($pdf->temporaryFiles));
        $this->expectException(RuntimeException::class);

        throw new RuntimeException('test error.');
        // @phpstan-ignore-next-line See https://github.com/phpstan/phpstan/issues/7799
        $this->assertFileDoesNotExist(\reset($pdf->temporaryFiles));
    }

    /**
     * @dataProvider dataOptions
     */
    public function testOptions(array $options, string $expectedRegex): void
    {
        $testObject = new PdfSpy();
        $testObject->getOutputFromHtml('<html></html>', $options);
        $this->assertMatchesRegularExpression($expectedRegex, $testObject->getLastCommand());
    }

    public function dataOptions(): array
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;

        return [
            // no options
            [
                [],
                '/emptyBinary --lowquality ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            // just pass the given footer URL
            [
                ['footer-html' => 'http://google.com'],
                '/emptyBinary --lowquality --footer-html ' . $q . 'http:\/\/google\.com' . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            // just pass the given footer file
            [
                ['footer-html' => __FILE__],
                '/emptyBinary --lowquality --footer-html ' . $q . \preg_quote(__FILE__, '/') . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            // save the given footer HTML string into a temporary file and pass that filename
            [
                ['footer-html' => 'footer'],
                '/emptyBinary --lowquality --footer-html ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            // save the content of the given XSL URL to a file and pass that filename
            [
                ['xsl-style-sheet' => 'http://google.com'],
                '/emptyBinary --lowquality --xsl-style-sheet ' . $q . '.*\.xsl' . $q . ' ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
            // set toc options after toc argument
            [
                [
                    'grayscale' => true,
                    'toc' => true,
                    'disable-dotted-lines' => true,
                ],
                '/emptyBinary --grayscale --lowquality toc --disable-dotted-lines ' . $q . '.*\.html' . $q . ' ' . $q . '.*\.pdf' . $q . '/',
            ],
        ];
    }

    /**
     * @dataProvider dataStreamWrapperOptionValues
     */
    public function testStreamWrapperOptionValueIsNotPassedAsFile(string $option, string $scheme): void
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;

        // A real archive with a file inside: is_file() answers "yes" for it through the phar
        // wrapper. PharData (tar) can be written even with phar.readonly=1.
        $archive = \sys_get_temp_dir() . '/knp_snappy_test_' . \uniqid('', true) . '.tar';
        $tar = new PharData($archive);
        $tar->addFromString('inner.html', '<p>inner</p>');
        unset($tar);
        $value = $scheme . '://' . $archive . '/inner.html';

        try {
            $testObject = new PdfSpy();
            $testObject->getOutputFromHtml('<html></html>', [$option => $value]);

            // Before the fix the raw phar:// value reached wkhtmltopdf as a "file"; it must be
            // handled like any other value with a scheme that is not allowed: as content.
            $this->assertStringNotContainsString($value, $testObject->getLastCommand());
            $this->assertMatchesRegularExpression('/ ' . $q . '[^\'"]*knp_snappy[^\'"]*\.(html|xsl)' . $q . '/', $testObject->getLastCommand());
        } finally {
            \unlink($archive);
        }
    }

    public function dataStreamWrapperOptionValues(): array
    {
        return [
            'xsl-style-sheet' => ['xsl-style-sheet', 'phar'],
            'header-html' => ['header-html', 'phar'],
            'footer-html (upper case)' => ['footer-html', 'PHAR'],
            'cover' => ['cover', 'phar'],
        ];
    }

    /**
     * @dataProvider dataUnprobedOptionValues
     */
    public function testStreamWrapperOptionValueIsNotProbedWithIsFile(string $option, string $value): void
    {
        $testObject = new PdfIsFileSpy();
        $testObject->getOutputFromHtml('<html></html>', [$option => $value]);

        // is_file() on phar:// parses the archive (and unserializes its metadata on PHP < 8),
        // on ftp:// it opens a connection: such values must never reach the probe.
        $this->assertNotContains($value, $testObject->probedValues);
    }

    public function dataUnprobedOptionValues(): array
    {
        return [
            'phar' => ['xsl-style-sheet', 'phar:///tmp/upload.png/inner.txt'],
            'phar (upper case)' => ['header-html', 'PHAR:///tmp/upload.png/inner.txt'],
            'ftp' => ['footer-html', 'ftp://127.0.0.1:1/probe.html'],
            'ftp, all schemes disallowed' => ['xsl-style-sheet', 'ftp://127.0.0.1:1/probe.xsl'],
            'compress.zlib' => ['cover', 'compress.zlib://' . __FILE__],
        ];
    }

    /**
     * @dataProvider dataProbedOptionValues
     *
     * @param null|array<string> $allowedSchemes
     */
    public function testLocalPathsAndAllowedSchemesAreStillProbedWithIsFile(
        string $option,
        string $value,
        ?array $allowedSchemes
    ): void {
        $testObject = new PdfIsFileSpy($allowedSchemes);
        $testObject->getOutputFromHtml('<html></html>', [$option => $value]);

        $this->assertContains($value, $testObject->probedValues);
    }

    public function dataProbedOptionValues(): array
    {
        return [
            'plain path' => ['footer-html', __FILE__, null],
            'file scheme' => ['header-html', 'file://' . __FILE__, null],
            'inline content' => ['footer-html', 'footer', null],
            'windows drive letter' => ['cover', 'C:\\does-not-exist.html', null],
            'ftp opted in' => ['footer-html', 'ftp://127.0.0.1:1/probe.html', ['ftp']],
        ];
    }

    public function testExistingLocalFileOptionIsStillPassedAsIs(): void
    {
        $q = self::SHELL_ARG_QUOTE_REGEX;
        $testObject = new PdfSpy();
        $testObject->getOutputFromHtml('<html></html>', ['header-html' => 'file://' . __FILE__]);

        $this->assertMatchesRegularExpression('/--header-html ' . $q . \preg_quote('file://' . __FILE__, '/') . $q . '/', $testObject->getLastCommand());
    }

    public function testRemovesLocalFilesOnDestruct(): void
    {
        $pdf = new PdfSpy();
        $method = new ReflectionMethod($pdf, 'createTemporaryFile');
        $method->invoke($pdf, 'test', $pdf->getDefaultExtension());
        $this->assertCount(1, $pdf->temporaryFiles);
        $this->assertFileExists(\reset($pdf->temporaryFiles));
        $pdf->__destruct();
        $this->assertFileDoesNotExist(\reset($pdf->temporaryFiles));
    }
}

class PdfSpy extends Pdf
{
    /**
     * @var string
     */
    private $lastCommand;

    public function __construct()
    {
        parent::__construct('emptyBinary');
    }

    /**
     * @return string
     */
    public function getLastCommand()
    {
        return $this->lastCommand;
    }

    /**
     * {@inheritdoc}
     */
    public function getOutput($input, array $options = [])
    {
        $filename = $this->createTemporaryFile(null, $this->getDefaultExtension());
        $this->generate($input, $filename, $options, true);

        return 'output';
    }

    /**
     * {@inheritdoc}
     */
    protected function executeCommand($command)
    {
        $this->lastCommand = $command;

        return [0, 'output', 'errorOutput'];
    }

    /**
     * {@inheritdoc}
     */
    protected function checkOutput($output, $command)
    {
        //let's say everything went right
    }

    protected function getEscapedBinary(string $binary): string
    {
        return $binary;
    }
}

class PdfIsFileSpy extends PdfSpy
{
    /**
     * @var array<mixed>
     */
    public $probedValues = [];

    /**
     * @param null|array<string> $allowedSchemes
     */
    public function __construct(?array $allowedSchemes = null)
    {
        Pdf::__construct('emptyBinary', [], null, $allowedSchemes);
    }

    /**
     * Records the probe and answers "no file", so the test never touches the network.
     *
     * {@inheritdoc}
     */
    protected function isFile($filename)
    {
        $this->probedValues[] = $filename;

        return false;
    }
}
