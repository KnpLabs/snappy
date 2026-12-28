<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Core\Exception;

use KNPLabs\Snappy\Core\Exception;

final class GenerationFailedException extends Exception
{
    public function __construct(\Throwable $previous)
    {
        parent::__construct(\sprintf('PDF generation failed: %s', $previous->getMessage()), 0, $previous);
    }
}
