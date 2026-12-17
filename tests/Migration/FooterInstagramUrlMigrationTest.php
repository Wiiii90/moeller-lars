<?php

use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

it('stages an earlier checkpoint with no footer profile and keeps the original hash', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    // Reproduce the exact immediately preceding schema in the disposable test.
    foreach (['public', 'committed'] as $schema) {
        DB::statement("ALTER TABLE {$schema}.public_content_settings DROP COLUMN external_links, DROP COLUMN legal_page_enabled, DROP COLUMN legal_page_sections");
    }
    DB::table('public.public_content_settings')->where('scope', 'general')->update(['footer_enabled' => true]);
    $checkpoint = app(PublicationService::class)->commit($actor, 'Before the footer profile field');
    expect($checkpoint)->not->toBeNull();
    $hash = $checkpoint->snapshot_hash;

    $migration = require database_path('migrations/2026_12_16_080000_add_footer_instagram_url.php');
    $migration->up();
    $legalPageMigration = require database_path('migrations/2026_12_16_090000_add_legal_page_settings.php');
    $legalPageMigration->up();
    app(PublicationSchemaGuard::class)->assertParity();

    $working = DB::table('public.public_content_settings')->where('scope', 'general');
    $committed = DB::table('committed.public_content_settings')->where('scope', 'general');
    expect($working->value('footer_instagram_url'))->toBeNull()
        ->and($committed->value('footer_instagram_url'))->toBeNull();
    $working->update(['footer_instagram_url' => 'https://www.instagram.com/artist/']);
    $linksMigration = require database_path('migrations/2026_12_16_100000_general_external_links.php');
    $linksMigration->up();
    app(PublicationSchemaGuard::class)->assertParity();
    expect(json_decode($working->value('external_links'), true)[0])
        ->toMatchArray(['name' => 'Instagram', 'url' => 'https://www.instagram.com/artist/', 'icon' => 'instagram'])
        ->and($committed->value('external_links'))->toBe('[]');

    $versions = app(PublicationVersionService::class);
    expect($versions->verifyCheckpointReadOnly($checkpoint->fresh())['committed_differences_by_table']['public_content_settings'])
        ->toBe(0);
    $versions->stageVersion($checkpoint->fresh(), $actor);
    expect($working->value('external_links'))->toBe('[]')
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hash);
});
