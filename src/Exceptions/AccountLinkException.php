<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Exceptions;

use RuntimeException;

final class AccountLinkException extends RuntimeException
{
    public function __construct(string $message = 'The ALEF ID identity cannot be linked to this local account.', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
