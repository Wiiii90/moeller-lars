<?php

use App\Domain\Content\PublicNavigationService;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\SitePages;
use App\Filament\Support\SiteNavigation;
use App\Models\SiteSection;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

function navigationLabels(): array
{
    return array_map(
        static fn ($item): string => $item->getLabel(),
        app(SiteNavigation::class)->items(),
    );
}

it('refreshes the existing Sidebar and reorders its data after Pages moves', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $editor = app(SiteSectionEditorialService::class);
    $first = $editor->createCustomPage('First Sidebar Page', 'first-sidebar-page');
    $second = $editor->createCustomPage('Second Sidebar Page', 'second-sidebar-page');
    $editor->updatePlacement($first, 'published', null);
    $editor->updatePlacement($second, 'published', null);

    $before = navigationLabels();
    expect($before)->toContain('First Sidebar Page', 'Second Sidebar Page');
    expect(array_search('First Sidebar Page', $before, true))
        ->toBeLessThan(array_search('Second Sidebar Page', $before, true));

    Livewire::test(SitePages::class)
        ->call('moveSection', (int) $second->getKey(), 'up')
        ->assertDispatched('refresh-sidebar');

    $after = navigationLabels();
    expect(array_search('Second Sidebar Page', $after, true))
        ->toBeLessThan(array_search('First Sidebar Page', $after, true));

    $public = app(PublicNavigationService::class)->items()->pluck('label')->all();
    expect($public)->toContain('First Sidebar Page', 'Second Sidebar Page');
    expect(array_search('Second Sidebar Page', $public, true))
        ->toBeLessThan(array_search('First Sidebar Page', $public, true));
});

it('keeps unpublished pages in the editorial Sidebar while the public navigation tracks publication', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $page = app(SiteSectionEditorialService::class)->createCustomPage('Navigation Visibility Target', 'navigation-visibility-target');

    expect(navigationLabels())->toContain('Navigation Visibility Target');
    expect(app(PublicNavigationService::class)->items()->pluck('label')->all())->not->toContain('Navigation Visibility Target');

    $component = Livewire::test(SitePages::class);
    $component->call('toggleSectionState', (int) $page->getKey())
        ->assertDispatched('refresh-sidebar');

    expect($page->fresh()->state)->toBe('published')
        ->and(navigationLabels())->toContain('Navigation Visibility Target')
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->toContain('Navigation Visibility Target');

    $component->call('toggleSectionState', (int) $page->getKey())
        ->assertDispatched('refresh-sidebar');

    expect($page->fresh()->state)->toBe('hidden')
        ->and(navigationLabels())->toContain('Navigation Visibility Target')
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->not->toContain('Navigation Visibility Target');
});

it('keeps the protected Home editor accessible while its public-menu visibility changes through Pages', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $home = SiteSection::query()->where('is_home', true)->sole();
    $homeLabel = (string) ($home->navigation_label ?: $home->title);
    app(SiteSectionEditorialService::class)->updateHomeNavigationVisibility($home, true);

    expect(navigationLabels())->toContain($homeLabel)
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->toContain($homeLabel);

    $component = Livewire::test(SitePages::class)
        ->mountAction('editPage', ['section' => $home->getKey()])
        ->assertActionDataSet(['show_in_navigation' => true])
        ->set('mountedActions.0.data.show_in_navigation', false)
        ->assertDispatched('refresh-sidebar')
        ->assertHasNoFormErrors();

    expect($home->fresh()->show_in_navigation)->toBeFalse()
        ->and(navigationLabels())->toContain($homeLabel)
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->not->toContain($homeLabel);

    $component->set('mountedActions.0.data.show_in_navigation', true)
        ->assertDispatched('refresh-sidebar')
        ->assertHasNoFormErrors();
    $fresh = $home->fresh();
    expect($fresh->show_in_navigation)->toBeTrue()
        ->and($fresh->isHome())->toBeTrue()
        ->and($fresh->slug)->toBeNull()
        ->and($fresh->parent_id)->toBeNull()
        ->and($fresh->state)->toBe('published')
        ->and(navigationLabels())->toContain($homeLabel)
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->toContain($homeLabel);
});

it('does not refresh the Sidebar for filter changes or an unchanged page mutation', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $page = app(SiteSectionEditorialService::class)->createCustomPage('No Sidebar Mutation', 'no-sidebar-mutation');
    $component = Livewire::test(SitePages::class);
    $component->set('search', 'not-found')
        ->assertNotDispatched('refresh-sidebar');

    $component->set('search', '');
    $component->call('convertSectionType', (int) $page->getKey(), SiteSectionType::CustomPage->value)
        ->assertNotDispatched('refresh-sidebar');
});

it('adds unpublished Pages via the real dialog and refreshes the editorial Sidebar immediately', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');

    $cases = [
        ['type' => SiteSectionType::CustomPage->value, 'name' => 'Fresh Draft Page', 'slug' => 'fresh-draft-page'],
        ['type' => SiteSectionType::Journal->value, 'name' => 'Fresh Draft Journal', 'slug' => 'fresh-draft-journal', 'template' => 'blog'],
        ['type' => SiteSectionType::Gallery->value, 'name' => 'Fresh Draft Gallery', 'slug' => 'fresh-draft-gallery'],
        ['type' => SiteSectionType::NavigationNode->value, 'name' => 'Fresh Draft Group'],
    ];

    foreach ($cases as $data) {
        $label = $data['name'];
        expect(navigationLabels())->not->toContain($label);

        Livewire::test(SitePages::class)
            ->mountAction('addPage')
            ->fillForm($data)
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertDispatched('refresh-sidebar');

        $created = SiteSection::query()->where('title', $label)->firstOrFail();
        expect($created->getAttribute('state'))->toBe('hidden')
            ->and(navigationLabels())->toContain($label)
            ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->not->toContain($label);
    }
});

it('does not add a Sidebar entry or fire refresh when Add page validation fails', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');

    Livewire::test(SitePages::class)
        ->mountAction('addPage')
        ->fillForm([
            'type' => SiteSectionType::CustomPage->value,
            'name' => 'Invalid slug page',
            'slug' => 'invalid slug!',
        ])
        ->callMountedAction()
        ->assertHasFormErrors(['slug' => 'regex'])
        ->assertNotDispatched('refresh-sidebar');

    expect(SiteSection::query()->where('title', 'Invalid slug page')->exists())->toBeFalse();
});

it('removes a deleted draft from the Sidebar through the same native refresh', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $draft = app(SiteSectionEditorialService::class)->createCustomPage('Remove Draft Nav', 'remove-draft-nav');
    expect(navigationLabels())->toContain('Remove Draft Nav');

    Livewire::test(SitePages::class)
        ->mountAction('deletePage', ['section' => $draft->getKey()])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('refresh-sidebar');

    expect(SiteSection::query()->whereKey($draft->getKey())->exists())->toBeFalse()
        ->and(navigationLabels())->not->toContain('Remove Draft Nav');
});

it('keeps anonymous navigation on its committed order until the reordered Working tree is committed', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $pages = app(SiteSectionEditorialService::class);
    $first = $pages->createCustomPage('First committed navigation', 'first-committed-navigation');
    $second = $pages->createCustomPage('Second committed navigation', 'second-committed-navigation');
    $pages->updatePlacement($first, 'published', null);
    $pages->updatePlacement($second, 'published', null);
    app(PublicationService::class)->commit($actor);
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertSeeInOrder(['First committed navigation', 'Second committed navigation']);
    $this->actingAs($actor, 'web');
    Livewire::test(SitePages::class)->call('moveSection', $second->id, 'up')->assertDispatched('refresh-sidebar');
    $labels = navigationLabels();
    expect(array_search('Second committed navigation', $labels, true))
        ->toBeLessThan(array_search('First committed navigation', $labels, true));
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertSeeInOrder(['First committed navigation', 'Second committed navigation']);
    $this->actingAs($actor, 'web');
    app(PublicationService::class)->commit($actor);
    Auth::guard('web')->logout();
    $this->get('/')->assertOk()->assertSeeInOrder(['Second committed navigation', 'First committed navigation']);
});
