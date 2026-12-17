<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // PostgreSQL runs the migration transactionally. Prevent concurrent
        // identity changes between collision detection and the constraint.
        DB::statement('LOCK TABLE users, password_reset_tokens IN ACCESS EXCLUSIVE MODE');

        if (DB::table('users')
            ->selectRaw('lower(btrim(email))')
            ->groupByRaw('lower(btrim(email))')
            ->havingRaw('count(*) > 1')
            ->exists()) {
            throw new RuntimeException('Account email normalization would collide with another user. Resolve the duplicate identities explicitly before migrating.');
        }

        // Old reset links for changed identities must not be reassigned to
        // a different address spelling. Unchanged identities retain tokens.
        DB::statement(<<<'SQL'
            DELETE FROM password_reset_tokens
            WHERE lower(btrim(email)) IN (
                SELECT lower(btrim(email)) FROM users
                WHERE email <> lower(btrim(email))
            )
            SQL);

        DB::statement('UPDATE users SET email = lower(btrim(email)) WHERE email <> lower(btrim(email))');

        // The original unique index now enforces case-insensitive identity
        // because even direct writes must use the canonical spelling.
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_email_canonical_check CHECK (email = lower(btrim(email)))');
    }

    public function down(): void
    {
        // Do not attempt to reconstruct former spelling or expired credentials.
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_email_canonical_check');
    }
};
