<?php

use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Filament\Pages\CustomPageWorkspace;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

require_once __DIR__.'/Pages/CustomPageFixtures.php';

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    PublicContentSetting::general()->update(['social_links' => [
        ['platform' => 'instagram', 'url' => 'https://example.invalid/instagram'],
        ['platform' => 'facebook', 'url' => 'https://example.invalid/facebook'],
    ]]);
});

it('persists each Contact setting once through the shared Custom Page editor', function (bool $home): void {
    if ($home) {
        $section = SiteSection::query()->where('is_home', true)->sole();
        $page = app(SiteSectionEditorialService::class)->convertType($section, SiteSectionType::CustomPage->value);
        $settings = $page->customPageSetting()->firstOrFail();
    } else {
        [$page, $settings] = customPageWorkspaceRecord('Contact direct save', 'contact-direct-save');
    }

    $settings->update(['blocks' => [[
        'type' => 'contact', 'published' => true, 'name' => 'Contact',
        'children' => [
            ['type' => 'public_email', 'published' => true],
            ['type' => 'social_links', 'published' => true, 'social_platforms' => ['instagram', 'facebook']],
            ['type' => 'contact_form', 'published' => true],
        ],
    ]]]);
    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $page->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'contact'])
        ->assertSet('mountedActions.0.name', 'editComponent');

    $before = AuditEvent::query()->count();
    $notificationsBefore = AdminNotification::query()->count();
    $editor->set('mountedActions.0.data.contact_social_selected.facebook', false)
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'editComponent');
    $children = collect($settings->fresh()->components()[0]['children'])->keyBy('type');
    expect($children['social_links']['social_platforms'])->toBe(['instagram'])
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    $editor->set('mountedActions.0.data.contact_social_selected.instagram', false)
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'editComponent');
    $children = collect($settings->fresh()->components()[0]['children'])->keyBy('type');
    expect($children['social_links']['social_platforms'])->toBe([]);

    $editor->set('mountedActions.0.data.contact_form_enabled', false)
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'editComponent');
    $editor->set('mountedActions.0.data.contact_email_enabled', false)
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'editComponent');
    $children = collect($settings->fresh()->components()[0]['children'])->keyBy('type');
    expect($children['contact_form'])->toBe(['type' => 'contact_form', 'published' => false])
        ->and($children['public_email']['published'])->toBeFalse();

    $editor->set('mountedActions.0.data.contact_form_enabled', true)
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'editComponent');
    $children = collect($settings->fresh()->components()[0]['children'])->keyBy('type');
    expect($children['contact_form'])->toBe(['type' => 'contact_form', 'published' => true])
        ->and($children['public_email']['published'])->toBeFalse()
        ->and($children['social_links']['social_platforms'])->toBe([])
        ->and(AuditEvent::query()->count())->toBe($before + 5)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 5);

    // Repeating a value or submitting an unchanged dialog is a genuine no-op.
    $editor->set('mountedActions.0.data.contact_form_enabled', true)
        ->assertNotDispatched('admin-header-notification')
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 5)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 5);

    $editor->call('unmountAction')->assertSet('mountedActions', []);
    Livewire::test(CustomPageWorkspace::class, ['section' => $page->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'contact'])
        ->assertSet('mountedActions.0.data.contact_form_enabled', true)
        ->assertSet('mountedActions.0.data.contact_email_enabled', false)
        ->assertSet('mountedActions.0.data.contact_social_selected.facebook', false)
        ->assertSet('mountedActions.0.data.contact_social_selected.instagram', false);
})->with([
    'ordinary Custom Page' => [false],
    'protected Home using Custom Page' => [true],
]);
