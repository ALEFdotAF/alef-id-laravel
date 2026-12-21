<?php

declare(strict_types=1);

namespace Alef\AlefId\Laravel\Http\Controllers;

use Alef\AlefId\Exception\AlefIdException;
use Alef\AlefId\Laravel\AlefId;
use Alef\AlefId\Laravel\Exceptions\AccountLinkException;
use Alef\AlefId\Laravel\Exceptions\UnlinkedIdentityException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class CallbackController
{
    public function __invoke(Request $request, AlefId $alefId): RedirectResponse
    {
        try {
            $alefId->callback($request->query());
        } catch (AlefIdException|AccountLinkException|UnlinkedIdentityException $exception) {
            Log::notice('ALEF ID sign-in was rejected.', ['exception' => $exception::class]);
            $request->session()->put(
                config('alef-id.session_key', 'alef_id').'.error',
                'ALEF ID sign-in could not be completed. Please try again.',
            );

            return redirect()->route('alef-id.login');
        }

        return redirect()->intended(config('alef-id.home', '/'));
    }
}
