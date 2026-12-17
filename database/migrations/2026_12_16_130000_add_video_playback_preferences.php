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
        $defaults = ['artwork_categories', 'journal_settings', 'custom_page_settings'];
        $overrides = ['blog_posts', 'exhibitions'];

        if (DB::connection()->getDriverName() !== 'pgsql') {
            foreach ([...$defaults, ...$overrides] as $name) {
                Schema::table($name, static function (Blueprint $table) use ($name, $defaults): void {
                    foreach (['video_autoplay_enabled', 'video_sound_on_start'] as $field) {
                        $column = $table->boolean($field);
                        if (in_array($name, $defaults, true)) {
                            $column->default(true);
                        } else {
                            $column->nullable();
                        }
                    }
                });
            }

            return;
        }

        DB::transaction(static function () use ($defaults, $overrides): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                foreach ([...$defaults, ...$overrides] as $name) {
                    $constraint = in_array($name, $defaults, true) ? ' NOT NULL DEFAULT true' : '';
                    DB::statement("ALTER TABLE {$schema}.{$name}
                        ADD COLUMN video_autoplay_enabled boolean{$constraint},
                        ADD COLUMN video_sound_on_start boolean{$constraint}");
                }
            }
        });
    }

    public function down(): void
    {
        // Forward only: dropping the new fields would discard authored policy.
    }
};
