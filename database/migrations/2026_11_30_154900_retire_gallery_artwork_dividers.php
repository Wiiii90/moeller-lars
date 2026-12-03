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
        // Retire the obsolete Artwork separator setting, not just its UI.
        // Earlier migrations remain unchanged for existing installations.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            Schema::table('artwork_categories', static function (Blueprint $table): void {
                $table->dropColumn('artwork_divider');
            });

            return;
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.artwork_categories DROP COLUMN artwork_divider");
            }
        });
    }

    public function down(): void
    {
        // Forward only: the removed separator setting is not restored.
    }
};
