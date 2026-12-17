<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Blog cover presentation requires PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.blog_posts
                    ADD COLUMN cover_alignment varchar(16) NOT NULL DEFAULT 'left'
                        CHECK (cover_alignment IN ('left', 'center', 'right', 'float-left', 'float-right')),
                    ADD COLUMN cover_scale_percent smallint NOT NULL DEFAULT 100
                        CHECK (cover_scale_percent BETWEEN 25 AND 200)");
            }
        });
    }

    public function down(): void
    {
        // Forward-only: retain authored cover settings and publication history.
    }
};
