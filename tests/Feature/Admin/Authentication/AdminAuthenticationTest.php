<?php

use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Pages\Dashboard;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\User;
use App\Notifications\AdminPasswordResetNotification;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Illuminate\Support\Facades\Notification;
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

it('sends password reset mail only to administrator accounts', function (): void {
    Notification::fake();

    $admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
    $nonAdmin = User::factory()->create(['email' => 'visitor@example.com']);

    Livewire::test(RequestPasswordReset::class)
        ->set('data.email', $admin->email)
        ->call('request');

    Notification::assertSentTo(
        $admin,
        AdminPasswordResetNotification::class,
        fn (AdminPasswordResetNotification $notification): bool => str_contains($notification->url, '/admin/password-reset/reset'),
    );

    Livewire::test(RequestPasswordReset::class)
        ->set('data.email', $nonAdmin->email)
        ->call('request');

    Notification::assertNotSentTo($nonAdmin, AdminPasswordResetNotification::class);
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
