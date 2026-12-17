<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_permission_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->unique();
            $table->boolean('can_manage_users')->default(false);
            $table->timestamps();
        });

        DB::table('admin_permission_groups')->insert(['name' => 'Administrator', 'created_at' => now(), 'updated_at' => now()]);

        Schema::table('users', function (Blueprint $table): void {
            // Existing ungrouped administrators retain owner access.
            $table->foreignId('admin_permission_group_id')->nullable()->constrained()->restrictOnDelete();
        });

        Schema::create('admin_invitations', function (Blueprint $table): void {
            $table->id();
            $table->string('email')->index();
            $table->foreignId('admin_permission_group_id')->constrained()->restrictOnDelete();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('admin_permission_group_id')->exists()
            || DB::table('admin_invitations')->exists()) {
            throw new RuntimeException('An account or invitation depends on Admin permission groups. Use a reviewed forward recovery instead of rolling back membership.');
        }

        Schema::dropIfExists('admin_invitations');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('admin_permission_group_id');
        });

        Schema::dropIfExists('admin_permission_groups');
    }
};
