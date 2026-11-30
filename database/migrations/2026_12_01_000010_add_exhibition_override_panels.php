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
            Schema::table('exhibitions', static function (Blueprint $table): void {
                $table->boolean('override_details_enabled')->default(false);
                $table->boolean('override_defaults_enabled')->default(false);
            });
            DB::table('exhibitions')->update([
                'override_details_enabled' => true,
                'override_defaults_enabled' => true,
            ]);

            return;
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.exhibitions
                    ADD COLUMN override_details_enabled boolean NOT NULL DEFAULT false,
                    ADD COLUMN override_defaults_enabled boolean NOT NULL DEFAULT false");
                // All existing records retain their historical authored
                // address, visibility and viewer/media behavior after rollout.
                DB::statement("UPDATE {$schema}.exhibitions
                    SET override_details_enabled = true, override_defaults_enabled = true");
            }
        });
    }

    public function down(): void
    {
        // Preserve publication history and saved editorial overrides.
    }
};
