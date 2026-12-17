<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Footer legal settings require PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    RENAME COLUMN footer_legal_expanded TO footer_legal_open_mode");
                DB::statement("ALTER TABLE {$schema}.public_content_settings ALTER COLUMN footer_legal_open_mode DROP DEFAULT");
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    ALTER COLUMN footer_legal_open_mode TYPE varchar(16)
                        USING (CASE WHEN footer_legal_open_mode THEN 'all' ELSE 'closed' END)");
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    ALTER COLUMN footer_legal_open_mode SET DEFAULT 'closed',
                    ADD CHECK (footer_legal_open_mode IN ('closed', 'privacy', 'all'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain the three-state setting and published editions.
    }
};
