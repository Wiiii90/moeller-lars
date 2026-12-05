<?php

namespace App\Filament\Auth;

use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Support\Htmlable;

class Login extends BaseLogin
{
    public function authenticate(): ?LoginResponse
    {
        $response = parent::authenticate();

        if ($response !== null) {
            $this->clearRateLimiter(method: 'authenticate');

            /** @var SessionGuard $guard */
            $guard = Filament::auth();
            $user = $guard->user();

            if ($user !== null) {
                session()->put('password_hash_'.Filament::getAuthGuard(), $guard->hashPasswordForCookie($user->getAuthPassword()));
            }
        }

        return $response;
    }

    public function getHeading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return 'Two-factor authentication';
        }

        return 'Administration';
    }

    public function getSubheading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return 'Enter the code from your authenticator app, or use a recovery code.';
        }

        return null;
    }

    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        $message = 'Too many attempts. Try again in '.$exception->secondsUntilAvailable.' seconds.';

        $this->addError('data.email', $message);
        $this->addError('code', $message);

        return null;
    }
}
