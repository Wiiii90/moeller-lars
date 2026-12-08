<?php

namespace App\Filament\Auth;

use App\Filament\Support\AdminIcon;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;

final class AdminAuthLayout
{
    public static function loginOptions(Component $remember): Group
    {
        return self::options([
            $remember,
            self::link(
                Filament::getRequestPasswordResetUrl(),
                __('filament-panels::auth/pages/login.actions.request_password_reset.label'),
            )->visible(fn (): bool => Filament::hasPasswordReset()),
        ]);
    }

    public static function recoveryOptions(): Group
    {
        return self::options([
            self::link(
                Filament::getLoginUrl(),
                __('filament-panels::auth/pages/password-reset/request-password-reset.actions.login.label'),
            )->columnSpanFull(),
        ]);
    }

    public static function viewSiteAction(): Action
    {
        return Action::make('viewSite')
            ->label(__('View Site'))
            ->icon(AdminIcon::OpenPublic->value)
            ->iconButton()
            ->color('gray')
            ->tooltip(__('View Site'))
            ->url(route('home'));
    }

    /** @param list<Component> $components */
    private static function options(array $components): Group
    {
        return Group::make($components)
            ->columns(['default' => 2])
            ->extraAttributes(['class' => 'admin-auth-options']);
    }

    private static function link(?string $url, string $label): View
    {
        return View::make('filament.partials.admin-auth-link')
            ->viewData(['url' => $url, 'label' => $label]);
    }
}
