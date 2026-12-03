<?php

declare(strict_types=1);

namespace KNPLabs\Snappy\Core\Exception;

use KNPLabs\Snappy\Core\Exception;

final class ResourceWithoutUriException extends Exception
{
    public function __construct()
    {
        parent::__construct('Resource has no URI: it is not backed by a file.');
    }
}
