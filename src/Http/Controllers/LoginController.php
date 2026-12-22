<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Http\Controllers;

use Alef\AlefId\Laravel\AlefId;
use Alef\AlefId\Laravel\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class LoginController
{
    public function __invoke(Request $request, AlefId $alefId, Locale $locale): RedirectResponse
    {
        $locale->rememberFromRequest($request);

        return $alefId->login();
    }
}
