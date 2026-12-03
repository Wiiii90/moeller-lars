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
        // Only the unused global Journal preference is retired. Each
        // BlogPost/Exhibition retains its own gallery_presentation value.
        // Keep earlier published migrations intact for incremental databases.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            Schema::table('journal_settings', static function (Blueprint $table): void {
                $table->dropColumn('default_gallery_presentation');
            });

            return;
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.journal_settings
                    DROP COLUMN default_gallery_presentation");
            }
        });
    }

    public function down(): void
    {
        // Forward only: reinstating a global Gallery preference would
        // contradict the entry-specific presentation contract.
    }
};
