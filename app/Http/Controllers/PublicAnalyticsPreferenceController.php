<?php

namespace App\Http\Controllers;

use App\Domain\Analytics\BrowserInteractionConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class PublicAnalyticsPreferenceController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'choice' => ['required', 'in:allow,deny'],
            'return_path' => ['required', 'string', 'regex:~^/(?:[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)*)?$~D'],
        ]);

        return redirect($validated['return_path'], 303)
            ->withCookie(BrowserInteractionConsent::responseCookie($validated['choice'] === 'allow'));
    }
}
