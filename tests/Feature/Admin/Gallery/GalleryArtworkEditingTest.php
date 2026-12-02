<?php

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Filament\Pages\GalleryWorkspace;
use App\Filament\Resources\Artworks\Pages\EditArtwork;
use App\Filament\Support\ArtworkEditDialog;
use App\Filament\Support\RichTextEditorPlugin;
use App\Models\AdminNotification;
use App\Models\Artwork;
use App\Models\ArtworkMedia;
use App\Models\AuditEvent;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

require_once __DIR__.'/GalleryFixtures.php';

it('creates an Artwork with existing Storage media and retains authored Description visibility without manufacturing an ALT override', function (bool $visible): void {
    $gallery = galleryFixtureCategory();
    $asset = galleryFixtureAsset('image/jpeg', 'Painted landscape with bright green hills');
    testStoredImageThumbnail($asset);
    galleryFixtureUnavailableAnalytics();
    app(AdminAutoPublishPreferences::class)->update(AdminAutoPublishPreferences::GALLERY, false);

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('addArtwork')
        ->assertActionDataSet(['description_enabled' => true])
        ->fillForm([
            'title' => 'New publishable draft',
            'slug' => 'new-publishable-draft',
            'artwork_date' => null,
            'dimension_unit' => 'cm',
            'primary_media_asset_id' => $asset->getKey(),
            'description_enabled' => $visible,
            'description' => '<p>Authored creation notes</p>',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $artwork = Artwork::query()->where('slug', 'new-publishable-draft')->firstOrFail();
    expect($artwork->state)->toBe('draft')
        ->and($artwork->description_enabled)->toBe($visible)
        ->and($artwork->description)->toBe('<p>Authored creation notes</p>')
        ->and($artwork->artworkMedia()->where('role', 'primary')->value('alt_text_override'))->toBeNull()
        ->and($asset->fresh()->alt_text)->toBe('Painted landscape with bright green hills');

    expect(app(ArtworkPublicationService::class)->publish($artwork)->state)->toBe('published');
})->with(['visible' => true, 'hidden but retained' => false]);

it('clears a draft primary Media File from Edit without deleting the shared Storage original', function (): void {
    $gallery = galleryFixtureCategory();
    $draft = galleryFixtureArtwork($gallery);
    $shared = galleryFixtureAsset();
    testStoredImageThumbnail($shared);
    galleryFixturePrimary($draft, $shared);
    galleryFixtureUnavailableAnalytics();

    // Gallery Edit owns this selection as a discrete field mutation. It must
    // persist without a submit or an unrelated modal change event.
    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('editArtwork', ['artwork' => $draft->getKey()])
        ->set('mountedActions.0.data.primary_media_asset_id', null)
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification');

    expect(ArtworkMedia::query()->where('artwork_id', $draft->getKey())->where('role', 'primary')->exists())->toBeFalse()
        ->and((string) $shared->fresh()->state)->toBe('available')
        ->and(AuditEvent::query()->where('action', 'artwork.primary_media_detached')->where('entity_id', $draft->getKey())->count())->toBe(1)
        ->and(AdminNotification::query()->where('status', 'success')->where('source_id', 'activity:'.AuditEvent::query()->where('action', 'artwork.primary_media_detached')->where('entity_id', $draft->getKey())->value('id'))->count())->toBe(1);
});

it('refuses to clear primary media from a published Artwork without touching the Storage original', function (): void {
    $gallery = galleryFixtureCategory();
    $draft = galleryFixtureArtwork($gallery);
    $shared = galleryFixtureAsset();
    testStoredImageThumbnail($shared);
    galleryFixturePrimary($draft, $shared);
    app(ArtworkPublicationService::class)->publish($draft);

    $form = app(ArtworkEditDialog::class)->fill($draft);
    $form['primary_media_asset_id'] = null;

    expect(fn () => app(ArtworkEditDialog::class)->save($draft, $form))
        ->toThrow(ValidationException::class);
    expect(ArtworkMedia::query()->where('artwork_id', $draft->getKey())->where('role', 'primary')->exists())->toBeTrue()
        ->and((string) $shared->fresh()->state)->toBe('available');
});

it('saves a changed existing Storage Media File through the Gallery field update only once', function (): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery);
    $old = galleryFixtureAsset();
    $replacement = galleryFixtureAsset();
    testStoredImageThumbnail($old);
    testStoredImageThumbnail($replacement);
    galleryFixturePrimary($artwork, $old);
    galleryFixtureUnavailableAnalytics();

    $editor = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('editArtwork', ['artwork' => $artwork->getKey()])
        ->assertSet('mountedActions.0.data.primary_media_asset_id', $old->getKey());

    $editor->set('mountedActions.0.data.primary_media_asset_id', $replacement->getKey())
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification');

    expect((int) ArtworkMedia::query()
        ->where('artwork_id', $artwork->getKey())
        ->where('role', 'primary')
        ->value('media_asset_id'))->toBe((int) $replacement->getKey())
        ->and(AuditEvent::query()->where('action', 'artwork.primary_media_replaced')
            ->where('entity_id', $artwork->getKey())->count())->toBe(1)
        ->and(AdminNotification::query()->where('status', 'success')->where('source_id', 'activity:'.AuditEvent::query()->where('action', 'artwork.primary_media_replaced')->where('entity_id', $artwork->getKey())->value('id'))->count())->toBe(1);

    // A subsequent bubbled modal change must not undo the direct field save.
    $editor->call('callMountedAction')
        ->assertHasNoFormErrors()
        ->call('unmountAction')
        ->mountAction('editArtwork', ['artwork' => $artwork->getKey()])
        ->assertSet('mountedActions.0.data.primary_media_asset_id', $replacement->getKey());

    expect((int) ArtworkMedia::query()
        ->where('artwork_id', $artwork->getKey())
        ->where('role', 'primary')
        ->value('media_asset_id'))->toBe((int) $replacement->getKey())
        ->and(AuditEvent::query()->where('action', 'artwork.primary_media_replaced')
            ->where('entity_id', $artwork->getKey())->count())->toBe(1)
        ->and(AdminNotification::query()->where('status', 'success')->where('source_id', 'activity:'.AuditEvent::query()->where('action', 'artwork.primary_media_replaced')->where('entity_id', $artwork->getKey())->value('id'))->count())->toBe(1);
});

it('repairs an existing media-less Gallery draft using the same Edit form and then publishes it', function (): void {
    $gallery = galleryFixtureCategory();
    $draft = galleryFixtureArtwork($gallery);
    $asset = galleryFixtureAsset('image/jpeg', 'Abstract oil painting in warm ochre and blue');
    testStoredImageThumbnail($asset);
    $dialog = app(ArtworkEditDialog::class);

    $form = $dialog->fill($draft);
    expect($form['primary_media_asset_id'])->toBeNull();
    $form['primary_media_asset_id'] = $asset->getKey();

    expect($dialog->save($draft, $form))->toBeTrue()
        ->and((int) $draft->artworkMedia()->where('role', 'primary')->value('media_asset_id'))
        ->toBe((int) $asset->getKey());

    expect(app(ArtworkPublicationService::class)->publish($draft)->state)->toBe('published');
});

it('creates multiple Artwork drafts from batch media without changing shared Storage metadata', function (): void {
    $gallery = galleryFixtureCategory();
    $first = galleryFixtureAsset('image/jpeg', 'Overlapping tree branches');
    $second = galleryFixtureAsset('image/jpeg', 'Mountain landscape');
    foreach ([$first, $second] as $asset) {
        testStoredImageThumbnail($asset);
    }
    galleryFixtureUnavailableAnalytics();

    $rows = [
        ['media_asset_id' => (int) $first->id, 'title' => 'First Batch Artwork'],
        ['media_asset_id' => (int) $second->id, 'title' => 'Second Batch Artwork'],
    ];
    app(AdminAutoPublishPreferences::class)->update(AdminAutoPublishPreferences::GALLERY, false);
    $stage = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->call('beginDirectPrimaryMediaBatch')
        ->call('queueResumablePrimaryMediaAsset', $first->id, true)
        ->call('queueResumablePrimaryMediaAsset', $second->id, true)
        ->call('finishDirectPrimaryMediaBatch');
    expect($stage->get('pendingBatchArtworkMedia'))->toHaveCount(2)
        ->and(Artwork::query()->where('artwork_category_id', $gallery->id)->count())->toBe(0);
    foreach ($rows as $row) {
        $stage->call('selectStagedArtwork', $row['media_asset_id'])
            ->set('stagedArtworkData.title', $row['title']);
    }
    $stage->call('createAllStagedArtworks')->assertHasNoErrors()
        ->assertSet('pendingBatchArtworkMedia', []);
    expect(Artwork::query()->where('artwork_category_id', $gallery->id)->count())->toBe(2);

    foreach ($rows as $row) {
        $artwork = Artwork::query()->where('title', $row['title'])->sole();
        $usage = $artwork->artworkMedia()->where('role', 'primary')->sole();
        expect($artwork->state)->toBe('draft')
            ->and((int) $usage->media_asset_id)->toBe($row['media_asset_id'])
            ->and($usage->alt_text_override)->toBeNull();
        expect(app(ArtworkPublicationService::class)->publish($artwork)->state)->toBe('published');
    }
    expect($first->fresh()->alt_text)->toBe('Overlapping tree branches')
        ->and($second->fresh()->alt_text)->toBe('Mountain landscape');
});

it('preserves historical Artwork ALT overrides and shared Storage ALT through both current Edit surfaces', function (bool $resource): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery);
    $asset = galleryFixtureAsset('image/jpeg', 'Storage-level description');
    testStoredImageThumbnail($asset);
    galleryFixturePrimary($artwork, $asset)->update(['alt_text_override' => 'Historical occurrence description']);
    galleryFixtureUnavailableAnalytics();
    $form = [...app(ArtworkEditDialog::class)->fill($artwork), 'title' => 'Revised artwork title'];

    if ($resource) {
        Livewire::test(EditArtwork::class, ['record' => $artwork->id])
            ->fillForm($form)->call('save')->assertHasNoFormErrors();
    } else {
        Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
            ->mountAction('editArtwork', ['artwork' => $artwork->id])
            ->fillForm($form)->callMountedAction()->assertHasNoFormErrors();
    }

    expect($artwork->fresh()->title)->toBe('Revised artwork title')
        ->and($artwork->artworkMedia()->where('role', 'primary')->value('alt_text_override'))->toBe('Historical occurrence description')
        ->and($asset->fresh()->alt_text)->toBe('Storage-level description');
})->with(['Gallery dialog' => false, 'Artwork resource' => true]);

it('renames artwork through the Gallery inline editor with one audit and notification, but stays silent on no-op', function (): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery, ['title' => 'Original artwork title']);
    galleryFixtureUnavailableAnalytics();

    $auditsBefore = AuditEvent::query()->count();
    $notificationsBefore = AdminNotification::query()->count();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->call('renameArtwork', $artwork->getKey(), '  Revised   artwork title  ')
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification');

    expect($artwork->fresh()->title)->toBe('Revised artwork title')
        ->and(AuditEvent::query()->count())->toBe($auditsBefore + 1)
        ->and(AuditEvent::query()->latest('id')->value('action'))->toBe('artwork.updated')
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->call('renameArtwork', $artwork->getKey(), ' Revised artwork title ')
        ->assertHasNoErrors()
        ->assertNotDispatched('admin-header-notification');

    expect($artwork->fresh()->title)->toBe('Revised artwork title')
        ->and(AuditEvent::query()->count())->toBe($auditsBefore + 1)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);
});

it('does not rename artwork belonging to another Gallery through the inline editor', function (): void {
    $gallery = galleryFixtureCategory();
    $otherGallery = galleryFixtureCategory();
    $otherArtwork = galleryFixtureArtwork($otherGallery, ['title' => 'Owned by another Gallery']);
    galleryFixtureUnavailableAnalytics();

    $auditsBefore = AuditEvent::query()->count();
    $notificationsBefore = AdminNotification::query()->count();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->call('renameArtwork', $otherArtwork->getKey(), 'Unexpected change')
        ->assertHasNoErrors()
        ->assertNotDispatched('admin-header-notification');

    expect($otherArtwork->fresh()->title)->toBe('Owned by another Gallery')
        ->and(AuditEvent::query()->count())->toBe($auditsBefore)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore);
});

it('keeps Artwork detail Rich Text formatting through the owning Edit dialog and reopening', function (): void {
    $gallery = galleryFixtureCategory();
    $draft = galleryFixtureArtwork($gallery);
    galleryFixtureUnavailableAnalytics();
    $body = '<p data-artist-line-spacing="2.0"><span class="color" data-color="#2468a0">Painting notes</span></p>'
        .'<table><tbody><tr><th>Support</th></tr><tr><td>Canvas</td></tr></tbody></table>';

    $dialog = app(ArtworkEditDialog::class);
    $form = $dialog->fill($draft);
    $form['description_enabled'] = true;
    $form['description'] = $body;
    expect($dialog->save($draft, $form))->toBeTrue()
        ->and($draft->fresh()->description)->toBe($body);

    $editor = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('editArtwork', ['artwork' => $draft->getKey()]);
    $rendered = RichContentRenderer::make(
        $editor->get('mountedActions.0.data.description'),
    )->plugins([RichTextEditorPlugin::make()])->toHtml();
    expect($rendered)->toContain('Painting notes', 'Canvas', '<table', 'data-artist-line-spacing="2.0"', 'data-color="#2468a0"');
    expect($dialog->save($draft->fresh(), $form))->toBeFalse();

    // Turning off public presentation never destroys the authored Rich Text.
    $auditCount = AuditEvent::query()->count();
    $form['description_enabled'] = false;
    expect($dialog->save($draft->fresh(), $form))->toBeTrue()
        ->and($draft->fresh()->description_enabled)->toBeFalse()
        ->and($draft->fresh()->description)->toBe($body)
        ->and(AuditEvent::query()->count())->toBe($auditCount + 1);
    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('editArtwork', ['artwork' => $draft->getKey()])
        ->assertSet('mountedActions.0.data.description_enabled', false);
    expect($draft->fresh()->description)->toBe($body);

    expect($dialog->save($draft->fresh(), $form))->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($auditCount + 1);

    $form['description_enabled'] = true;
    expect($dialog->save($draft->fresh(), $form))->toBeTrue()
        ->and($draft->fresh()->description_enabled)->toBeTrue()
        ->and($draft->fresh()->description)->toBe($body)
        ->and(AuditEvent::query()->count())->toBe($auditCount + 2);
});

it('round-trips Artwork year/month precision and exact dates through the mounted Gallery editor', function (): void {
    $gallery = galleryFixtureCategory();
    $draft = galleryFixtureArtwork($gallery);
    galleryFixtureUnavailableAnalytics();

    $before = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();
    $editor = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('editArtwork', ['artwork' => $draft->id])
        ->set('mountedActions.0.data.artwork_date', '2027-06')
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect([$draft->fresh()->year, $draft->fresh()->month, $draft->fresh()->day])
        ->toBe([2027, 6, null])
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);
    $reopened = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('editArtwork', ['artwork' => $draft->id])
        ->assertActionDataSet(['artwork_date' => '2027-06']);

    $reopened->callMountedAction()->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $reopened->set('mountedActions.0.data.artwork_date', '2028-02-29')
        ->callMountedAction()->assertHasNoFormErrors();
    expect([$draft->fresh()->year, $draft->fresh()->month, $draft->fresh()->day])
        ->toBe([2028, 2, 29]);

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('editArtwork', ['artwork' => $draft->id])
        ->assertActionDataSet(['artwork_date' => '2028-02-29']);
});

it('rejects invalid Artwork dates without altering the saved artwork or its audit history', function (string $invalid): void {
    $gallery = galleryFixtureCategory();
    $draft = galleryFixtureArtwork($gallery, ['year' => 2026, 'month' => null, 'day' => null]);
    galleryFixtureUnavailableAnalytics();
    $original = $draft->fresh()->getAttributes();
    $audits = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('editArtwork', ['artwork' => $draft->id])
        ->set('mountedActions.0.data.title', 'Rejected title')
        ->set('mountedActions.0.data.artwork_date', $invalid)
        ->callMountedAction()->assertHasFormErrors(['artwork_date'])
        ->assertNotDispatched('admin-header-notification');

    expect($draft->fresh()->getAttributes())->toBe($original)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->count())->toBe($notifications);
})->with(['2027-02-29', '2027-00', '2027-04-31']);
