<?php

use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\CustomPageEditorialService;
use App\Filament\Pages\CustomPageWorkspace;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    config()->set('analytics.matomo.reporting_enabled', false);
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

require_once __DIR__.'/CustomPageFixtures.php';

it('moves a component into and out of a Layout area without losing content', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Native layout', 'native-layout');
    $settings->update(['blocks' => [
        ['type' => 'text', 'title' => 'Statement', 'body' => '<p>Keep this content</p>'],
        ['type' => 'layout', 'id' => 'layout-native', 'columns' => 1, 'rows' => 1,
            'areas' => [['id' => 'area-native']]],
    ]]);
    $before = $settings->fresh()->components();
    $audits = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();
    $component = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id]);

    $component->call('sortStageComponent', '0:text', 0, 'area-native')
        ->assertHasNoErrors()->assertDispatched('admin-header-notification');
    expect($settings->fresh()->components())->toBe([
        $before[1],
        [...$before[0], 'layout_area_id' => 'area-native'],
    ])->and(AuditEvent::query()->count())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $component->call('sortStageComponent', '1:text', 0, 'root')
        ->assertHasNoErrors()->assertDispatched('admin-header-notification');
    expect($settings->fresh()->components())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits + 2)
        ->and(AdminNotification::query()->count())->toBe($notifications + 2);

    $component->call('sortStageComponent', '0:text', 0, 'root')
        ->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($audits + 2)
        ->and(AdminNotification::query()->count())->toBe($notifications + 2);
});

it('allows table sorting only for an unfiltered complete component sequence', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Reorder test', 'reorder-test');
    $settings->update(['blocks' => customPageWorkspaceBlocks(3)]);

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id]);
    $editor->call('sortComponent', '2:text', 0)->assertHasNoErrors();
    $editor->call('sortComponent', '2:text', 1)->assertHasNoErrors();
    $expected = ['Component 3', 'Component 2', 'Component 1'];
    expect(array_column($settings->fresh()->components(), 'title'))->toBe($expected);

    $editor->set('componentSearch', 'Component 2')
        ->call('sortComponent', '1:text', 0)
        ->assertNotDispatched('admin-header-notification');
    expect(array_column($settings->fresh()->components(), 'title'))->toBe($expected);

    [$largeSection, $largeSettings] = customPageWorkspaceRecord('Paged reorder test', 'paged-reorder-test');
    $largeSettings->update(['blocks' => customPageWorkspaceBlocks(30)]);
    $before = $largeSettings->fresh()->components();
    $paged = Livewire::test(CustomPageWorkspace::class, ['section' => $largeSection->id]);
    $paged->call('sortComponent', '24:text', 0)
        ->assertNotDispatched('admin-header-notification');
    expect($largeSettings->fresh()->components())->toBe($before);

    $paged->set('pageSize', 50)->call('sortComponent', '29:text', 0)
        ->assertHasNoErrors();
    expect($largeSettings->fresh()->components()[0]['title'])->toBe('Component 30');
});

it('persists native parent drag sorting through the canonical component order service', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Component order', 'component-order');
    $settings->update(['blocks' => customPageWorkspaceBlocks(3)]);

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->call('sortComponent', '2:text', 0)
        ->assertHasNoErrors();

    expect(array_column($settings->fresh()->components(), 'title'))->toBe([
        'Component 3',
        'Component 1',
        'Component 2',
    ]);
});

it('audits and notifies a real component reorder once and stays silent for repetition', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Order feedback', 'order-feedback');
    $settings->update(['blocks' => customPageWorkspaceBlocks(3)]);
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->call('sortComponent', '2:text', 0)->assertHasNoErrors()->assertSee('Component 3');
    expect(array_column($settings->fresh()->components(), 'title'))->toBe(['Component 3', 'Component 1', 'Component 2'])
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($editor->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $editor->call('sortComponent', '0:text', 0)->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1);
});

it('rejects invalid drag targets without partial changes or success feedback', function (string $target, string $destination): void {
    [$section, $settings] = customPageWorkspaceRecord('Invalid order', 'invalid-order');
    $settings->update(['blocks' => customPageWorkspaceBlocks(3)]);
    $before = $settings->fresh()->components();
    $audits = AuditEvent::query()->count();
    $successes = AdminNotification::query()->where('status', 'success')->count();
    $failures = AdminNotification::query()->where('status', 'danger')->count();

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->call('sortComponent', $target, 0, $destination)
        ->assertDispatched('admin-header-notification');

    expect($settings->fresh()->components())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe($successes)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe($failures + 1);
})->with([
    'missing component' => ['9:text', 'root'],
    'wrong type' => ['1:image', 'root'],
    'invalid locator' => ['invalid', 'root'],
    'invalid table destination' => ['1:text', 'area-native'],
]);

it('rolls back a reordered component sequence if its audit fails', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Atomic order', 'atomic-order');
    $settings->update(['blocks' => customPageWorkspaceBlocks(3)]);
    $before = AuditEvent::query()->count();
    $audit = Mockery::mock(app(AdminAuditService::class));
    $audit->shouldReceive('recordOrdering')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(CustomPageEditorialService::class);
    expect(fn () => Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])->call('sortComponent', '2:text', 0))
        ->toThrow(RuntimeException::class, 'Audit unavailable');
    expect(array_column($settings->fresh()->components(), 'title'))->toBe(['Component 1', 'Component 2', 'Component 3'])
        ->and(AuditEvent::query()->count())->toBe($before)
        ->and(AdminNotification::query()->count())->toBe(0);
});
