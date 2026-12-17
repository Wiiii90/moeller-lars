<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cookie;

final class AdminSession
{
    private const VERSION = 'admin.auth.version';

    private const STARTED_AT = 'admin.auth.started_at';

    public static function start(Session $session, SessionGuard $guard, User $user): void
    {
        $session->put([
            self::VERSION => $user->authenticationVersion(),
            self::STARTED_AT => now()->getTimestamp(),
        ]);

        // Native login() already writes this signature. Recaller restoration
        // validates the cookie but may occur outside AuthenticateSession.
        if ($guard->viaRemember() || ! $session->has('password_hash_web')) {
            $session->put('password_hash_web', $guard->hashPasswordForCookie($user->getAuthPassword()));
        }
    }

    public static function isCurrent(Session $session, User $user): bool
    {
        $startedAt = $session->get(self::STARTED_AT);
        $version = $session->get(self::VERSION);
        $now = now()->getTimestamp();

        return is_string($version)
            && hash_equals($user->authenticationVersion(), $version)
            && is_int($startedAt)
            && $startedAt <= $now
            && $now - $startedAt < ((int) config('session.admin_absolute_lifetime') * 60);
    }

    /** Retain only the authenticated session that completed the factor change. */
    public static function retainAfterFactorChange(Session $session, SessionGuard $guard, User $user, string $previousVersion): void
    {
        if (! $session->has($guard->getName())
            || $session->get(self::VERSION) !== $previousVersion
            || $previousVersion === $user->authenticationVersion()) {
            return;
        }

        $session->migrate(true);
        $session->put(self::VERSION, $user->authenticationVersion());

        // The native token was invalidated at the credential write. Remove
        // this browser's obsolete recaller as well; do not silently reissue it.
        Cookie::queue(Cookie::forget($guard->getRecallerName()));
    }
}
