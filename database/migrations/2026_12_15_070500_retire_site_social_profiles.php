<?php

use App\Domain\Content\HistoricalCustomPageBlockCanonicalizer;
use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Social profile retirement requires PostgreSQL publication schema parity.');
        }

        DB::transaction(static function (): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            foreach (['public', 'committed'] as $schema) {
                DB::table("{$schema}.custom_page_settings")->select(['id', 'blocks'])
                    ->whereRaw("jsonb_path_exists(blocks, '$[*] ? (@.type == \"contact\")')")
                    ->chunkById(100, static function ($rows) use ($schema): void {
                        foreach ($rows as $row) {
                            $blocks = json_decode($row->blocks, true, 512, JSON_THROW_ON_ERROR);
                            $next = array_map(
                                static fn (mixed $block): mixed => is_array($block)
                                    ? HistoricalCustomPageBlockCanonicalizer::withoutRetiredContactProfiles($block)
                                    : $block,
                                $blocks,
                            );
                            if ($next !== $blocks) {
                                DB::table("{$schema}.custom_page_settings")->where('id', $row->id)
                                    ->update(['blocks' => json_encode($next, JSON_THROW_ON_ERROR)]);
                            }
                        }
                    });

                DB::statement("ALTER TABLE {$schema}.public_content_settings
                    DROP COLUMN instagram_handle,
                    DROP COLUMN show_instagram,
                    DROP COLUMN social_links");
            }
        });
    }

    public function down(): void
    {
        // Forward only; retired profile data survives in immutable snapshots.
    }
};
