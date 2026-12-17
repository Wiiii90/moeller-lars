<?php

namespace App\Domain\Content;

use App\Domain\Publication\PublicationSnapshot;
use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LegalStarterInstallation
{
    private bool $freshRun = false;

    public function starting(MigrationsStarted $event): void
    {
        $this->freshRun = $event->method === 'up'
            && ! ($event->options['pretend'] ?? false)
            && DB::connection()->getDriverName() === 'pgsql'
            && app('migration.repository')->getRan() === [];
    }

    public function finished(MigrationsEnded $event): void
    {
        $freshRun = $this->freshRun;
        $this->freshRun = false;
        if (! $freshRun || $event->method !== 'up') {
            return;
        }

        $bodies = LegalStarterContent::bodies();
        if (! Schema::hasColumns('public.public_content_settings', ['legal_page_enabled', ...array_keys($bodies)])) {
            return;
        }

        DB::transaction(static function () use ($bodies): void {
            DB::select('SELECT pg_advisory_xact_lock(?)', [PublicationSnapshot::LOCK_KEY]);

            // The migration run completed, so even the baseline Committed
            // edition and its history predate these Working-only drafts.
            $settings = DB::table('public.public_content_settings')
                ->where('scope', 'general')
                ->where('legal_page_enabled', false);
            foreach (array_keys($bodies) as $field) {
                $settings->whereNull($field);
            }
            $settings->update($bodies);
        });
    }
}
