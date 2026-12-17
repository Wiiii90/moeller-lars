<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('invalidates legacy remembered credentials without changing passwords or factors', function (): void {
    $migration = require database_path('migrations/2026_12_16_060000_add_admin_authentication_session_state.php');
    $migration->down();
    $user = User::factory()->admin()->create();
    DB::table('users')->where('id', $user->id)->update(['remember_token' => 'synthetic-legacy-token']);
    $before = $user->fresh()->getRawOriginal();

    $migration->up();
    $after = $user->fresh();
    expect($after->getRawOriginal('password'))->toBe($before['password'])
        ->and($after->getRawOriginal('app_authentication_secret'))->toBe($before['app_authentication_secret'])
        ->and($after->getRawOriginal('app_authentication_recovery_codes'))->toBe($before['app_authentication_recovery_codes'])
        ->and($after->getRawOriginal('remember_token'))->toBeNull()
        ->and($after->getRememberToken())->toBeNull();
});
