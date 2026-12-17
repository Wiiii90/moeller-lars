<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Regional format defaults require PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    DROP COLUMN regional_formats_overridden,
                    ALTER COLUMN regional_format SET DEFAULT 'en-US',
                    ALTER COLUMN number_format SET DEFAULT 'en-US',
                    ALTER COLUMN time_format SET DEFAULT '12'");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain published settings and historical editions.
    }
};
