<?php

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Media\MediaAssetEditorialService;
use App\Domain\Media\MediaCapacityService;
use App\Domain\Media\MediaIngestService;
use App\Domain\Media\PublicMedia;
use App\Filament\Pages\GalleryWorkspace;
use App\Models\Artwork;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

require_once __DIR__.'/GalleryFixtures.php';

it('limits temporary uploads to the configured site quota and transfer window', function (): void {
    $quota = app(MediaCapacityService::class)->configuredQuotaBytes();
    expect(config('livewire.temporary_file_upload.rules'))->toBe($quota === null
        ? ['required', 'file', 'max:524288']
        : 'file|max:'.(int) ceil($quota / 1024))
        ->and(config('livewire.temporary_file_upload.max_upload_time'))->toBe(10);
});

it('queues an uploaded asset once and submits a draft with Storage-owned ALT when auto-publish is disabled', function (): void {
    Storage::fake(config('media.disk'));
    $gallery = galleryFixtureCategory();
    galleryFixtureUnavailableAnalytics();
    app(AdminAutoPublishPreferences::class)->update(AdminAutoPublishPreferences::GALLERY, false);

    $upload = UploadedFile::fake()->image('new-artwork.jpg', 48, 32);
    $asset = app(MediaIngestService::class)->ingest($upload);

    $stage = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->call('beginDirectPrimaryMediaBatch')
        ->call('queueResumablePrimaryMediaAsset', $asset->getKey())
        ->call('queueResumablePrimaryMediaAsset', $asset->getKey())
        ->call('finishDirectPrimaryMediaBatch')
        ->assertSet('selectedStagedMediaAssetId', $asset->getKey());
    expect($stage->get('pendingBatchArtworkMedia'))->toHaveCount(1)
        ->and(Artwork::query()->where('artwork_category_id', $gallery->getKey())->count())->toBe(0);

    $stage->set('stagedArtworkData.title', 'Uploaded Artwork')
        ->call('createSelectedStagedArtwork')
        ->assertHasNoErrors()
        ->assertSet('pendingBatchArtworkMedia', [])
        ->assertSet('selectedStagedMediaAssetId', null);

    $artwork = Artwork::query()->where('slug', 'uploaded-artwork')->firstOrFail();
    $usage = $artwork->artworkMedia()->where('role', 'primary')->sole();
    expect($usage->mediaAsset->getKey())->toBe($asset->getKey());
    $thumbnail = $asset->variants()->where('variant_kind', MediaIngestService::THUMBNAIL_KIND)->sole();

    expect($artwork->state)->toBe('draft')
        ->and($usage->alt_text_override)->toBeNull()
        ->and($asset->state)->toBe('available')
        ->and($asset->fresh()->alt_text)->toBe('new artwork')
        ->and($thumbnail->state)->toBe('available');

    Storage::disk(config('media.disk'))->assertExists([$asset->storage_key, $thumbnail->storage_key]);

    expect(app(ArtworkPublicationService::class)->canPublish($artwork))->toBeTrue();
    app(MediaAssetEditorialService::class)->updateMetadata($asset, ['alt_text' => 'A painting with red and blue geometric shapes']);
    expect(app(ArtworkPublicationService::class)->publish($artwork)->state)->toBe('published')
        ->and(app(PublicMedia::class)->altText($artwork->fresh(['artworkMedia.mediaAsset.variants'])))
        ->toBe('A painting with red and blue geometric shapes');

    $this->get(route('preview.site.section', ['section' => $gallery->slug]))
        ->assertOk()
        ->assertSee('Uploaded Artwork');
});
