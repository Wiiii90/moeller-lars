<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

        foreach (['public', 'committed'] as $schema) {
            Schema::table($schema.'.site_sections', static function (Blueprint $table): void {
                $table->jsonb('home_content_presets')->nullable();
            });
        }
    }

    public function down(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

        foreach (['public', 'committed'] as $schema) {
            if (DB::table($schema.'.site_sections')->whereNotNull('home_content_presets')->exists()) {
                throw new RuntimeException('Cannot remove Home presets while saved inactive content exists.');
            }
        }

        foreach (['public', 'committed'] as $schema) {
            Schema::table($schema.'.site_sections', static function (Blueprint $table): void {
                $table->dropColumn('home_content_presets');
            });
        }
    }
};
