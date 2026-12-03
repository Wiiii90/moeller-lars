<?php

use App\Domain\Content\JournalTemplate;
use App\Domain\Content\PublicNavigationService;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Domain\Publication\PublicationService;
use App\Models\AuditEvent;
use App\Models\SiteSection;
use App\Models\User;
use App\Routing\SiteNodeRoute;
use Illuminate\Validation\ValidationException;

it('keeps Home singular while configurable page types remain reusable', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $service = app(SiteSectionEditorialService::class);

    $firstPage = $service->createCustomPage('Studio', 'studio-architecture');
    $secondPage = $service->createCustomPage('About', 'about-architecture');
    $blog = $service->createJournal('Notes', 'notes-architecture', JournalTemplate::Blog->value);
    $exhibitions = $service->createJournal('Shows', 'shows-architecture', JournalTemplate::Exhibitions->value);

    expect(SiteSection::query()->where('is_home', true)->count())->toBe(1)
        ->and($firstPage->type)->toBe(SiteSectionType::CustomPage->value)
        ->and($secondPage->type)->toBe(SiteSectionType::CustomPage->value)
        ->and($blog->type)->toBe(SiteSectionType::Journal->value)
        ->and($blog->template)->toBe(JournalTemplate::Blog->value)
        ->and($exhibitions->template)->toBe(JournalTemplate::Exhibitions->value);
});

it('builds navigation from published SiteSections and keeps navigation groups route-less', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $service = app(SiteSectionEditorialService::class);

    $group = $service->createNavigationGroup('Studio');
    $page = $service->createCustomPage('Biography', 'biography-architecture');
    $hidden = $service->createCustomPage('Hidden', 'hidden-architecture');

    $service->updatePlacement($group, 'published', null);
    $service->updatePlacement($page, 'published', (int) $group->getKey());

    $items = app(PublicNavigationService::class)->items();
    $studio = $items->firstWhere('label', 'Studio');

    expect($studio)->not->toBeNull()
        ->and($studio['url'])->toBeNull()
        ->and(collect($studio['children'])->pluck('label')->all())->toContain('Biography')
        ->and($items->pluck('label')->all())->not->toContain('Hidden')
        ->and($group->hasPublicPage())->toBeFalse()
        ->and(app(SiteNodeRoute::class)->path($group))->toBeNull()
        ->and($hidden->state)->toBe('hidden');
});

it('promotes published children of unpublished parents to public navigation roots', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $service = app(SiteSectionEditorialService::class);

    $group = $service->createNavigationGroup('Published Group');
    $child = $service->createJournal('Visible Journal', 'visible-journal', JournalTemplate::Blog->value);
    $draft = $service->createJournal('Unpublished Journal', 'unpublished-journal', JournalTemplate::Blog->value);

    $service->updatePlacement($group, 'published', null);
    $service->updatePlacement($child, 'published', (int) $group->getKey());

    $items = app(PublicNavigationService::class)->items();
    $groupItem = $items->firstWhere('label', 'Published Group');

    expect($groupItem)->not->toBeNull()
        ->and(collect($groupItem['children'])->pluck('label')->all())->toContain('Visible Journal')
        ->and($items->pluck('label')->all())->not->toContain('Unpublished Journal');

    $service->updatePlacement($group, 'hidden', null);
    $items = app(PublicNavigationService::class)->items();

    expect($items->pluck('label')->all())->toContain('Visible Journal')
        ->and($items->pluck('label')->all())->not->toContain('Published Group');

    $service->updatePlacement($child, 'hidden', (int) $group->getKey());
    $items = app(PublicNavigationService::class)->items();
    expect($items->pluck('label')->all())->not->toContain('Visible Journal');
});

it('uses committed SiteSection state as the public availability gate', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(SiteSectionEditorialService::class);
    $page = $service->createCustomPage('Statement', 'statement-architecture');

    $this->get('/statement-architecture')->assertNotFound();

    $service->updatePlacement($page, 'published', null);
    $this->get('/statement-architecture')->assertNotFound();

    app(PublicationService::class)->commit($actor);
    $this->get('/statement-architecture')->assertSuccessful();

    $service->updatePlacement($page, 'hidden', null);
    $this->get('/statement-architecture')->assertSuccessful();

    app(PublicationService::class)->commit($actor);
    $this->get('/statement-architecture')->assertNotFound();
});

it('does not create Activity for an unchanged page placement', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $service = app(SiteSectionEditorialService::class);
    $page = $service->createCustomPage('No-op placement', 'no-op-placement');

    $before = AuditEvent::query()
        ->where('action', 'site_section.updated')
        ->where('entity_type', 'site_section')
        ->where('entity_id', $page->getKey())
        ->count();

    $result = $service->updatePlacement(
        $page,
        (string) $page->getAttribute('state'),
        null,
    );

    expect($result->wasChanged())->toBeFalse()
        ->and(AuditEvent::query()
            ->where('action', 'site_section.updated')
            ->where('entity_type', 'site_section')
            ->where('entity_id', $page->getKey())
            ->count())->toBe($before);
});

it('allows mixed page types but rejects nested Group Nodes and level three trees', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $service = app(SiteSectionEditorialService::class);

    $parent = $service->createCustomPage('Parent', 'parent-architecture');
    $group = $service->createNavigationGroup('Root Group');
    $child = $service->createHeroGallery('Child Gallery Hero', 'child-gallery-hero-architecture');
    $journal = $service->createJournal('Journal', 'journal-architecture', JournalTemplate::Blog->value);

    $before = AuditEvent::query()->count();
    expect(fn () => $service->updatePlacement($group, 'hidden', (int) $parent->getKey()))
        ->toThrow(ValidationException::class, 'A Group Node must remain a top-level page.');
    expect($group->fresh()->parent_id)->toBeNull()->and(AuditEvent::query()->count())->toBe($before);
    $service->updatePlacement($child, 'hidden', (int) $parent->getKey());

    expect(fn () => $service->updatePlacement($journal, 'hidden', (int) $child->getKey()))
        ->toThrow(ValidationException::class, 'The parent must be a top-level page.');
});

it('keeps the protected root page identity independent of its reusable content type and menu visibility', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $service = app(SiteSectionEditorialService::class);
    $home = SiteSection::query()->where('is_home', true)->firstOrFail();
    $label = (string) ($home->navigation_label ?: $home->title);
    $parent = $service->createCustomPage('Home parent attempt', 'home-parent-attempt');
    $before = AuditEvent::query()->count();
    expect(fn () => $home->delete())->toThrow(ValidationException::class, 'Home cannot be deleted.');
    expect(fn () => $service->updatePlacement($home, 'hidden', null))->toThrow(ValidationException::class);
    expect(fn () => $service->updatePlacement($home, 'published', $parent->id))->toThrow(ValidationException::class);
    expect($home->fresh()->isHome())->toBeTrue()
        ->and($home->fresh()->state)->toBe('published')->and($home->fresh()->parent_id)->toBeNull()
        ->and(AuditEvent::query()->count())->toBe($before);
    expect(fn () => $service->convertType($home, SiteSectionType::NavigationNode->value))->toThrow(ValidationException::class);
    expect(fn () => $service->updateHomePublicSiteGate($home, true))->toThrow(ValidationException::class);
    $home = $service->convertType($home, SiteSectionType::CustomPage->value);

    expect($home->isHome())->toBeTrue()->and($home->slug)->toBeNull()
        ->and($home->state)->toBe('published')->and($home->parent_id)->toBeNull()
        ->and($home->customPageSetting()->exists())->toBeTrue()
        ->and(app(SiteNodeRoute::class)->path($home))->toBe('/');
    $service->updateHomeNavigationVisibility($home, false);
    $before = AuditEvent::query()->count();
    expect($service->updateHomeNavigationVisibility($home, false))->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before)
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->not->toContain($label);
    expect($service->updateHomeNavigationVisibility($home, true))->toBeTrue()
        ->and(app(PublicNavigationService::class)->items()->pluck('label')->all())->toContain($label);

    $other = $service->createCustomPage('Independent page', 'independent-gate');
    expect(fn () => $service->updateHomePublicSiteGate($other, true))->toThrow(ValidationException::class);
    expect($service->updateHomePublicSiteGate($home, true))->toBeTrue()
        ->and($service->updateHomePublicSiteGate($home, true))->toBeFalse()
        ->and($home->fresh()->show_in_navigation)->toBeTrue();

    $home = $service->convertType($home->fresh(), SiteSectionType::Gallery->value);
    expect($home->isHome())->toBeTrue()
        ->and($home->galleryTemplate()->value)->toBe('hero_artworks')
        ->and($home->public_site_gate)->toBeFalse()
        ->and($home->customPageSetting()->exists())->toBeFalse()
        ->and(app(SiteNodeRoute::class)->path($home))->toBe('/');
});
