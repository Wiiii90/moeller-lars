<?php

use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Artwork\GalleryPresentation;
use App\Filament\Pages\GalleryWorkspace;
use App\Models\Artwork;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/GalleryFixtures.php';

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    galleryFixtureUnavailableAnalytics();
});

it('renders a new private upload in the canonical Gallery at its requested rank without creating an Artwork', function (): void {
    $gallery = galleryFixtureCategory();
    $gallery->update(['artwork_pages_enabled' => false, 'sort_mode' => GalleryPresentation::SORT_MANUAL]);
    $first = galleryFixtureArtwork($gallery, ['position' => 0, 'title' => 'First published work']);
    $hidden = galleryFixtureArtwork($gallery, ['position' => 1, 'title' => 'Other hidden work']);
    $last = galleryFixtureArtwork($gallery, ['position' => 2, 'title' => 'Last published work']);
    foreach ([$first, $hidden, $last] as $artwork) {
        galleryFixturePrimary($artwork, galleryFixtureReadyVideo());
    }
    app(ArtworkPublicationService::class)->publish($first);
    app(ArtworkPublicationService::class)->publish($last);
    $asset = galleryFixtureReadyVideo();
    $editor = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->call('beginDirectPrimaryMediaBatch')
        ->call('queueResumablePrimaryMediaAsset', $asset->id)
        ->call('finishDirectPrimaryMediaBatch');
    $token = $editor->instance()->getId();
    $url = route('preview.gallery.staged-artwork', ['gallery' => $gallery->id, 'token' => $token]);
    expect($editor->instance()->galleryStagePreviewUrl())->toBe($url.'#gallery-editor-artwork');

    $snapshot = session()->get('gallery.stage.preview.'.$token);
    $snapshot['form'] = [...$snapshot['form'], 'title' => 'Private new work', 'position' => 3, 'position_explicit' => true];
    $this->withSession(['gallery.stage.preview.'.$token => $snapshot])
        ->get($url)->assertOk()
        ->assertSee('id="gallery-editor-artwork"', false)
        ->assertSeeInOrder(['First published work', 'Private new work', 'Last published work'])
        ->assertDontSee('Other hidden work')
        ->assertDontSee('artwork-detail', false);
    expect(Artwork::query()->where('artwork_category_id', $gallery->id)->count())->toBe(3);

    $manifest = $this->getJson($url.'?gallery_viewer=1', ['X-Gallery-Viewer' => '1']);
    $manifest->assertOk()->assertJsonPath('items.1.title', 'Private new work')
        ->assertJsonPath('items.1.page', null);
    $this->actingAs(User::factory()->create(), 'web')->get($url)->assertNotFound();
});

it('keeps the selected work unique and includes an edited draft beyond the first Gallery batch', function (): void {
    $gallery = galleryFixtureCategory();
    $gallery->update(['artwork_pages_enabled' => false, 'sort_mode' => GalleryPresentation::SORT_MANUAL]);
    $records = [];
    for ($i = 0; $i < 9; $i++) {
        $artwork = galleryFixtureArtwork($gallery, ['position' => $i, 'title' => 'Gallery work '.$i]);
        galleryFixturePrimary($artwork, galleryFixtureReadyVideo());
        $records[] = app(ArtworkPublicationService::class)->publish($artwork);
    }
    $selected = $records[0];
    $token = 'SelectedGalleryPreview';
    $snapshot = [
        'gallery_id' => $gallery->id, 'artwork_id' => $selected->id,
        'form' => ['title' => 'Edited selected work', 'position' => 7],
    ];
    $url = route('preview.gallery.staged-artwork', ['gallery' => $gallery->id, 'token' => $token]);
    $this->withSession(['gallery.stage.preview.'.$token => $snapshot]);
    $this->get($url)->assertOk()
        ->assertSeeInOrder(['Gallery work 6', 'Edited selected work', 'Gallery work 7'])
        ->assertDontSee('Gallery work 0')
        ->assertSee('id="gallery-editor-artwork"', false);
    expect($selected->fresh()->title)->toBe('Gallery work 0')
        ->and((int) $selected->fresh()->position)->toBe(0);
    $manifest = $this->getJson($url.'?gallery_viewer=1', ['X-Gallery-Viewer' => '1']);
    $manifest->assertOk()->assertJsonCount(9, 'items')
        ->assertJsonPath('items.6.title', 'Edited selected work');
    $gallery->update(['artwork_pages_enabled' => true]);
    $this->get($url)->assertOk()->assertSee('artwork-detail', false)
        ->assertDontSee('id="gallery-editor-artwork"', false);
});

it('keeps lazy Gallery chunks aligned with the private draft outline', function (): void {
    $gallery = galleryFixtureCategory();
    $gallery->update(['artwork_pages_enabled' => false, 'sort_mode' => GalleryPresentation::SORT_MANUAL]);
    for ($i = 0; $i < 8; $i++) {
        $artwork = galleryFixtureArtwork($gallery, ['position' => $i, 'title' => 'Batch work '.$i]);
        galleryFixturePrimary($artwork, galleryFixtureReadyVideo());
        app(ArtworkPublicationService::class)->publish($artwork);
    }
    $asset = galleryFixtureReadyVideo();
    $token = 'NewGalleryPreview';
    $url = route('preview.gallery.staged-artwork', ['gallery' => $gallery->id, 'token' => $token]);
    $this->withSession(['gallery.stage.preview.'.$token => [
        'gallery_id' => $gallery->id, 'media_asset_id' => $asset->id,
        'form' => ['title' => 'New first work', 'position' => 1, 'position_explicit' => true],
    ]]);
    $this->get($url)->assertOk()->assertSee('New first work')->assertSee('gallery_page=2')
        ->assertDontSee('Batch work 7');
    $chunk = $this->getJson($url.'?gallery_page=2', ['X-Gallery-Chunk' => '1']);
    $chunk->assertOk()->assertJsonPath('nextPage', null);
    expect($chunk->json('html'))->toContain('Batch work 7')->not->toContain('New first work');
});
