<?php

use App\Domain\Publication\PublicationSchemaGuard;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\HistoricalPublicationFixture;

it('stages an earlier checkpoint with no footer profile and keeps the original hash', function (): void {
    HistoricalPublicationFixture::before('2026_12_16_080000_add_footer_instagram_url');
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');

    DB::table('public.public_content_settings')->updateOrInsert(['scope' => 'general'], ['footer_enabled' => true]);
    $checkpoint = app(PublicationService::class)->commit($actor, 'Before the footer profile field');
    expect($checkpoint)->not->toBeNull();
    $hash = $checkpoint->snapshot_hash;

    HistoricalPublicationFixture::through('2026_12_16_090000_add_legal_page_settings');
    app(PublicationSchemaGuard::class)->assertParity();

    $working = DB::table('public.public_content_settings')->where('scope', 'general');
    $committed = DB::table('committed.public_content_settings')->where('scope', 'general');
    expect($working->value('footer_instagram_url'))->toBeNull()
        ->and($committed->value('footer_instagram_url'))->toBeNull();
    expect($working->update(['footer_instagram_url' => 'https://www.instagram.com/artist/']))->toBe(1);
    HistoricalPublicationFixture::current();
    app(PublicationSchemaGuard::class)->assertParity();
    // Build fresh queries after the rename; the pre-migration builders read the old column.
    $working = DB::table('public.public_content_settings')->where('scope', 'general');
    $committed = DB::table('committed.public_content_settings')->where('scope', 'general');
    expect(json_decode($working->value('external_links'), true, flags: JSON_THROW_ON_ERROR)[0])
        ->toMatchArray(['name' => 'Instagram', 'url' => 'https://www.instagram.com/artist/', 'icon' => 'instagram'])
        ->and($committed->value('external_links'))->toBe('[]');

    $versions = app(PublicationVersionService::class);
    expect($versions->verifyCheckpointReadOnly($checkpoint->fresh())['committed_differences_by_table']['public_content_settings'])
        ->toBe(0);
    $versions->stageVersion($checkpoint->fresh(), $actor);
    expect($working->value('external_links'))->toBe('[]')
        ->and($checkpoint->fresh()->snapshot_hash)->toBe($hash);
});
