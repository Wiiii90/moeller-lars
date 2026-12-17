<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings ADD COLUMN text_constants jsonb
                    NOT NULL DEFAULT '[]'::jsonb CHECK (jsonb_typeof(text_constants) = 'array')");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: preserve authored constants.
    }
};
