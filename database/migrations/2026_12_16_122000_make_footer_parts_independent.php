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
                $table = "{$schema}.public_content_settings";
                DB::statement("ALTER TABLE {$table}
                    DROP CONSTRAINT public_content_settings_footer_template_check,
                    ADD COLUMN footer_show_external_links boolean NOT NULL DEFAULT true,
                    ADD COLUMN footer_show_site_title boolean NOT NULL DEFAULT false,
                    ADD COLUMN footer_show_copyright boolean NOT NULL DEFAULT true,
                    ADD COLUMN footer_show_contact_form boolean NOT NULL DEFAULT false,
                    ADD COLUMN footer_show_legal_links boolean NOT NULL DEFAULT true");
                DB::statement("UPDATE {$table} SET
                    footer_show_contact_form = footer_template IN ('contact-links-form', 'contact-form-toggle', 'legal-contact', 'contact'),
                    footer_template = CASE WHEN footer_template = 'contact-form-toggle' THEN 'collapsible' ELSE 'always' END");
                DB::statement("ALTER TABLE {$table} RENAME COLUMN footer_template TO footer_contact_mode");
                DB::statement("ALTER TABLE {$table}
                    ALTER COLUMN footer_contact_mode SET DEFAULT 'always',
                    ADD CONSTRAINT public_content_settings_footer_contact_mode_check
                        CHECK (footer_contact_mode IN ('always', 'collapsible'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain independent selections saved in Working, Committed and History.
    }
};
