<?php

use App\Domain\Content\LegalPageSettings;
use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            // Freeze the declared order for a fresh database. Existing rows
            // keep their prior public availability independently per schema.
            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    ADD COLUMN legal_page_enabled boolean NOT NULL DEFAULT false,
                    ADD COLUMN legal_page_sections jsonb NOT NULL DEFAULT '[\"legal_imprint\",\"legal_privacy\",\"legal_usage_rights\",\"legal_disclaimer\"]'::jsonb,
                    ADD CHECK (jsonb_typeof(legal_page_sections) = 'array'
                        AND legal_page_sections <@ '[\"legal_imprint\",\"legal_privacy\",\"legal_usage_rights\",\"legal_disclaimer\"]'::jsonb)");

                $settings = DB::table("{$schema}.public_content_settings");
                foreach ($settings->get(['id', ...LegalPageSettings::defaultSections()]) as $row) {
                    $sections = LegalPageSettings::authoredEnglishSections((array) $row);
                    (clone $settings)->where('id', $row->id)->update([
                        'legal_page_enabled' => $sections !== [],
                        'legal_page_sections' => json_encode($sections, JSON_THROW_ON_ERROR),
                    ]);
                }
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain independently selected legal-page settings.
    }
};
