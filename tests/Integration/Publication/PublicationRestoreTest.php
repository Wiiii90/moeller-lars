<?php

use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Publication\PublicationService;
use App\Domain\Publication\PublicationVersionService;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\AuditEvent;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\MediaAsset;
use App\Models\PublicationCheckpoint;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

require_once __DIR__.'/PublicationVersionFixtures.php';

it('resets the complete working publication state to the current live version without deleting Activity', function (): void {
    $actor = User::factory()->admin()->create();
    $versions = app(PublicationVersionService::class);
    $beforeEvents = AuditEvent::query()->count();
    $live = publicationVersionDisclaimer('committed');
    $liveHash = $versions->snapshotHash('committed');

    publicationVersionSetDisclaimer('Uncommitted edit');
    expect(publicationVersionDisclaimer())->toBe('Uncommitted edit');

    $changed = $versions->resetStagedChanges($actor);

    expect($changed)->toBeGreaterThan(0)
        ->and(publicationVersionDisclaimer())->toBe($live)
        ->and($versions->snapshotHash('public'))->toBe($liveHash)
        ->and($versions->snapshotHash('committed'))->toBe($liveHash)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($beforeEvents + 1)
        ->and(AuditEvent::query()->latest('id')->value('action'))->toBe('publication.stage_reset');
});

it('restores an old snapshot into working state and records the restore as a new commit when published', function (): void {
    $actor = User::factory()->admin()->create();
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);

    $this->actingAs($actor, 'web');
    $editor = app(SiteSectionEditorialService::class);
    $hero = GalleryHeroSetting::forSection($editor->createHeroGallery('Restored Hero', 'restore-hero'));
    $heroService = app(GalleryHeroConfigurationService::class);
    $heroService->updateArtworkSettings($hero, ['group_source' => 'manual', 'show_navigation' => true]);
    $journal = $editor->createJournal('Restored Exhibition Journal', 'restore-journal', JournalTemplate::Exhibitions->value);
    $entry = Exhibition::query()->create([
        'site_section_id' => $journal->id, 'title' => 'Historical opening',
        'state' => 'draft', 'starts_on' => '2027-06', 'vernissage_at' => '18:30',
        'description' => '<p>Original opening notes</p>', 'description_enabled' => false,
    ]);
    $page = $editor->createCustomPage('Restored text', 'restore-text');
    $settings = $page->customPageSetting()->firstOrFail();
    $settings->update(['blocks' => [['type' => 'text', 'name' => 'Original component', 'body' => '<p>Original content</p>']]]);
    $originalBlocks = $settings->fresh()->components();

    publicationVersionSetDisclaimer('Restore target');
    $target = $publication->commit($actor, 'Restore target');
    expect($target)->toBeInstanceOf(PublicationCheckpoint::class);
    $targetHash = $target->snapshot_hash;
    expect($versions->snapshotHash('committed'))->toBe($targetHash);

    $heroService->updateArtworkSettings($hero->fresh(), ['group_source' => 'automatic', 'show_navigation' => false]);
    $entry->update(['vernissage_at' => '19:45', 'description_enabled' => true]);
    $settings->update(['blocks' => [[...$originalBlocks[0], 'body' => '<p>Later content</p>']]]);
    publicationVersionSetDisclaimer('Later live state');
    $later = $publication->commit($actor, 'Later live state');
    expect($later)->toBeInstanceOf(PublicationCheckpoint::class);
    $laterHash = $later->snapshot_hash;

    expect(publicationVersionDisclaimer('committed'))->toBe('Later live state');

    $versions->stageVersion($target, $actor);

    expect(publicationVersionDisclaimer())->toBe('Restore target')
        ->and(publicationVersionDisclaimer('committed'))->toBe('Later live state')
        ->and($versions->snapshotHash('public'))->toBe($targetHash)
        ->and($versions->snapshotHash('committed'))->toBe($laterHash)
        ->and($heroService->configuration($hero->fresh())['group_source'])->toBe('manual')
        ->and($heroService->configuration($hero->fresh())['show_navigation'])->toBeTrue()
        ->and($entry->fresh()->vernissage_at)->toBe('18:30')
        ->and($entry->fresh()->description_enabled)->toBeFalse()
        ->and($settings->fresh()->components())->toBe($originalBlocks)
        ->and($publication->hasPendingChanges())->toBeTrue()
        ->and($versions->workingContext())->toBe([
            'operation' => 'restore',
            'source_publication_checkpoint_id' => (int) $target->getKey(),
        ]);

    $restored = $publication->commit($actor, 'Restore '.$target->shortHash());

    expect($restored)->toBeInstanceOf(PublicationCheckpoint::class)
        ->and((string) $restored->getAttribute('operation'))->toBe('restore')
        ->and((int) $restored->getAttribute('parent_publication_checkpoint_id'))->toBe((int) $later->getKey())
        ->and((int) $restored->getAttribute('source_publication_checkpoint_id'))->toBe((int) $target->getKey())
        ->and(publicationVersionDisclaimer('committed'))->toBe('Restore target')
        ->and($restored->snapshot_hash)->toBe($targetHash)
        ->and($target->fresh()->snapshot_hash)->toBe($targetHash)
        ->and($later->fresh()->snapshot_hash)->toBe($laterHash)
        ->and($versions->snapshotHash('committed'))->toBe($targetHash)
        ->and($versions->workingContext())->toBe([
            'operation' => null,
            'source_publication_checkpoint_id' => null,
        ]);
});

it('reverts only the current LIVE commit by staging its parent and publishing a new revert commit', function (): void {
    $actor = User::factory()->admin()->create();
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);

    publicationVersionSetDisclaimer('Parent state');
    $parent = $publication->commit($actor, 'Parent state');
    publicationVersionSetDisclaimer('Current live state');
    $live = $publication->commit($actor, 'Current live state');

    $staged = $versions->stageRevertOfCurrent($actor, (int) $live->getKey());

    expect((int) $staged['reverted']->getKey())->toBe((int) $live->getKey())
        ->and((int) $staged['checkpoint']->getKey())->toBe((int) $parent->getKey())
        ->and(publicationVersionDisclaimer())->toBe('Parent state')
        ->and(publicationVersionDisclaimer('committed'))->toBe('Current live state')
        ->and($versions->workingContext())->toBe([
            'operation' => 'revert',
            'source_publication_checkpoint_id' => (int) $live->getKey(),
        ]);

    $revert = $publication->commit($actor, 'Revert '.$live->shortHash());

    expect($revert)->toBeInstanceOf(PublicationCheckpoint::class)
        ->and((string) $revert->getAttribute('operation'))->toBe('revert')
        ->and((int) $revert->getAttribute('parent_publication_checkpoint_id'))->toBe((int) $live->getKey())
        ->and((int) $revert->getAttribute('source_publication_checkpoint_id'))->toBe((int) $live->getKey())
        ->and(publicationVersionDisclaimer('committed'))->toBe('Parent state')
        ->and(PublicationCheckpoint::query()->whereKey($live->getKey())->exists())->toBeTrue();
    Storage::disk(config('media.disk'))->assertExists($asset->storage_key);
    expect(hash('sha256', Storage::disk(config('media.disk'))->get($asset->storage_key)))->toBe($asset->sha256);
});

it('rejects a stale selected LIVE commit without modifying Working, history or Activity', function (): void {
    $actor = User::factory()->admin()->create();
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);

    publicationVersionSetDisclaimer('Selected live version');
    $selected = $publication->commit($actor, 'Selected live version');
    expect($selected)->toBeInstanceOf(PublicationCheckpoint::class);

    // Another administrator commits a newer version before Revert executes.
    publicationVersionSetDisclaimer('Newer live version');
    $newLive = $publication->commit($actor, 'Newer live version');
    expect($newLive)->toBeInstanceOf(PublicationCheckpoint::class);

    // Preserve a separate uncommitted draft when the stale action is rejected.
    publicationVersionSetDisclaimer('Unpublished Working draft');
    $workingBefore = publicationVersionDisclaimer();
    $committedBefore = publicationVersionDisclaimer('committed');
    $eventCount = AuditEvent::query()->count();
    $checkpointCount = PublicationCheckpoint::query()->count();

    expect(fn () => $versions->stageRevertOfCurrent($actor, (int) $selected->getKey()))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(publicationVersionDisclaimer())->toBe($workingBefore)
        ->and(publicationVersionDisclaimer('committed'))->toBe($committedBefore)
        ->and((int) $versions->currentLiveCheckpoint()?->getKey())->toBe((int) $newLive->getKey())
        ->and($versions->workingContext())->toBe([
            'operation' => null,
            'source_publication_checkpoint_id' => null,
        ])
        ->and(AuditEvent::query()->count())->toBe($eventCount)
        ->and(PublicationCheckpoint::query()->count())->toBe($checkpointCount)
        ->and($publication->hasPendingChanges())->toBeTrue();
});

it('restores media parents before artwork media when reverting the current LIVE commit', function (): void {
    $actor = User::factory()->admin()->create();
    $publication = app(PublicationService::class);
    $versions = app(PublicationVersionService::class);

    Storage::fake(config('media.disk'));
    $category = ArtworkCategory::query()->create([
        'slug' => 'revert-media-gallery', 'name' => 'Revert media gallery',
    ]);
    testGallerySection($category, ['state' => 'hidden']);
    $artwork = Artwork::query()->create([
        'artwork_category_id' => $category->id,
        'slug' => 'revert-media-artwork',
        'title' => 'Revert media artwork',
        'state' => 'draft', 'position' => 0,
    ]);
    $asset = MediaAsset::query()->create([
        'storage_key' => 'media/revert-parent.jpg',
        'original_filename' => 'revert-parent.jpg',
        'mime_type' => 'image/jpeg',
        'byte_size' => 4,
        'sha256' => hash('sha256', 'orig'),
        'state' => 'available',
        'alt_text' => 'Synthetic draft artwork',
        'copyright_notice_mode' => MediaAsset::COPYRIGHT_INHERIT,
    ]);
    Storage::disk(config('media.disk'))->put($asset->storage_key, 'orig');
    $usageId = (int) $artwork->artworkMedia()->create([
        'media_asset_id' => $asset->getKey(), 'role' => 'primary', 'position' => 0,
    ])->getKey();

    $parent = $publication->commit($actor, 'Parent with artwork media');

    DB::table('artwork_media')->where('id', $usageId)->delete();
    DB::table('media_assets')->where('id', $asset->getKey())->delete();
    $live = $publication->commit($actor, 'Current live without artwork media');

    expect(DB::table('committed.media_assets')->where('id', $asset->getKey())->exists())->toBeFalse()
        ->and(DB::table('committed.artwork_media')->where('id', $usageId)->exists())->toBeFalse();

    $staged = $versions->stageRevertOfCurrent($actor, (int) $live->getKey());

    expect((int) $staged['reverted']->getKey())->toBe((int) $live->getKey())
        ->and((int) $staged['checkpoint']->getKey())->toBe((int) $parent->getKey())
        ->and(DB::table('media_assets')->where('id', $asset->getKey())->exists())->toBeTrue()
        ->and(DB::table('artwork_media')->where('id', $usageId)->value('media_asset_id'))->toBe((int) $asset->getKey())
        ->and(DB::table('committed.media_assets')->where('id', $asset->getKey())->exists())->toBeFalse()
        ->and(DB::table('committed.artwork_media')->where('id', $usageId)->exists())->toBeFalse();

    $revert = $publication->commit($actor, 'Revert '.$live->shortHash());

    expect((string) $revert->getAttribute('operation'))->toBe('revert')
        ->and(DB::table('committed.media_assets')->where('id', $asset->getKey())->exists())->toBeTrue()
        ->and(DB::table('committed.artwork_media')->where('id', $usageId)->value('media_asset_id'))->toBe((int) $asset->getKey())
        ->and(PublicationCheckpoint::query()->whereKey($parent->getKey())->exists())->toBeTrue()
        ->and(PublicationCheckpoint::query()->whereKey($live->getKey())->exists())->toBeTrue();
});
