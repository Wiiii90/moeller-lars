<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('public_content_settings', function (Blueprint $table): void {
            $table->boolean('page_heading_enabled')->default(false);
            $table->string('page_heading_alignment', 16)->default('left');
            $table->string('page_heading_divider', 16)->default('none');
        });

        Schema::table('site_sections', function (Blueprint $table): void {
            $table->string('content_heading_mode', 16)->default('inherit');
        });

        // Previously enabled headings are explicit editorial decisions.
        // Previously disabled headings inherit the disabled global default,
        // preserving the current Public rendering until an editor changes it.
        DB::table('site_sections')
            ->where('content_heading_enabled', true)
            ->update(['content_heading_mode' => 'show']);

        // Both schemas participate in Publication snapshots and comparisons.
        // The historical committed tables must remain structurally identical.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE committed.public_content_settings ADD COLUMN IF NOT EXISTS page_heading_enabled boolean NOT NULL DEFAULT false');
            DB::statement("ALTER TABLE committed.public_content_settings ADD COLUMN IF NOT EXISTS page_heading_alignment varchar(16) NOT NULL DEFAULT 'left'");
            DB::statement("ALTER TABLE committed.public_content_settings ADD COLUMN IF NOT EXISTS page_heading_divider varchar(16) NOT NULL DEFAULT 'none'");
            DB::statement("ALTER TABLE committed.site_sections ADD COLUMN IF NOT EXISTS content_heading_mode varchar(16) NOT NULL DEFAULT 'inherit'");
            DB::table('committed.site_sections')->where('content_heading_enabled', true)
                ->update(['content_heading_mode' => 'show']);
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE committed.site_sections DROP COLUMN IF EXISTS content_heading_mode');
            DB::statement('ALTER TABLE committed.public_content_settings DROP COLUMN IF EXISTS page_heading_divider');
            DB::statement('ALTER TABLE committed.public_content_settings DROP COLUMN IF EXISTS page_heading_alignment');
            DB::statement('ALTER TABLE committed.public_content_settings DROP COLUMN IF EXISTS page_heading_enabled');
        }

        Schema::table('site_sections', fn (Blueprint $table) => $table->dropColumn('content_heading_mode'));
        Schema::table('public_content_settings', function (Blueprint $table): void {
            $table->dropColumn(['page_heading_enabled', 'page_heading_alignment', 'page_heading_divider']);
        });
    }
};
