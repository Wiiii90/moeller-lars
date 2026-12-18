<?php

use App\Domain\Content\PublicAppearance;
use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('adds scrollbar defaults to both schemas and projects immutable predecessor checkpoints', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $migration = require database_path('migrations/2026_12_16_150000_add_public_scrollbar_settings.php');
    $arrowsMigration = require database_path('migrations/2026_12_16_235959_separate_public_scrollbar_arrows.php');
    $footerMigration = require database_path('migrations/2026_12_16_160000_add_footer_contact_action_settings.php');
    $homeMigration = require database_path('migrations/2026_12_18_054500_add_home_content_presets.php');
    $homeMigration->down();
    $arrowsMigration->down();
    // Reconstruct the genuine predecessor column order in this isolated test.
    foreach (['public', 'committed'] as $schema) {
        DB::statement("ALTER TABLE {$schema}.public_content_settings DROP COLUMN footer_contact_action_text, DROP COLUMN footer_contact_action_show_icon");
    }
    $migration->down();

    DB::table('public.public_content_settings')->where('scope', 'general')->update(['header_name_text' => 'Historical title']);
    $checkpoint = app(PublicationService::class)->commit(auth()->user(), 'Before scrollbar settings');
    expect($checkpoint)->not->toBeNull();
    $hash = $checkpoint->snapshot_hash;
    $history = DB::table('publication_version_rows')
        ->where('publication_checkpoint_id', $checkpoint->id)
        ->where('table_name', 'public_content_settings')->first()->payload;
    expect(json_decode($history, true, 512, JSON_THROW_ON_ERROR))->not->toHaveKey('scrollbar_enabled');

    $migration->up();
    $footerMigration->up();
    $arrowsMigration->up();
    $homeMigration->up();
    app(PublicationSchemaGuard::class)->assertParity();
    foreach (['public', 'committed'] as $schema) {
        $row = (array) DB::table($schema.'.public_content_settings')->where('scope', 'general')->first();
        expect(array_intersect_key($row, PublicAppearance::SCROLLBAR_DEFAULTS))->toBe(PublicAppearance::SCROLLBAR_DEFAULTS);
    }
    $versions = app(PublicationVersionService::class);
    expect($versions->isRestorable($checkpoint->fresh()))->toBeTrue();
    DB::table('public.public_content_settings')->where('scope', 'general')->update(['scrollbar_enabled' => false]);
    $versions->stageVersion($checkpoint->fresh(), auth()->user());
    expect(DB::table('public.public_content_settings')->where('scope', 'general')->value('scrollbar_enabled'))->toBeTrue()
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hash)
        ->and(DB::table('publication_version_rows')->where('publication_checkpoint_id', $checkpoint->id)
            ->where('table_name', 'public_content_settings')->first()->payload)->toBe($history);
});

it('migrates the former coupled width presets and restores their immutable historical payloads', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $migration = require database_path('migrations/2026_12_16_235959_separate_public_scrollbar_arrows.php');
    $homeMigration = require database_path('migrations/2026_12_18_054500_add_home_content_presets.php');
    $homeMigration->down();
    $migration->down();
    DB::table('public.public_content_settings')->where('scope', 'general')->update(['scrollbar_width' => 'plain']);
    $checkpoint = app(PublicationService::class)->commit(auth()->user(), 'Former arrowless width');
    expect($checkpoint)->not->toBeNull();
    $hash = $checkpoint->snapshot_hash;
    $history = DB::table('publication_version_rows')->where('publication_checkpoint_id', $checkpoint->id)
        ->where('table_name', 'public_content_settings')->first()->payload;
    DB::table('public.public_content_settings')->where('scope', 'general')->update(['scrollbar_width' => 'wide']);

    $migration->up();
    $homeMigration->up();
    app(PublicationSchemaGuard::class)->assertParity();
    foreach (['public' => 'wide', 'committed' => 'auto'] as $schema => $width) {
        $row = DB::table($schema.'.public_content_settings')->where('scope', 'general')->first();
        expect($row->scrollbar_width)->toBe($width)
            ->and($row->scrollbar_show_arrows)->toBeFalse();
    }
    $versions = app(PublicationVersionService::class);
    expect($versions->isRestorable($checkpoint->fresh()))->toBeTrue();
    $versions->stageVersion($checkpoint->fresh(), auth()->user());
    $row = DB::table('public.public_content_settings')->where('scope', 'general')->first();
    expect($row->scrollbar_width)->toBe('auto')
        ->and($row->scrollbar_show_arrows)->toBeFalse()
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hash)
        ->and(DB::table('publication_version_rows')->where('publication_checkpoint_id', $checkpoint->id)
            ->where('table_name', 'public_content_settings')->first()->payload)->toBe($history);
});
