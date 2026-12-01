<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Content\CustomPageEditorialService;
use App\Filament\Pages\CustomPageWorkspace;
use App\Filament\Support\RichTextEditorPlugin;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\CustomPageSetting;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Domain\Content\SiteSectionEditorialService;
use Illuminate\Support\Facades\DB;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

require_once __DIR__.'/CustomPageFixtures.php';

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    config()->set('analytics.matomo.reporting_enabled', false);
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

it('keeps a changed component safe from a stale mounted editor', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Concurrent component', 'concurrent-component');
    $settings->update(['blocks' => [['type' => 'text', 'published' => true, 'name' => 'Original', 'body' => 'Original body']]]);
    $component = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text']);
    app(CustomPageEditorialService::class)->updateBlock($settings, 0, 'text',
        ['type' => 'text', 'published' => true, 'name' => 'Concurrent', 'body' => 'Concurrent body']);
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    $component->fillForm(['name' => 'Stale title', 'body' => 'Stale body'])->callMountedAction()
        ->assertHasFormErrors(['type'])->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'danger');
    expect($settings->fresh()->components()[0]['body'])->toBe('Concurrent body')
        ->and(AuditEvent::query()->count())->toBe($before)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(0)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe(1);
});

it('saves a component once refreshes its projection and repeats without audit or feedback', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Feedback component', 'feedback-component');
    $settings->update(['blocks' => [['type' => 'text', 'published' => true, 'name' => 'Original', 'body' => 'Body']]]);
    $before = AuditEvent::query()->count();
    $component = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text'])
        ->fillForm(['name' => 'Persisted title', 'body' => 'Persisted body'])->callMountedAction()
        ->assertHasNoFormErrors()->assertSee('Persisted title');
    expect($settings->fresh()->components()[0]['name'])->toBe('Persisted title')
        ->and(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($component->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $component->callMountedAction()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($before + 1)->and(AdminNotification::query()->count())->toBe(1);
});

it('rejects Custom Page component requests after administrative access is lost', function (bool $guest): void {
    $actor = Auth::user();
    [$section, $settings] = customPageWorkspaceRecord('Protected component', 'protected-component');
    $component = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id]);
    if ($guest) {
        Auth::guard('web')->logout();
    } else {
        $actor->forceFill(['is_admin' => false])->save();
    }
    $component->mountAction('addComponent')->assertForbidden();
    expect($settings->fresh()->components())->toBe([]);
})->with(['guest' => true, 'revoked admin' => false]);

it('rolls back component edits when auditing fails and allows a clean retry', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Atomic component', 'atomic-component');
    $settings->update(['blocks' => [['type' => 'text', 'published' => true, 'name' => 'Original', 'body' => 'Original body']]]);
    $before = AuditEvent::query()->count();
    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text'])
        ->fillForm(['name' => 'Changed', 'body' => 'Changed body']);
    $realAudit = app(AdminAuditService::class);
    $audit = Mockery::mock($realAudit);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(CustomPageEditorialService::class);
    try {
        expect(fn () => $editor->callMountedAction())->toThrow(RuntimeException::class, 'Audit unavailable');
        expect($settings->fresh()->components()[0]['name'])->toBe('Original')
            ->and($settings->fresh()->components()[0]['body'])->toBe('Original body')
            ->and(AuditEvent::query()->count())->toBe($before)
            ->and(AdminNotification::query()->count())->toBe(0);
    } finally {
        app()->instance(AdminAuditService::class, $realAudit);
        app()->forgetInstance(CustomPageEditorialService::class);
    }
    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text'])
        ->fillForm(['name' => 'Changed', 'body' => 'Changed body'])->callMountedAction()
        ->assertHasNoFormErrors()->assertSee('Changed')->assertDispatched('admin-header-notification');
    expect($settings->fresh()->components()[0]['body'])->toBe('<p>Changed body</p>')
        ->and(AuditEvent::query()->count())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1);
});

it('keeps Change type reachable when filtering makes drag sorting unavailable', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Filtered type conversion', 'filtered-type-conversion');
    $settings->update(['blocks' => customPageWorkspaceBlocks(3)]);

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->set('componentSearch', 'Component 2')
        ->mountAction('changeComponentType', [
            'componentIndex' => 1,
            'componentType' => 'text',
            'targetType' => 'layout',
        ])
        ->callMountedAction()
        ->assertHasNoErrors();

    $blocks = $settings->fresh()->components();
    expect($blocks[1]['type'])->toBe('layout')
        ->and($blocks[0]['type'])->toBe('text')
        ->and($blocks[2]['type'])->toBe('text');
});

it('persists consecutive component edits without closing the autosaving dialog', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Edit component', 'edit-component');
    $settings->update(['blocks' => [[
        'type' => 'text',
        'published' => true,
        'name' => 'Original heading',
        'body' => 'Original content',
    ]]]);

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text'])
        ->fillForm([
                        'name' => 'Revised heading',
            'body' => 'Revised content',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSee('Edit component');

    $first = $settings->fresh()->components()[0];
    expect($first['published'])->toBeTrue()
        ->and($first['name'])->toBe('Revised heading')
        ->and($first['body'])->toBe('<p>Revised content</p>');

    $formatted = '<p data-artist-line-spacing="2.0"><span class="color" data-color="#1457a4">Painted light</span> <a href="https://example.org/studio">Studio notes</a></p><table><tbody><tr><th>Year</th></tr><tr><td>2026</td></tr></tbody></table>';
    $editor->fillForm([
                'name' => 'Revised heading',
        'body' => $formatted,
    ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSee('Edit component');

    $persisted = $settings->fresh()->components()[0]['body'];
    $expected = ['data-artist-line-spacing="2.0"', 'data-color="#1457a4"', 'Painted light', 'href="https://example.org/studio"', 'Studio notes', '<table', '<td>2026</td>'];
    expect($persisted)->toContain(...$expected);

    $reopened = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'text']);
    $rendered = RichContentRenderer::make(
        $reopened->get('mountedActions.0.data.body'),
    )->plugins([RichTextEditorPlugin::make()])->toHtml();
    expect($rendered)->toContain(...$expected);
});

it('opens and saves the third Rich Text component from its absolute row target', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Targeted editor', 'targeted-editor');
    $settings->update(['blocks' => [
        ['type' => 'text', 'published' => true, 'name' => null, 'body' => 'First text'],
        CustomPageSetting::layoutBlock(true),
        ['type' => 'text', 'published' => true, 'name' => null, 'body' => 'Third text'],
    ]]);

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editComponent', ['componentIndex' => 2, 'componentType' => 'text'])
        ->assertMountedActionModalSee('Edit component')
        ->fillForm([
            'type' => 'text',
                        'name' => 'Third heading',
            'body' => 'Updated third text',
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSee('Edit component');

    $components = $settings->fresh()->components();
    expect($components)->toHaveCount(3)
        ->and($components[0]['body'])->toBe('First text')
        ->and($components[1]['type'])->toBe('layout')
        ->and($components[2]['name'])->toBe('Third heading')
        ->and($components[2]['body'])->toBe('<p>Updated third text</p>');
});

it('edits Contact name and toggles using the current three child settings', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Contact editing', 'contact-editing');
    $settings->update(['blocks' => [[
        'type' => 'contact',
        'published' => true,
        'children' => [
            ['type' => 'public_email', 'published' => true],
            ['type' => 'social_links', 'published' => true, 'social_platforms' => []],
            ['type' => 'contact_form', 'published' => true],
        ],
    ]]]);

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->assertDontSee('Contact item')
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'contact'])
        ->fillForm([
            'type' => 'contact',
                        'name' => 'Get in touch',
            'contact_email_enabled' => false,
            'contact_social_enabled' => true,
            'contact_social_platforms' => [],
            'contact_form_enabled' => true,
        ])
        ->call('callMountedAction')
        ->assertHasNoFormErrors();

    $contact = $settings->fresh()->components()[0];
    $children = collect($settings->fresh()->contactChildren($contact))->keyBy('type');
    expect($contact['name'])->toBe('Get in touch')
        ->and($children['public_email']['published'])->toBeFalse()
        ->and($children['social_links']['published'])->toBeTrue()
        ->and($children['contact_form'])->toBe(['type' => 'contact_form', 'published' => true]);

    $preview = Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()]);
    expect($preview->get('components')[0]['name'])->toBe('Get in touch');
    expect($preview->get('components')[0]['content'])->toMatchArray([
        'primary' => 'Contact',
        'secondary' => 'Social Media Links, Contact Form',
        'meta' => '',
    ]);
    expect($preview->get('components'))->toHaveCount(1);
});

it('offers every configured General social profile without a global visibility switch', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Configured social profiles', 'configured-social-profiles');
    PublicContentSetting::general()->update(['social_links' => [
        ['platform' => 'instagram', 'url' => 'https://example.invalid/instagram'],
        ['platform' => 'facebook', 'url' => 'https://example.invalid/facebook', 'visible' => false],
    ]]);
    $profiles = PublicContentSetting::general()->fresh()->getAttribute('social_links');
    expect($profiles)->toHaveCount(2)
        ->and($profiles[0])->toMatchArray(['platform' => 'instagram', 'url' => 'https://example.invalid/instagram'])
        ->and($profiles[0])->not->toHaveKey('visible')
        ->and($profiles[1])->toMatchArray(['platform' => 'facebook', 'url' => 'https://example.invalid/facebook'])
        ->and($profiles[1])->not->toHaveKey('visible');

    $settings->update(['blocks' => [[
        'type' => 'contact', 'published' => true, 'name' => 'Original',
        'children' => [
            ['type' => 'public_email', 'published' => true],
            ['type' => 'social_links', 'published' => true, 'social_platforms' => ['instagram', 'facebook']],
            ['type' => 'contact_form', 'published' => true],
        ],
    ]]]);

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->assertSet('availableSocialPlatforms', ['instagram' => 'Instagram', 'facebook' => 'Facebook'])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'contact']);

    $editor->fillForm(['name' => 'Updated contact'])->callMountedAction()
        ->assertHasNoFormErrors()
        ->assertDispatched('admin-header-notification')
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSee('Edit component');

    $contact = $settings->fresh()->components()[0];
    $social = collect($settings->fresh()->contactChildren($contact))->firstWhere('type', 'social_links');
    expect($contact['name'])->toBe('Updated contact')
        ->and($social['social_platforms'])->toBe(['instagram', 'facebook'])
        ->and(AdminNotification::query()->count())->toBe(1);

    $editor->set('mountedActions.0.data.contact_social_selected.instagram', false)
        ->call('callMountedAction')
        ->assertHasNoFormErrors();

    $contact = $settings->fresh()->components()[0];
    $social = collect($settings->fresh()->contactChildren($contact))->firstWhere('type', 'social_links');
    expect($contact['name'])->toBe('Updated contact')
        ->and($social['social_platforms'])->toBe(['facebook']);
});

it('retains disabled Contact settings for later re-enabling', function (): void {
    PublicContentSetting::general()->update(['social_links' => [
        ['platform' => 'instagram', 'url' => 'https://example.test/artist'],
    ]]);
    [$section, $settings] = customPageWorkspaceRecord('Hidden Contact settings', 'hidden-contact-settings');
    $settings->update(['blocks' => [[
        'type' => 'contact',
        'name' => 'Reach us',
        'children' => [
            ['type' => 'public_email', 'published' => true],
            ['type' => 'social_links', 'published' => true, 'social_platforms' => ['instagram']],
            ['type' => 'contact_form', 'published' => true],
        ],
    ]]]);
    // A hidden form field must not reset previously authored child settings.
    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'contact'])
        ->fillForm([
            'type' => 'contact',
                        'name' => 'Reach us',
            'contact_email_enabled' => true,
            'contact_social_enabled' => false,
            'contact_form_enabled' => false,
        ])
        ->call('callMountedAction')
        ->assertHasNoFormErrors();

    $children = collect($settings->fresh()->components()[0]['children'])->keyBy('type');
    expect($children['social_links']['published'])->toBeFalse()
        ->and($children['social_links']['social_platforms'])->toBe(['instagram'])
        ->and($children['contact_form'])->toBe(['type' => 'contact_form', 'published' => false]);
});

it('creates Contact with all three options enabled by default and an editable heading', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Default Contact', 'default-contact');

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('addComponent')
        ->fillForm([
            'type' => 'contact',
                        'name' => 'Contact Lars',
            'contact_email_enabled' => true,
            'contact_social_enabled' => true,
            'contact_social_platforms' => [],
            'contact_form_enabled' => true,
        ])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    $contact = $settings->fresh()->components()[0];
    expect($contact['name'])->toBe('Contact Lars')
        ->and(array_column($contact['children'], 'type'))->toBe(['public_email', 'social_links', 'contact_form'])
        ->and(array_column($contact['children'], 'published'))->toBe([true, true, true]);

    $workspace = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id]);
    expect($workspace->get('components')[0]['name'])->toBe('Contact Lars');
    expect($workspace->get('components')[0]['content'])->toMatchArray([
        'primary' => 'Contact',
        'secondary' => 'Public Email, Social Media Links, Contact Form',
        'meta' => '',
    ]);
});

it('edits image size in the owning component and keeps legacy 100% implicit', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Image sizing', 'image-sizing');
    $image = [
        'type' => 'image',
        'published' => false,
        'media_asset_id' => null,
        'image_decorative' => false,
    ];
    $settings->update(['blocks' => [$image]]);
    expect($settings->fresh()->components()[0])->not->toHaveKey('image_scale_percent');

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'image'])
        ->assertMountedActionModalSee('Media size')
        ->assertActionDataSet(['image_scale_percent' => CustomPageSetting::DEFAULT_IMAGE_SCALE_PERCENT]);

    $service = app(CustomPageEditorialService::class);
    expect($service->updateBlock($settings, 0, 'image', $image))->toBeFalse();

    $scaled = [...$image, 'image_scale_percent' => 150];
    expect($service->updateBlock($settings, 0, 'image', $scaled))->toBeTrue();
    expect($settings->fresh()->components()[0]['image_scale_percent'])->toBe(150);
    expect(CustomPageSetting::imageScalePercent($settings->fresh()->components()[0]))->toBe(150);

    expect($service->updateBlock($settings, 0, 'image', $scaled))->toBeFalse();
    expect($service->updateBlock($settings, 0, 'image', $image))->toBeTrue();
    expect($settings->fresh()->components()[0])->not->toHaveKey('image_scale_percent');
    expect(CustomPageSetting::imageScalePercent($settings->fresh()->components()[0]))->toBe(100);
});

it('rejects out-of-range and noninteger image sizes without changing the saved component', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Image sizing bounds', 'image-sizing-bounds');
    $image = ['type' => 'image', 'published' => false, 'media_asset_id' => null, 'image_decorative' => false];
    $settings->update(['blocks' => [$image]]);
    $before = $settings->fresh()->components();

    foreach ([24, 201, '80.5', 'invalid'] as $invalid) {
        expect(fn () => $settings->update(['blocks' => [[...$image, 'image_scale_percent' => $invalid]]]))
            ->toThrow(ValidationException::class);
        expect($settings->fresh()->components())->toBe($before);
    }

    $settings->update(['blocks' => [[...$image, 'image_scale_percent' => '175']]]);
    expect($settings->fresh()->components()[0]['image_scale_percent'])->toBe(175);

});

it('renders a scaled image and derives move permissions after filtering and pagination', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Image projection', 'image-projection');
    $settings->update(['blocks' => [
        [
            'type' => 'image',
            'published' => false,
            'media_asset_id' => null,
            'image_decorative' => false,
            'image_scale_percent' => 150,
        ],
        ['type' => 'text', 'published' => false, 'name' => 'Second component', 'body' => 'Text'],
        CustomPageSetting::layoutBlock(false),
    ]]);

    // Exercise the real GET that previously threw before the editor could open.
    $this->get('/admin/pages/custom/'.$section->getKey())->assertOk();

    $page = Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->assertSet('total', 3);

    $rows = $page->get('components');
    expect($rows)->toHaveCount(3)
        ->and($rows[0]['can_move_up'])->toBeFalse()
        ->and($rows[0]['can_move_down'])->toBeTrue()
        ->and($rows[1]['can_move_up'])->toBeTrue()
        ->and($rows[1]['can_move_down'])->toBeTrue()
        ->and($rows[2]['can_move_up'])->toBeTrue()
        ->and($rows[2]['can_move_down'])->toBeFalse();

    $page->set('componentType', 'image')->assertSet('total', 1);
    $filtered = $page->get('components');
    expect($filtered[0]['can_move_up'])->toBeFalse()
        ->and($filtered[0]['can_move_down'])->toBeFalse();

    $page->set('componentType', 'any')
        ->set('componentSearch', 'Second component')
        ->assertSet('total', 1);
    $searched = $page->get('components');
    expect($searched[0]['can_move_up'])->toBeFalse()
        ->and($searched[0]['can_move_down'])->toBeFalse();
});

it('autosaves an image selection without closing the editor and notifies once per real change', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Image replacement', 'image-replacement');

    $createImage = static fn (string $filename): MediaAsset => MediaAsset::query()->create([
        'storage_key' => 'originals/'.$filename,
        'original_filename' => $filename,
        'mime_type' => 'image/jpeg',
        'byte_size' => 4,
        'sha256' => hash('sha256', $filename),
        'state' => 'available',
        'alt_text' => 'Artist image',
    ]);
    $first = $createImage('first-image.jpg');
    $replacement = $createImage('replacement-image.jpg');
    $settings->update(['blocks' => [[
        'type' => 'image',
        'published' => true,
        'media_asset_id' => $first->getKey(),
        'image_decorative' => false,
        'image_scale_percent' => 50,
    ]]]);

    $notificationsBefore = AdminNotification::query()->count();
    $auditsBefore = AuditEvent::query()
        ->where('action', 'site_section.updated')
        ->where('entity_type', 'site_section')
        ->where('entity_id', $section->getKey())
        ->count();

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'image'])
        ->assertSet('mountedActions.0.data.media_asset_id', $first->getKey())
        ->assertSet('mountedActions.0.data.image_scale_percent', 50)
        ->set('mountedActions.0.data.media_asset_id', (string) $replacement->getKey())
        ->assertHasNoFormErrors()
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSee('replacement-image.jpg')
        ->assertDispatched('admin-header-notification');

    $updated = $settings->fresh()->components()[0];
    expect($updated['media_asset_id'])->toBe((int) $replacement->getKey())
        ->and($updated['image_scale_percent'])->toBe(50)
        ->and($updated['image_decorative'])->toBeFalse()
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1)
        ->and(AuditEvent::query()
            ->where('action', 'site_section.updated')
            ->where('entity_type', 'site_section')
            ->where('entity_id', $section->getKey())
            ->count())->toBe($auditsBefore + 1);

    // A second form-level autosave must not duplicate the persisted mutation.
    $editor->call('callMountedAction')->assertHasNoFormErrors();
    expect(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'image'])
        ->assertSet('mountedActions.0.data.media_asset_id', $replacement->getKey())
        ->assertSet('mountedActions.0.data.image_scale_percent', 50);
});

it('edits a Rich Text component and its Layout assignment through the owning dialog', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Layout assignment', 'layout-assignment');
    $layout = CustomPageSetting::layoutBlock(true);
    $areaId = $layout['areas'][0]['id'];
    $settings->update(['blocks' => [
        $layout,
        ['type' => 'text', 'name' => 'Curriculum Vitae', 'body' => '<p>Lives and works in Hamburg</p>'],
    ]]);

    $storedLayout = $settings->fresh()->components()[0];
    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editComponent', ['componentIndex' => 1, 'componentType' => 'text'])
        ->assertMountedActionModalSee('Placement')
        ->fillForm(['layout_area_id' => $areaId, 'body' => '<p>Updated biography</p>'])
        ->callMountedAction()->assertHasNoFormErrors();

    $blocks = $settings->fresh()->components();
    expect($blocks)->toHaveCount(2)
        ->and($blocks[0])->toBe($storedLayout)
        ->and($blocks[1]['layout_area_id'])->toBe($areaId)
        ->and($blocks[1]['body'])->toBe('<p>Updated biography</p>');

    $editor->fillForm(['layout_area_id' => null])->callMountedAction()->assertHasNoFormErrors();
    $restored = $settings->fresh()->components();
    expect($restored[1])->not->toHaveKey('layout_area_id')
        ->and($restored[1]['body'])->toBe('<p>Updated biography</p>');
});

it('protects stale media and Layout edits through the mounted validation owner', function (string $operation): void {
    [$section, $settings] = customPageWorkspaceRecord('Protected image', 'protected-image');
    $asset = customPageWorkspaceImage('protected-image');
    $replacement = customPageWorkspaceImage('replacement');
    $settings->update(['blocks' => [
        ['type' => 'image', 'media_asset_id' => $asset->id, 'image_decorative' => true],
        ['type' => 'text', 'name' => 'Original', 'body' => 'Original body'],
    ]]);
    $layout = CustomPageSetting::layoutBlock(true);
    $settings->update(['blocks' => [...$settings->fresh()->components(), $layout]]);
    $index = $operation === 'layout' ? 1 : 0;
    $type = $index === 1 ? 'text' : 'image';
    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => $index, 'componentType' => $type]);
    $block = $settings->fresh()->components()[$index];
    $block[$type === 'text' ? 'body' : 'image_scale_percent'] = $type === 'text' ? 'Concurrent content' : 75;
    app(CustomPageEditorialService::class)->updateBlock($settings, $index, $type, $block);
    app(AdminActivityNotificationContext::class)->discard();
    $before = $settings->fresh()->components();
    $audits = AuditEvent::query()->count();
    if ($operation === 'autosave') {
        $editor->set('mountedActions.0.data.media_asset_id', (string) $replacement->id);
    } else {
        $editor->fillForm($operation === 'layout' ? ['layout_area_id' => $layout['areas'][0]['id']] : ['image_scale_percent' => 50])
            ->callMountedAction();
    }
    $editor->assertHasFormErrors(['type'])->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'danger');
    expect($settings->fresh()->components())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(0)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe(1);
})->with(['autosave', 'save', 'layout']);

it('rolls back content and Layout assignment together when auditing fails', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Atomic layout', 'atomic-layout');
    $layout = CustomPageSetting::layoutBlock(true);
    $areaId = $layout['areas'][0]['id'];
    $settings->update(['blocks' => [
        $layout,
        ['type' => 'text', 'name' => 'Original', 'body' => '<p>Original body</p>'],
    ]]);
    $before = $settings->fresh()->components();
    $audits = AuditEvent::query()->count();
    $notifications = AdminNotification::query()->count();
    $realAudit = app(AdminAuditService::class);
    $audit = Mockery::mock($realAudit);
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Layout audit failed'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(CustomPageEditorialService::class);
    try {
        $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
            ->mountAction('editComponent', ['componentIndex' => 1, 'componentType' => 'text'])
            ->fillForm(['body' => '<p>Edited content</p>', 'layout_area_id' => $areaId]);
        expect(fn () => $editor->callMountedAction())->toThrow(RuntimeException::class, 'Layout audit failed');
        expect($settings->fresh()->components())->toBe($before)
            ->and(AuditEvent::query()->count())->toBe($audits)
            ->and(AdminNotification::query()->count())->toBe($notifications);
    } finally {
        app()->instance(AdminAuditService::class, $realAudit);
        app()->forgetInstance(CustomPageEditorialService::class);
    }

    $editor = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 1, 'componentType' => 'text'])
        ->fillForm(['body' => '<p>Edited content</p>', 'layout_area_id' => $areaId])
        ->callMountedAction()->assertHasNoFormErrors()->assertDispatched('admin-header-notification');

    $blocks = $settings->fresh()->components();
    expect($blocks[1]['body'])->toBe('<p>Edited content</p>')
        ->and($blocks[1]['layout_area_id'])->toBe($areaId)
        ->and(AuditEvent::query()->count())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);
    $editor->callMountedAction()->assertNotDispatched('admin-header-notification');
    expect(AuditEvent::query()->count())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);
});

it('rejects an invalid image replacement at the mounted field without mutation or false success', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Invalid replacement', 'invalid-replacement');
    $asset = customPageWorkspaceImage('invalid-replacement');
    $settings->update(['blocks' => [['type' => 'image', 'media_asset_id' => $asset->id, 'image_decorative' => true]]]);
    $before = $settings->fresh()->components();
    $audits = AuditEvent::query()->count();
    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'image'])
        ->set('mountedActions.0.data.media_asset_id', '0')
        ->assertHasFormErrors(['media_asset_id'])->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'danger');
    expect($settings->fresh()->components())->toBe($before)
        ->and(AuditEvent::query()->count())->toBe($audits)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(0)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe(1);
});

it('reorders and publishes Custom Page components in the editor', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
    [$section, $settings] = customPageWorkspaceRecord('Dialog reorder', 'dialog-reorder');
    $settings->update(['blocks' => [
        ['type' => 'text', 'published' => true, 'name' => 'First', 'body' => 'One'],
        ['type' => 'text', 'published' => true, 'name' => 'Second', 'body' => 'Two'],
    ]]);

    $dialog = Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('editComponent', ['componentIndex' => 1, 'componentType' => 'text'])
        ->assertSet('mountedActions.0.name', 'editComponent');
    $dialog->mountAction('dialogMoveUp')
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSet('mountedActions.0.arguments.componentIndex', 0);
    expect(array_column($settings->fresh()->components(), 'name'))->toBe(['Second', 'First']);
    expect($dialog->instance()->getMountedAction()->getModalAction('dialogMoveUp')->isDisabled())->toBeTrue();

    $dialog->mountAction('dialogTogglePublication')
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSet('mountedActions.0.arguments.componentIndex', 0);
    expect($settings->fresh()->components()[0]['published'])->toBeFalse();

    $dialog->mountAction('dialogMoveDown')
        ->assertSet('mountedActions.0.name', 'editComponent')
        ->assertSet('mountedActions.0.arguments.componentIndex', 1);
    expect(array_column($settings->fresh()->components(), 'name'))->toBe(['First', 'Second']);
    expect($dialog->instance()->getMountedAction()->getModalAction('dialogMoveDown')->isDisabled())->toBeTrue();
});

it('persists image alignment and video playback preferences in the shared component editor', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Image presentation', 'image-presentation');
    $settings->update(['blocks' => [[
        'type' => 'image', 'published' => false, 'media_asset_id' => null,
        'image_decorative' => false, 'image_alignment' => 'center',
        'video_controls_enabled' => false,
    ]]]);

    $image = $settings->fresh()->components()[0];
    expect(CustomPageSetting::imageAlignment($image))->toBe('center')
        ->and($image)->not->toHaveKey('video_controls_enabled');

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'image'])
        ->assertActionDataSet([
            'image_alignment' => 'center',
        ]);

    $settings->update(['blocks' => [[
        'type' => 'video', 'published' => false, 'media_asset_id' => null,
        'video_controls_enabled' => false,
    ]]]);
    $video = $settings->fresh()->components()[0];
    expect(CustomPageSetting::videoControls($video))->toBeFalse();
    Livewire::test(CustomPageWorkspace::class, ['section' => $section->getKey()])
        ->mountAction('editComponent', ['componentIndex' => 0, 'componentType' => 'video'])
        ->assertActionDataSet(['video_controls_enabled' => false]);

    $settings->update(['blocks' => [[
        'type' => 'image', 'published' => false, 'media_asset_id' => null,
        'image_decorative' => false,
    ]]]);
    $defaultImage = $settings->fresh()->components()[0];
    expect($defaultImage)->not->toHaveKey('video_controls_enabled')
        ->and(CustomPageSetting::videoControls($defaultImage))->toBeTrue();
});

it('rejects duplicate Legal Disclaimer components and stale type conversion without mutating the existing document', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Protected component types', 'protected-component-types');
    $service = app(CustomPageEditorialService::class);
    $service->addBlock($settings, ['type' => 'legal_disclaimer', 'published' => true]);
    $service->addBlock($settings, ['type' => 'text', 'name' => 'Editorial text', 'published' => true, 'body' => '<p>Retained text</p>']);
    $original = $settings->fresh()->components();
    $before = AuditEvent::query()->count();

    expect(fn () => $service->addBlock($settings, ['type' => 'legal_disclaimer', 'published' => true]))->toThrow(ValidationException::class);
    expect(fn () => $service->convertBlock($settings, 1, 'text', 'legal_disclaimer'))->toThrow(ValidationException::class);
    expect(fn () => $service->convertBlock($settings, 1, 'image', 'empty_space'))->toThrow(ValidationException::class);
    expect($settings->fresh()->components())->toBe($original)
        ->and(AuditEvent::query()->count())->toBe($before);
});

it('allows explicit cleanup of a stored obsolete component without deleting a borrowed native Page', function (): void {
    [$section, $settings] = customPageWorkspaceRecord('Obsolete component owner', 'obsolete-component-owner');
    $unrelated = app(SiteSectionEditorialService::class)->createHeroGallery('Independent Hero', 'independent-hero-cleanup');
    $service = app(CustomPageEditorialService::class);
    // Historical malformed data must enter at the historical persistence boundary,
    // not by relaxing validation for new component creation.
    $obsolete = [
        'id' => 'historic-hero-component', 'type' => 'hero_artworks',
        'name' => 'Obsolete Hero', 'published' => true, 'page_id' => (int) $unrelated->id,
    ];
    DB::table('custom_page_settings')->where('id', $settings->id)
        ->update(['blocks' => json_encode([$obsolete], JSON_THROW_ON_ERROR)]);
    $settings->refresh();
    // PostgreSQL JSONB reorders object keys; compare against the actual stored snapshot.
    expect($settings->components())->toEqual([$obsolete]);
    $obsolete = $settings->components()[0];
    app(AdminActivityNotificationContext::class)->discard();
    $before = AuditEvent::query()->count();
    expect(fn () => $service->deleteBlock($settings, 0, 'hero_artworks'))->toThrow(ValidationException::class);
    expect($settings->fresh()->components())->toBe([$obsolete])
        ->and(AuditEvent::query()->count())->toBe($before);

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->call('setComponentPublished', 0, 'hero_artworks', false)
        ->assertDispatched('admin-header-notification');
    $hidden = [...$obsolete, 'published' => false];
    expect($settings->fresh()->components())->toBe([$hidden]);
    expect(fn () => $service->updateBlock($settings, 0, 'hero_artworks', $obsolete))->toThrow(ValidationException::class);
    expect($settings->fresh()->components())->toBe([$hidden]);

    Livewire::test(CustomPageWorkspace::class, ['section' => $section->id])
        ->mountAction('deleteComponent', ['componentIndex' => 0, 'componentType' => 'hero_artworks'])
        ->callMountedAction()->assertHasNoFormErrors()->assertDispatched('admin-header-notification');
    expect($settings->fresh()->components())->toBe([])
        ->and(SiteSection::query()->whereKey($unrelated->id)->exists())->toBeTrue();
});
