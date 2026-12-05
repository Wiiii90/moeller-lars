<?php

namespace App\Filament\Auth;

use App\Filament\Support\AdminIcon;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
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
            Group::make([
                $this->getRememberFormComponent(),
                View::make('filament.partials.admin-auth-forgot')
                    ->visible(fn (): bool => Filament::hasPasswordReset()),
            ])->columns(['default' => 2])
                ->extraAttributes(['class' => 'admin-auth-options']),
        ]);
    }

    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()->autocomplete('username');
    }

    protected function getPasswordFormComponent(): Component
    {
        return parent::getPasswordFormComponent()->hint(null);
    }

    protected function getFormActions(): array
    {
        return [
            $this->viewSiteAction(),
            $this->getAuthenticateFormAction()
                ->icon(AdminIcon::SignIn->value)
                ->iconButton()
                ->color('gray')
                ->tooltip(__('Sign in')),
        ];
    }

    protected function getMultiFactorChallengeFormActions(): array
    {
        return [
            $this->viewSiteAction(),
            $this->getMultiFactorAuthenticateFormAction()
                ->icon(AdminIcon::SignIn->value)
                ->iconButton()
                ->color('gray')
                ->tooltip(__('Sign in')),
        ];
    }

    protected function hasFullWidthFormActions(): bool
    {
        return false;
    }

    private function viewSiteAction(): Action
    {
        return Action::make('viewSite')
            ->label(__('View Site'))
            ->icon(AdminIcon::OpenPublic->value)
            ->iconButton()
            ->color('gray')
            ->tooltip(__('View Site'))
            ->url(route('home'));
    }

    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        $message = 'Too many attempts. Try again in '.$exception->secondsUntilAvailable.' seconds.';

        $this->addError('data.email', $message);
        $this->addError('code', $message);

        return null;
    }
}
