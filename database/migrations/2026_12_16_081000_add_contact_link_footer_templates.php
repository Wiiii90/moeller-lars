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
                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    DROP CONSTRAINT public_content_settings_footer_template_check,
                    ALTER COLUMN footer_template SET DEFAULT 'contact-links',
                    ADD CONSTRAINT public_content_settings_footer_template_check
                        CHECK (footer_template IN ('contact-links', 'contact-links-form', 'legal-contact', 'legal', 'contact'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain selections saved in Working, Committed and History.
    }
};
