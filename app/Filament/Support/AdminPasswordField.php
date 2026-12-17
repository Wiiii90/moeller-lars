<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class AdminPasswordField
{
    public static function password(
        TextInput $input,
        string $scope,
        string $confirmationField = 'passwordConfirmation',
    ): TextInput {
        // Filament renders Alpine handlers as HTML attributes. A JSON string
        // literal has double quotes that break the attribute boundary.
        $scopeJs = Js::from($scope)->toHtml();
        $actionSuffix = Str::studly($scope);

        return $input
            ->password()
            ->autocomplete('new-password')
            ->revealable(Filament::arePasswordsRevealable())
            ->rule(Password::default())
            ->same($confirmationField)
            ->extraInputAttributes(['data-admin-password-input' => $scope], merge: true)
            ->suffixActions([
                Action::make('generatePassword'.$actionSuffix)
                    ->label('Generate secure password')
                    ->icon(AdminIcon::GeneratePassword->value)
                    ->iconButton()
                    ->color('gray')
                    ->extraAttributes(['class' => 'admin-icon-action'], merge: true)
                    ->tooltip(__('Generate secure password'))
                    ->livewireClickHandlerEnabled(false)
                    ->alpineClickHandler("window.AdminPasswordTools.generate({$scopeJs}, \$event.currentTarget)"),
                Action::make('copyPassword'.$actionSuffix)
                    ->label('Copy password')
                    ->icon(AdminIcon::Copy->value)
                    ->iconButton()
                    ->color('gray')
                    ->extraAttributes(['class' => 'admin-icon-action'], merge: true)
                    ->tooltip(__('Copy password'))
                    ->livewireClickHandlerEnabled(false)
                    ->alpineClickHandler("window.AdminPasswordTools.copy({$scopeJs}, \$event.currentTarget)"),
            ], isInline: true);
    }

    public static function confirmation(TextInput $input, string $scope): TextInput
    {
        return $input
            ->password()
            ->autocomplete('new-password')
            ->revealable(Filament::arePasswordsRevealable())
            ->extraInputAttributes(['data-admin-password-confirmation' => $scope], merge: true);
    }
}
