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
        DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

        foreach (['public', 'committed'] as $schema) {
            $name = $schema.'.public_content_settings';
            Schema::table($name, function (Blueprint $table): void {
                $table->boolean('scrollbar_show_arrows')->default(true);
            });

            DB::table($name)->where('scrollbar_width', 'plain')
                ->update(['scrollbar_width' => 'auto', 'scrollbar_show_arrows' => false]);
            DB::table($name)->where('scrollbar_width', 'wide')
                ->update(['scrollbar_show_arrows' => false]);
        }
    }

    public function down(): void
    {
        DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

        // The previous coupled presets cannot represent these combinations.
        // Reject a lossy rollback rather than silently discarding authored settings.
        foreach (['public', 'committed'] as $schema) {
            $name = $schema.'.public_content_settings';
            if (DB::table($name)->where(function ($query): void {
                $query->where('scrollbar_width', 'thin')->where('scrollbar_show_arrows', false);
            })->orWhere(function ($query): void {
                $query->where('scrollbar_width', 'wide')->where('scrollbar_show_arrows', true);
            })->orWhereIn('scrollbar_width', ['xthin', 'medium'])->exists()) {
                throw new RuntimeException('The old scrollbar presets cannot represent the configured width and arrows.');
            }
        }

        foreach (['public', 'committed'] as $schema) {
            $name = $schema.'.public_content_settings';
            DB::table($name)->where('scrollbar_width', 'auto')->where('scrollbar_show_arrows', false)
                ->update(['scrollbar_width' => 'plain']);
            Schema::table($name, function (Blueprint $table): void {
                $table->dropColumn('scrollbar_show_arrows');
            });
        }
    }
};
