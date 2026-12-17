<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\AdminSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

final class AuthenticateAdminSession extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        if ($request->hasSession() && $request->user()?->getAuthPassword()) {
            $session = $request->session();
            $guard = $this->guard();

            // Laravel 13 binds fresh logins before returning from login().
            // Never bless an older, unbound authenticated session with the
            // current hash after a password change or reset. Native remembered
            // logins are still verified against their signed cookie by Laravel.
            if ($session->has($guard->getName())) {
                if (! $guard->viaRemember()
                    && ! $session->has('password_hash_'.$this->auth->getDefaultDriver())) {
                    $this->logout($request);
                }

                $user = $request->user();
                if ($user instanceof User && $user->getAttribute('is_admin')
                    && ! AdminSession::isCurrent($session, $user)) {
                    $this->logout($request);
                }
            }
        }

        return parent::handle($request, $next);
    }

    protected function redirectTo(Request $request): ?string
    {
        return route('filament.admin.auth.login');
    }
}
