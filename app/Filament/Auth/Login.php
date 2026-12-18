<?php

namespace App\Filament\Auth;

use App\Filament\Support\AdminIcon;
use App\Filament\Support\Controls\AdminControl;
use App\Models\User;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use LogicException;

class Login extends BaseLogin
{
    private ?string $attemptAuthenticationVersion = null;

    public function authenticate(): ?LoginResponse
    {
        $this->attemptAuthenticationVersion = null;
        $response = parent::authenticate();

        if ($response !== null) {
            $this->clearRateLimiter(method: 'authenticate');
            // Native LoginResponse still owns the intended redirect and session.
            session()->flash('admin.boot.arrival', true);
        }

        return $response;
    }

    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        if (! parent::isUserAllowedToAccessPanel($user)) {
            return false;
        }

        if ($user instanceof User) {
            // Filament checks access both before and after the challenge.
            // A concurrent factor change must not turn a password-only
            // attempt into a newly valid remembered/MFA session.
            $this->attemptAuthenticationVersion ??= $user->authenticationVersion();

            return hash_equals($this->attemptAuthenticationVersion, $user->authenticationVersion());
        }

        return true;
    }

    protected function getUserUndertakingMultiFactorAuthenticationPasswordKey(Authenticatable $user): string
    {
        return hash('sha256', parent::getUserUndertakingMultiFactorAuthenticationPasswordKey($user)
            .'|'.($user instanceof User ? $user->authenticationVersion() : ''));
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
            AdminAuthLayout::loginOptions($this->getRememberFormComponent()),
        ])->extraAttributes(['class' => 'admin-auth-fields']);
    }

    protected function getEmailFormComponent(): TextInput
    {
        $field = parent::getEmailFormComponent();
        if (! $field instanceof TextInput) {
            throw new LogicException('Filament login email field must be a text input.');
        }

        return AdminControl::accountEmail($field)->autocomplete('username');
    }

    protected function getPasswordFormComponent(): TextInput
    {
        $field = parent::getPasswordFormComponent();
        if (! $field instanceof TextInput) {
            throw new LogicException('Filament login password field must be a text input.');
        }

        return $field->hint(null);
    }

    protected function getFormActions(): array
    {
        return [
            AdminAuthLayout::viewSiteAction(),
            AdminAuthLayout::footerAction($this->getAuthenticateFormAction(), AdminIcon::SignIn, __('Sign in')),
        ];
    }

    #[Unexposed]
    public function getMultiFactorChallengeFormContentComponent(): Component
    {
        $form = parent::getMultiFactorChallengeFormContentComponent();

        return $form
            ->schema([...$form->getDefaultChildComponents(), AdminAuthLayout::recoveryOptions()])
            ->extraAttributes(['class' => 'admin-auth-challenge'], merge: true);
    }

    protected function getMultiFactorChallengeFormActions(): array
    {
        return [
            AdminAuthLayout::viewSiteAction(),
            AdminAuthLayout::footerAction($this->getMultiFactorAuthenticateFormAction(), AdminIcon::SignIn, __('Sign in')),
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
