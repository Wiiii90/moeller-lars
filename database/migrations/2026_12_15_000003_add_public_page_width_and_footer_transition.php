<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Public sheet settings require PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    ADD COLUMN page_width varchar(16) NOT NULL DEFAULT 'content'
                        CHECK (page_width IN ('content', 'full')),
                    ADD COLUMN footer_divider_mode varchar(16) NOT NULL DEFAULT 'separate'
                        CHECK (footer_divider_mode IN ('fine', 'menu', 'full', 'separate', 'full_gap'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain authored sheet appearance and publication history.
    }
};
