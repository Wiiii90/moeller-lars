<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Keep the publication table structurally identical to the Working table. */
    public function up(): void
    {
        Schema::table('custom_page_settings', function (Blueprint $table): void {
            $table->string('component_heading_alignment', 16)->default('left');
            $table->string('component_heading_divider', 16)->default('none');
        });

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE committed.custom_page_settings ADD COLUMN component_heading_alignment varchar(16) NOT NULL DEFAULT 'left'");
            DB::statement("ALTER TABLE committed.custom_page_settings ADD COLUMN component_heading_divider varchar(16) NOT NULL DEFAULT 'none'");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE committed.custom_page_settings DROP COLUMN component_heading_divider');
            DB::statement('ALTER TABLE committed.custom_page_settings DROP COLUMN component_heading_alignment');
        }
        Schema::table('custom_page_settings', function (Blueprint $table): void {
            $table->dropColumn(['component_heading_alignment', 'component_heading_divider']);
        });
    }
};
