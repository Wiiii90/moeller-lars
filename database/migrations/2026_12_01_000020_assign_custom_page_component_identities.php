<?php

use App\Domain\Content\HistoricalCustomPageBlockCanonicalizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Both existing publication schemas have the same ordered jsonb
        // document contract. Add metadata without touching artist content,
        // timestamps, existing Layout IDs or immutable checkpoint rows.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (['public', 'committed'] as $schema) {
            DB::table($schema.'.custom_page_settings')->select(['id', 'blocks'])
                ->orderBy('id')->chunkById(100, function ($rows) use ($schema): void {
                    foreach ($rows as $row) {
                        $blocks = is_string($row->blocks)
                            ? json_decode($row->blocks, true, 512, JSON_THROW_ON_ERROR)
                            : $row->blocks;
                        $next = HistoricalCustomPageBlockCanonicalizer::withComponentIds($blocks, (int) $row->id);
                        if ($next !== $blocks) {
                            DB::statement(
                                "UPDATE {$schema}.custom_page_settings SET blocks = ?::jsonb WHERE id = ?",
                                [json_encode($next, JSON_THROW_ON_ERROR), (int) $row->id],
                            );
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // Never discard persistent identities once assigned.
    }
};
