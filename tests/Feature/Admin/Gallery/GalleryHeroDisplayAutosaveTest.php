<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\SiteSectionEditorialService;
use App\Filament\Pages\GalleryHeroWorkspace;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\GalleryHeroSetting;
use App\Models\SiteSection;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $this->hero = SiteSection::query()->where('is_home', true)->firstOrFail();
    $settings = GalleryHeroSetting::forSection($this->hero);
    app(GalleryHeroConfigurationService::class)->updateArtworkSettings($settings, [
        'group_source' => 'automatic', 'display_strategy' => 'ordered',
        'show_details' => true, 'show_gallery_link' => false,
        'show_navigation' => false, 'enable_viewer' => true,
        'video_sound_enabled' => false, 'show_media_credits' => false,
        'show_media_copyright' => false,
    ]);
    app(AdminActivityNotificationContext::class)->discard();
});

it('persists every Hero display toggle from the real live Edit dialog and restores it on reopen', function (): void {
    $settings = GalleryHeroSetting::forSection($this->hero);
    $component = Livewire::test(GalleryHeroWorkspace::class, ['section' => $this->hero->id])->mountAction('settings');

    $values = [
        'show_details' => false,
        'show_gallery_link' => true,
        'show_navigation' => true,
        'enable_viewer' => false,
        'video_sound_enabled' => true,
        'show_media_credits' => true,
        'show_media_copyright' => true,
    ];

    foreach ($values as $field => $value) {
        $beforeNotifications = AdminNotification::query()->count();
        $beforeAudits = AuditEvent::query()
            ->where('action', 'site_section.updated')
            ->where('entity_type', 'site_section')
            ->where('entity_id', (int) $settings->getAttribute('site_section_id'))
            ->count();

        $component->set("mountedActions.0.data.{$field}", $value)
            ->assertDispatched('admin-header-notification');

        $persisted = app(GalleryHeroConfigurationService::class)->configuration($settings->fresh());
        expect($persisted[$field])->toBe($value)
            ->and(AdminNotification::query()->count())->toBe($beforeNotifications + 1)
            ->and(AuditEvent::query()
                ->where('action', 'site_section.updated')
                ->where('entity_type', 'site_section')
                ->where('entity_id', (int) $settings->getAttribute('site_section_id'))
                ->count())->toBe($beforeAudits + 1);
    }

    $component->call('unmountAction')->mountAction('settings');
    foreach ($values as $field => $value) {
        $component->assertSet("mountedActions.0.data.{$field}", $value);
    }
});

it('preserves the stored Home menu choice without duplicate feedback when a Hero autosave commits again', function (bool $visible): void {
    $settings = GalleryHeroSetting::forSection($this->hero);
    $section = $settings->siteSection()->firstOrFail();
    app(SiteSectionEditorialService::class)->updateHomeNavigationVisibility($section, $visible);
    app(AdminActivityNotificationContext::class)->discard();
    $component = Livewire::test(GalleryHeroWorkspace::class, ['section' => $this->hero->id])->mountAction('settings')
        ->set('mountedActions.0.data.show_gallery_link', true)
        ->assertDispatched('admin-header-notification');

    $beforeNotifications = AdminNotification::query()->count();
    $beforeAudits = AuditEvent::query()
        ->where('action', 'site_section.updated')
        ->where('entity_type', 'site_section')
        ->where('entity_id', (int) $settings->getAttribute('site_section_id'))
        ->count();

    $component->call('callMountedAction')->assertHasNoFormErrors()
        ->assertNotDispatched('admin-header-notification');

    expect(app(GalleryHeroConfigurationService::class)->configuration($settings->fresh())['show_gallery_link'])->toBeTrue()
        ->and($section->fresh()->show_in_navigation)->toBe($visible)
        ->and(AdminNotification::query()->count())->toBe($beforeNotifications)
        ->and(AuditEvent::query()
            ->where('action', 'site_section.updated')
            ->where('entity_type', 'site_section')
            ->where('entity_id', (int) $settings->getAttribute('site_section_id'))
            ->count())->toBe($beforeAudits);
})->with(['visible in menu' => true, 'hidden from menu' => false]);

it('rejects a mounted Hero update after admin access is lost', function (bool $guest): void {
    $actor = auth()->user();
    $settings = GalleryHeroSetting::forSection($this->hero);
    $editor = Livewire::test(GalleryHeroWorkspace::class, ['section' => $this->hero->id])->mountAction('settings');
    $before = AuditEvent::query()->count();
    if ($guest) {
        Auth::guard('web')->logout();
    } else {
        $actor->forceFill(['is_admin' => false])->save();
    }
    $editor->set('mountedActions.0.data.show_gallery_link', true)->assertForbidden();
    expect(app(GalleryHeroConfigurationService::class)->configuration($settings->fresh())['show_gallery_link'])->toBeFalse()
        ->and(AuditEvent::query()->count())->toBe($before)->and(AdminNotification::query()->count())->toBe(0);
})->with(['guest' => true, 'revoked admin' => false]);

it('rolls back Hero autosave when its audit fails and permits a successful retry', function (): void {
    $settings = GalleryHeroSetting::forSection($this->hero);
    $editor = Livewire::test(GalleryHeroWorkspace::class, ['section' => $this->hero->id])->mountAction('settings');
    $before = AuditEvent::query()->count();
    $realAudit = app(AdminAuditService::class);
    $audit = Mockery::mock($realAudit);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(GalleryHeroConfigurationService::class);
    try {
        expect(fn () => $editor->set('mountedActions.0.data.show_gallery_link', true))->toThrow(RuntimeException::class, 'Audit unavailable');
        expect(app(GalleryHeroConfigurationService::class)->configuration($settings->fresh())['show_gallery_link'])->toBeFalse()
            ->and(AuditEvent::query()->count())->toBe($before)->and(AdminNotification::query()->count())->toBe(0);
    } finally {
        app()->instance(AdminAuditService::class, $realAudit);
        app()->forgetInstance(GalleryHeroConfigurationService::class);
    }
    Livewire::test(GalleryHeroWorkspace::class, ['section' => $this->hero->id])->mountAction('settings')
        ->set('mountedActions.0.data.show_gallery_link', true)->assertDispatched('admin-header-notification');
    expect(app(GalleryHeroConfigurationService::class)->configuration($settings->fresh())['show_gallery_link'])->toBeTrue()
        ->and(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1);
});

it('refreshes the viewed Hero page without redirecting to its original preview URL', function (): void {
    Livewire::test(GalleryHeroWorkspace::class, ['section' => $this->hero->id])
        ->mountAction('settings')
        ->set('mountedActions.0.data.show_details', false)
        ->assertDispatched('admin-live-preview-updated', fn (string $event, array $params): bool => ! isset($params['url']));
});
