<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            Schema::table('artworks', static function (Blueprint $table): void {
                // Keep all existing public descriptions visible at cutover.
                $table->boolean('description_enabled')->default(true);
            });

            return;
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            // Working and Committed must store the same public visibility flag.
            // Default true preserves old descriptions while allowing explicit
            // editorial opt-out without removing any saved Rich Text.
            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.artworks
                    ADD COLUMN description_enabled boolean NOT NULL DEFAULT true");
            }
        });
    }

    public function down(): void
    {
        // Forward only: preserve the artist's saved visibility choices.
    }
};
