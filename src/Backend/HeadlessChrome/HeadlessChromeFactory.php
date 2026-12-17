<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Backend\HeadlessChrome;

use KNPLabs\Snappy\Core\Backend\Factory;
use KNPLabs\Snappy\Core\Backend\Options;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @implements Factory<HeadlessChromeAdapter>
 */
final readonly class HeadlessChromeFactory implements Factory
{
    /**
     * @param null|string  $binary    Chrome binary to launch; ignored when $remoteUri is set
     * @param null|string  $remoteUri WebSocket URI of an already running Chrome (ws://…)
     * @param positive-int $timeout   seconds
     */
    public function __construct(
        private StreamFactoryInterface $streamFactory,
        private ?string $binary = null,
        private ?string $remoteUri = null,
        private int $timeout = 30,
    ) {}

    public function create(Options $options): HeadlessChromeAdapter
    {
        return new HeadlessChromeAdapter(
            factory: $this,
            options: $options,
            streamFactory: $this->streamFactory,
            binary: $this->binary,
            remoteUri: $this->remoteUri,
            timeout: $this->timeout,
        );
    }
}
