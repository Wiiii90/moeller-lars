<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Blog media overrides require PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                // Preserve both historical true and false as explicit Viewer
                // choices; video continues to inherit until explicitly set.
                DB::statement("ALTER TABLE {$schema}.blog_posts
                    ALTER COLUMN image_viewer_enabled DROP NOT NULL,
                    ALTER COLUMN image_viewer_enabled DROP DEFAULT,
                    ADD COLUMN video_controls_enabled boolean");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: do not discard authored override or inheritance state.
    }
};
