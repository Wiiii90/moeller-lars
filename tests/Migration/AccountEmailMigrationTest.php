<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

it('normalizes existing email identities without modifying password or factor credentials', function (): void {
    $migration = require database_path('migrations/2026_12_15_070000_normalize_account_emails.php');
    $migration->down();

    $changed = User::factory()->admin()->create(['email' => 'changed@example.com']);
    $unchanged = User::factory()->admin()->create(['email' => 'unchanged@example.com']);
    DB::table('users')->where('id', $changed->id)->update(['email' => 'Changed@Example.COM']);

    $before = $changed->fresh()->getRawOriginal();
    foreach (['Changed@Example.COM', 'unchanged@example.com'] as $address) {
        DB::table('password_reset_tokens')->insert([
            'email' => $address,
            'token' => 'synthetic-token-hash',
            'created_at' => now(),
        ]);
    }

    $migration->up();

    expect($changed->fresh()->getRawOriginal())->toBe([...$before, 'email' => 'changed@example.com'])
        ->and($unchanged->fresh()->email)->toBe('unchanged@example.com')
        ->and(DB::table('password_reset_tokens')->where('email', 'Changed@Example.COM')->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('email', 'unchanged@example.com')->exists())->toBeTrue();
});

it('refuses email normalization collisions without altering either account', function (): void {
    $migration = require database_path('migrations/2026_12_15_070000_normalize_account_emails.php');
    $migration->down();

    $first = User::factory()->create(['email' => 'identity@example.com']);
    $second = User::factory()->create(['email' => 'other@example.com']);
    DB::table('users')->where('id', $second->id)->update(['email' => 'IDENTITY@Example.COM']);
    $before = [$first->fresh()->getRawOriginal(), $second->fresh()->getRawOriginal()];

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'Account email normalization would collide');
    expect([$first->fresh()->getRawOriginal(), $second->fresh()->getRawOriginal()])->toBe($before);

    // Restore the test transaction's canonical constraint for subsequent checks.
    DB::table('users')->where('id', $second->id)->update(['email' => 'other@example.com']);
    $migration->up();
});
