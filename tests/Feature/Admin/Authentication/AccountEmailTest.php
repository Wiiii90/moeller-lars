<?php

use App\Filament\Auth\Login;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Livewire\Topbar;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

it('stores a canonical account email and accepts different capitalization at login', function (): void {
    $password = 'Synthetic-case-sensitive-password-2026';
    $user = User::factory()->create([
        'is_admin' => true,
        'email' => ' Mixed.Identity@Example.COM ',
        'password' => Hash::make($password),
    ]);

    expect($user->fresh()->email)->toBe('mixed.identity@example.com');

    Livewire::test(Login::class)
        ->set('data.email', 'MIXED.Identity@EXAMPLE.com')
        ->set('data.password', strtolower($password))
        ->call('authenticate')
        ->assertHasErrors(['data.email']);

    $this->assertGuest('web');

    Livewire::test(Login::class)
        ->set('data.email', '  Mixed.Identity@EXAMPLE.COM  ')
        ->set('data.password', $password)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect();

    $this->assertAuthenticatedAs($user, 'web');
});

it('treats a capitalization-only Account edit as a no-op without requiring a password', function (): void {
    Filament::setCurrentPanel('admin');
    $user = User::factory()->admin()->create(['email' => 'identity@example.com']);
    $this->actingAs($user, 'web');
    $before = $user->refresh()->getRawOriginal();

    Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->fillForm(['email' => 'IDENTITY@Example.COM', 'currentPassword' => null])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertActionNotMounted('profile');

    expect($user->fresh()->getRawOriginal())->toBe($before);
});

it('preserves current password verification for a genuine email change without 2FA', function (): void {
    Filament::setCurrentPanel('admin');
    $password = 'synthetic-current-password-2026';
    $user = User::factory()->create([
        'is_admin' => true,
        'email' => 'identity@example.com',
        'password' => Hash::make($password),
    ]);
    $this->actingAs($user, 'web');

    $dialog = Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->fillForm(['email' => 'Different@Example.COM', 'currentPassword' => null])
        ->callMountedAction()
        ->assertHasFormErrors(['currentPassword']);

    expect($user->fresh()->email)->toBe('identity@example.com');

    $dialog->fillForm(['currentPassword' => $password])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertActionNotMounted('profile');

    expect($user->fresh()->email)->toBe('different@example.com');
});

it('rejects another account email regardless of capitalization before saving', function (): void {
    Filament::setCurrentPanel('admin');
    $password = 'synthetic-current-password-2026';
    User::factory()->create(['email' => 'occupied@example.com']);
    $user = User::factory()->admin()->create([
        'email' => 'identity@example.com',
        'password' => Hash::make($password),
    ]);
    $this->actingAs($user, 'web');

    Livewire::test(Topbar::class)
        ->mountAction('profile')
        ->fillForm(['email' => 'OCCUPIED@Example.COM', 'currentPassword' => $password])
        ->callMountedAction()
        ->assertHasFormErrors(['email' => 'unique']);

    expect($user->fresh()->email)->toBe('identity@example.com');
});

it('rejects duplicate model writes and noncanonical direct database writes', function (): void {
    $user = User::factory()->create(['email' => 'identity@example.com']);
    expect(fn () => DB::transaction(fn () => User::factory()->create(['email' => 'IDENTITY@Example.COM'])))
        ->toThrow(QueryException::class, 'users_email_unique');

    expect(fn () => DB::transaction(fn () => DB::table('users')->where('id', $user->id)->update(['email' => 'IDENTITY@Example.COM'])))
        ->toThrow(QueryException::class, 'users_email_canonical_check');
});
