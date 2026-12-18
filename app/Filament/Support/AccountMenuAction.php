<?php

namespace App\Filament\Support;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Analytics\BrowserVisitorExclusion;
use App\Domain\Content\RegionalFormats;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\User;
use App\Support\AccountEmail;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use LogicException;
use SensitiveParameter;

final class AccountMenuAction
{
    public static function configure(Action $action, AppAuthentication $appAuthentication): Action
    {
        return AdminDialog::command(
            $action
                ->label(__('Account'))
                ->icon(AdminIcon::Account->value)
                ->url(null)
                ->sort(0)
                ->modalHeading(fn (): string => __('Account & Security'))
                ->fillForm(fn (): array => [
                    'name' => (string) self::user()->getAttribute('name'),
                    'email' => (string) self::user()->getAttribute('email'),
                ])
                ->schema(fn (): array => [
                    View::make('filament.schemas.components.admin-section-heading')
                        ->viewData(['label' => __('Account')])
                        ->columnSpanFull(),
                    Group::make([
                        TextInput::make('name')
                            ->label(__('Name'))
                            ->required()
                            ->maxLength(255),
                        AdminControl::accountEmail(
                            TextInput::make('email')
                                ->label(__('Email'))
                                ->email()
                                ->required()
                                ->maxLength(255)
                                ->rule(fn () => Rule::unique('users', 'email')->ignore(self::user()->getKey())),
                        ),
                    ])
                        ->columns(2)
                        ->columnSpanFull(),
                    View::make('filament.schemas.components.admin-section-heading')
                        ->viewData(['label' => __('Security')])
                        ->columnSpanFull(),
                    Group::make([
                        AdminPasswordField::password(
                            TextInput::make('password')->label(__('New password')),
                            'account',
                        )
                            ->rule('nullable')
                            ->required(fn (Get $get): bool => filled($get('passwordConfirmation')))
                            ->dehydrated(fn (#[SensitiveParameter] mixed $state): bool => filled($state)),
                        AdminPasswordField::confirmation(
                            TextInput::make('passwordConfirmation')->label(__('Confirm new password')),
                            'account',
                        )
                            ->required(fn (Get $get): bool => filled($get('password')))
                            ->rule('nullable')
                            ->dehydrated(false),
                        TextInput::make('currentPassword')
                            ->label(__('Current password'))
                            ->password()
                            ->autocomplete('current-password')
                            ->revealable(Filament::arePasswordsRevealable())
                            ->required(fn (Get $get): bool => self::requiresCurrentPassword($get))
                            ->rule('nullable')
                            ->rule(
                                'current_password:'.Filament::getAuthGuard(),
                                fn (Get $get): bool => self::requiresCurrentPassword($get),
                            )
                            ->dehydrated(false)
                            ->columnSpanFull(),
                        OneTimeCodeInput::make('authenticatorCode')
                            ->label(__('Authenticator code'))
                            ->rule('nullable')
                            ->helperText(__('Required when changing your email address or password.'))
                            ->visible(fn (): bool => $appAuthentication->isEnabled(self::user()))
                            ->required(fn (Get $get): bool => self::requiresCurrentPassword($get))
                            ->columnSpanFull(),
                    ])
                        ->columns(2)
                        ->columnSpanFull(),
                    ...$appAuthentication->getManagementSchemaComponents(),
                ])
                ->beforeFormValidated(function (Action $action): void {
                    $key = 'admin-account-update:'.self::user()->getAuthIdentifier();

                    if (! RateLimiter::tooManyAttempts($key, 5)) {
                        RateLimiter::hit($key, 60);

                        return;
                    }

                    app(AdminNotifier::class)->notification(
                        title: __('Too many attempts'),
                        body: __('Try again in a minute.'),
                        status: 'danger',
                    );

                    $action->halt();
                })
                ->action(function (#[SensitiveParameter] array $data, Action $action, Component $livewire) use ($appAuthentication): void {
                    $user = self::user();
                    [$updated, $passwordChanged] = $user->getConnection()->transaction(function () use ($user, $data, $action, $livewire, $appAuthentication): array {
                        /** @var User $locked */
                        $locked = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

                        // The form validated the current password against this
                        // account snapshot. Never use that result for a changed credential.
                        if ($locked->authenticationVersion() !== $user->authenticationVersion()
                            || ! hash_equals($locked->getAuthPassword(), $user->getAuthPassword())
                            || $locked->getAttribute('email') !== $user->getAttribute('email')) {
                            throw new AuthenticationException('Unauthenticated.', [Filament::getAuthGuard()], route('filament.admin.auth.login'));
                        }

                        $passwordChanged = isset($data['password']);
                        $emailChanged = $data['email'] !== $locked->getAttribute('email');
                        if (($passwordChanged || $emailChanged) && $appAuthentication->isEnabled($locked)) {
                            $code = $data['authenticatorCode'] ?? null;
                            if (! is_string($code) || preg_match('/\A[0-9]{6}\z/', $code) !== 1
                                || ! $appAuthentication->verifyCode($code, $appAuthentication->getSecret($locked), shouldPreventCodeReuse: true)) {
                                if (! $livewire instanceof HasSchemas) {
                                    throw new LogicException('The mounted Account form is required.');
                                }

                                $path = $livewire->getSchema('mountedActionSchema'.$action->getNestingIndex())?->getStatePath()
                                    ?? throw new LogicException('The mounted Account form is required.');

                                throw ValidationException::withMessages([
                                    $path.'.authenticatorCode' => __('Enter a fresh code from your authenticator app.'),
                                ]);
                            }
                        }

                        $locked->fill(['name' => $data['name'], 'email' => $data['email']]);
                        if ($passwordChanged) {
                            $locked->setAttribute('password', Hash::make($data['password']));
                            $locked->setRememberToken(Str::random(60));
                        }

                        if (! $locked->isDirty()) {
                            return [false, false];
                        }

                        $locked->save();
                        $user->setRawAttributes($locked->getAttributes(), sync: true);

                        return [true, $passwordChanged];
                    });

                    if (! $updated) {
                        return;
                    }

                    if ($passwordChanged && request()->hasSession()) {
                        /** @var SessionGuard $guard */
                        $guard = Filament::auth();
                        // Rotate the session identifier without changing the CSRF token
                        // used by the already mounted Livewire administration.
                        request()->session()->migrate(true);
                        // The current cookie was issued for the old credential.
                        Cookie::queue(Cookie::forget($guard->getRecallerName()));
                        request()->session()->put([
                            'password_hash_'.Filament::getAuthGuard() => $guard->hashPasswordForCookie($user->getAuthPassword()),
                        ]);
                    }

                    app(AdminNotifier::class)->notification(
                        title: __('Account updated'),
                        status: 'success',
                    );
                }),
            fn (): string => __('Save account'),
            AdminDialogSize::Default,
            trackDraft: false,
        );
    }

    public static function settingsAction(): Action
    {
        return AdminDialog::edit(
            Action::make('changeAdminSettings')
                ->label(fn (): string => __('Settings'))
                ->icon(AdminIcon::Settings->value)
                ->sort(1)
                ->modalHeading(fn (): string => __('Settings'))
                ->fillForm(fn (): array => [
                    'admin_language' => (string) (self::user()->getAttribute('admin_language') ?: 'en'),
                    'admin_region' => RegionalFormats::region(self::user()->getAttribute('admin_region')),
                    'admin_number_format' => RegionalFormats::numberRegion(self::user()->getAttribute('admin_number_format')),
                    'admin_time_format' => RegionalFormats::timeFormat(self::user()->getAttribute('admin_time_format')),
                    'admin_time_zone' => RegionalFormats::timeZone(self::user()->getAttribute('admin_time_zone')),
                    'analytics_excluded' => BrowserVisitorExclusion::enabled(request()),
                ])
                ->schema(fn (): array => [
                    View::make('filament.schemas.components.admin-section-heading')
                        ->viewData(['label' => __('Preferences')])
                        ->columnSpanFull(),
                    Select::make('admin_language')
                        ->label(__('Language'))
                        ->options(['en' => 'English', 'de' => 'Deutsch'])
                        ->in(['en', 'de'])
                        ->columnSpanFull(),
                    View::make('filament.schemas.components.admin-section-heading')
                        ->viewData(['label' => __('Regional Formats')])
                        ->columnSpanFull(),
                    Group::make([
                        Select::make('admin_region')
                            ->label(__('Dates'))
                            ->options(RegionalFormats::OPTIONS)
                            ->in(array_keys(RegionalFormats::OPTIONS)),
                        Select::make('admin_number_format')
                            ->label(__('Numbers'))
                            ->options(RegionalFormats::NUMBER_OPTIONS)
                            ->in(array_keys(RegionalFormats::NUMBER_OPTIONS)),
                        Select::make('admin_time_format')
                            ->label(__('Time'))
                            ->options(fn (): array => array_map(static fn (string $value): string => __($value), RegionalFormats::TIME_OPTIONS))
                            ->in(array_keys(RegionalFormats::TIME_OPTIONS)),
                        AdminControl::timeZone('admin_time_zone')
                            ->label(__('Time zone')),
                    ])
                        ->columns(2)
                        ->columnSpanFull(),
                    View::make('filament.schemas.components.admin-section-heading')
                        ->viewData(['label' => __('Analytics')])
                        ->columnSpanFull(),
                    AdminControl::toggle('analytics_excluded')
                        ->label(AdminHelp::label(
                            __('Exclude this browser from visitor statistics'),
                            __('Browser exclusion help'),
                            __('Applies only to this browser profile on this website. The cookie expires after one year unless renewed. Clearing cookies removes the exclusion. Previously recorded visits and technical statistics are unaffected.'),
                        ))
                        ->rule('boolean')
                        ->columnSpanFull(),
                ])
                ->action(function (array $data, Component $livewire): void {
                    $excluded = (bool) $data['analytics_excluded'];
                    unset($data['analytics_excluded']);

                    $user = self::user();
                    $user->fill($data);
                    $preferencesChanged = $user->isDirty();
                    $languageChanged = $user->isDirty('admin_language');

                    if ($preferencesChanged) {
                        $user->save();
                    }

                    // Caddy reads the browser cookie directly; it is not user data.
                    $exclusionChanged = $excluded !== BrowserVisitorExclusion::enabled(request());
                    if ($excluded || request()->cookies->has(BrowserVisitorExclusion::COOKIE_NAME)) {
                        Cookie::queue(BrowserVisitorExclusion::responseCookie($excluded));
                    }

                    if (! $preferencesChanged && ! $exclusionChanged) {
                        return;
                    }

                    app(AdminNotifier::class)->notification(
                        title: __('Settings updated'),
                        status: 'success',
                    );

                    if ($languageChanged) {
                        // Locale is rendered into the existing Filament/Livewire
                        // tree. Only a language change needs a complete reload.
                        app()->setLocale((string) $user->getAttribute('admin_language'));
                        $livewire->redirect(request()->header('Referer') ?: url('/admin'), navigate: false);
                    }
                }),
            AdminDialogSize::Default,
        );
    }

    private static function requiresCurrentPassword(Get $get): bool
    {
        return filled($get('password'))
            || (AccountEmail::normalizeInput($get('email')) !== self::user()->getAttribute('email'));
    }

    private static function user(): User
    {
        $user = Filament::auth()->user();

        if (! $user instanceof User || ! $user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            throw new LogicException('The account dialog requires an authenticated application user.');
        }

        return $user;
    }
}
