<?php

use App\Filament\Auth\AdminAppAuthentication;
use App\Filament\Auth\Login;
use App\Filament\Support\AdminIcon;
use App\Models\User;
use App\Support\AdminSession;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Livewire\Topbar;
use Filament\Schemas\Components\Wizard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

function adminAuthenticator(): AdminAppAuthentication
{
    Filament::setCurrentPanel('admin');

    $provider = Filament::getMultiFactorAuthenticationProviders()['app'];

    expect($provider)->toBeInstanceOf(AdminAppAuthentication::class);

    return $provider;
}

function adminAuthenticatorAction(string $name): TestAction
{
    return TestAction::make($name)->schemaComponent('admin-app-authentication', schema: 'mountedActionSchema0');
}

it('does not persist a generated password when Account is canceled', function (): void {
    adminAuthenticator();
    $originalPassword = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($originalPassword)]);
    $this->actingAs($user, 'web');

    $originalHash = $user->getAuthPassword();
    $originalRememberToken = $user->getRememberToken();

    $dialog = Livewire::test(Topbar::class)->mountAction('profile');
    $dialog->fillForm([
        'password' => 'synthetic-generated-password-2026',
        'passwordConfirmation' => 'synthetic-generated-password-2026',
        'currentPassword' => null,
    ]);

    expect($user->fresh()->getAuthPassword())->toBe($originalHash);

    $dialog->unmountAction(false)->assertActionNotMounted('profile');
    $user->refresh();

    expect($user->getAuthPassword())->toBe($originalHash)
        ->and($user->getRememberToken())->toBe($originalRememberToken)
        ->and(Hash::check($originalPassword, $user->getAuthPassword()))->toBeTrue();
});

it('does not save a new Account password without a valid current password', function (?string $currentPassword): void {
    adminAuthenticator();
    $originalPassword = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($originalPassword)]);
    $this->actingAs($user, 'web');

    $originalHash = $user->getAuthPassword();
    $originalRememberToken = $user->getRememberToken();

    Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->fillForm([
            'password' => 'synthetic-generated-password-2026',
            'passwordConfirmation' => 'synthetic-generated-password-2026',
            'currentPassword' => $currentPassword,
        ])
        ->callMountedAction()
        ->assertHasFormErrors(['currentPassword']);

    $user->refresh();
    expect($user->getAuthPassword())->toBe($originalHash)
        ->and($user->getRememberToken())->toBe($originalRememberToken);
})->with([null, 'incorrect-current-password']);

it('requires a current password and fresh authenticator code for sensitive Account changes', function (bool $changePassword): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $newPassword = 'synthetic-new-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $provider->saveSecret($user, $provider->generateSecret());
    $codes = $provider->generateRecoveryCodes();
    $provider->saveRecoveryCodes($user, $codes);
    $this->actingAs($user, 'web');

    $oldEmail = $user->email;
    $oldHash = $user->getAuthPassword();
    $change = $changePassword
        ? ['password' => $newPassword, 'passwordConfirmation' => $newPassword]
        : ['email' => 'new-account@example.test'];
    $code = $provider->getCurrentCode($user);

    Livewire::test(Topbar::class)->mountAction('profile')
        ->fillForm($change + ['currentPassword' => $password])
        ->callMountedAction()->assertHasFormErrors(['authenticatorCode']);

    Livewire::test(Topbar::class)->mountAction('profile')
        ->fillForm($change + ['currentPassword' => $password, 'authenticatorCode' => $codes[0]])
        ->callMountedAction()->assertHasFormErrors(['authenticatorCode']);

    Livewire::test(Topbar::class)->mountAction('profile')
        ->fillForm($change + ['currentPassword' => 'wrong-password', 'authenticatorCode' => $code])
        ->callMountedAction()->assertHasFormErrors(['currentPassword']);

    expect($user->fresh()->email)->toBe($oldEmail)
        ->and($user->fresh()->getAuthPassword())->toBe($oldHash);

    Livewire::test(Topbar::class)->mountAction('profile')
        ->fillForm($change + ['currentPassword' => $password, 'authenticatorCode' => $code])
        ->callMountedAction()->assertHasNoErrors();

    $user->refresh();
    expect($user->email)->toBe($changePassword ? $oldEmail : 'new-account@example.test')
        ->and(Hash::check($changePassword ? $newPassword : $password, $user->getAuthPassword()))->toBeTrue();

    Livewire::test(Topbar::class)->mountAction('profile')
        ->fillForm([
            'email' => 'different-account@example.test',
            'currentPassword' => $changePassword ? $newPassword : $password,
            'authenticatorCode' => $code,
        ])
        ->callMountedAction()->assertHasFormErrors(['authenticatorCode']);
})->with([false, true]);

it('does not require step-up for ordinary Account edits or equivalent email spelling', function (): void {
    $provider = adminAuthenticator();
    $user = User::factory()->create(['is_admin' => true]);
    $provider->saveSecret($user, $provider->generateSecret());
    $this->actingAs($user, 'web');

    Livewire::test(Topbar::class)->mountAction('profile')
        ->fillForm(['name' => 'Updated Name', 'email' => strtoupper($user->email)])
        ->callMountedAction()->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('Updated Name')
        ->and($user->fresh()->email)->toBe($user->email);
});

it('constructs native authenticator management actions before a Livewire schema exists', function (): void {
    $provider = adminAuthenticator();
    $this->actingAs(User::factory()->create(['is_admin' => true]), 'web');

    $actions = $provider->getActions();

    expect(array_map(fn ($action): string => $action->getName(), $actions))
        ->toBe(['setUpAppAuthentication', 'regenerateAppAuthenticationRecoveryCodes', 'disableAppAuthentication']);

    foreach (array_slice($actions, 1) as $action) {
        expect($action->getTooltip())->toBeNull()
            ->and($action->getExtraAttributes()['title'])->toBe('')
            ->and($action->getExtraAttributes()['aria-label'])->not->toBeEmpty();
    }
});

it('opens and closes Account independently of authenticator enrollment', function (bool $enabled): void {
    $provider = adminAuthenticator();
    $user = User::factory()->create(['is_admin' => true]);

    if ($enabled) {
        $provider->saveSecret($user, $provider->generateSecret());
        $provider->saveRecoveryCodes($user, $provider->generateRecoveryCodes());
    }

    $this->actingAs($user, 'web');

    $dialog = Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->assertActionMounted('profile');

    expect($dialog->instance()->mountedActionShouldOpenModal())->toBeTrue()
        ->and($dialog->instance()->getMountedAction()->getModalHeading())->toBe(__('Account & Security'));

    $dialog->unmountAction(false)->assertActionNotMounted('profile');
    $dialog->mountAction('profile')->assertActionMounted('profile');

    expect($user->fresh()->getAppAuthenticationSecret() !== null)->toBe($enabled);
})->with([false, true]);

it('sets up the authenticator through the actual Account action only after valid confirmation', function (): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $guard = Auth::guard('web');
    $guard->login($user, true);
    $session = app('session.store');
    $previousVersion = $user->authenticationVersion();
    $previousRemember = $user->getRememberToken();
    $previousStart = $session->get('admin.auth.started_at');
    $previousSessionId = $session->getId();

    $dialog = Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->mountAction(adminAuthenticatorAction('setUpAppAuthentication'));

    $arguments = decrypt($dialog->instance()->mountedActions[1]['arguments']['encrypted']);
    $secret = $arguments['secret'];
    $recoveryCodes = $arguments['recoveryCodes'];
    $invalidCode = '000000';

    while ($provider->verifyCode($invalidCode, $secret)) {
        $invalidCode = sprintf('%06d', (int) $invalidCode + 1);
    }

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();

    $dialog->fillForm(['code' => $invalidCode, 'password' => $password])
        ->goToNextWizardStep()
        ->assertHasFormErrors(['code']);

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();

    $dialog->fillForm([
        'code' => $provider->getCurrentCode($user, $secret),
        'password' => 'incorrect-current-password',
    ])->goToNextWizardStep()->assertHasFormErrors(['password']);

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();

    $dialog->fillForm([
        'code' => $provider->getCurrentCode($user, $secret),
        'password' => $password,
    ])->goToNextWizardStep()->assertHasNoFormErrors();

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull();

    $title = __('filament-panels::auth/multi-factor/app/actions/set-up.notifications.enabled.title');
    $dialog->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification', fn (string $event, array $params): bool =>
            ($params['notification']['title'] ?? null) === $title &&
            ($params['notification']['status'] ?? null) === 'success')
        ->assertNotNotified($title);

    $user->refresh();
    expect($user->getAppAuthenticationSecret())->toBe($secret)
        ->and($user->getRawOriginal('app_authentication_secret'))->not->toBe($secret)
        ->and($user->getAppAuthenticationRecoveryCodes())->toHaveCount(8)
        ->and($user->authenticationVersion())->not->toBe($previousVersion)
        ->and($user->getRememberToken())->toBeNull()
        ->and($guard->getProvider()->retrieveByToken($user->getAuthIdentifier(), $previousRemember))->toBeNull()
        ->and(AdminSession::isCurrent($session, $user))->toBeTrue()
        ->and($session->get('admin.auth.started_at'))->toBe($previousStart)
        ->and($session->getId())->not->toBe($previousSessionId);

    foreach ($user->getAppAuthenticationRecoveryCodes() as $index => $hash) {
        expect(Hash::check($recoveryCodes[$index], $hash))->toBeTrue();
    }
});

it('renders native setup navigation and returns to Account without enabling the factor', function (): void {
    adminAuthenticator();
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user, 'web');

    $dialog = Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->mountAction(adminAuthenticatorAction('setUpAppAuthentication'));

    $wizard = $dialog->instance()->getSchema('mountedActionSchema1')
        ->getComponent(fn ($component): bool => $component instanceof Wizard);

    expect($wizard)->toBeInstanceOf(Wizard::class);

    $next = $wizard->getNextAction();
    $previous = $wizard->getPreviousAction();

    expect($next->getName())->toBe('next')
        ->and($next->getLabel())->toBe(__('filament-schemas::components.wizard.actions.next_step.label'))
        ->and($next->getIcon())->toBe(AdminIcon::DialogSubmit->value)
        ->and($next->isLivewireClickHandlerEnabled())->toBeFalse()
        ->and($next->getLivewireTarget())->toBe('callSchemaComponentMethod')
        ->and($previous->getName())->toBe('previous')
        ->and($previous->getLabel())->toBe(__('filament-schemas::components.wizard.actions.previous_step.label'))
        ->and($previous->getIcon())->toBe(AdminIcon::Back->value)
        ->and($previous->isLivewireClickHandlerEnabled())->toBeFalse();

    $setup = $dialog->instance()->getMountedAction();
    $back = $setup->getModalCancelAction();

    expect($setup->isModalClosedByClickingAway())->toBeTrue()
        ->and($setup->isModalClosedByEscaping())->toBeTrue()
        ->and($setup->getParentActionsToCancelOnClose())->toBeTrue()
        ->and($back->getLabel())->toBe(__('Back'))
        ->and($back->getIcon())->toBe(AdminIcon::Back->value)
        ->and($back->shouldClose())->toBeFalse()
        ->and($back->isLivewireClickHandlerEnabled())->toBeFalse();

    $account = $dialog->instance()->getMountedActions()[0];
    expect($account->getModalCancelAction())->toBeNull()
        ->and($account->getParentActionsToCancelOnClose())->toBeFalse();

    $code = $dialog->instance()->getSchema('mountedActionSchema1')->getComponent('code');
    expect((string) $code->getLabel())->toContain('admin-form-label-with-help');

    $dialog->unmountAction(false);
    expect(array_column($dialog->instance()->mountedActions, 'name'))->toBe(['profile']);

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull()
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBeNull();
});

it('dismisses the entire Account setup stack without persisting any credentials', function (): void {
    adminAuthenticator();
    $user = User::factory()->create(['is_admin' => true]);
    $this->actingAs($user, 'web');

    $dialog = Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->mountAction(adminAuthenticatorAction('setUpAppAuthentication'));

    $dialog->unmountAction($dialog->instance()->getMountedAction()->getParentActionsToCancelOnClose());

    expect($dialog->instance()->mountedActions)->toBe([])
        ->and($user->fresh()->getAppAuthenticationSecret())->toBeNull()
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBeNull();
});

it('invalidates an in-progress login challenge after a factor change', function (): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $provider->saveSecret($user, $provider->generateSecret());
    $oldCode = $provider->getCurrentCode($user);

    $login = Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', $password)
        ->call('authenticate')
        ->assertNoRedirect();
    $this->assertGuest('web');

    $provider->saveSecret($user, $provider->generateSecret());
    $login->set('data.multiFactor.app.code', $oldCode)
        ->call('authenticate')->assertNoRedirect();
    $this->assertGuest('web');
});

it('requires a valid authenticator code at login and rejects its replay', function (): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $provider->saveSecret($user, $provider->generateSecret());
    $provider->saveRecoveryCodes($user, $provider->generateRecoveryCodes());
    $code = $provider->getCurrentCode($user);

    $login = Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', $password)
        ->set('data.remember', true)
        ->call('authenticate')
        ->assertNoRedirect();

    $this->assertGuest('web');

    $login->set('data.multiFactor.app.code', $code)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect();

    $this->assertAuthenticatedAs($user, 'web');
    expect(AdminSession::isCurrent(app('session.store'), $user->fresh()))->toBeTrue()
        ->and($user->fresh()->getRememberToken())->not->toBeNull();
    Auth::guard('web')->logout();

    Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', $password)
        ->call('authenticate')
        ->set('data.multiFactor.app.code', $code)
        ->call('authenticate')
        ->assertHasErrors(['data.multiFactor.app.code'])
        ->assertNoRedirect();

    $this->assertGuest('web');
});

it('accepts a recovery code directly on the login challenge without toggling fields', function (): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $provider->saveSecret($user, $provider->generateSecret());
    $code = $provider->generateRecoveryCodes()[0];
    $provider->saveRecoveryCodes($user, [$code]);

    $login = Livewire::test(Login::class)
        ->set('data.email', $user->email)
        ->set('data.password', $password)
        ->call('authenticate')
        ->assertNoRedirect()
        ->assertSee('Or, enter a recovery code')
        ->assertSee('Back to login');

    $this->assertGuest('web');

    $login->set('data.multiFactor.app.recoveryCode', $code)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect();

    $this->assertAuthenticatedAs($user, 'web');
    expect($user->fresh()->getAppAuthenticationRecoveryCodes())->toBe([]);
});

it('consumes recovery codes once and rejects an exhausted list without an exception', function (): void {
    $provider = adminAuthenticator();
    $user = User::factory()->create(['is_admin' => true]);
    $code = $provider->generateRecoveryCodes()[0];
    $provider->saveSecret($user, $provider->generateSecret());
    $provider->saveRecoveryCodes($user, [$code]);
    $version = $user->authenticationVersion();

    expect($provider->verifyRecoveryCode($code, $user))->toBeTrue()
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBe([])
        ->and($user->fresh()->authenticationVersion())->toBe($version)
        ->and($provider->verifyRecoveryCode($code, $user))->toBeFalse();
});

it('does not regenerate recovery codes with only the current password or a recovery code', function (bool $presentRecoveryCode): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $provider->saveSecret($user, $provider->generateSecret());
    $codes = $provider->generateRecoveryCodes();
    $provider->saveRecoveryCodes($user, $codes);
    $this->actingAs($user, 'web');
    $version = $user->authenticationVersion();
    $storedCodes = $provider->getRecoveryCodes($user);

    Livewire::test(Topbar::class)->mountAction('profile')
        ->mountAction(adminAuthenticatorAction('regenerateAppAuthenticationRecoveryCodes'))
        ->fillForm(['password' => $password, 'code' => $presentRecoveryCode ? $codes[0] : null])
        ->callMountedAction()->assertHasFormErrors(['code']);

    expect($user->fresh()->authenticationVersion())->toBe($version)
        ->and($provider->getRecoveryCodes($user->fresh()))->toBe($storedCodes);
})->with([false, true]);

it('regenerates codes through Account and disables with a valid recovery code and current password', function (): void {
    $provider = adminAuthenticator();
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create(['is_admin' => true, 'password' => Hash::make($password)]);
    $provider->saveSecret($user, $provider->generateSecret());
    $oldCodes = $provider->generateRecoveryCodes();
    $provider->saveRecoveryCodes($user, $oldCodes);
    Auth::guard('web')->login($user, true);
    $beforeRegeneration = $user->authenticationVersion();
    $oldRemember = $user->getRememberToken();
    $regenerated = __('filament-panels::auth/multi-factor/app/actions/regenerate-recovery-codes.notifications.regenerated.title');

    $dialog = Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->mountAction(adminAuthenticatorAction('regenerateAppAuthenticationRecoveryCodes'))
        ->fillForm(['code' => $provider->getCurrentCode($user), 'password' => $password])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification', fn (string $event, array $params): bool =>
            ($params['notification']['title'] ?? null) === $regenerated)
        ->assertNotNotified($regenerated);

    $mounted = $dialog->instance()->mountedActions;
    $acknowledgment = end($mounted);

    expect($acknowledgment['name'])->toBe('showNewRecoveryCodes');
    $required = $dialog->instance()->getMountedAction();
    expect($required->hasModalCloseButton())->toBeFalse()
        ->and($required->isModalClosedByClickingAway())->toBeFalse()
        ->and($required->isModalClosedByEscaping())->toBeFalse()
        ->and($required->getModalCancelAction())->toBeNull();

    $newCodes = $acknowledgment['arguments']['recoveryCodes'];
    $user->refresh();
    expect($newCodes)->toHaveCount(8)
        ->and($provider->verifyRecoveryCode($oldCodes[0], $user))->toBeFalse()
        ->and($user->authenticationVersion())->not->toBe($beforeRegeneration)
        ->and(Auth::guard('web')->getProvider()->retrieveByToken($user->getAuthIdentifier(), $oldRemember))->toBeNull()
        ->and(AdminSession::isCurrent(app('session.store'), $user))->toBeTrue();
    $beforeDisable = $user->authenticationVersion();

    $dialog->callMountedAction()->assertHasNoErrors()->assertActionNotMounted('profile');

    $disabled = __('filament-panels::auth/multi-factor/app/actions/disable.notifications.disabled.title');
    Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->mountAction(adminAuthenticatorAction('disableAppAuthentication'))
        ->fillForm(['useRecoveryCode' => true, 'recoveryCode' => $newCodes[0], 'password' => $password])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification', fn (string $event, array $params): bool =>
            ($params['notification']['title'] ?? null) === $disabled)
        ->assertNotNotified($disabled);

    $user->refresh();
    expect($user->getAppAuthenticationSecret())->toBeNull()
        ->and($user->getAppAuthenticationRecoveryCodes())->toBeNull()
        ->and($user->authenticationVersion())->not->toBe($beforeDisable)
        ->and(AdminSession::isCurrent(app('session.store'), $user))->toBeTrue();
});
