<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('auth_session_version', 40)->nullable();
            $table->timestamp('remember_token_expires_at')->nullable();
            $table->string('remember_token_version', 40)->nullable();
        });

        // Legacy tokens have no server-verified issue/expiry boundary.
        // Deliberately require a fresh login rather than extending them.
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    public function down(): void
    {
        DB::table('users')->whereNotNull('remember_token')->update(['remember_token' => null]);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['auth_session_version', 'remember_token_expires_at', 'remember_token_version']);
        });
    }
};
