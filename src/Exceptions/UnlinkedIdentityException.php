<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Exceptions;

use RuntimeException;

final class UnlinkedIdentityException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('No local account is linked to this ALEF ID identity.');
    }
}
