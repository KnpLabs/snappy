<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Core\Filesystem;

use KNPLabs\Snappy\Core\Exception\ResourceWithoutUriException;

final class SplResourceInfo extends \SplFileInfo
{
    /**
     * @param resource $resource
     */
    public function __construct(public readonly mixed $resource)
    {
        parent::__construct(
            stream_get_meta_data($this->resource)['uri'] ?? throw new ResourceWithoutUriException(),
        );
    }

    public static function fromTmpFile(): self
    {
        return new self(tmpfile());
    }
}
