<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Vernissage conversion requires PostgreSQL.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            DB::statement('LOCK TABLE public.exhibitions, committed.exhibitions IN ACCESS EXCLUSIVE MODE');

            foreach (['public', 'committed'] as $schema) {
                // Keep the existing key and JSON representation so immutable
                // historical checkpoint timestamps remain restorable as-is.
                // No fabricated date or second opening field is introduced.
                DB::statement("ALTER TABLE {$schema}.exhibitions ALTER COLUMN vernissage_at TYPE text
                    USING (to_jsonb(vernissage_at) #>> '{}')");
                DB::statement("ALTER TABLE {$schema}.exhibitions ADD CONSTRAINT exhibitions_vernissage_value_check
                    CHECK (vernissage_at IS NULL
                        OR vernissage_at ~ '^([01][0-9]|2[0-3]):[0-5][0-9]$'
                        OR vernissage_at ~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}([.][0-9]{1,6})?([+-][0-9]{2}:[0-9]{2}|Z)$')");
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Time-only vernissages cannot be converted to timestamps without inventing a date.');
    }
};
