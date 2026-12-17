<?php

namespace App\Filament\Auth;

use App\Domain\Admin\AdminNotifier;
use App\Filament\Support\AdminIcon;
use App\Filament\Support\Controls\AdminControl;
use App\Jobs\SendAdminPasswordReset;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Actions\Action;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;
use Throwable;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    public function request(): void
    {
        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            app(AdminNotifier::class)->notification(
                title: 'Too many attempts',
                body: 'Try again in '.$exception->secondsUntilAvailable.' seconds.',
                status: 'danger',
            );

            return;
        }

        $data = $this->form->getState();

        try {
            // Dispatch for every valid address before any account lookup.
            // Reuse the application's existing background process connection.
            SendAdminPasswordReset::dispatch($data['email'])->onConnection('background');
        } catch (Throwable) {
            Log::warning('Administration password reset dispatch failed.');
        }

        app(AdminNotifier::class)->notification(
            title: 'Check your inbox',
            body: 'If an administrator account exists for that email address, a password reset link will be sent.',
            status: 'success',
        );
        $this->form->fill();
    }

    public function getHeading(): string|Htmlable|null
    {
        return 'Reset password';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return null;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            AdminAuthLayout::recoveryOptions(),
        ])->extraAttributes(['class' => 'admin-auth-fields']);
    }

    protected function getEmailFormComponent(): Component
    {
        return AdminControl::accountEmail(parent::getEmailFormComponent());
    }

    protected function getFormActions(): array
    {
        return [
            AdminAuthLayout::viewSiteAction(),
            $this->getRequestFormAction(),
        ];
    }

    protected function getRequestFormAction(): Action
    {
        return AdminAuthLayout::footerAction(parent::getRequestFormAction(), AdminIcon::DialogSubmit, __('Send password reset link'));
    }

    protected function hasFullWidthFormActions(): bool
    {
        return false;
    }
}
