<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Http\Controllers;

use Alef\AlefId\Exception\AlefIdException;
use Alef\AlefId\Laravel\AlefId;
use Alef\AlefId\Laravel\Exceptions\AccountLinkException;
use Alef\AlefId\Laravel\Exceptions\UnlinkedIdentityException;
use Alef\AlefId\Laravel\Locale;
use Alef\AlefId\Laravel\LocalRedirect;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class CallbackController
{
    public function __invoke(Request $request, AlefId $alefId, Locale $locale): RedirectResponse
    {
        $locale->rememberFromRequest($request);

        try {
            $alefId->callback($request->query());
        } catch (AlefIdException|AccountLinkException|UnlinkedIdentityException $exception) {
            Log::notice('ALEF ID sign-in was rejected.', ['exception' => $exception::class]);
            $request->session()->put(
                config('alef-id.session_key', 'alef_id').'.error',
                trans('alef-id::messages.sign_in_failed', [], $locale->current($request)),
            );

            return redirect()->route('alef-id.login');
        }

        $home = LocalRedirect::sanitize(config('alef-id.home', '/'), $request, '/');
        $intended = $request->session()->pull('url.intended');

        return redirect()->to(LocalRedirect::sanitize($intended, $request, $home));
    }
}
