<?php

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Jobs\SendAdminPasswordReset;
use App\Filament\Pages\Dashboard;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\User;
use App\Notifications\AdminPasswordResetNotification;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function authPreviewAsset(): array
{
    $asset = MediaAsset::create([
        'storage_key' => 'originals/admin-preview.jpg',
        'original_filename' => 'admin-preview.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 8,
        'sha256' => hash('sha256', 'original'),
        'state' => 'available',
        'alt_text' => null,
    ]);

    $variant = MediaVariant::create([
        'media_asset_id' => $asset->getKey(),
        'variant_kind' => 'thumbnail',
        'storage_key' => 'variants/admin-preview.webp',
        'mime_type' => 'image/webp',
        'byte_size' => 9,
        'sha256' => hash('sha256', 'thumbnail'),
        'state' => 'available',
    ]);

    Storage::disk(config('media.disk'))->put($asset->getAttribute('storage_key'), 'original');
    Storage::disk(config('media.disk'))->put($variant->getAttribute('storage_key'), 'thumbnail');

    return [$asset, $variant];
}

it('keeps the admin surface private while exposing password recovery', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/register')->assertNotFound();
    $this->get('/admin/password-reset/request')->assertSuccessful();
});

it('renders the admin login surface for guests', function (): void {
    $this->get('/admin/login')
        ->assertSuccessful()
        ->assertSee('Administration')
        ->assertDontSee('Sign in to manage the website.');
});

it('denies the admin surface to authenticated non-admin users', function (): void {
    $this->actingAs(User::factory()->create(), 'web')
        ->get('/admin')
        ->assertForbidden();
});

it('redirects admin users to the canonical dashboard', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web')
        ->get('/admin')
        ->assertRedirect(Dashboard::getUrl());

    $this->get('/admin/dashboard')->assertSuccessful();
});

it('allows administrators without MFA to use the dashboard', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);

    $this->actingAs($admin, 'web')
        ->get('/admin/dashboard')
        ->assertSuccessful();
});

it('covers full authenticated document entries but not ordinary SPA visits', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web')
        ->get('/admin/dashboard')
        ->assertSuccessful()
        ->assertSee('data-admin-auth-boot', false)
        ->assertSee('data-arrival', false)
        ->assertSee('Loading Dashboard');

    $this->get('/admin/dashboard', ['X-Livewire-Navigate' => '1'])
        ->assertSuccessful()
        ->assertDontSee('data-admin-auth-boot', false);

    $this->withSession(['admin.boot.arrival' => true])
        ->get('/admin/dashboard', ['X-Livewire-Navigate' => '1'])
        ->assertSuccessful()
        ->assertSee('data-admin-auth-boot', false)
        ->assertSee('data-arrival', false);
});

it('uses the account dialog instead of a standalone profile page', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'web')
        ->get('/admin/dashboard')
        ->assertSuccessful()
        ->assertSee('Account');

    $this->get('/admin/profile')->assertNotFound();
});

it('uses encrypted app authentication with recovery support', function (): void {
    $admin = User::factory()->admin()->create();

    expect($admin)
        ->toBeInstanceOf(HasAppAuthentication::class)
        ->toBeInstanceOf(HasAppAuthenticationRecovery::class)
        ->and(config('auth.passwords.users.expire'))->toBe(30);
});

it('dispatches the same recovery job for known and unknown addresses before lookup', function (): void {
    Queue::fake();
    Notification::fake();

    $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);

    foreach ([strtoupper($admin->email), 'UNKNOWN@example.com'] as $email) {
        Livewire::test(RequestPasswordReset::class)
            ->set('data.email', $email)
            ->call('request')
            ->assertHasNoErrors();
    }

    Queue::assertPushed(SendAdminPasswordReset::class, 2);
    Queue::assertPushed(SendAdminPasswordReset::class, fn (SendAdminPasswordReset $job): bool => $job->connection === 'background');
    Notification::assertNothingSent();
});

it('sends password reset mail only to administrator accounts', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
    $nonAdmin = User::factory()->create(['email' => 'visitor@example.com']);

    (new SendAdminPasswordReset(strtoupper($admin->email)))->handle();
    (new SendAdminPasswordReset(strtoupper($nonAdmin->email)))->handle();
    (new SendAdminPasswordReset('unknown@example.com'))->handle();

    Notification::assertSentTo(
        $admin,
        AdminPasswordResetNotification::class,
        fn (AdminPasswordResetNotification $notification): bool => str_contains($notification->url, '/admin/password-reset/reset'),
    );
    Notification::assertNotSentTo($nonAdmin, AdminPasswordResetNotification::class);
    Notification::assertCount(1);
});

it('recovers an administrator account through the reset link and permits login with the new password', function (): void {
    Notification::fake();

    $oldPassword = 'old-test-password-2026';
    $newPassword = 'new-test-password-2026';
    $admin = User::factory()->create(['is_admin' => true, 'password' => Hash::make($oldPassword)]);
    $admin->setRememberToken('synthetic-old-remember-token');
    $admin->save();
    $remember = $admin->getRememberToken();

    (new SendAdminPasswordReset($admin->email))->handle();

    $notification = Notification::sent($admin, AdminPasswordResetNotification::class)->sole();
    $this->get($notification->url)
        ->assertSuccessful()
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

    expect($this->get($notification->url)->headers->get('Cache-Control'))->toContain('no-store');
    parse_str((string) parse_url($notification->url, PHP_URL_QUERY), $parameters);
    $token = $parameters['token'] ?? '';

    expect($token)->not->toBe('');

    Livewire::test(ResetPassword::class, ['email' => strtoupper($admin->email), 'token' => $token])
        ->set('password', $newPassword)
        ->set('passwordConfirmation', $newPassword)
        ->call('resetPassword')
        ->assertHasNoErrors()
        ->assertRedirect();

    $admin->refresh();
    expect(Hash::check($newPassword, $admin->getAuthPassword()))->toBeTrue()
        ->and(Hash::check($oldPassword, $admin->getAuthPassword()))->toBeFalse()
        ->and($admin->getRememberToken())->not->toBe($remember)
        ->and(Password::broker('users')->tokenExists($admin, $token))->toBeFalse();

    Livewire::test(ResetPassword::class, ['email' => $admin->email, 'token' => $token])
        ->set('password', 'reuse-attempt-password')
        ->set('passwordConfirmation', 'reuse-attempt-password')
        ->call('resetPassword')
        ->assertNoRedirect();

    expect(Hash::check($newPassword, $admin->fresh()->getAuthPassword()))->toBeTrue();

    Livewire::test(Login::class)
        ->set('data.email', strtoupper($admin->email))
        ->set('data.password', $newPassword)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect();

    $this->assertAuthenticatedAs($admin, 'web');
});

it('rejects invalid expired or non-admin reset credentials without changing the password', function (string $scenario): void {
    $user = $scenario === 'non-admin' ? User::factory()->create() : User::factory()->admin()->create();
    $oldHash = $user->getAuthPassword();
    $token = Password::broker('users')->createToken($user);

    if ($scenario === 'expired') {
        $this->travel(31)->minutes();
    } elseif ($scenario === 'invalid') {
        $token = 'invalid-reset-token';
    }

    Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->set('password', 'different-test-password')
        ->set('passwordConfirmation', 'different-test-password')
        ->call('resetPassword')
        ->assertNoRedirect();

    expect($user->fresh()->getAuthPassword())->toBe($oldHash);
})->with(['invalid', 'expired', 'non-admin']);

it('rejects a mismatched recovery password without consuming the token', function (): void {
    $admin = User::factory()->admin()->create();
    $oldHash = $admin->getAuthPassword();
    $token = Password::broker('users')->createToken($admin);

    Livewire::test(ResetPassword::class, ['email' => $admin->email, 'token' => $token])
        ->set('password', 'different-test-password')
        ->set('passwordConfirmation', 'mismatching-test-password')
        ->call('resetPassword')
        ->assertHasErrors(['password' => 'same']);

    expect($admin->fresh()->getAuthPassword())->toBe($oldHash)
        ->and(Password::broker('users')->tokenExists($admin, $token))->toBeTrue();
});

it('keeps unpublished media private while allowing admin preview', function (): void {
    Storage::fake(config('media.disk'));
    [$asset, $variant] = authPreviewAsset();

    $this->get(route('admin.media.original', $asset))->assertForbidden();
    $this->get(route('admin.media.variant', $variant))->assertForbidden();

    $this->actingAs(User::factory()->create(), 'web');
    $this->get(route('admin.media.original', $asset))->assertForbidden();
    $this->get(route('admin.media.variant', $variant))->assertForbidden();

    $this->actingAs(User::factory()->admin()->create(), 'web');
    $this->get(route('admin.media.original', $asset))->assertSuccessful();
    $this->get(route('admin.media.variant', $variant))->assertSuccessful();
});

it('never previews quarantined media', function (): void {
    Storage::fake(config('media.disk'));
    [$asset, $variant] = authPreviewAsset();
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $asset->update(['state' => 'quarantined']);

    $this->get(route('admin.media.original', $asset))->assertNotFound();
    $this->get(route('admin.media.variant', $variant))->assertNotFound();
});

it('keeps artist preview non-discoverable to guests and non-admin users', function (): void {
    $this->get('/preview')->assertNotFound();
    $this->actingAs(User::factory()->create(), 'web')->get('/preview')->assertNotFound();
});


it('rejects a stale password-bound session on protected admin and preview requests', function (string $path): void {
    $admin = User::factory()->admin()->create();
    $oldHash = $admin->getAuthPassword();
    $admin->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('new-test-password')])->save();

    $this->actingAs($admin, 'web')
        ->withSession(['password_hash_web' => $oldHash])
        ->get($path)
        ->assertRedirect('/admin/login');

    $this->assertGuest('web');
})->with(['/admin/dashboard', '/preview', '/admin/media-download/selected']);

it('rejects a stale session on a private upload action', function (): void {
    $admin = User::factory()->admin()->create();
    $oldHash = $admin->getAuthPassword();
    $admin->forceFill(['password' => \Illuminate\Support\Facades\Hash::make('new-test-password')])->save();

    $this->actingAs($admin, 'web')
        ->withSession(['password_hash_web' => $oldHash])
        ->postJson(route('admin.media-upload.start'), [])
        ->assertUnauthorized();

    $this->assertGuest('web');
});

it('rejects a pre-existing authenticated session without a password signature', function (): void {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin, 'web')
        ->withSession([Auth::guard('web')->getName() => $admin->getAuthIdentifier()])
        ->get('/admin/dashboard')
        ->assertRedirect('/admin/login');

    $this->assertGuest('web');
});

it('upgrades a persisted bcrypt credential on successful login', function (): void {
    $admin = User::factory()->create(['is_admin' => true]);
    $password = 'synthetic-legacy-test-password';
    $legacy = Hash::driver('bcrypt')->make($password);

    // Reproduce persisted pre-migration data without weakening the model cast.
    $admin->getConnection()->table($admin->getTable())->where('id', $admin->getKey())->update(['password' => $legacy]);

    Livewire::test(Login::class)
        ->set('data.email', $admin->email)
        ->set('data.password', $password)
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect();

    $this->assertAuthenticatedAs($admin, 'web');
    $hash = $admin->fresh()->getAuthPassword();
    expect(Hash::info($hash)['algoName'])->toBe('argon2id')
        ->and(Hash::check($password, $hash))->toBeTrue();
});

it('does not deliver a reset credential to a logging mailer or log fallback', function (string $mailer): void {
    config(['mail.default' => $mailer]);
    Notification::fake();
    $admin = User::factory()->admin()->create();

    (new SendAdminPasswordReset($admin->email))->handle();

    Notification::assertNothingSent();
})->with(['log', 'failover']);
