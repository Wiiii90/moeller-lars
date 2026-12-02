<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\SiteSectionEditorialService;
use App\Filament\Pages\GalleryHeroWorkspace;
use App\Models\AdminNotification;
use App\Models\ArtworkCategory;
use App\Models\AuditEvent;
use App\Models\GalleryHeroSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

function heroSourcePaginationSettings(): GalleryHeroSetting
{
    $page = app(SiteSectionEditorialService::class)->createHeroGallery('Source selection', 'source-selection');
    $settings = GalleryHeroSetting::forSection($page);
    app(GalleryHeroConfigurationService::class)->updateArtworkSettings($settings, ['group_source' => 'automatic']);
    app(AdminActivityNotificationContext::class)->discard();

    return $settings->fresh();
}

function heroSourcePaginationGallery(int $index): ArtworkCategory
{
    $gallery = new ArtworkCategory;
    $gallery->fill([
        'slug' => sprintf('hero-source-pagination-%02d', $index),
        'name' => sprintf('Gallery %02d', $index),
    ]);
    $gallery->save();

    testGallerySection($gallery, [
        'state' => $index <= 10 ? 'published' : 'hidden',
    ]);

    return $gallery;
}

it('paginates more than ten Gallery sources with the existing 10 and 25 page sizes', function (): void {
    $settings = heroSourcePaginationSettings();
    foreach (range(1, 12) as $index) {
        heroSourcePaginationGallery($index);
    }

    $component = Livewire::test(GalleryHeroWorkspace::class, ['section' => $settings->site_section_id]);
    $firstPage = $component->instance()->sourceRows();

    expect($firstPage->total())->toBe(12)
        ->and($firstPage->perPage())->toBe(10)
        ->and($firstPage->currentPage())->toBe(1)
        ->and($firstPage->count())->toBe(10)
        ->and($firstPage->firstItem())->toBe(1)
        ->and($firstPage->lastItem())->toBe(10)
        ->and($firstPage->hasMorePages())->toBeTrue();

    $component->set('selectedSourceIds', [(int) $firstPage->items()[0]['id']])
        ->call('goToSourcePage', 2)
        ->assertSet('selectedSourceIds', []);
    $secondPage = $component->instance()->sourceRows();

    expect($component->get('selectedSourceIds'))->toBe([])
        ->and($secondPage->currentPage())->toBe(2)
        ->and($secondPage->count())->toBe(2)
        ->and($secondPage->firstItem())->toBe(11)
        ->and($secondPage->lastItem())->toBe(12)
        ->and($secondPage->hasMorePages())->toBeFalse();

    $component->call('goToSourcePage', 1);
    expect($component->instance()->sourceRows()->currentPage())->toBe(1);

    $component->set('selectedSourceIds', [(int) $firstPage->items()[0]['id']])
        ->set('sourcePerPage', 25);
    $allRows = $component->instance()->sourceRows();

    expect($component->get('sourcePage'))->toBe(1)
        ->and($component->get('selectedSourceIds'))->toBe([])
        ->and($allRows->perPage())->toBe(25)
        ->and($allRows->count())->toBe(12)
        ->and($allRows->hasMorePages())->toBeFalse();
});

it('resets source pagination and visible selection when searching or changing the active source profile', function (): void {
    $settings = heroSourcePaginationSettings();
    foreach (range(1, 12) as $index) {
        heroSourcePaginationGallery($index);
    }

    $component = Livewire::test(GalleryHeroWorkspace::class, ['section' => $settings->site_section_id])
        ->call('goToSourcePage', 2)
        ->call('toggleVisibleSourceSelection');
    expect($component->get('selectedSourceIds'))->toHaveCount(2);
    $component->set('sourceSearch', 'Gallery 12')
        ->assertSet('sourcePage', 1)->assertSet('selectedSourceIds', []);
    expect($component->instance()->sourceRows()->total())->toBe(1);

    $component->call('resetSourceFilters')->call('goToSourcePage', 2)
        ->call('toggleVisibleSourceSelection')
        ->call('updateHeroStageSetting', 'group_source', 'manual')
        ->assertSet('sourcePage', 1)->assertSet('selectedSourceIds', []);
    expect($component->instance()->sourceRows()->total())->toBe(0);
});

it('persists selected source changes with one batched audit and exactly one notification then stays silent on no-op', function (): void {
    $settings = heroSourcePaginationSettings();
    $first = heroSourcePaginationGallery(2);
    $second = heroSourcePaginationGallery(4);
    $hidden = heroSourcePaginationGallery(12);
    $service = app(GalleryHeroConfigurationService::class);
    $original = $settings->fresh()->configuration();
    $before = AuditEvent::query()->count();
    // A mixed eligible/ineligible batch is atomic; never enable a subset.
    expect(fn () => $service->setRegularGalleriesEnabled($settings, [$first->id, $hidden->id], true))
        ->toThrow(ValidationException::class);
    expect($settings->fresh()->configuration())->toBe($original)
        ->and(AuditEvent::query()->count())->toBe($before);
    $editor = Livewire::test(GalleryHeroWorkspace::class, ['section' => $settings->site_section_id])->set('selectedSourceIds', [$first->id, $second->id]);
    expect($editor->instance()->selectedSourceCapabilities())->toBe([
        'enable' => true,
        'disable' => false,
        'remove' => false,
    ]);
    $editor->call('setSelectedGalleryEligibility', true)->assertHasNoErrors();
    expect(app(GalleryHeroConfigurationService::class)->configuration($settings->fresh())['enabled_gallery_ids'])->toBe([$first->id, $second->id])
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->set('selectedSourceIds', [$first->id, $second->id]);
    expect($editor->instance()->selectedSourceCapabilities())->toBe([
        'enable' => false,
        'disable' => true,
        'remove' => false,
    ]);
    $editor->call('setSelectedGalleryEligibility', true)
        ->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1);
});

it('rolls back a mixed Dummy and regular source selection if the later audited write fails', function (): void {
    $settings = heroSourcePaginationSettings();
    $regular = heroSourcePaginationGallery(2);
    $service = app(GalleryHeroConfigurationService::class);
    $service->updateArtworkSettings($settings, ['group_source' => 'semi_automatic']);
    $dummy = $service->createDummyGallery($settings, 'Mixed selection');
    $service->updateDummyGallery($settings, $dummy, ['enabled' => false]);
    app(AdminActivityNotificationContext::class)->discard();
    $original = $settings->fresh()->configuration();
    $before = AuditEvent::query()->count();
    $realAudit = app(AdminAuditService::class);
    $calls = 0;
    $audit = Mockery::mock($realAudit);
    $audit->shouldReceive('record')->twice()->andReturnUsing(function (...$parameters) use (&$calls, $realAudit) {
        if (++$calls === 2) {
            throw new RuntimeException('Audit unavailable');
        }

        return $realAudit->record(...$parameters);
    });
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(GalleryHeroConfigurationService::class);
    try {
        expect(fn () => Livewire::test(GalleryHeroWorkspace::class, ['section' => $settings->site_section_id])
            ->set('selectedSourceIds', [$dummy, $regular->id])
            ->call('setSelectedGalleryEligibility', true))->toThrow(RuntimeException::class, 'Audit unavailable');
        expect($settings->fresh()->configuration())->toBe($original)
            ->and(AuditEvent::query()->count())->toBe($before)
            ->and(AdminNotification::query()->count())->toBe(0);
    } finally {
        app()->instance(AdminAuditService::class, $realAudit);
        app()->forgetInstance(GalleryHeroConfigurationService::class);
    }

    Livewire::test(GalleryHeroWorkspace::class, ['section' => $settings->site_section_id])
        ->set('selectedSourceIds', [$dummy, $regular->id])
        ->call('setSelectedGalleryEligibility', true)->assertDispatched('admin-header-notification');
    $saved = app(GalleryHeroConfigurationService::class)->configuration($settings->fresh());
    expect($saved['enabled_gallery_ids'])->toBe([$regular->id])
        ->and($saved['dummy_galleries'][0]['enabled'])->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($before + 2)
        ->and(AdminNotification::query()->count())->toBe(1);
});
