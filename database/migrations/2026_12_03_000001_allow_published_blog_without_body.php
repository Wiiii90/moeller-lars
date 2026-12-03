<?php

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->replacePublishedCheck(false);
    }

    public function down(): void
    {
        $this->replacePublishedCheck(true);
    }

    private function replacePublishedCheck(bool $requireBody): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            throw new RuntimeException('Blog publication constraint migration requires PostgreSQL.');
        }

        DB::transaction(static function () use ($requireBody): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);
            DB::statement('LOCK TABLE public.blog_posts, committed.blog_posts IN ACCESS EXCLUSIVE MODE');

            if ($requireBody) {
                foreach (['public', 'committed'] as $schema) {
                    if (DB::table($schema.'.blog_posts')->where('state', 'published')
                        ->whereRaw("(body IS NULL OR btrim(body) = '')")->exists()) {
                        throw new RuntimeException('Cannot restore the required Blog body constraint: published bodyless posts exist in '.$schema.'.');
                    }
                }

                // Restoring an older constraint must not strand an immutable
                // checkpoint that can otherwise be restored without data loss.
                if (DB::table('public.publication_version_rows')->where('table_name', 'blog_posts')
                    ->whereRaw("payload->>'state' = 'published'")
                    ->whereRaw("(payload->>'body' IS NULL OR btrim(payload->>'body') = '')")->exists()) {
                    throw new RuntimeException('Cannot restore the required Blog body constraint: immutable history contains published bodyless posts.');
                }
            }

            // Only the obsolete body requirement changes. Both physical
            // schemas retain the same name, title and publication-time check.
            $bodyCheck = $requireBody ? " AND body IS NOT NULL AND btrim(body) <> ''" : '';
            foreach (['public', 'committed'] as $schema) {
                DB::statement("ALTER TABLE {$schema}.blog_posts DROP CONSTRAINT blog_posts_published_check");
                DB::statement("ALTER TABLE {$schema}.blog_posts ADD CONSTRAINT blog_posts_published_check
                    CHECK (state <> 'published' OR (btrim(title) <> ''{$bodyCheck} AND published_at IS NOT NULL))");
            }
        });
    }
};
