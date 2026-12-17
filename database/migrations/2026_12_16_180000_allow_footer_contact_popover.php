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
                    DROP CONSTRAINT public_content_settings_footer_contact_mode_check,
                    ADD CONSTRAINT public_content_settings_footer_contact_mode_check
                        CHECK (footer_contact_mode IN ('always', 'collapsible', 'popover'))");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: preserve the selected mode in Working, Committed and History.
    }
};
