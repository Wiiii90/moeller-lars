<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Artwork\ArtworkInformation;
use App\Domain\Artwork\GalleryEditorialService;
use App\Domain\Artwork\GalleryPresentation;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\GalleryWorkspace;
use App\Filament\Pages\SitePages;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

require_once __DIR__.'/GalleryFixtures.php';

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

it('saves a Gallery identity through Pages and publishes its redirect', function (): void {
    $gallery = galleryFixtureCategory();
    $section = $gallery->siteSection()->firstOrFail();
    $oldSlug = (string) $section->slug;
    $newSlug = 'revised-gallery-'.$gallery->getKey();
    $before = AdminNotification::query()->count();
    $editor = Livewire::test(SitePages::class)
        ->mountAction('editPage', ['section' => $section->getKey()])
        ->fillForm(['name' => 'Revised Gallery', 'slug' => $newSlug])
        ->callMountedAction()->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification');

    expect($section->fresh()->title)->toBe('Revised Gallery')
        ->and($section->fresh()->slug)->toBe($newSlug)
        ->and($gallery->fresh()->name)->toBe('Revised Gallery')
        ->and($gallery->fresh()->slug)->toBe($newSlug)
        ->and(AdminNotification::query()->count())->toBe($before + 1);
    $editor->callMountedAction()->assertNotDispatched('admin-header-notification');
    expect(AdminNotification::query()->count())->toBe($before + 1);

    $this->get('/'.$oldSlug)->assertNotFound();
    expect(app(PublicationService::class)->commit(auth()->user()))->not->toBeNull();
    $this->get('/'.$oldSlug)->assertRedirect('/'.$newSlug);
    $this->get('/'.$newSlug)->assertOk();
});

it('rejects a duplicate Gallery slug without persisting or notifying', function (): void {
    $gallery = galleryFixtureCategory();
    $other = galleryFixtureCategory();
    $section = $gallery->siteSection()->firstOrFail();
    $before = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();
    Livewire::test(SitePages::class)
        ->mountAction('editPage', ['section' => $section->getKey()])
        ->fillForm(['name' => 'Rejected Gallery', 'slug' => $other->slug])
        ->callMountedAction()->assertHasFormErrors(['slug'])
        ->assertNotDispatched('admin-header-notification');
    expect($section->fresh()->title)->toBe($gallery->name)
        ->and($gallery->fresh()->slug)->toBe($gallery->slug)
        ->and(AuditEvent::query()->count())->toBe($before)
        ->and(AdminNotification::query()->count())->toBe($notifications);
});

it('persists independent Gallery detail page and viewer settings through one audited action', function (): void {
    $gallery = galleryFixtureCategory();
    galleryFixtureUnavailableAnalytics();
    $service = app(GalleryEditorialService::class);
    $service->update($gallery, [
        'artwork_pages_enabled' => false, 'edge_navigation_mode' => 'disabled',
        'media_viewer_enabled' => false, 'viewer_navigation_enabled' => false,
        'viewer_navigation_cyclic' => false, 'artwork_information' => ArtworkInformation::defaults(),
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    expect(app(PublicationService::class)->commit(auth()->user()))->not->toBeNull();
    $fields = ['artwork_pages_enabled', 'edge_navigation_mode', 'media_viewer_enabled',
        'viewer_navigation_enabled', 'viewer_navigation_cyclic'];
    $committedBefore = DB::table('committed.artwork_categories')->where('id', $gallery->id)->first($fields);
    expect($committedBefore)->not->toBeNull();
    $auditBefore = AuditEvent::query()->count();
    $notificationBefore = AdminNotification::query()->count();

    $form = [
        'name' => $gallery->name, 'artwork_pages_enabled' => true,
        'edge_navigation_enabled' => true, 'edge_navigation_cyclic' => true,
        'media_viewer_enabled' => true, 'viewer_navigation_enabled' => true,
        'viewer_navigation_cyclic' => true,
        ...ArtworkInformation::formValues(ArtworkInformation::defaults()),
    ];
    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('gallerySettings')->fillForm($form)->callMountedAction()
        ->assertHasNoFormErrors()->assertDispatched('admin-header-notification');

    $saved = $gallery->fresh();
    expect(GalleryPresentation::artworkPagesEnabled($saved))->toBeTrue()
        ->and(GalleryPresentation::edgeMode($saved))->toBe('cyclic')
        ->and(GalleryPresentation::viewerEnabled($saved))->toBeTrue()
        ->and(GalleryPresentation::viewerNavigationCyclic($saved))->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($auditBefore + 1)
        ->and(AdminNotification::query()->count())->toBe($notificationBefore + 1);

    $reopened = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('gallerySettings')->assertActionDataSet($form)
        ->callMountedAction()->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($auditBefore + 1)
        ->and(AdminNotification::query()->count())->toBe($notificationBefore + 1)
        ->and(DB::table('committed.artwork_categories')->where('id', $gallery->id)->first($fields))->toEqual($committedBefore);

    // Navigation is a dependent setting of the viewer, not of Artwork pages.
    $reopened->set('mountedActions.0.data.viewer_navigation_enabled', false)
        ->callMountedAction()->assertHasNoFormErrors();
    $saved = $gallery->fresh();
    expect(GalleryPresentation::viewerNavigationEnabled($saved))->toBeFalse()
        ->and($saved->viewer_navigation_cyclic)->toBeFalse()
        ->and(GalleryPresentation::artworkPagesEnabled($saved))->toBeTrue()
        ->and(GalleryPresentation::edgeMode($saved))->toBe('cyclic')
        ->and(AuditEvent::query()->count())->toBe($auditBefore + 2);

    expect(app(PublicationService::class)->commit(auth()->user()))->not->toBeNull();
    $committed = DB::table('committed.artwork_categories')->where('id', $gallery->id)->first($fields);
    expect((bool) $committed->artwork_pages_enabled)->toBeTrue()
        ->and((bool) $committed->media_viewer_enabled)->toBeTrue()
        ->and($committed->edge_navigation_mode)->toBe('cyclic')
        ->and((bool) $committed->viewer_navigation_enabled)->toBeFalse()
        ->and((bool) $committed->viewer_navigation_cyclic)->toBeFalse();
});

it('retains authored Gallery information choices across disable and re-enable through the Settings editor', function (): void {
    $gallery = galleryFixtureCategory();
    galleryFixtureUnavailableAnalytics();
    $service = app(GalleryEditorialService::class);
    $information = ArtworkInformation::normalize([
        'enabled' => true, 'visible' => [
            'title' => false, 'date' => false, 'dimensions' => false,
            'material' => false, 'credits' => true, 'copyright' => true,
        ],
    ]);
    $service->update($gallery, ['artwork_information' => $information]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('gallerySettings')
        ->assertActionDataSet(ArtworkInformation::formValues($information));
    expect(GalleryPresentation::showArtworkInformation($gallery->fresh()))->toBeFalse()
        ->and(GalleryPresentation::showMediaCredits($gallery->fresh()))->toBeTrue()
        ->and(GalleryPresentation::showMediaCopyright($gallery->fresh()))->toBeTrue();

    $editor->set('mountedActions.0.data.info_enabled', false)->callMountedAction()->assertHasNoFormErrors();
    expect(ArtworkInformation::gallery($gallery->fresh()))->toBe([...$information, 'enabled' => false])
        ->and(GalleryPresentation::showMediaCredits($gallery->fresh()))->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before + 1);
    $editor->callMountedAction()->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');

    Livewire::test(GalleryWorkspace::class, ['gallery' => $gallery->id])
        ->mountAction('gallerySettings')
        ->assertActionDataSet(ArtworkInformation::formValues([...$information, 'enabled' => false]))
        ->set('mountedActions.0.data.info_enabled', true)->callMountedAction()->assertHasNoFormErrors();
    expect(ArtworkInformation::gallery($gallery->fresh()))->toBe($information)
        ->and(GalleryPresentation::showMediaCredits($gallery->fresh()))->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($before + 2);
});

it('rejects unsupported Gallery navigation and information configuration without mutation', function (): void {
    $gallery = galleryFixtureCategory()->fresh();
    $service = app(GalleryEditorialService::class);
    $before = $gallery->getAttributes();
    $auditBefore = AuditEvent::query()->count();
    foreach ([
        ['edge_navigation_mode' => 'wrap-automatically'],
        ['viewer_navigation_enabled' => 'invalid'],
        ['artwork_information' => ['visible' => ['nonexistent' => true]]],
    ] as $invalid) {
        expect(fn () => $service->update($gallery, $invalid))->toThrow(ValidationException::class);
    }
    expect($gallery->fresh()->getAttributes())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($auditBefore);
});
