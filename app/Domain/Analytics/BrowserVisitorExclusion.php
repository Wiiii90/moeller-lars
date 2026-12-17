<?php

namespace App\Domain\Analytics;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class BrowserVisitorExclusion
{
    public const COOKIE_NAME = 'ml_analytics_exclude';

    private const LIFETIME_SECONDS = 365 * 24 * 60 * 60;

    public static function enabled(Request $request): bool
    {
        return $request->cookie(self::COOKIE_NAME) === '1';
    }

    public static function responseCookie(bool $excluded): Cookie
    {
        // Explicit null domain keeps the marker host-only, even if the
        // application's session-cookie domain is configured differently.
        return new Cookie(
            name: self::COOKIE_NAME,
            value: $excluded ? '1' : null,
            expire: $excluded ? time() + self::LIFETIME_SECONDS : 1,
            path: '/',
            domain: null,
            secure: true,
            httpOnly: true,
            sameSite: Cookie::SAMESITE_LAX,
        );
    }
}
