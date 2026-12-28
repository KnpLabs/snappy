<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Framework\Symfony\DependencyInjection\Configuration;

use HeadlessChromium\BrowserFactory;
use KNPLabs\Snappy\Backend\HeadlessChrome\HeadlessChromeAdapter;
use KNPLabs\Snappy\Backend\HeadlessChrome\HeadlessChromeFactory;
use Psr\Http\Message\StreamFactoryInterface;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

final class HeadlessChromeConfigurationFactory implements BackendConfigurationFactory
{
    public function getKey(): string
    {
        return 'headless_chrome';
    }

    public function isAvailable(): bool
    {
        return class_exists(HeadlessChromeAdapter::class);
    }

    public function create(
        ContainerBuilder $container,
        array $configuration,
        string $backendId,
        string $backendName,
        string $factoryId,
        Definition $options
    ): void {
        $container
            ->setDefinition(
                $factoryId,
                new Definition(
                    HeadlessChromeFactory::class,
                    [
                        '$streamFactory' => new Reference(StreamFactoryInterface::class),
                        '$binary' => $configuration['binary'],
                        '$remoteUri' => $configuration['remoteUri'],
                        '$timeout' => $configuration['timeout'],
                    ]
                ),
            )
        ;

        $container
            ->setDefinition(
                $backendId,
                (new Definition(HeadlessChromeAdapter::class))
                    ->setFactory([$container->getDefinition($factoryId), 'create'])
                    ->setArgument('$options', $options)
            )
        ;

        $container->registerAliasForArgument($backendId, HeadlessChromeAdapter::class, $backendName);
    }

    public function getExample(): array
    {
        return [
            'binary' => '/usr/bin/chromium',
            'extraOptions' => [
                'browser' => [],
                'pdf' => [],
            ],
        ];
    }

    public function addConfiguration(ArrayNodeDefinition $node): void
    {
        $node
            ->children()
            ->scalarNode('binary')
            ->defaultNull()
            ->info('Path or command of the Chrome binary to launch. Defaults to $CHROME_PATH, then "chrome".')
        ;

        $node
            ->children()
            ->scalarNode('remoteUri')
            ->defaultNull()
            ->info('WebSocket URI (ws://…) of an already running Chrome. When set, "binary" is ignored.')
        ;

        $node
            ->children()
            ->integerNode('timeout')
            ->defaultValue(30)
            ->min(1)
            ->info('Timeout (seconds) for loading the page and printing the PDF')
        ;

        $optionsNode = $node
            ->getChildNodeDefinitions()['options']
        ;

        \assert($optionsNode instanceof ArrayNodeDefinition);

        $extraOptionsNode = $optionsNode
            ->getChildNodeDefinitions()['extraOptions']
        ;

        \assert($extraOptionsNode instanceof ArrayNodeDefinition);

        $extraOptionsNode
            ->children()
            ->variableNode('browser')
            ->info(\sprintf('Options passed to %s::createBrowser() or ::connectToBrowser().', BrowserFactory::class))
        ;

        $extraOptionsNode
            ->children()
            ->variableNode('pdf')
            ->info('Options passed to the Chrome DevTools Protocol Page.printToPDF command.')
        ;
    }
}
