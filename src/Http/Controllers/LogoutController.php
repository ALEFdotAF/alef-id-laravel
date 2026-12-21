<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Http\Controllers;

use Alef\AlefId\Laravel\AlefId;
use Illuminate\Http\RedirectResponse;

final class LogoutController
{
    public function __invoke(AlefId $alefId): RedirectResponse
    {
        $url = $alefId->logout()
            ?? config('alef-id.post_logout_redirect_uri')
            ?? '/';

        return new RedirectResponse($url);
    }
}
