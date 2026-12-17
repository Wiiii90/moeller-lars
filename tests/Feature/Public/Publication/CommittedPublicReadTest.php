<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Artwork\GalleryEditorialService;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\CustomPageWorkspace;
use App\Filament\Pages\GlobalSettings;
use App\Filament\Support\ArtworkEditDialog;
use App\Livewire\Admin\PublicationStateControl;
use App\Models\PublicationCheckpoint;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

require_once __DIR__.'/../../Admin/Gallery/GalleryFixtures.php';

beforeEach(function (): void {
    $this->actor = User::factory()->admin()->create();
    $this->actingAs($this->actor, 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

function committedPublicReadSetAppearance(string $end = '#C9C3C3'): void
{
    $appearance = [
        'background_mode' => 'gradient',
        'background_gradient_start' => '#555555',
        'background_gradient_end' => $end,
        'background_gradient_angle' => 2,
        'background_gradient_stops' => null,
    ];

    foreach (['public', 'committed'] as $schema) {
        DB::table($schema.'.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->update($appearance);

        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => false]);
    }
}

it('keeps anonymous Public on Committed through General autosaves and the Admin Commit action', function (): void {
    committedPublicReadSetAppearance();

    $committed = '#C9C3C3';
    $working = '#0F19FA';
    expect(app(PublicationService::class)->hasPendingChanges())->toBeFalse();

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.background_secondary_color', $committed)
        ->call('persistSurfaceColor', 'background', 'secondary', $working)
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'success')
        ->assertSet('data.background_secondary_color', $working);

    expect((string) DB::table('public.public_content_settings')
        ->where('scope', PublicContentSetting::SCOPE_GENERAL)
        ->value('background_gradient_end'))->toBe($working)
        ->and((string) DB::table('committed.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->value('background_gradient_end'))->toBe($committed)
        ->and((string) PublicContentSetting::general()->getAttribute('background_gradient_end'))->toBe($working)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeTrue();

    Auth::guard('web')->logout();
    $this->get('/')
        ->assertOk()
        ->assertSee($committed, false)
        ->assertDontSee($working, false);
    $this->get('/preview')->assertNotFound();

    $this->actingAs($this->actor, 'web');
    $this->get('/preview')
        ->assertOk()
        ->assertSee($working, false)
        ->assertDontSee($committed, false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

    $nextWorking = '#123ABC';
    Livewire::test(GlobalSettings::class)
        ->assertSet('data.background_secondary_color', $working)
        ->call('persistSurfaceColor', 'background', 'secondary', $nextWorking)
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'success')
        ->assertSet('data.background_secondary_color', $nextWorking);

    $this->get('/preview')->assertOk()
        ->assertSee($nextWorking, false)
        ->assertDontSee($working, false)
        ->assertDontSee($committed, false);

    Auth::guard('web')->logout();
    $this->get('/')
        ->assertOk()
        ->assertSee($committed, false)
        ->assertDontSee($working, false)
        ->assertDontSee($nextWorking, false);

    $this->actingAs($this->actor, 'web');
    $beforeCommit = PublicationCheckpoint::query()->count();
    Livewire::test(PublicationStateControl::class)
        ->call('commitPublication')
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'success');

    expect(PublicationCheckpoint::query()->count())->toBe($beforeCommit + 1)
        ->and(app(PublicationService::class)->hasPendingChanges())->toBeFalse()
        ->and((string) DB::table('committed.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->value('background_gradient_end'))->toBe($nextWorking);

    Auth::guard('web')->logout();
    $this->get('/')
        ->assertOk()
        ->assertSee($nextWorking, false)
        ->assertDontSee($working, false)
        ->assertDontSee($committed, false);
});

it('publishes the artist title independently of navigation', function (): void {
    committedPublicReadSetAppearance();

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_name_visible' => true,
        'header_name_text' => 'Atelier Neue',
        'header_name_position' => 'outside',
    ]);

    $this->get('/preview')->assertOk()->assertSee('Atelier Neue');
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertDontSee('Atelier Neue');

    $this->actingAs($this->actor, 'web');
    app(PublicationService::class)->commit($this->actor, 'Publish artist title');
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertSee('Atelier Neue');

    $this->actingAs($this->actor, 'web');
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_name_visible' => false,
    ]);
    $this->get('/preview')->assertOk()->assertDontSee('Atelier Neue')->assertSee('data-site-navigation');
    app(PublicationService::class)->commit($this->actor, 'Hide artist title');

    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertDontSee('Atelier Neue')->assertSee('data-site-navigation');
});

it('publishes a Gallery parent as a page even when it has child navigation', function (): void {
    committedPublicReadSetAppearance();
    $parent = galleryFixtureCategory();
    $child = galleryFixtureCategory();
    $parentSection = SiteSection::query()->where('artwork_category_id', $parent->getKey())->firstOrFail();
    $childSection = SiteSection::query()->where('artwork_category_id', $child->getKey())->firstOrFail();
    app(SiteSectionEditorialService::class)->updatePlacement(
        $childSection, 'published', (int) $parentSection->getKey(),
    );

    $this->get('/preview/'.$parent->slug)->assertOk();
    app(PublicationService::class)->commit($this->actor, 'Publish nested Gallery');
    Auth::guard('web')->logout();
    $this->get('/'.$parent->slug)->assertOk();
    $this->get('/'.$child->slug)->assertOk();
});

it('publishes the date-free Exhibition Vernissage independently of its dates and preserves the previous public value until Commit', function (): void {
    committedPublicReadSetAppearance();
    PublicContentSetting::general()->update(['time_format' => '24', 'time_zone' => 'Europe/Berlin']);
    $sections = app(SiteSectionEditorialService::class);
    $section = $sections->createJournal(
        'Opening publication journal', 'opening-publication-journal', JournalTemplate::Exhibitions->value,
    );
    $sections->updatePlacement($section, 'published', null);
    $service = app(ExhibitionEditorialService::class);
    $entry = $service->publish($service->createDraft([
        'site_section_id' => $section->id,
        'title' => 'Opening publication exhibition',
        'starts_on' => '2027-06',
        'vernissage_at' => '18:30',
    ]));
    $publication = app(PublicationService::class);
    expect($publication->commit($this->actor, 'Publish date-free opening'))->not->toBeNull();

    $public = route('site.section', ['section' => $section->slug]);
    $preview = route('preview.site.section', ['section' => $section->slug]);
    Auth::guard('web')->logout();
    $this->get($public)->assertOk()->assertSee('Opening publication exhibition')
        ->assertSeeInOrder(['Vernissage', '18:30']);

    $this->actingAs($this->actor, 'web');
    $entry = $service->update($entry->fresh(), ['title' => $entry->title, 'vernissage_at' => '09:15']);
    $this->get($preview)->assertOk()->assertSeeInOrder(['Vernissage', '09:15'])->assertDontSee('18:30');
    Auth::guard('web')->logout();
    $this->get($public)->assertOk()->assertSeeInOrder(['Vernissage', '18:30'])->assertDontSee('09:15');

    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Publish changed opening'))->not->toBeNull();
    $entry = $service->update($entry->fresh(), ['title' => $entry->title, 'vernissage_at' => null]);
    $this->get($preview)->assertOk()->assertSee('Opening publication exhibition')->assertDontSee('Vernissage');
    Auth::guard('web')->logout();
    $this->get($public)->assertOk()->assertSeeInOrder(['Vernissage', '09:15']);

    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Remove opening'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($public)->assertOk()->assertSee('Opening publication exhibition')->assertDontSee('Vernissage');
    expect(DB::table('committed.exhibitions')->where('id', $entry->id)->value('starts_on'))->toBe('2027-06')
        ->and(DB::table('committed.exhibitions')->where('id', $entry->id)->value('vernissage_at'))->toBeNull();
});

it('keeps hidden Artwork descriptions out of Public and Preview until explicitly re-enabled and committed', function (): void {
    Storage::fake('publication-artwork-description');
    config(['media.disk' => 'publication-artwork-description']);
    foreach (['public', 'committed'] as $schema) {
        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => false]);
    }

    $body = '<p>Private authored description about a studio work.</p>';
    $gallery = galleryFixtureCategory();
    $artwork = galleryFixtureArtwork($gallery, [
        'state' => 'published',
        'position' => 10,
        'description' => $body,
        'description_enabled' => true,
    ]);
    $asset = galleryFixtureAsset();
    Storage::disk(config('media.disk'))->put((string) $asset->storage_key, 'synthetic original');
    galleryFixturePrimary($artwork, $asset);
    testStoredImageThumbnail($asset);

    $publication = app(PublicationService::class);
    expect($publication->commit($this->actor, 'Publish Artwork description'))->not->toBeNull();
    $url = '/artworks/'.$artwork->slug;
    Auth::guard('web')->logout();
    $this->get($url)->assertOk()->assertSee('Private authored description about a studio work.');

    // An editor can hide a narrative without erasing its authored Rich Text.
    $this->actingAs($this->actor, 'web');
    $dialog = app(ArtworkEditDialog::class);
    $form = $dialog->fill($artwork->fresh());
    $form['description_enabled'] = false;
    expect($dialog->save($artwork->fresh(), $form))->toBeTrue()
        ->and($artwork->fresh()->description)->toBe($body)
        ->and($artwork->fresh()->description_enabled)->toBeFalse()
        ->and((bool) DB::table('committed.artworks')->where('id', $artwork->id)->value('description_enabled'))->toBeTrue();

    $this->get('/preview'.$url)->assertOk()->assertDontSee('Private authored description about a studio work.');
    Auth::guard('web')->logout();
    $this->get($url)->assertOk()->assertSee('Private authored description about a studio work.');

    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Hide Artwork description'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($url)->assertOk()->assertDontSee('Private authored description about a studio work.');

    $this->actingAs($this->actor, 'web');
    $form['description_enabled'] = true;
    expect($dialog->save($artwork->fresh(), $form))->toBeTrue()
        ->and($artwork->fresh()->description)->toBe($body);
    $this->get('/preview'.$url)->assertOk()->assertSee('Private authored description about a studio work.');
    Auth::guard('web')->logout();
    $this->get($url)->assertOk()->assertDontSee('Private authored description about a studio work.');
    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Restore Artwork description'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($url)->assertOk()->assertSee('Private authored description about a studio work.');
});

it('publishes independent Gallery detail page and viewer policies without affecting another Gallery', function (): void {
    Storage::fake('publication-gallery-test');
    config(['media.disk' => 'publication-gallery-test']);
    committedPublicReadSetAppearance();
    $service = app(GalleryEditorialService::class);
    $first = galleryFixtureCategory();
    $second = galleryFixtureCategory();
    $entries = [];
    foreach ([$first, $second] as $gallery) {
        $service->update($gallery, ['artwork_pages_enabled' => true, 'media_viewer_enabled' => true,
            'viewer_navigation_enabled' => true, 'viewer_navigation_cyclic' => false]);
        $artwork = galleryFixtureArtwork($gallery, ['state' => 'published', 'position' => 10]);
        $asset = galleryFixtureAsset();
        Storage::disk(config('media.disk'))->put((string) $asset->storage_key, 'synthetic original');
        galleryFixturePrimary($artwork, $asset);
        testStoredImageThumbnail($asset);
        $entries[] = $artwork;
    }
    [$artworkA, $artworkB] = $entries;
    $urlA = '/artworks/'.$artworkA->slug;
    $urlB = '/artworks/'.$artworkB->slug;
    $publication = app(PublicationService::class);
    expect($publication->commit($this->actor, 'Publish Gallery baseline'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($urlA)->assertOk();
    $this->get($urlB)->assertOk();

    $this->actingAs($this->actor, 'web');
    $service->update($first, ['artwork_pages_enabled' => false]);
    $this->get('/preview'.$urlA)->assertRedirect('/preview/'.$first->slug);
    $this->get('/preview/'.$first->slug)->assertOk()
        ->assertSee('data-artwork-viewer-trigger', false)->assertSee('data-viewer-page=""', false);
    $this->get('/preview'.$urlB)->assertOk();
    Auth::guard('web')->logout();
    $this->get($urlA)->assertOk();
    $this->get($urlB)->assertOk();

    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Disable Artwork detail pages'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($urlA)->assertRedirect('/'.$first->slug);
    $this->get('/'.$first->slug)->assertOk()->assertSee('data-artwork-viewer-trigger', false);
    $this->get($urlB)->assertOk();

    $this->actingAs($this->actor, 'web');
    $service->update($first, ['artwork_pages_enabled' => true, 'media_viewer_enabled' => false]);
    $this->get('/preview'.$urlA)->assertOk()->assertDontSee('data-artwork-viewer-trigger', false);
    $this->get('/preview'.$urlB)->assertOk()->assertSee('data-artwork-viewer-trigger', false);
    expect($publication->commit($this->actor, 'Re-enable detail pages without viewer'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get($urlA)->assertOk()->assertDontSee('data-artwork-viewer-trigger', false);
    $this->get($urlB)->assertOk()->assertSee('data-artwork-viewer-trigger', false);
});

it('renders Home through the shared Custom Page editor and applies the public site gate only after Commit', function (): void {
    committedPublicReadSetAppearance();
    $service = app(SiteSectionEditorialService::class);
    $home = SiteSection::query()->where('is_home', true)->firstOrFail();
    $home = $service->convertType($home, SiteSectionType::CustomPage->value);
    $settings = $home->customPageSetting()->firstOrFail();
    $settings->update(['blocks' => [
        ['type' => 'text', 'name' => 'Announcement', 'published' => true, 'body' => '<p>Initial announcement</p>'],
        ['type' => 'text', 'name' => 'Private note', 'published' => false, 'body' => '<p>Unpublished private note</p>'],
    ]]);
    $other = $service->createCustomPage('Other public page', 'other-public-page');
    $other->customPageSetting()->firstOrFail()->update(['blocks' => [
        ['type' => 'text', 'name' => 'Other content', 'published' => true, 'body' => '<p>Other page content</p>'],
    ]]);
    $service->updatePlacement($other, 'published', null);
    $publication = app(PublicationService::class);
    expect($publication->commit($this->actor, 'Publish Custom Home'))->not->toBeNull();

    Livewire::test(CustomPageWorkspace::class, ['section' => $home->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text'])
        ->set('mountedActions.0.data.body', '<p>Updated construction announcement</p>')
        ->callMountedAction()->assertHasNoFormErrors();
    $service->updateHomePublicSiteGate($home, true);
    $this->get('/preview')->assertOk()->assertSee('Updated construction announcement')->assertDontSee('Unpublished private note');
    $this->get('/preview/other-public-page')->assertOk()->assertSee('Other page content');
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertSee('Initial announcement')->assertDontSee('Updated construction announcement');
    $this->get('/other-public-page')->assertOk()->assertSee('Other page content');

    $this->actingAs($this->actor, 'web');
    expect($publication->commit($this->actor, 'Enable public gate'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertSee('Updated construction announcement')->assertDontSee('Unpublished private note');
    $this->get('/other-public-page')->assertRedirect(route('home'));

    $this->actingAs($this->actor, 'web');
    expect($service->updateHomePublicSiteGate($home, false))->toBeTrue();
    expect($publication->commit($this->actor, 'Reopen public site'))->not->toBeNull();
    Auth::guard('web')->logout();
    $this->get('/other-public-page')->assertOk()->assertSee('Other page content');
});
