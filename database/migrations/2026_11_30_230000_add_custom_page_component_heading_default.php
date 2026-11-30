<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Preserve both the working and published Publication schema shapes. */
    public function up(): void
    {
        Schema::table('custom_page_settings', function (Blueprint $table): void {
            $table->boolean('component_heading_enabled')->default(false);
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE committed.custom_page_settings ADD COLUMN component_heading_enabled boolean NOT NULL DEFAULT false');
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE committed.custom_page_settings DROP COLUMN component_heading_enabled');
        }
        Schema::table('custom_page_settings', function (Blueprint $table): void {
            $table->dropColumn('component_heading_enabled');
        });
    }
};
