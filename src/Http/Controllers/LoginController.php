<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Http\Controllers;

use Alef\AlefId\Laravel\AlefId;
use Illuminate\Http\RedirectResponse;

final class LoginController
{
    public function __invoke(AlefId $alefId): RedirectResponse
    {
        return $alefId->login();
    }
}
