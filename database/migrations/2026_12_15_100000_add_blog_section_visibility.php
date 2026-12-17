<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Blog section visibility requires PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                // All pre-existing content retains its former visibility.
                DB::statement("ALTER TABLE {$schema}.blog_posts
                    ADD COLUMN excerpt_enabled boolean NOT NULL DEFAULT true,
                    ADD COLUMN text_enabled boolean NOT NULL DEFAULT true,
                    ADD COLUMN gallery_enabled boolean NOT NULL DEFAULT true");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain authored visibility choices.
    }
};
