<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Framework\Symfony\Tests\DependencyInjection;

use KNPLabs\Snappy\Backend\Dompdf\DompdfAdapter;
use KNPLabs\Snappy\Backend\Dompdf\DompdfFactory;
use KNPLabs\Snappy\Backend\HeadlessChrome\HeadlessChromeAdapter;
use KNPLabs\Snappy\Backend\HeadlessChrome\HeadlessChromeFactory;
use KNPLabs\Snappy\Backend\WkHtmlToPdf\WkHtmlToPdfAdapter;
use KNPLabs\Snappy\Backend\WkHtmlToPdf\WkHtmlToPdfFactory;
use KNPLabs\Snappy\Core\Backend\Adapter;
use KNPLabs\Snappy\Core\Backend\Options;
use KNPLabs\Snappy\Core\Backend\Options\PageOrientation;
use KNPLabs\Snappy\Core\Frontend;
use KNPLabs\Snappy\Framework\Symfony\DependencyInjection\SnappyExtension;
use Nyholm\Psr7\Factory\Psr17Factory;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Constraint\IsEqual;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * @internal
 */
#[CoversNothing]
final class SnappyExtensionTest extends TestCase
{
    private SnappyExtension $extension;

    private ContainerBuilder $container;

    protected function setUp(): void
    {
        $this->extension = new SnappyExtension();
        $this->container = new ContainerBuilder();

        $this->container->setDefinition(
            StreamFactoryInterface::class,
            new Definition(Psr17Factory::class),
        );
    }

    public function testLoadEmptyConfiguration(): void
    {
        $configuration = [];

        $this->extension->load(
            $configuration,
            $this->container,
        );

        self::assertSame(
            array_keys($this->container->getDefinitions()),
            [
                'service_container',
                StreamFactoryInterface::class,
            ],
        );
    }

    public function testDompdfBackendConfiguration(): void
    {
        $configuration = [
            'snappy' => [
                'backends' => [
                    'myBackend' => [
                        'dompdf' => [
                            'options' => [
                                'pageOrientation' => 'landscape',
                                'extraOptions' => [
                                    'construct' => [
                                        'tempDir' => '/tmp',
                                    ],
                                    'output' => [
                                        'compress' => '1',
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->extension->load($configuration, $this->container);

        self::assertSame(
            array_keys($this->container->getDefinitions()),
            [
                'service_container',
                StreamFactoryInterface::class,
                'knplabs.snappy.core.backend.factory.myBackend',
                'knplabs.snappy.core.backend.adapter.myBackend',
                'knplabs.snappy.core.frontend.domdocumenttopdf.myBackend',
                'knplabs.snappy.core.frontend.htmlfiletopdf.myBackend',
                'knplabs.snappy.core.frontend.htmltopdf.myBackend',
                'knplabs.snappy.core.frontend.streamtopdf.myBackend',
                'knplabs.snappy.core.frontend.uritopdf.myBackend',
            ]
        );

        foreach ([
            Adapter\DOMDocumentToPdf::class => 'knplabs.snappy.core.frontend.domdocumenttopdf.myBackend',
            Adapter\HtmlFileToPdf::class => 'knplabs.snappy.core.frontend.htmlfiletopdf.myBackend',
            Adapter\HtmlToPdf::class => 'knplabs.snappy.core.frontend.htmltopdf.myBackend',
            Adapter\StreamToPdf::class => 'knplabs.snappy.core.frontend.streamtopdf.myBackend',
            Adapter\UriToPdf::class => 'knplabs.snappy.core.frontend.uritopdf.myBackend',
        ] as $interface => $frontendId) {
            self::assertSame($frontendId, (string) $this->container->getAlias($interface.' $myBackend'));
        }

        $streamFactory = $this->container->get(StreamFactoryInterface::class);

        self::assertInstanceOf(StreamFactoryInterface::class, $streamFactory);

        $factory = $this->container->get('knplabs.snappy.core.backend.factory.myBackend');

        self::assertInstanceOf(DompdfFactory::class, $factory);
        self::assertThat(
            $factory,
            new IsEqual(new DompdfFactory($streamFactory))
        );

        $backend = $this->container->get('knplabs.snappy.core.backend.adapter.myBackend');

        self::assertInstanceOf(DompdfAdapter::class, $backend);
        self::assertThat(
            $factory,
            new IsEqual(new DompdfFactory($streamFactory))
        );

        self::assertThat(
            $backend,
            new IsEqual(
                new DompdfAdapter(
                    $factory,
                    new Options(
                        PageOrientation::Landscape,
                        [
                            'construct' => ['tempDir' => '/tmp'],
                            'output' => ['compress' => '1'],
                        ],
                    ),
                    $streamFactory,
                ),
            ),
        );

        self::assertThat(
            $this->container->get('knplabs.snappy.core.frontend.domdocumenttopdf.myBackend'),
            new IsEqual(
                new Frontend\DOMDocumentToPdf(
                    $backend,
                    $streamFactory,
                ),
            )
        );

        self::assertThat(
            $this->container->get('knplabs.snappy.core.frontend.htmlfiletopdf.myBackend'),
            new IsEqual(
                new Frontend\HtmlFileToPdf(
                    $backend,
                    $streamFactory,
                )
            ),
        );

        self::assertThat(
            $this->container->get('knplabs.snappy.core.frontend.htmltopdf.myBackend'),
            new IsEqual(
                new Frontend\HtmlToPdf(
                    $backend,
                    $streamFactory,
                )
            ),
        );

        self::assertThat(
            $this->container->get('knplabs.snappy.core.frontend.streamtopdf.myBackend'),
            new IsEqual(
                new Frontend\StreamToPdf(
                    $backend,
                    $streamFactory,
                )
            ),
        );

        self::assertThat(
            $this->container->get('knplabs.snappy.core.frontend.uritopdf.myBackend'),
            new IsEqual(
                new Frontend\UriToPdf(
                    $backend,
                    $streamFactory,
                )
            ),
        );
    }

    public function testWkHtmlToPdfBackendConfiguration(): void
    {
        $this->container->setDefinition(
            UriFactoryInterface::class,
            new Definition(Psr17Factory::class),
        );

        $configuration = [
            'snappy' => [
                'backends' => [
                    'myBackend' => [
                        'wkhtmltopdf' => [
                            'binary' => '/usr/local/bin/wkhtmltopdf',
                            'timeout' => 30,
                            'options' => [],
                        ],
                    ],
                ],
            ],
        ];

        $this->extension->load($configuration, $this->container);

        $streamFactory = $this->container->get(StreamFactoryInterface::class);
        $uriFactory = $this->container->get(UriFactoryInterface::class);

        self::assertInstanceOf(StreamFactoryInterface::class, $streamFactory);
        self::assertInstanceOf(UriFactoryInterface::class, $uriFactory);

        $factory = $this->container->get('knplabs.snappy.core.backend.factory.myBackend');

        self::assertThat(
            $factory,
            new IsEqual(new WkHtmlToPdfFactory('/usr/local/bin/wkhtmltopdf', 30, $streamFactory, $uriFactory))
        );

        self::assertInstanceOf(
            WkHtmlToPdfAdapter::class,
            $this->container->get('knplabs.snappy.core.backend.adapter.myBackend'),
        );
    }

    public function testHeadlessChromeBackendConfiguration(): void
    {
        $configuration = [
            'snappy' => [
                'backends' => [
                    'myBackend' => [
                        'headless_chrome' => [
                            'remoteUri' => 'ws://chrome:9222/devtools/browser/id',
                            'timeout' => 10,
                            'options' => [
                                'pageOrientation' => 'landscape',
                                'extraOptions' => [
                                    'browser' => ['sendSyncDefaultTimeout' => 1000],
                                    'pdf' => ['printBackground' => true],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->extension->load($configuration, $this->container);

        $streamFactory = $this->container->get(StreamFactoryInterface::class);

        self::assertInstanceOf(StreamFactoryInterface::class, $streamFactory);

        $factory = $this->container->get('knplabs.snappy.core.backend.factory.myBackend');
        $expectedFactory = new HeadlessChromeFactory(
            $streamFactory,
            remoteUri: 'ws://chrome:9222/devtools/browser/id',
            timeout: 10,
        );

        self::assertThat($factory, new IsEqual($expectedFactory));

        self::assertThat(
            $this->container->get('knplabs.snappy.core.backend.adapter.myBackend'),
            new IsEqual(
                $expectedFactory->create(
                    new Options(
                        PageOrientation::Landscape,
                        [
                            'browser' => ['sendSyncDefaultTimeout' => 1000],
                            'pdf' => ['printBackground' => true],
                        ],
                    ),
                ),
            ),
        );

        self::assertSame(
            'knplabs.snappy.core.backend.adapter.myBackend',
            (string) $this->container->getAlias(HeadlessChromeAdapter::class.' $myBackend'),
        );
        self::assertSame(
            'knplabs.snappy.core.frontend.htmltopdf.myBackend',
            (string) $this->container->getAlias(Adapter\HtmlToPdf::class.' $myBackend'),
        );
    }
}
