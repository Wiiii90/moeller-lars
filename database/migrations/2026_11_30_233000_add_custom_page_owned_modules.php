<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Local module entries retain their canonical Gallery/Journal tables.
     * SiteSections are never synthesized for embedded components.
     */
    public function up(): void
    {
        Schema::create('custom_page_modules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('custom_page_setting_id')->constrained('custom_page_settings')->cascadeOnDelete();
            $table->string('type', 32);
            $table->foreignId('artwork_category_id')->nullable()->unique()->constrained('artwork_categories')->restrictOnDelete();
            $table->timestampsTz();
            $table->index(['custom_page_setting_id', 'type']);
        });

        foreach (['blog_posts', 'exhibitions', 'gallery_hero_settings', 'journal_settings'] as $name) {
            DB::statement("ALTER TABLE public.{$name} ALTER COLUMN site_section_id DROP NOT NULL");
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $column = $table->foreignId('custom_page_module_id')->nullable()
                    ->constrained('custom_page_modules')->cascadeOnDelete();
                if (in_array($name, ['gallery_hero_settings', 'journal_settings'], true)) {
                    $table->unique('custom_page_module_id');
                }
            });
            DB::statement("ALTER TABLE public.{$name} ADD CONSTRAINT {$name}_owner_check CHECK (num_nonnulls(site_section_id, custom_page_module_id) = 1)");
        }

        DB::statement('CREATE UNIQUE INDEX blog_posts_module_position_unique ON public.blog_posts (custom_page_module_id, position) WHERE custom_page_module_id IS NOT NULL');
        // Exhibition positions were permanently removed by the earlier journal migration.
        // Module-owned Exhibitions use date-based ordering, not manual ranks.
        DB::statement('CREATE INDEX exhibitions_module_lookup ON public.exhibitions (custom_page_module_id) WHERE custom_page_module_id IS NOT NULL');

        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('CREATE TABLE committed.custom_page_modules (LIKE public.custom_page_modules INCLUDING ALL)');
            foreach (['blog_posts', 'exhibitions', 'gallery_hero_settings', 'journal_settings'] as $name) {
                DB::statement("ALTER TABLE committed.{$name} ALTER COLUMN site_section_id DROP NOT NULL");
                DB::statement("ALTER TABLE committed.{$name} ADD COLUMN custom_page_module_id bigint");
            }
        }
    }

    public function down(): void
    {
        if (DB::table('custom_page_modules')->exists()) {
            throw new RuntimeException('Remove or migrate local embedded modules explicitly before reversing their schema.');
        }
        foreach (['blog_posts', 'exhibitions', 'gallery_hero_settings', 'journal_settings'] as $name) {
            if (DB::table($name)->whereNull('site_section_id')->exists()) {
                throw new RuntimeException("Cannot restore non-null site_section_id on {$name} while local records remain.");
            }
        }

        if (DB::connection()->getDriverName() === 'pgsql') {
            foreach (['blog_posts', 'exhibitions', 'gallery_hero_settings', 'journal_settings'] as $name) {
                DB::statement("ALTER TABLE committed.{$name} DROP COLUMN custom_page_module_id");
                DB::statement("ALTER TABLE committed.{$name} ALTER COLUMN site_section_id SET NOT NULL");
            }
            DB::statement('DROP TABLE committed.custom_page_modules');
        }

        DB::statement('DROP INDEX IF EXISTS public.blog_posts_module_position_unique');
        DB::statement('DROP INDEX IF EXISTS public.exhibitions_module_lookup');
        foreach (['blog_posts', 'exhibitions', 'gallery_hero_settings', 'journal_settings'] as $name) {
            DB::statement("ALTER TABLE public.{$name} DROP CONSTRAINT {$name}_owner_check");
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('custom_page_module_id');
            });
            DB::statement("ALTER TABLE public.{$name} ALTER COLUMN site_section_id SET NOT NULL");
        }
        Schema::drop('custom_page_modules');
    }
};
