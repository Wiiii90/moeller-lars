<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Filament\Pages\JournalWorkspace;
use App\Filament\Support\RichTextEditorPlugin;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\Exhibition;
use App\Models\ExhibitionOrganizerPreset;
use App\Models\ExhibitionVenuePreset;
use App\Models\JournalEntryMedia;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\User;
use Carbon\Carbon;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

it('keeps independently authored Exhibition venue details and recorded Vernissage through the shared editor', function (): void {
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Exhibition editorial Journal', 'exhibition-editorial-journal', JournalTemplate::Exhibitions->value,
    );
    $entry = app(ExhibitionEditorialService::class)->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Johannes der Täufer',
        'slug' => 'johannes-der-taeufer',
        'organizer' => 'Barfuss Galerie & Freundeskreis',
        'venue' => 'Simon-Petrus-Kirche',
        'override_details_enabled' => true,
        'location_text' => 'Harksheider Straße 12',
        'postal_code' => '22844',
        'city' => 'Norderstedt',
        'country' => 'Deutschland',
        'starts_on' => '2027-05-01',
        'ends_on' => '2027-06-01',
        'vernissage_at' => '2027-05-01 18:00:00',
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    // Select an existing directory entry: this case measures the Exhibition edit,
    // not the separate audited creation of a reusable Organizer.
    ExhibitionOrganizerPreset::query()->create(['name' => 'Galerie XY']);
    $initialAudits = AuditEvent::query()->count();
    $initialNotifications = AdminNotification::query()->count();

    expect($entry->summaryAttribution())->toBe('Barfuss Galerie & Freundeskreis')
        ->and($entry->mapLocationLabel())->toContain('Simon-Petrus-Kirche')
        ->and($entry->streetAddress())->toBe('Harksheider Straße 12');

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->assertSet('mountedActions.0.data.organizer', 'Barfuss Galerie & Freundeskreis')
        ->assertSet('mountedActions.0.data.venue', 'Simon-Petrus-Kirche')
        ->set('mountedActions.0.data.organizer', 'Galerie XY')
        ->call('callMountedAction')
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification');

    expect($entry->fresh()->getAttribute('organizer'))->toBe('Galerie XY')
        ->and($entry->fresh()->getAttribute('venue'))->toBe('Simon-Petrus-Kirche')
        ->and($entry->fresh()->shouldShowPublicVernissage())->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($initialAudits + 1)
        ->and(AdminNotification::query()->count())->toBe($initialNotifications + 1);
});

it('persists venue-first address snapshots with organizer fallback, independent website selection and explicit overrides', function (): void {
    ExhibitionOrganizerPreset::query()->create([
        'name' => 'Organizer with office',
        'street' => 'Office Street 8',
        'postal_code' => '20095',
        'city' => 'Hamburg',
        'country' => 'Germany',
        'website' => 'https://organizer.example.org',
    ]);
    ExhibitionVenuePreset::query()->create([
        'name' => 'Venue without address',
        'website' => 'https://venue.example.org',
    ]);
    ExhibitionVenuePreset::query()->create([
        'name' => 'Venue with partial address',
        'city' => 'Bremen',
    ]);
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Directory details journal', 'directory-details-journal', JournalTemplate::Exhibitions->value,
    );
    $service = app(ExhibitionEditorialService::class);
    $entry = $service->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Directory details exhibition',
        'organizer' => 'Organizer with office',
        'venue' => 'Venue without address',
    ]);

    // The address is one source, while the website independently prefers Venue.
    expect([
        $entry->location_text, $entry->postal_code, $entry->city, $entry->country, $entry->external_url,
    ])->toBe([
        'Office Street 8', '20095', 'Hamburg', 'Germany', 'https://venue.example.org',
    ]);

    $entry = $service->update($entry, [
        'title' => $entry->title,
        'venue' => 'Venue with partial address',
    ]);
    // Do not fill missing fields of a partial Venue address from Organizer.
    expect([
        $entry->location_text, $entry->postal_code, $entry->city, $entry->country, $entry->external_url,
    ])->toBe([
        null, null, 'Bremen', null, 'https://organizer.example.org',
    ]);

    $entry = $service->update($entry, [
        'title' => $entry->title,
        'override_details_enabled' => true,
        'location_text' => 'Artist-specified location',
        'city' => 'Berlin',
        'external_url' => 'https://artist.example.org',
        'show_city' => false,
    ]);
    expect($entry->override_details_enabled)->toBeTrue()
        ->and($entry->location_text)->toBe('Artist-specified location')
        ->and($entry->city)->toBe('Berlin')
        ->and($entry->external_url)->toBe('https://artist.example.org')
        ->and($entry->show_city)->toBeFalse();

    $entry = $service->update($entry, [
        'title' => $entry->title,
        'override_details_enabled' => false,
    ]);
    expect($entry->override_details_enabled)->toBeFalse()
        ->and($entry->location_text)->toBeNull()
        ->and($entry->postal_code)->toBeNull()
        ->and($entry->city)->toBe('Bremen')
        ->and($entry->country)->toBeNull()
        ->and($entry->external_url)->toBe('https://organizer.example.org')
        ->and($entry->show_city)->toBeTrue();

    $audits = AuditEvent::query()->count();
    $service->update($entry, ['title' => $entry->title]);
    expect(AuditEvent::query()->count())->toBe($audits);
});

it('round-trips formatted Exhibition descriptions through the actual mounted Journal editor', function (): void {
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Exhibition rich description', 'exhibition-rich-description', JournalTemplate::Exhibitions->value,
    );
    $entry = app(ExhibitionEditorialService::class)->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'A synthetic exhibition',
        'slug' => 'synthetic-rich-exhibition',
    ]);
    $body = '<p data-artist-line-spacing="1.15"><a href="https://example.org/exhibition">Exhibition information</a></p>'
        .'<table><tbody><tr><th>Venue</th></tr><tr><td>Gallery</td></tr></tbody></table>';

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->set('mountedActions.0.data.description_enabled', true)
        ->set('mountedActions.0.data.description', $body)
        ->callMountedAction()->assertHasNoFormErrors();

    expect($entry->fresh()->description)->toBe($body);
    $reopened = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()]);
    $rendered = RichContentRenderer::make(
        $reopened->get('mountedActions.0.data.description'),
    )->plugins([RichTextEditorPlugin::make()])->toHtml();
    expect($rendered)->toContain('data-artist-line-spacing="1.15"', 'href="https://example.org/exhibition"', '<td>Gallery</td>');
});

it('shows Exhibition Gallery video controls only when the selected Storage media is video', function (): void {
    $undoRepeaterFake = Repeater::fake();

    try {
        $section = app(SiteSectionEditorialService::class)->createJournal(
            'Gallery video controls', 'gallery-video-controls', JournalTemplate::Exhibitions->value,
        );
        $image = MediaAsset::query()->create([
            'storage_key' => 'originals/gallery-control-photo.jpg',
            'original_filename' => 'gallery-control-photo.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 4,
            'sha256' => hash('sha256', 'gallery-control-photo'),
            'state' => 'available',
        ]);
        $video = MediaAsset::query()->create([
            'storage_key' => 'originals/gallery-control-motion.mp4',
            'original_filename' => 'gallery-control-motion.mp4',
            'mime_type' => 'video/mp4',
            'byte_size' => 4,
            'sha256' => hash('sha256', 'gallery-control-motion'),
            'state' => 'available',
        ]);

        $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
            ->mountAction('addExhibition')
            ->set('mountedActions.0.data.gallery_enabled', true)
            ->set('mountedActions.0.data.gallery_images', [[
                'media_asset_id' => $image->getKey(),
                'video_controls_enabled' => true,
            ]]);
        $editor->assertFormFieldHidden('gallery_images.0.video_controls_enabled');

        $editor->set('mountedActions.0.data.gallery_images', [[
            'media_asset_id' => $video->getKey(),
            'video_controls_enabled' => true,
        ]])->assertFormFieldVisible('gallery_images.0.video_controls_enabled');

        $editor->set('mountedActions.0.data.gallery_images', [[
            'media_asset_id' => $image->getKey(),
            'video_controls_enabled' => true,
        ]])->assertFormFieldHidden('gallery_images.0.video_controls_enabled');
    } finally {
        $undoRepeaterFake();
    }
});

it('round-trips an independent time-only Vernissage in the mounted editor with no-op and invalid-input protection', function (): void {
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Clock opening journal', 'clock-opening-journal', JournalTemplate::Exhibitions->value,
    );
    $entry = app(ExhibitionEditorialService::class)->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Opening without date',
        'starts_on' => '2027-06',
        'vernissage_at' => '18:30',
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $audits = AuditEvent::query()->count();

    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->assertSet('mountedActions.0.data.vernissage_at', '18:30')
        ->assertSet('mountedActions.0.data.starts_on', '2027-06');
    $editor->callMountedAction()->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');
    expect($entry->fresh()->vernissage_at)->toBe('18:30')
        ->and(AuditEvent::query()->count())->toBe($audits);

    $editor->set('mountedActions.0.data.vernissage_at', '09:15')
        ->callMountedAction()->assertHasNoFormErrors();
    expect($entry->fresh()->vernissage_at)->toBe('09:15')
        ->and($entry->fresh()->starts_on)->toBe('2027-06')
        ->and(AuditEvent::query()->count())->toBe($audits + 1);

    $reopened = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->assertSet('mountedActions.0.data.vernissage_at', '09:15');
    $reopened->set('mountedActions.0.data.vernissage_at', '24:00')
        ->callMountedAction()->assertHasFormErrors(['vernissage_at']);
    expect($entry->fresh()->vernissage_at)->toBe('09:15')
        ->and(AuditEvent::query()->count())->toBe($audits + 1);
});

it('autosaves precise and partial Exhibition dates in the shared editor without manufacturing day values', function (): void {
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Date precision journal', 'date-precision-journal', JournalTemplate::Exhibitions->value,
    );
    $entry = app(ExhibitionEditorialService::class)->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Dated exhibition',
        'slug' => 'dated-exhibition',
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $audits = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();

    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->set('mountedActions.0.data.starts_on', '2027-06')
        ->set('mountedActions.0.data.ends_on', '2027-08')
        ->callMountedAction()->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.name', 'editExhibition');

    expect($entry->fresh()->starts_on)->toBe('2027-06')
        ->and($entry->fresh()->ends_on)->toBe('2027-08')
        ->and(AuditEvent::query()->count())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);
    $reopened = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->assertActionDataSet(['starts_on' => '2027-06', 'ends_on' => '2027-08']);
    $reopened->callMountedAction()->assertHasNoFormErrors()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $reopened->set('mountedActions.0.data.starts_on', '2027-06-17')
        ->set('mountedActions.0.data.ends_on', null)
        ->callMountedAction()->assertHasNoFormErrors();
    expect($entry->fresh()->starts_on)->toBe('2027-06-17')
        ->and($entry->fresh()->ends_on)->toBeNull();
});

it('rejects invalid or backwards Exhibition partial dates atomically in the mounted form', function (
    string $start,
    ?string $end,
    string $field,
): void {
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Invalid date journal', 'invalid-date-journal', JournalTemplate::Exhibitions->value,
    );
    $entry = app(ExhibitionEditorialService::class)->createDraft([
        'site_section_id' => $section->getKey(),
        'title' => 'Protected exhibition',
        'slug' => 'protected-exhibition',
        'starts_on' => '2027-07',
        'ends_on' => '2027-08',
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = $entry->fresh()->getAttributes();
    $audits = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();

    Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editExhibition', ['exhibition' => $entry->getKey()])
        ->set('mountedActions.0.data.title', 'Rejected edit')
        ->set('mountedActions.0.data.starts_on', $start)
        ->set('mountedActions.0.data.ends_on', $end)
        ->callMountedAction()->assertHasFormErrors([$field])
        ->assertDispatched('admin-header-notification', static fn (string $event, array $payload): bool => ($payload['notification']['status'] ?? null) === 'danger');

    expect($entry->fresh()->getAttributes())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1)
        ->and(AdminNotification::query()->latest('id')->value('status'))->toBe('danger');
})->with([
    'invalid calendar day' => ['2027-02-29', null, 'starts_on'],
    'backwards month range' => ['2027-07', '2027-05', 'ends_on'],
    'end without start' => ['', '2027-06', 'ends_on'],
    'noncanonical month' => ['2027-00', null, 'starts_on'],
]);

it('filters Exhibition timing using the exact same partial-date certainty as the displayed entry', function (): void {
    Carbon::setTestNow('2027-06-12 12:00:00');
    try {
        $section = app(SiteSectionEditorialService::class)->createJournal(
            'Timing precision', 'timing-precision', JournalTemplate::Exhibitions->value,
        );
        foreach ([
            ['Year only', '2027', null, 'unknown'],
            ['Month only', '2027-06', null, 'unknown'],
            ['Undated', null, null, 'unknown'],
            ['Exact current', '2027-06-11', '2027-06-13', 'current'],
            ['Future month', '2027-07', null, 'upcoming'],
            ['Past month', '2027-05', null, 'past'],
        ] as $i => [$title, $start, $end, $expected]) {
            Exhibition::query()->create([
                'site_section_id' => $section->getKey(),
                'title' => $title,
                'slug' => 'timing-'.($i + 1),
                'state' => 'draft',
                'position' => $i + 1,
                'starts_on' => $start,
                'ends_on' => $end,
            ]);
        }

        $page = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()]);
        foreach ([
            'unknown' => ['Month only', 'Year only', 'Undated'],
            'current' => ['Exact current'],
            'upcoming' => ['Future month'],
            'past' => ['Past month'],
        ] as $filter => $titles) {
            $page->set('timingFilter', $filter)->assertHasNoErrors();
            $rows = $page->get('exhibitions');
            expect(array_column($rows, 'title'))->toBe($titles);
            foreach ($rows as $row) {
                expect($row['timing'])->toBe($filter);
            }
        }
        $page->set('timingFilter', 'any')->assertHasNoErrors();
        expect($page->get('total'))->toBe(6);
    } finally {
        Carbon::setTestNow();
    }
});

it('previews unsaved new Exhibition details without creating entries or directory records and submits only the current draft', function (): void {
    app(AdminAutoPublishPreferences::class)->update('journal', true);
    PublicContentSetting::general()->update(['time_format' => '24']);
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Stage opening journal', 'stage-opening-journal', JournalTemplate::Exhibitions->value,
    );
    app(AdminActivityNotificationContext::class)->discard();
    $audits = AuditEvent::query()->count();

    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->set('newJournalFormData.title', 'Discarded stage opening')
        ->set('newJournalFormData.starts_on', '2027-06')
        ->set('newJournalFormData.vernissage_at', '18:30')
        ->set('newJournalFormData.organizer', 'Unsubmitted directory name');
    $url = route('preview.journal.staged-entry', [
        'section' => $section->id, 'token' => $editor->instance()->getId(),
    ]);
    $this->get($url)->assertOk()
        ->assertSee('Discarded stage opening')
        ->assertSeeInOrder(['Vernissage', '18:30'])
        ->assertSee('Unsubmitted directory name');
    expect(Exhibition::query()->where('site_section_id', $section->id)->count())->toBe(0)
        ->and(ExhibitionOrganizerPreset::query()->where('name', 'Unsubmitted directory name')->exists())->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($audits);

    $editor->call('discardNewJournalEntry');
    expect(blank($editor->get('newJournalFormData.vernissage_at')))->toBeTrue();
    $this->get($url)->assertOk()->assertDontSee('Discarded stage opening')->assertDontSee('Unsubmitted directory name');
    expect(AuditEvent::query()->count())->toBe($audits);

    $editor->set('newJournalFormData.title', 'Submitted stage opening')
        ->set('newJournalFormData.starts_on', '2027-07')
        ->set('newJournalFormData.vernissage_at', '09:15')
        ->set('newJournalFormData.organizer', 'Submitted directory name')
        ->call('submitNewJournalEntry')->assertHasNoErrors();

    $entry = Exhibition::query()->where('site_section_id', $section->id)->sole();
    expect($entry->title)->toBe('Submitted stage opening')
        ->and($entry->starts_on)->toBe('2027-07')
        ->and($entry->vernissage_at)->toBe('09:15')
        ->and($entry->state)->toBe('published')
        ->and(ExhibitionOrganizerPreset::query()->where('name', 'Submitted directory name')->count())->toBe(1)
        ->and(ExhibitionOrganizerPreset::query()->where('name', 'Unsubmitted directory name')->exists())->toBeFalse();
});

it('previews and discards Selected Exhibition changes without persisting them, then saves an explicit clear and visibility override', function (): void {
    PublicContentSetting::general()->update(['time_format' => '24']);
    $section = app(SiteSectionEditorialService::class)->createJournal(
        'Selected opening journal', 'selected-opening-journal', JournalTemplate::Exhibitions->value,
    );
    $service = app(ExhibitionEditorialService::class);
    $entry = $service->publish($service->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Selected stage opening',
        'starts_on' => '2027-06',
        'vernissage_at' => '18:30',
        'override_details_enabled' => true,
        'city' => 'Visible stage town',
        'country' => 'Germany',
    ]));
    app(AdminActivityNotificationContext::class)->discard();
    $audits = AuditEvent::query()->count();

    $editor = Livewire::test(JournalWorkspace::class, ['section' => $section->id])
        ->call('toggleExhibitionSelection', $entry->id)
        ->assertSet('selectedJournalEntryId', $entry->id)
        ->assertSet('selectedJournalFormData.vernissage_at', '18:30')
        ->set('selectedJournalFormData.vernissage_at', null)
        ->set('selectedJournalFormData.hide_city', true);
    $url = route('preview.journal.staged-entry', [
        'section' => $section->id, 'token' => $editor->instance()->getId(),
    ]);
    $this->get($url)->assertOk()->assertSee('Selected stage opening')
        ->assertDontSee('18:30')->assertDontSee('Visible stage town');
    expect($entry->fresh()->vernissage_at)->toBe('18:30')
        ->and($entry->fresh()->show_city)->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($audits);

    $editor->call('discardSelectedJournalEdit')
        ->assertSet('selectedJournalFormData.vernissage_at', '18:30')
        ->assertSet('selectedJournalFormData.hide_city', false);
    $this->get($url)->assertOk()->assertSeeInOrder(['Vernissage', '18:30'])->assertSee('Visible stage town');

    $editor->set('selectedJournalFormData.vernissage_at', null)
        ->set('selectedJournalFormData.hide_city', true)
        ->call('submitSelectedJournalEdit')->assertHasNoErrors();
    $entry->refresh();
    expect($entry->vernissage_at)->toBeNull()
        ->and($entry->starts_on)->toBe('2027-06')
        ->and($entry->city)->toBe('Visible stage town')
        ->and($entry->show_city)->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($audits + 1);
    $editor->call('submitSelectedJournalEdit')->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($audits + 1);
});

it('paginates canonical Exhibition chronology and preserves cover and summary projection', function (): void {
    Carbon::setTestNow('2027-06-12 12:00:00');
    Storage::fake(config('media.disk'));
    try {
        $section = app(SiteSectionEditorialService::class)->createJournal(
            'Paginated exhibitions', 'paginated-exhibitions', JournalTemplate::Exhibitions->value,
        );
        $ids = [];
        // Equal dates retain ascending saved IDs regardless of position.
        foreach (range(1, 26) as $index) {
            $entry = Exhibition::query()->create([
                'site_section_id' => $section->getKey(),
                'title' => 'Exhibition '.$index,
                'slug' => 'paginated-exhibition-'.$index,
                'state' => 'draft',
                'starts_on' => '2027-07',
                'organizer' => 'Hidden organizer',
                'venue' => 'Visible venue',
                'show_organizer' => false,
                'show_venue' => true,
            ]);
            $ids[] = (int) $entry->getKey();
        }

        $asset = MediaAsset::query()->create([
            'storage_key' => 'originals/paginated-cover.jpg',
            'original_filename' => 'paginated-cover.jpg',
            'mime_type' => 'image/jpeg',
            'byte_size' => 4,
            'sha256' => hash('sha256', 'paginated-cover-original'),
            'state' => 'available', 'alt_text' => 'Paginated cover',
        ]);
        $variant = testStoredImageThumbnail($asset);
        JournalEntryMedia::query()->create([
            'exhibition_id' => $ids[25],
            'media_asset_id' => $asset->getKey(),
            'role' => JournalEntryMedia::ROLE_COVER,
            'position' => 0,
        ]);

        $page = Livewire::test(JournalWorkspace::class, ['section' => $section->getKey()])
            ->set('pageSize', 25)
            ->set('timingFilter', 'upcoming')
            ->assertSet('total', 26)
            ->assertSet('pages', 2);
        expect(array_column($page->get('exhibitions'), 'id'))->toBe(array_slice($ids, 0, 25));

        $page->call('nextPage')->assertSet('page', 2);
        $rows = array_values($page->get('exhibitions'));
        expect(array_column($rows, 'id'))->toBe([$ids[25]])
            ->and($rows[0]['location'])->toBe('Visible venue')
            ->and($rows[0]['thumbnail_url'])->toBe(route('admin.media.variant', $variant))
            ->and($rows[0]['timing'])->toBe('upcoming');

        $page->set('search', 'not present')->assertSet('total', 0)->assertSet('page', 1)->assertSet('pages', 1);
        expect($page->get('exhibitions'))->toBe([]);
    } finally {
        Carbon::setTestNow();
    }
});
