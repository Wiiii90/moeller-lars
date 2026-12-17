<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Artwork\ArtworkGalleryAssignmentService;
use App\Domain\Artwork\ArtworkPublicationService;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\GalleryWorkspace;
use App\Models\AdminNotification;
use App\Models\Artwork;
use App\Models\AuditEvent;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

require_once __DIR__.'/GalleryFixtures.php';

it('requires unpublish before detach and preserves the historical publication timestamp when unpublishing', function (): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery);
    $video = galleryFixtureReadyVideo();
    galleryFixturePrimary($artwork, $video);

    $publication = app(ArtworkPublicationService::class);
    $published = $publication->publish($artwork);
    $publishedAt = $published->published_at?->toISOString();

    expect(fn () => app(ArtworkGalleryAssignmentService::class)->detach($published))->toThrow(ValidationException::class);

    $draft = $publication->unpublish($published);

    expect($draft->state)->toBe('draft')
        ->and($draft->published_at?->toISOString())->toBe($publishedAt);

    app(ArtworkGalleryAssignmentService::class)->detach($draft);
    expect($draft->fresh()->artwork_category_id)->toBeNull();
});

it('renders a published video artwork through the public viewer with native controls and configured autoplay', function (): void {
    $artwork = galleryFixtureArtwork(galleryFixtureCategory());
    $video = galleryFixtureReadyVideo();
    galleryFixturePrimary($artwork, $video);
    $published = app(ArtworkPublicationService::class)->publish($artwork);
    $actor = User::query()->findOrFail((int) auth('web')->id());
    app(PublicationService::class)->commit($actor);
    Auth::guard('web')->logout();

    $response = $this->get(route('artworks.show', ['slug' => $published->getAttribute('slug')]));

    $response->assertOk()
        ->assertSee('data-viewer-kind="video"', false)
        ->assertSee('data-video-autoplay="1"', false);
    $document = new DOMDocument;
    $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    $video = $document->getElementsByTagName('video')->item(0);
    expect($video)->toBeInstanceOf(DOMElement::class)
        ->and($video->hasAttribute('controls'))->toBeTrue()
        ->and($video->hasAttribute('autoplay'))->toBeFalse();
});

it('notifies only when a Gallery publication action actually changes the artwork state', function (): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery);
    galleryFixturePrimary($artwork, galleryFixtureReadyVideo());
    $arguments = ['artwork' => $artwork->getKey()];
    $params = ['gallery' => $gallery->getKey()];

    Livewire::test(GalleryWorkspace::class, $params)
        ->mountAction('publishArtwork', $arguments)
        ->callMountedAction()
        ->assertDispatched('admin-header-notification');

    expect($artwork->fresh()->state)->toBe('published');
    $notificationCount = AdminNotification::query()->count();
    $auditCount = AuditEvent::query()->count();

    Livewire::test(GalleryWorkspace::class, $params)
        ->mountAction('publishArtwork', $arguments)
        ->callMountedAction()
        ->assertNotDispatched('admin-header-notification');

    expect(AdminNotification::query()->count())->toBe($notificationCount)
        ->and(AuditEvent::query()->count())->toBe($auditCount);

    Livewire::test(GalleryWorkspace::class, $params)
        ->mountAction('unpublishArtwork', $arguments)
        ->callMountedAction()
        ->assertDispatched('admin-header-notification');

    expect($artwork->fresh()->state)->toBe('draft');
    $notificationCount = AdminNotification::query()->count();
    $auditCount = AuditEvent::query()->count();

    Livewire::test(GalleryWorkspace::class, $params)
        ->mountAction('unpublishArtwork', $arguments)
        ->callMountedAction()
        ->assertNotDispatched('admin-header-notification');

    expect(AdminNotification::query()->count())->toBe($notificationCount)
        ->and(AuditEvent::query()->count())->toBe($auditCount);
});

it('publishes an entire ready Gallery selection once and leaves repeated publication as a no-op', function (): void {
    $gallery = galleryFixtureCategory();
    $first = galleryFixtureArtwork($gallery, ['position' => 0]);
    $second = galleryFixtureArtwork($gallery, ['position' => 1]);
    galleryFixturePrimary($first, galleryFixtureReadyVideo());
    galleryFixturePrimary($second, galleryFixtureReadyVideo());
    galleryFixtureUnavailableAnalytics();

    $selected = [$first->getKey(), $second->getKey()];
    $auditsBefore = AuditEvent::query()->count();
    $notificationsBefore = AdminNotification::query()->count();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->set('selectedArtworkIds', $selected)
        ->mountAction('publishSelectedArtworks')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        });

    expect($first->fresh()->state)->toBe('published')
        ->and($second->fresh()->state)->toBe('published')
        ->and($first->fresh()->published_at)->not->toBeNull()
        ->and($second->fresh()->published_at)->not->toBeNull()
        ->and(AuditEvent::query()->where('action', 'artwork.published')
            ->where('entity_type', 'artwork')
            ->whereIn('entity_id', $selected)->count())->toBe(2)
        ->and(AuditEvent::query()->count())->toBe($auditsBefore + 2);

    // One batch action is one successful user mutation, irrespective of how
    // many individual artwork audits it records.
    expect(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->set('selectedArtworkIds', $selected)
        ->mountAction('publishSelectedArtworks')
        ->callMountedAction()
        ->assertNotDispatched('admin-header-notification');

    expect(AuditEvent::query()->count())->toBe($auditsBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);
});

it('unpublishes a selected batch while preserving each publication date and sending one success feedback', function (): void {
    $gallery = galleryFixtureCategory();
    $first = galleryFixtureArtwork($gallery, ['position' => 0]);
    $second = galleryFixtureArtwork($gallery, ['position' => 1]);
    galleryFixturePrimary($first, galleryFixtureReadyVideo());
    galleryFixturePrimary($second, galleryFixtureReadyVideo());
    $publication = app(ArtworkPublicationService::class);
    $firstDate = $publication->publish($first)->published_at?->toISOString();
    $secondDate = $publication->publish($second)->published_at?->toISOString();
    app(AdminActivityNotificationContext::class)->discard();
    galleryFixtureUnavailableAnalytics();
    $selected = [$first->getKey(), $second->getKey()];
    $auditsBefore = AuditEvent::query()->count();
    $notificationsBefore = AdminNotification::query()->count();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->set('selectedArtworkIds', $selected)
        ->mountAction('unpublishSelectedArtworks')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        });

    expect($first->fresh()->state)->toBe('draft')
        ->and($second->fresh()->state)->toBe('draft')
        ->and($first->fresh()->published_at?->toISOString())->toBe($firstDate)
        ->and($second->fresh()->published_at?->toISOString())->toBe($secondDate)
        ->and(AuditEvent::query()->where('action', 'artwork.unpublished')->whereIn('entity_id', $selected)->count())->toBe(2)
        ->and(AuditEvent::query()->count())->toBe($auditsBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->set('selectedArtworkIds', $selected)
        ->mountAction('unpublishSelectedArtworks')
        ->callMountedAction()
        ->assertNotDispatched('admin-header-notification');

    expect(AuditEvent::query()->count())->toBe($auditsBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);
});

it('rolls back a batch publication when one selected artwork is not publishable', function (): void {
    $gallery = galleryFixtureCategory();
    $ready = galleryFixtureArtwork($gallery, ['position' => 0]);
    $incomplete = galleryFixtureArtwork($gallery, ['position' => 1]);
    galleryFixturePrimary($ready, galleryFixtureReadyVideo());
    galleryFixtureUnavailableAnalytics();

    $auditsBefore = AuditEvent::query()->count();
    $notificationsBefore = AdminNotification::query()->count();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->set('selectedArtworkIds', [$ready->getKey(), $incomplete->getKey()])
        ->mountAction('publishSelectedArtworks')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification');

    expect($ready->fresh()->state)->toBe('draft')
        ->and($incomplete->fresh()->state)->toBe('draft')
        ->and($ready->fresh()->published_at)->toBeNull()
        ->and(AuditEvent::query()->count())->toBe($auditsBefore)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1)
        ->and(AdminNotification::query()->latest('id')->value('status'))->toBe('danger');
});

it('retains the Gallery Artwork editor after a confirmed Unpublish launched from its header', function (): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery);
    galleryFixturePrimary($artwork, galleryFixtureReadyVideo());
    app(ArtworkPublicationService::class)->publish($artwork);
    galleryFixtureUnavailableAnalytics();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('editArtwork', ['artwork' => $artwork->getKey()])
        ->assertSet('mountedActions.0.name', 'editArtwork')
        ->mountAction('dialogArtworkPublication')
        ->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.name', 'editArtwork')
        ->assertSet('mountedActions.0.arguments.artwork', $artwork->getKey())
        ->assertDispatched('admin-header-notification');

    expect($artwork->fresh()->state)->toBe('draft');

    // The standalone Unpublish row command is deliberately not an editor.
    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->getKey()])
        ->mountAction('unpublishArtwork', ['artwork' => $artwork->getKey()])
        ->callMountedAction()
        ->assertSet('mountedActions', []);
});

it('pins the Gallery draft identity with Auto-focus disabled and refreshes publication in place', function (): void {
    $gallery = galleryFixtureCategory();
    $first = galleryFixtureArtwork($gallery, ['position' => 0]);
    $second = galleryFixtureArtwork($gallery, ['position' => 1]);
    galleryFixturePrimary($first, galleryFixtureReadyVideo());
    galleryFixturePrimary($second, galleryFixtureReadyVideo());
    app(ArtworkPublicationService::class)->publish($second);
    galleryFixtureUnavailableAnalytics();

    $editor = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->call('toggleArtworkSelection', $first->id);
    $key = 'gallery.stage.preview.'.$editor->instance()->getId();
    expect((int) session()->get($key)['artwork_id'])->toBe((int) $first->id);
    $editor->call('toggleGalleryPreviewAutoFocus')
        ->call('toggleArtworkSelection', $second->id)
        ->call('navigateSelectedGalleryArtwork', 1)
        ->assertSet('selectedStageArtworkId', (int) $second->id);
    expect((int) session()->get($key)['artwork_id'])->toBe((int) $first->id);
    $editor->mountAction('unpublishArtwork', ['artwork' => $second->id])->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-live-preview-updated', fn (string $event, array $params): bool => ! isset($params['url']));
    expect((int) session()->get($key)['artwork_id'])->toBe((int) $first->id);
});

it('does not refresh the Gallery preview for an unchanged publication action', function (): void {
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery);
    galleryFixturePrimary($artwork, galleryFixtureReadyVideo());
    app(ArtworkPublicationService::class)->publish($artwork);
    galleryFixtureUnavailableAnalytics();

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('publishArtwork', ['artwork' => $artwork->id])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotDispatched('admin-live-preview-updated');
});
