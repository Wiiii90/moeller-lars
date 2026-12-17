<?php

use App\Filament\Auth\AdminAppAuthentication;
use App\Models\User;
use App\Support\AdminSession;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

it('binds native login to a fixed session lifetime without extending it on activity', function (): void {
    config(['session.admin_absolute_lifetime' => 12]);
    $user = User::factory()->create(['is_admin' => true]);
    Auth::guard('web')->login($user);
    $session = app('session.store');

    expect(AdminSession::isCurrent($session, $user))->toBeTrue();
    $started = $session->get('admin.auth.started_at');

    $this->travel(11)->minutes();
    $this->get('/admin/dashboard')->assertSuccessful();
    expect($session->get('admin.auth.started_at'))->toBe($started);

    $this->travel(1)->minutes();
    $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    $this->assertGuest('web');
});

it('rejects a real password-bound session without the new authentication binding', function (): void {
    $user = User::factory()->create(['is_admin' => true]);
    $guard = Auth::guard('web');

    $this->actingAs($user, 'web')->withSession([
        $guard->getName() => $user->getAuthIdentifier(),
        'password_hash_web' => $guard->hashPasswordForCookie($user->getAuthPassword()),
    ])->get('/admin/dashboard')->assertRedirect('/admin/login');

    $this->assertGuest('web');
});

it('rejects old sessions after an authenticator is enabled and subsequently disabled', function (string $path): void {
    Filament::setCurrentPanel('admin');
    $provider = Filament::getMultiFactorAuthenticationProviders()['app'];
    expect($provider)->toBeInstanceOf(AdminAppAuthentication::class);
    $user = User::factory()->create(['is_admin' => true]);
    $guard = Auth::guard('web');
    $guard->login($user, true);
    $session = app('session.store');
    $oldVersion = $user->authenticationVersion();
    $oldToken = $user->getRememberToken();
    $oldHash = $user->getAuthPassword();

    $provider->saveSecret($user, $provider->generateSecret());
    $enabledVersion = $user->authenticationVersion();
    $provider->saveSecret($user, null);

    expect($enabledVersion)->not->toBe($oldVersion)
        ->and($user->authenticationVersion())->not->toBe($oldVersion)
        ->and($user->getAuthPassword())->toBe($oldHash)
        ->and($guard->getProvider()->retrieveByToken($user->getAuthIdentifier(), $oldToken))->toBeNull()
        ->and(AdminSession::isCurrent($session, $user))->toBeFalse();

    if ($path === '/admin/media-upload/start') {
        $this->postJson($path, [])->assertUnauthorized();
    } else {
        $this->get($path)->assertRedirect('/admin/login');
    }
    $this->assertGuest('web');
})->with(['/admin/dashboard', '/preview', '/admin/media-download/selected', '/admin/media-upload/start']);

it('checks remember-token expiry on the server and rejects a stale version even with a future expiry', function (): void {
    config(['auth.guards.web.remember' => 30]);
    $user = User::factory()->create(['is_admin' => true]);
    $guard = Auth::guard('web');
    $guard->login($user, true);
    $provider = $guard->getProvider();
    $token = $user->getRememberToken();
    $identifier = $user->getAuthIdentifier();
    expect($token)->not->toBeNull()
        ->and($provider->retrieveByToken($identifier, $token)?->getAuthIdentifier())->toBe($identifier);

    $this->travel(29)->minutes();
    expect($provider->retrieveByToken($identifier, $token)?->getAuthIdentifier())->toBe($identifier);
    $this->travel(1)->minutes();
    expect($provider->retrieveByToken($identifier, $token))->toBeNull();

    // A replay of an old-version token cannot become valid by retaining
    // or extending its browser lifetime or racing a new issuance.
    $user->refresh();
    $user->setRememberToken('synthetic-stale-token');
    $user->save();
    DB::table('users')->where('id', $identifier)->update(['auth_session_version' => 'new-version']);
    expect($provider->retrieveByToken($identifier, 'synthetic-stale-token'))->toBeNull();

    $user->refresh();
    $guard->login($user, true);
    $freshToken = $user->getRememberToken();
    expect($freshToken)->not->toBeNull()->not->toBe('synthetic-stale-token')
        ->and($provider->retrieveByToken($identifier, $freshToken)?->getAuthIdentifier())->toBe($identifier);
});

it('restores a valid remembered login outside the admin boundary and binds the new session', function (): void {
    // Deliberately omit AuthenticateAdminSession. A public request can
    // restore the recaller before the first protected page is requested.
    Route::middleware('web')->get('/__test-recaller', function () {
        abort_unless(Auth::guard('web')->check(), 401);

        return response()->noContent();
    });
    $user = User::factory()->create(['is_admin' => true]);
    $guard = Auth::guard('web');
    $guard->login($user, true);
    $name = $guard->getRecallerName();
    $cookie = $guard->getCookieJar()->queued($name);
    expect($cookie)->not->toBeNull();

    app('session.store')->invalidate();
    Auth::forgetGuards();

    $this->withCookie($name, $cookie->getValue())->get('/__test-recaller')->assertNoContent();
    $this->assertAuthenticatedAs($user, 'web');
    $session = app('session.store');
    expect(AdminSession::isCurrent($session, $user))->toBeTrue()
        ->and($session->get('password_hash_web'))->toBe(Auth::guard('web')->hashPasswordForCookie($user->getAuthPassword()));

    $restored = $session->all();
    Auth::forgetGuards();
    $this->withSession($restored)->get('/admin/dashboard')->assertSuccessful();
});
