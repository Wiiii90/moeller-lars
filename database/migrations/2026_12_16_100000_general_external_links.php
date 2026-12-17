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
                DB::statement("ALTER TABLE {$schema}.public_content_settings RENAME COLUMN footer_instagram_url TO external_links");
                DB::statement(<<<SQL
                    ALTER TABLE {$schema}.public_content_settings ALTER COLUMN external_links TYPE jsonb USING
                    CASE WHEN external_links IS NULL OR btrim(external_links) = '' THEN '[]'::jsonb
                    ELSE jsonb_build_array(jsonb_build_object(
                        'id', '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8', 'name', 'Instagram', 'url', external_links, 'icon', 'instagram'
                    )) END
                    SQL);
                DB::statement("ALTER TABLE {$schema}.public_content_settings ALTER COLUMN external_links SET DEFAULT '[]'::jsonb, ALTER COLUMN external_links SET NOT NULL");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: one profile field cannot represent a list without losing data.
    }
};
