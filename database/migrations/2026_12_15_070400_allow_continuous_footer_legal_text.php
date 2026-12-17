<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Continuous footer text requires PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    DROP CONSTRAINT public_content_settings_footer_legal_open_mode_check,
                    ADD CONSTRAINT public_content_settings_footer_legal_open_mode_check
                        CHECK (footer_legal_open_mode IN ('closed', 'privacy', 'all', 'continuous'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain published settings and historical editions.
    }
};
