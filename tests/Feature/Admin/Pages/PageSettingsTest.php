<?php

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Content\SiteSectionEditorialService;
use App\Filament\Pages\SitePages;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\SiteSection;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/PagesFixtures.php';

it('autosaves independent personal Pages preferences once and preserves them on reopen', function (): void {
    $actor = pagesTestAdmin();
    $this->actingAs($actor, 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $component = Livewire::test(SitePages::class)->mountAction('pagesSettings')
        ->assertSet('mountedActions.0.data.pages_auto_publish', false)
        ->assertSet('mountedActions.0.data.pages_delete_without_confirmation', false);
    $auditCount = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();

    $component->set('mountedActions.0.data.pages_auto_publish', true)
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'pagesSettings');
    expect($actor->fresh()->admin_auto_publish_preferences[AdminAutoPublishPreferences::PAGES])->toBeTrue()
        ->and($actor->fresh()->pages_delete_without_confirmation)->toBeFalse()
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $component->set('mountedActions.0.data.pages_delete_without_confirmation', true)
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'pagesSettings');
    expect($actor->fresh()->pages_delete_without_confirmation)->toBeTrue()
        ->and($actor->fresh()->admin_auto_publish_preferences[AdminAutoPublishPreferences::PAGES])->toBeTrue()
        ->and(AdminNotification::query()->count())->toBe($notifications + 2);

    $component->callMountedAction()->assertHasNoFormErrors()
        ->assertNotDispatched('admin-header-notification');
    $component->call('unmountAction');
    Livewire::test(SitePages::class)->mountAction('pagesSettings')
        ->assertSet('mountedActions.0.data.pages_auto_publish', true)
        ->assertSet('mountedActions.0.data.pages_delete_without_confirmation', true);
    expect(AuditEvent::query()->count())->toBe($auditCount)
        ->and(AdminNotification::query()->count())->toBe($notifications + 2);

    $this->actingAs(pagesTestAdmin(), 'web');
    Livewire::test(SitePages::class)->mountAction('pagesSettings')
        ->assertSet('mountedActions.0.data.pages_auto_publish', false)
        ->assertSet('mountedActions.0.data.pages_delete_without_confirmation', false);
    expect($actor->fresh()->pages_delete_without_confirmation)->toBeTrue()
        ->and($actor->fresh()->admin_auto_publish_preferences[AdminAutoPublishPreferences::PAGES])->toBeTrue();
});

it('skips Pages deletion confirmation only when configured and retains deletion safety rules', function (): void {
    $this->actingAs(pagesTestAdmin(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $editor = app(SiteSectionEditorialService::class);
    $withConfirmation = $editor->createCustomPage('Confirm First', 'confirm-first');
    Livewire::test(SitePages::class)->mountAction('deletePage', ['section' => (int) $withConfirmation->getKey()])
        ->assertSet('mountedActions.0.name', 'deletePage');
    expect(SiteSection::query()->whereKey($withConfirmation->getKey())->exists())->toBeTrue();

    Livewire::test(SitePages::class)->mountAction('pagesSettings')
        ->set('mountedActions.0.data.pages_delete_without_confirmation', true)
        ->assertHasNoFormErrors();

    Livewire::test(SitePages::class)->mountAction('deletePage', ['section' => (int) $withConfirmation->getKey()])
        ->assertDispatched('admin-header-notification');
    expect(SiteSection::query()->whereKey($withConfirmation->getKey())->exists())->toBeFalse();

    $bulkA = $editor->createCustomPage('Delete A', 'delete-a');
    $bulkB = $editor->createCustomPage('Delete B', 'delete-b');
    Livewire::test(SitePages::class)
        ->set('selectedSectionIds', [(int) $bulkA->getKey(), (int) $bulkB->getKey()])
        ->mountAction('deleteSelectedPages')
        ->assertDispatched('admin-header-notification');
    expect(SiteSection::query()->whereKey($bulkA->getKey())->exists())->toBeFalse()
        ->and(SiteSection::query()->whereKey($bulkB->getKey())->exists())->toBeFalse();

    $published = $editor->createCustomPage('Protected Published', 'protected-published');
    $editor->updatePlacement($published, 'published', null);
    $blocked = Livewire::test(SitePages::class)
        ->mountAction('deletePage', ['section' => (int) $published->getKey()]);
    expect(SiteSection::query()->whereKey($published->getKey())->exists())->toBeTrue();
});

it('closing an unchanged Pages Settings dialog does not create Activity or Notifications', function (): void {
    $actor = pagesTestAdmin();
    $this->actingAs($actor, 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    $auditCount = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();
    $before = $actor->fresh()->getAttributes();

    Livewire::test(SitePages::class)->mountAction('pagesSettings')
        ->call('unmountAction')
        ->assertSet('mountedActions', []);

    expect($actor->fresh()->getAttributes())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($auditCount)
        ->and(AdminNotification::query()->count())->toBe($notifications);
});
