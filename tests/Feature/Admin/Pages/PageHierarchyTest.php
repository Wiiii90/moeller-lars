<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionOrderService;
use App\Domain\Content\SiteSectionType;
use App\Filament\Pages\SitePages;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\SiteSection;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

require_once __DIR__.'/PagesFixtures.php';

it('keeps root reorder and child reorder canonical', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $service = app(SiteSectionEditorialService::class);
    $order = app(SiteSectionOrderService::class);
    $rootA = $service->createCustomPage('Root A', 'root-a-order');
    $rootB = $service->createCustomPage('Root B', 'root-b-order');
    $childA = $service->createCustomPage('Child A', 'child-a-order');
    $childB = $service->createCustomPage('Child B', 'child-b-order');

    $order->moveTo($childA, (int) $rootA->getKey(), 0);
    $order->moveTo($childB, (int) $rootA->getKey(), 1);
    expect($order->moveTo($childB, (int) $rootA->getKey(), 0))->toBeTrue();
    expect($childB->refresh()->position)->toBe(10)
        ->and($childA->refresh()->position)->toBe(20);

    expect($order->moveTo($rootB, null, 0))->toBeTrue();
    expect($rootB->refresh()->parent_id)->toBeNull();
});

it('allows normal cross-parent moves child to top and top to child with normalized positions', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $service = app(SiteSectionEditorialService::class);
    $order = app(SiteSectionOrderService::class);

    $parentA = $service->createCustomPage('Parent A', 'parent-a-repair');
    $parentB = $service->createJournal('Parent B', 'parent-b-repair', JournalTemplate::Blog->value);
    $page = $service->createCustomPage('Movable Page', 'movable-page-repair');

    expect($order->moveTo($page, (int) $parentA->getKey(), 0))->toBeTrue();
    expect($page->refresh()->parent_id)->toBe((int) $parentA->getKey())
        ->and($page->position)->toBe(10);

    expect($order->moveTo($page, (int) $parentB->getKey(), 0))->toBeTrue();
    expect($page->refresh()->parent_id)->toBe((int) $parentB->getKey())
        ->and($page->position)->toBe(10);

    expect($order->moveTo($page, null, 999))->toBeTrue();
    expect($page->refresh()->parent_id)->toBeNull();

    expect($order->moveTo($page, (int) $parentA->getKey(), 0))->toBeTrue();
    expect($page->refresh()->parent_id)->toBe((int) $parentA->getKey())
        ->and($page->position)->toBe(10);

    expect(AuditEvent::query()
        ->where('action', 'site_section.reordered')
        ->where('entity_type', 'site_section')
        ->where('entity_id', $page->getKey())
        ->count())->toBe(4);
});

it('rejects self parenting level three and nesting a page that already has children', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $service = app(SiteSectionEditorialService::class);
    $order = app(SiteSectionOrderService::class);

    $parent = $service->createCustomPage('Parent', 'parent-depth-repair');
    $child = $service->createCustomPage('Child', 'child-depth-repair');
    $leaf = $service->createJournal('Leaf', 'leaf-depth-repair', JournalTemplate::Blog->value);
    $otherParent = $service->createCustomPage('Other Parent', 'other-parent-repair');

    $order->moveTo($child, (int) $parent->getKey(), 0);
    $group = $service->createNavigationGroup('Top-level Group');

    expect(fn () => $order->moveTo($group, (int) $parent->getKey(), 0))
        ->toThrow(ValidationException::class, 'A Group Node must remain a top-level page.')
        ->and(fn () => $order->moveTo($leaf, (int) $child->getKey(), 0))
        ->toThrow(ValidationException::class, 'The parent must be a top-level page.')
        ->and(fn () => $order->moveTo($leaf, (int) $leaf->getKey(), 0))
        ->toThrow(ValidationException::class, 'A page cannot be its own parent.')
        ->and(fn () => $order->moveTo($parent, (int) $otherParent->getKey(), 0))
        ->toThrow(ValidationException::class, 'A page that already has child pages cannot itself become a child page.');
    expect($group->fresh()->parent_id)->toBeNull()
        ->and($child->fresh()->parent_id)->toBe($parent->getKey())
        ->and($leaf->fresh()->parent_id)->toBeNull();
});

it('keeps Home fixed at the top level and preserves its publication delete and conversion guards', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $service = app(SiteSectionEditorialService::class);
    $order = app(SiteSectionOrderService::class);
    $home = SiteSection::query()->where('is_home', true)->sole();
    $parent = $service->createCustomPage('Home Parent', 'home-parent-repair');

    expect(fn () => $order->moveTo($home, (int) $parent->getKey(), 0))
        ->toThrow(ValidationException::class, 'Home is always the first top-level page.');
    expect($home->refresh()->parent_id)->toBeNull()
        ->and($home->state)->toBe('published');

    expect(fn () => $service->updatePlacement($home, 'hidden', (int) $parent->getKey()))
        ->toThrow(ValidationException::class, 'Home is always published.')
        ->and(fn () => $service->convertType($home, SiteSectionType::NavigationNode->value))
        ->toThrow(ValidationException::class, 'Home must use Gallery, Journal or Custom Page.')
        ->and(fn () => $home->refresh()->delete())
        ->toThrow(ValidationException::class, 'Home cannot be deleted.');
});

it('preserves the existing hierarchy when personal Pages preferences are autosaved', function (): void {
    $actor = pagesTestAdmin();
    $this->actingAs($actor, 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $pages = app(SiteSectionEditorialService::class);
    $parent = $pages->createCustomPage('Settings Parent', 'settings-parent');
    $child = $pages->createCustomPage('Settings Child', 'settings-child');
    app(SiteSectionOrderService::class)->moveTo($child, (int) $parent->getKey(), 0);
    app(AdminActivityNotificationContext::class)->discard();
    $before = SiteSection::query()->orderBy('id')->get()->map->getAttributes()->all();
    $audits = AuditEvent::query()->count();

    Livewire::test(SitePages::class)
        ->mountAction('pagesSettings')
        ->set('mountedActions.0.data.pages_auto_publish', true)
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'pagesSettings');

    expect(SiteSection::query()->orderBy('id')->get()->map->getAttributes()->all())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and($child->fresh()->parent_id)->toBe($parent->getKey())
        ->and($actor->fresh()->admin_auto_publish_preferences['pages'])->toBeTrue();
});

it('persists cross-parent sorting with one audit and notification and ignores the repeated position', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $pages = app(SiteSectionEditorialService::class);
    $parent = $pages->createNavigationGroup('Sort destination');
    $child = $pages->createCustomPage('Sort child', 'sort-child');
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(SitePages::class)->call('sortSection', $child->id, 0, $parent->id)
        ->assertHasNoErrors()->assertDispatched('refresh-sidebar');
    expect($child->fresh()->parent_id)->toBe($parent->id)->and($child->fresh()->position)->toBe(10)
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->call('sortSection', $child->id, 0, $parent->id)
        ->assertNotDispatched('admin-header-notification')->assertNotDispatched('refresh-sidebar');
    expect(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1);
});

it('rolls back both hierarchy groups when cross-parent sorting cannot record its audit', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $pages = app(SiteSectionEditorialService::class);
    $parent = $pages->createNavigationGroup('Atomic destination');
    $child = $pages->createCustomPage('Atomic child', 'atomic-child');
    $before = SiteSection::query()->orderBy('id')->get(['id', 'parent_id', 'position'])->toArray();
    $auditCount = AuditEvent::query()->count();
    $audit = Mockery::mock(app(AdminAuditService::class));
    $audit->shouldReceive('recordOrdering')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(SiteSectionOrderService::class);
    expect(fn () => Livewire::test(SitePages::class)->call('sortSection', $child->id, 0, $parent->id))
        ->toThrow(RuntimeException::class, 'Audit unavailable');
    expect(SiteSection::query()->orderBy('id')->get(['id', 'parent_id', 'position'])->toArray())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($auditCount)
        ->and(AdminNotification::query()->count())->toBe(0);
});

it('rejects direct hierarchy sorting after admin authorization is lost', function (bool $guest): void {
    $actor = pagesTestAdmin();
    $this->actingAs($actor, 'web');
    $pages = app(SiteSectionEditorialService::class);
    $parent = $pages->createNavigationGroup('Protected destination');
    $child = $pages->createCustomPage('Protected child', 'protected-child');
    $editor = Livewire::test(SitePages::class);
    $before = SiteSection::query()->orderBy('id')->get(['id', 'parent_id', 'position'])->toArray();
    $auditCount = AuditEvent::query()->count();
    if ($guest) {
        Auth::guard('web')->logout();
    } else {
        $actor->forceFill(['is_admin' => false])->save();
    }
    $editor->call('sortSection', $child->id, 0, $parent->id)->assertForbidden();
    expect(SiteSection::query()->orderBy('id')->get(['id', 'parent_id', 'position'])->toArray())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($auditCount)
        ->and(AdminNotification::query()->count())->toBe(0);
})->with(['guest' => true, 'revoked admin' => false]);

it('deletes a nested Custom Page tree without deleting external reference sources', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    $sections = app(SiteSectionEditorialService::class);
    $root = $sections->createCustomPage('Cascade root', 'cascade-root');
    $child = $sections->createCustomPage('Cascade child', 'cascade-child');
    app(SiteSectionOrderService::class)->moveTo($child, (int) $root->getKey(), 0);
    $source = $sections->createJournal('External source', 'cascade-external-source', JournalTemplate::Exhibitions->value);
    $settings = $child->customPageSetting()->firstOrFail();
    $editor = app(CustomPageEditorialService::class);
    $editor->addBlock($settings, ['type' => 'exhibitions', 'published' => false]);
    $ownedId = $settings->fresh()->componentPageIds()[0];
    $editor->addBlock($settings, ['type' => 'exhibitions', 'published' => true, 'reference_page_id' => (int) $ownedId]);
    $editor->addBlock($settings, ['type' => 'exhibitions', 'published' => true, 'reference_page_id' => (int) $source->getKey()]);

    Livewire::test(SitePages::class)->mountAction('deletePage', ['section' => $root->getKey()])
        ->callMountedAction();
    expect(SiteSection::query()->whereKey([$root->getKey(), $child->getKey(), $ownedId])->count())->toBe(0)
        ->and($source->fresh()->getAttribute('title'))->toBe('External source');
});
