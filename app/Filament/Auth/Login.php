<?php

namespace App\Filament\Auth;

use App\Filament\Support\AdminIcon;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Auth\SessionGuard;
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

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            AdminAuthLayout::loginOptions($this->getRememberFormComponent()->extraAttributes(['class' => 'admin-control-field'], merge: true)),
        ])->extraAttributes(['class' => 'admin-auth-fields']);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->autocomplete('username')->extraAttributes(['class' => 'admin-control-field'], merge: true);
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->hint(null)->extraAttributes(['class' => 'admin-control-field'], merge: true);
    }

    protected function getFormActions(): array
    {
        return [
            AdminAuthLayout::viewSiteAction(),
            AdminAuthLayout::iconAction($this->getAuthenticateFormAction(), AdminIcon::SignIn, __('Sign in')),
        ];
    }

    protected function getMultiFactorChallengeFormActions(): array
    {
        return [
            AdminAuthLayout::viewSiteAction(),
            AdminAuthLayout::iconAction($this->getMultiFactorAuthenticateFormAction(), AdminIcon::SignIn, __('Sign in')),
        ];
    }

    protected function hasFullWidthFormActions(): bool
    {
        return false;
    }

    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        $message = 'Too many attempts. Try again in '.$exception->secondsUntilAvailable.' seconds.';

        $this->addError('data.email', $message);
        $this->addError('code', $message);

        return null;
    }
}
