<?php

namespace App\Filament\Auth;

use App\Domain\Admin\AdminNotifier;
use App\Filament\Support\AdminHelp;
use App\Filament\Support\AdminIcon;
use App\Filament\Support\AdminNotificationMailbox;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\User;
use App\Support\AdminSession;
use Closure;
use Filament\Actions\Action;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Facades\Filament;
use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\NotificationMailbox;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Flex;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Image;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Wizard;
use Filament\Schemas\Components\Wizard\Step;
use Filament\Schemas\Schema;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use LogicException;
use SensitiveParameter;

final class AdminAppAuthentication extends AppAuthentication
{
    /**
     * Keep Filament as the security/workflow authority. Decorate its actual
     * management actions instead of constructing a second MFA workflow.
     *
     * @return array<Action>
     */
    public function getActions(): array
    {
        // Capture the original registered acknowledgment during construction,
        // before any action needs a mounted schema. Style it only after the
        // vendor factory has finished setting its native configuration.
        $acknowledgment = null;

        $actions = Action::configureUsing(
            static function (Action $action) use (&$acknowledgment): void {
                if ($action->getName() === 'showNewRecoveryCodes') {
                    $acknowledgment = $action;
                }
            },
            fn (): array => parent::getActions(),
        );

        if ($acknowledgment instanceof Action) {
            AdminDialog::command(
                $acknowledgment,
                __('filament-panels::auth/multi-factor/app/actions/regenerate-recovery-codes.show_new_recovery_codes.modal.actions.submit.label'),
                AdminDialogSize::Default,
                trackDraft: false,
            );
        }

        return array_map(
            fn (Action $action): Action => $this->routeNotification($this->styleAction($action)),
            $actions,
        );
    }

    /**
     * An exhausted recovery list is a valid credential state, not an
     * exceptional request. Keep the vendor's locked verification and
     * consumption algorithm, but let it reject an empty list normally.
     *
     * @return array<string>
     */
    public function getRecoveryCodes(HasAppAuthenticationRecovery $user): array
    {
        return $user->getAppAuthenticationRecoveryCodes() ?? [];
    }

    public function saveSecret(HasAppAuthentication $user, #[SensitiveParameter] ?string $secret): void
    {
        $this->persistFactorChange($user, fn () => parent::saveSecret($user, $secret));
    }

    /** @param array<string>|null $codes */
    public function saveRecoveryCodes(HasAppAuthenticationRecovery $user, #[SensitiveParameter] ?array $codes): void
    {
        $this->persistFactorChange($user, fn () => parent::saveRecoveryCodes($user, $codes));
    }

    private function persistFactorChange(HasAppAuthentication|HasAppAuthenticationRecovery $user, Closure $persist): void
    {
        if (! $user instanceof User) {
            throw new LogicException('Admin authentication requires an application user.');
        }

        // Retain the native credential writes and enclosing transactions.
        // Lock the account so an older concurrent management request cannot
        // overwrite a more recent credential change with stale state.
        $user->getConnection()->transaction(function () use ($user, $persist): void {
            $locked = $user->newQuery()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->authenticationVersion() !== $user->authenticationVersion()
                || ! hash_equals($locked->getAuthPassword(), $user->getAuthPassword())) {
                throw new AuthenticationException('Unauthenticated.', ['web'], route('filament.admin.auth.login'));
            }

            // Filament's native save persists both the factor and this new
            // version together. Recovery-code consumption uses its separate
            // native locked path and deliberately does not rotate the version.
            $user->rotateAuthenticationVersion();
            $persist();

            if ($user->isDirty('auth_session_version')) {
                throw new LogicException('The authentication state was not saved.');
            }
        });
    }

    public function getChallengeFormComponents(Authenticatable $user): array
    {
        $components = parent::getChallengeFormComponents($user);
        $recoverable = $this->isRecoverable();
        $useRecovery = static fn (Get $get): bool => $recoverable && filled($get('recoveryCode'));

        foreach ($components as $component) {
            if ($component instanceof OneTimeCodeInput && $component->getName() === 'code') {
                $component
                    ->belowContent(null)
                    ->required(fn (Get $get): bool => ! $useRecovery($get))
                    ->dehydrated(fn (Get $get): bool => ! $useRecovery($get));
            }

            if ($component instanceof TextInput && $component->getName() === 'recoveryCode') {
                $component
                    ->label(__('Or, enter a recovery code'))
                    ->visible($recoverable)
                    ->dehydrated($useRecovery)
                    ->validatedWhenNotDehydrated(false)
                    ->live(condition: false);
            }
        }

        return $components;
    }

    public function getManagementSchemaComponents(): array
    {
        $components = parent::getManagementSchemaComponents();

        foreach ($components as $component) {
            if ($component instanceof Actions) {
                $component
                    ->key('admin-app-authentication')
                    ->belowContent(null)
                    ->afterLabel(function (): Text {
                        $enabled = $this->isEnabled(Filament::auth()->user());

                        return Text::make($enabled ? __('Enabled') : __('Disabled'))
                            ->extraAttributes(['class' => 'admin-status-text '.($enabled ? 'is-success' : 'is-danger')]);
                    });
            }
        }

        return $components;
    }

    private function styleAction(Action $action): Action
    {
        $action->modalIcon(null);

        if ($action->getName() === 'regenerateAppAuthenticationRecoveryCodes') {
            self::requireRegenerationCode($action);
        }

        $icon = match ($action->getName()) {
            'setUpAppAuthentication' => AdminIcon::AuthenticatorEnable,
            'disableAppAuthentication' => AdminIcon::AuthenticatorDisable,
            'regenerateAppAuthenticationRecoveryCodes' => AdminIcon::Refresh,
            default => null,
        };

        if ($icon !== null) {
            AdminControl::labeledAction($action, $icon, (string) $action->getLabel());
        }

        if (in_array($action->getName(), ['disableAppAuthentication', 'regenerateAppAuthenticationRecoveryCodes'], true)) {
            $action->tooltip(null)->extraAttributes(['title' => ''], merge: true);
        }

        return match ($action->getName()) {
            'setUpAppAuthentication' => AdminDialog::wizard(
                $action,
                __('filament-panels::auth/multi-factor/app/actions/set-up.modal.actions.submit.label'),
                configure: self::styleSetupWizard(...),
            )->closeModalByClickingAway()->closeModalByEscaping(),
            'disableAppAuthentication' => AdminDialog::command(
                $action,
                __('filament-panels::auth/multi-factor/app/actions/disable.modal.actions.submit.label'),
                AdminDialogSize::Default,
                danger: true,
                trackDraft: false,
            ),
            'regenerateAppAuthenticationRecoveryCodes' => AdminDialog::command(
                $action,
                __('filament-panels::auth/multi-factor/app/actions/regenerate-recovery-codes.modal.actions.submit.label'),
                AdminDialogSize::Default,
                danger: true,
                trackDraft: false,
            ),
            default => $action,
        };
    }

    private static function requireRegenerationCode(Action $action): void
    {
        // Keep the native password-first validation and replay protection.
        $fields = $action->getSchema(Schema::make())?->getComponents(withHidden: true) ?? [];

        foreach ($fields as $field) {
            if ($field instanceof OneTimeCodeInput && $field->getName() === 'code') {
                $field->required();
                $action->schema($fields);

                return;
            }
        }

        throw new LogicException('Recovery-code regeneration requires a native authenticator field.');
    }

    /** Decorate the native enrollment schema without replacing credential fields or validation. */
    private static function styleSetupWizard(Wizard $wizard): void
    {
        $translation = 'filament-panels::auth/multi-factor/app/actions/set-up.modal.form.code.';

        foreach ($wizard->getDefaultChildComponents() as $step) {
            if (! $step instanceof Step || $step->getLabel() !== 'app') {
                continue;
            }

            foreach ($step->getDefaultChildComponents() as $component) {
                if ($component instanceof OneTimeCodeInput && $component->getName() === 'code') {
                    $component
                        ->label(AdminHelp::label(
                            __($translation.'label'),
                            __('Authenticator code help'),
                            __($translation.'below_content'),
                        ))
                        ->belowContent(null);
                }

                if (! $component instanceof Group) {
                    continue;
                }

                $children = $component->getDefaultChildComponents();
                if (! collect($children)->contains(fn ($child): bool => $child instanceof Image)) {
                    continue;
                }

                // Center the native instructions and preserve the copyable secret.
                $component->extraAttributes(['class' => 'admin-dialog-centered-content'], merge: true);
                foreach ($children as $child) {
                    if ($child instanceof Flex) {
                        $child->alignCenter();
                    }
                }
            }
        }
    }

    private function routeNotification(Action $action): Action
    {
        $native = $action->getActionFunction();
        $translation = match ($action->getName()) {
            'setUpAppAuthentication' => 'filament-panels::auth/multi-factor/app/actions/set-up.notifications.enabled.title',
            'disableAppAuthentication' => 'filament-panels::auth/multi-factor/app/actions/disable.notifications.disabled.title',
            'regenerateAppAuthenticationRecoveryCodes' => 'filament-panels::auth/multi-factor/app/actions/regenerate-recovery-codes.notifications.regenerated.title',
            default => null,
        };

        if ($native === null || $translation === null) {
            return $action;
        }

        return $action->action(function (Action $action) use ($native, $translation): void {
            $user = Filament::auth()->user();
            $previousVersion = $user instanceof User ? $user->authenticationVersion() : null;
            $title = __($translation);

            /** @var AdminNotificationMailbox $mailbox */
            $mailbox = app(NotificationMailbox::class);
            $captured = $mailbox->captureSuccess($title, fn () => $action->evaluate($native));

            $user = Filament::auth()->user();
            if ($user instanceof User && $previousVersion !== null) {
                /** @var SessionGuard $guard */
                $guard = Filament::auth();
                AdminSession::retainAfterFactorChange(app('session.store'), $guard, $user, $previousVersion);
            }

            if ($captured) {
                app(AdminNotifier::class)->notification(title: __($translation, locale: 'en'), status: 'success');
            }
        });
    }
}
