<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Header and footer presentation require PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    ADD COLUMN navigation_visible boolean NOT NULL DEFAULT true,
                    ADD COLUMN navigation_width varchar(16) NOT NULL DEFAULT 'content'
                        CHECK (navigation_width IN ('content', 'full')),
                    ADD COLUMN footer_enabled boolean NOT NULL DEFAULT false,
                    ADD COLUMN footer_presentation varchar(16) NOT NULL DEFAULT 'standard'
                        CHECK (footer_presentation IN ('standard', 'reveal', 'overlay')),
                    ADD COLUMN footer_width varchar(16) NOT NULL DEFAULT 'content'
                        CHECK (footer_width IN ('content', 'full')),
                    ADD COLUMN footer_template varchar(24) NOT NULL DEFAULT 'legal-contact'
                        CHECK (footer_template IN ('legal-contact', 'legal', 'contact'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain authored appearance, including in history.
    }
};
