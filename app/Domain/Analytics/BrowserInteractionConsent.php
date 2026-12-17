<?php

namespace App\Domain\Analytics;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

final class BrowserInteractionConsent
{
    public const COOKIE_NAME = 'ml_analytics_consent';

    public const ALLOW = 'v1-allow';

    public const DENY = 'v1-deny';

    public static function choice(Request $request): ?string
    {
        $choice = $request->cookie(self::COOKIE_NAME);

        return in_array($choice, [self::ALLOW, self::DENY], true) ? $choice : null;
    }

    public static function responseCookie(bool $allowed): Cookie
    {
        return new Cookie(
            name: self::COOKIE_NAME,
            value: $allowed ? self::ALLOW : self::DENY,
            expire: time() + 180 * 24 * 60 * 60,
            path: '/',
            domain: null,
            secure: true,
            httpOnly: false,
            sameSite: Cookie::SAMESITE_LAX,
        );
    }
}
