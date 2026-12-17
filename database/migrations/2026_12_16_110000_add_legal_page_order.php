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
                DB::statement(<<<SQL
                    ALTER TABLE {$schema}.public_content_settings ADD COLUMN legal_page_order jsonb
                        CHECK (CASE WHEN jsonb_typeof(legal_page_order) = 'array'
                            THEN jsonb_array_length(legal_page_order) = 4
                                AND legal_page_order @> '["legal_imprint","legal_privacy","legal_usage_rights","legal_disclaimer"]'::jsonb
                            ELSE legal_page_order IS NULL END)
                    SQL);
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain working and committed editorial order.
    }
};
