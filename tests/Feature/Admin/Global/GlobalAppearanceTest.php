<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\PublicAppearance;
use App\Domain\Content\RegionalFormats;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\GlobalSettings;
use App\Models\AdminNotification;
use App\Models\ContactMessage;
use App\Models\PublicContentSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

it('restricts title alignment inside the frame and preserves center outside it', function (): void {
    expect(PublicAppearance::headerAlignmentOptions('inside'))->toBe([
        'left' => 'Left',
        'right' => 'Right',
    ])->and(PublicAppearance::presentedHeaderAlignment('center', 'inside'))->toBe('left');
    expect(PublicAppearance::headerPosition('outside'))->toBe('inside')
        ->and(PublicAppearance::presentedHeaderAlignment('center', 'outside'))->toBe('left');
    foreach (['above', 'below'] as $position) {
        expect(PublicAppearance::headerAlignmentOptions($position))->toHaveKey('center')
            ->and(PublicAppearance::presentedHeaderAlignment('center', $position))->toBe('center');
    }

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_name_position' => 'above',
        'header_name_alignment' => 'center',
    ]);

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.header_name_alignment', 'center')
        ->set('data.header_name_position', 'below')
        ->assertSet('data.header_name_alignment', 'center')
        ->set('data.header_name_position', 'inside')
        ->assertSet('data.header_name_alignment', 'left')
        ->assertHasNoErrors();

    expect(PublicContentSetting::general()->getAttribute('header_name_position'))->toBe('inside')
        ->and(PublicContentSetting::general()->getAttribute('header_name_alignment'))->toBe('left');
});

it('reopens the title controls with their saved off values and suppresses no-op feedback', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_name_visible' => true,
        'header_name_auto_scale' => true,
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();

    $general = Livewire::test(GlobalSettings::class);
    foreach (['header_name_auto_scale' => ['1', '0'], 'header_name_visible' => [true, false]] as $field => [$on, $off]) {
        $general->assertSet("data.{$field}", $on)
            ->set("data.{$field}", $off)
            ->assertDispatched('global-appearance-updated')
            ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'success');
        expect(PublicContentSetting::general()->fresh()->getAttribute($field))->toBeFalse();
    }

    $reopened = Livewire::test(GlobalSettings::class)
        ->assertSet('data.header_name_visible', false)
        ->assertSet('data.header_name_auto_scale', '0');
    $reopened->set('data.header_name_visible', false)->assertNotDispatched('admin-header-notification');
    expect(generalSettingsAuditCount())->toBe($before + 2)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(2);
});

it('validates and persists the configured Menu type', function (): void {
    $page = Livewire::test(GlobalSettings::class)
        ->assertSet('data.menu_type', 'cyclic_inline')
        ->assertHasNoErrors();
    $page->set('data.menu_type', 'cyclic_inline')->assertHasNoErrors();
    expect(PublicContentSetting::general()->getAttribute('menu_type'))->toBe('cyclic_inline');

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.menu_type', 'cyclic_inline')
        ->assertHasNoErrors();

    expect(fn () => app(AdminSettingsService::class)->updatePublicContent(
        PublicContentSetting::general(),
        ['menu_type' => 'unimplemented_dropdown'],
    ))->toThrow(ValidationException::class);
});

it('saves a first solid color as one complete action and repeats silently', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['background_mode' => null, 'background_color' => '#123456']);
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();
    $component = Livewire::test(GlobalSettings::class)->call('persistAppearanceColor', 'primary', '#ABCDEF');
    expect(PublicContentSetting::general()->background_mode)->toBe('solid')
        ->and(PublicContentSetting::general()->background_color)->toBe('#ABCDEF')
        ->and(generalSettingsAuditCount())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1)
        ->and(collect($component->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')->count())->toBe(1);
    $component->call('persistAppearanceColor', 'primary', '#ABCDEF')->assertNotDispatched('admin-header-notification');
    expect(generalSettingsAuditCount())->toBe($before + 1);
});

it('rolls back the complete first color action when its color is invalid', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['background_mode' => null, 'background_color' => '#123456']);
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();
    $component = Livewire::test(GlobalSettings::class)->call('persistAppearanceColor', 'primary', 'invalid')
        ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'danger');
    $saved = PublicContentSetting::query()->findOrFail(1);
    expect($saved->background_mode)->toBeNull()->and($saved->background_color)->toBe('#123456')
        ->and(generalSettingsAuditCount())->toBe($before)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(0)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe(1);
    $component->call('persistAppearanceColor', 'primary', '#ABCDEF')->assertHasNoErrors();
    expect(PublicContentSetting::general()->background_mode)->toBe('solid')
        ->and(PublicContentSetting::general()->background_color)->toBe('#ABCDEF')
        ->and(generalSettingsAuditCount())->toBe($before + 1)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(1);
});

it('commits a mode switch and its effective solid color with one feedback', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['background_mode' => null, 'background_color' => '#123456']);
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();
    Livewire::test(GlobalSettings::class)->set('data.background_mode', 'solid')->assertDispatched('admin-header-notification');
    expect(PublicContentSetting::general()->background_mode)->toBe('solid')
        ->and(PublicContentSetting::general()->background_color)->toBe('#777777')
        ->and(generalSettingsAuditCount())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe(1);
});

require_once __DIR__.'/GlobalFixtures.php';

it('updates separate persisted solid and gradient colors through the shared controls', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_mode' => 'solid',
        'background_color' => '#123456',
        'background_gradient_start' => '#112233',
        'background_gradient_end' => '#445566',
    ]);

    $component = Livewire::test(GlobalSettings::class)
        ->assertSet('data.background_primary_color', '#123456')
        ->assertSet('data.background_secondary_color', null)
        ->set('data.background_mode', 'gradient')
        ->call('syncAppearanceControlState')
        ->assertSet('data.background_primary_color', '#112233')
        ->assertSet('data.background_secondary_color', '#445566')
        ->call('persistAppearanceColor', 'primary', '#AABBCC')
        ->call('persistAppearanceColor', 'secondary', '#DDEEFF');

    $fresh = PublicContentSetting::general();
    expect($fresh->getAttribute('background_gradient_start'))->toBe('#AABBCC')
        ->and($fresh->getAttribute('background_gradient_end'))->toBe('#DDEEFF')
        ->and($fresh->getAttribute('background_color'))->toBe('#123456');

    $component
        ->set('data.background_mode', 'solid')
        ->call('syncAppearanceControlState')
        ->call('persistAppearanceColor', 'primary', '#ABCDEF');

    $fresh = PublicContentSetting::general();
    expect($fresh->getAttribute('background_color'))->toBe('#ABCDEF')
        ->and($fresh->getAttribute('background_gradient_start'))->toBe('#AABBCC')
        ->and($fresh->getAttribute('background_gradient_end'))->toBe('#DDEEFF');
});

it('treats legacy default background as solid 777777 without writing on mount', function (): void {
    $settings = PublicContentSetting::general();
    app(AdminSettingsService::class)->updatePublicContent($settings, [
        'background_mode' => null,
        'background_color' => '#123456',
    ]);
    $auditBefore = generalSettingsAuditCount();

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.background_mode', 'solid')
        ->assertSet('data.background_primary_color', '#777777');

    $fresh = PublicContentSetting::general();
    expect($fresh->getAttribute('background_mode'))->toBeNull()
        ->and($fresh->getAttribute('background_color'))->toBe('#123456')
        ->and(generalSettingsAuditCount())->toBe($auditBefore);
});

it('validates and canonicalizes structured public background settings', function (): void {
    $settings = PublicContentSetting::general();

    app(AdminSettingsService::class)->updatePublicContent($settings, [
        'background_mode' => 'gradient',
        'background_gradient_start' => 'a1b2c3',
        'background_gradient_end' => '#d4e5f6',
        'background_gradient_angle' => 315,
    ]);

    $fresh = PublicContentSetting::general();
    expect($fresh->getAttribute('background_mode'))->toBe('gradient')
        ->and($fresh->getAttribute('background_gradient_start'))->toBe('#A1B2C3')
        ->and($fresh->getAttribute('background_gradient_end'))->toBe('#D4E5F6')
        ->and($fresh->getAttribute('background_gradient_angle'))->toBe(315)
        ->and(PublicAppearance::backgroundCss($fresh))->toBe('linear-gradient(315deg, #A1B2C3, #D4E5F6) fixed');

    expect(fn () => app(AdminSettingsService::class)->updatePublicContent($fresh, ['background_mode' => 'url(javascript:alert(1))']))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(AdminSettingsService::class)->updatePublicContent($fresh, ['background_color' => '#fff;position:fixed']))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(AdminSettingsService::class)->updatePublicContent($fresh, ['background_gradient_angle' => 361]))
        ->toThrow(ValidationException::class);
});

it('renders only committed default solid and gradient appearance through a request-local CSP nonce', function (): void {
    $actor = User::query()->firstOrFail();
    $settings = PublicContentSetting::general();
    app(AdminSettingsService::class)->updatePublicContent($settings, [
        'background_mode' => null,
        'background_color' => null,
        'background_gradient_start' => null,
        'background_gradient_end' => null,
        'background_gradient_angle' => null,
    ]);

    $defaultResponse = $this->get(route('home'))->assertOk();
    $defaultCsp = (string) $defaultResponse->headers->get('Content-Security-Policy');
    $defaultHtml = (string) $defaultResponse->getContent();
    $defaultNonce = generalPublicStyleNonce($defaultResponse);

    expect($defaultCsp)->toContain("style-src 'self' 'nonce-{$defaultNonce}'")
        ->and($defaultCsp)->not->toContain("'unsafe-inline'")
        ->and($defaultHtml)->not->toContain('--public-page:');

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_mode' => 'solid',
        'background_color' => '#123456',
    ]);

    $stagedSolidHtml = (string) $this->get(route('home'))->assertOk()->getContent();
    expect($stagedSolidHtml)->not->toContain('--public-page: #123456');

    app(PublicationService::class)->commit($actor, 'Publish solid appearance');
    $solidResponse = $this->get(route('home'))->assertOk();
    $solidCsp = (string) $solidResponse->headers->get('Content-Security-Policy');
    $solidHtml = (string) $solidResponse->getContent();
    $solidNonce = generalPublicStyleNonce($solidResponse);

    expect($solidNonce)->not->toBe($defaultNonce)
        ->and($solidCsp)->toContain("'nonce-{$solidNonce}'")
        ->and($solidCsp)->not->toContain("'unsafe-inline'")
        ->and($solidHtml)->toContain('--public-page: #123456');
    generalAssertPublicStyleUsesNonce($solidHtml, $solidNonce, '--public-page: #123456');

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_mode' => 'gradient',
        'background_gradient_start' => '#112233',
        'background_gradient_end' => '#AABBCC',
        'background_gradient_angle' => 45,
    ]);

    $stagedGradientHtml = (string) $this->get(route('home'))->assertOk()->getContent();
    expect($stagedGradientHtml)->toContain('--public-page: #123456')
        ->and($stagedGradientHtml)->not->toContain('--public-page: linear-gradient(45deg, #112233, #AABBCC) fixed');

    app(PublicationService::class)->commit($actor, 'Publish gradient appearance');
    $gradientResponse = $this->get(route('home'))->assertOk();
    $gradientCsp = (string) $gradientResponse->headers->get('Content-Security-Policy');
    $gradientHtml = (string) $gradientResponse->getContent();
    $gradientNonce = generalPublicStyleNonce($gradientResponse);

    expect($gradientNonce)->not->toBe($solidNonce)
        ->and($gradientCsp)->toContain("'nonce-{$gradientNonce}'")
        ->and($gradientCsp)->not->toContain("'unsafe-inline'")
        ->and($gradientHtml)->toContain('--public-page: linear-gradient(45deg, #112233, #AABBCC) fixed')
        ->and($gradientHtml)->not->toContain('javascript:');
    generalAssertPublicStyleUsesNonce(
        $gradientHtml,
        $gradientNonce,
        '--public-page: linear-gradient(45deg, #112233, #AABBCC) fixed',
    );
});

it('preserves the original white Menu and Page until independent global paint is chosen', function (): void {
    $settings = PublicContentSetting::general();

    expect(PublicAppearance::surfaceCss($settings, 'menu_background'))->toBeNull()
        ->and(PublicAppearance::surfaceCss($settings, 'page_background'))->toBeNull();

    $before = generalSettingsAuditCount();
    Livewire::test(GlobalSettings::class)
        ->assertSet('data.menu_background_mode', 'solid')
        ->assertSet('data.page_background_mode', 'solid')
        ->assertSet('data.menu_background_primary_color', '#FFFFFF')
        ->assertSet('data.page_background_primary_color', '#FFFFFF');

    expect(generalSettingsAuditCount())->toBe($before)
        ->and(PublicContentSetting::general()->getAttribute('menu_background_mode'))->toBeNull()
        ->and(PublicContentSetting::general()->getAttribute('page_background_mode'))->toBeNull();

    app(AdminSettingsService::class)->updatePublicContent($settings, [
        'menu_background_mode' => 'solid',
        'menu_background_color' => 'fefdfc',
        'page_background_mode' => 'gradient',
        'page_background_gradient_start' => '#a1b2c3',
        'page_background_gradient_end' => '#ddeeff',
        'page_background_gradient_angle' => 45,
    ]);

    $settings = PublicContentSetting::general();
    expect(PublicAppearance::surfaceCss($settings, 'menu_background'))->toBe('#FEFDFC')
        ->and(PublicAppearance::surfaceCss($settings, 'page_background'))->toBe('linear-gradient(45deg, #A1B2C3, #DDEEFF)')
        ->and(PublicAppearance::backgroundCss($settings))->toBeNull();

    expect(fn () => app(AdminSettingsService::class)->updatePublicContent($settings, [
        'page_background_gradient_angle' => 370,
    ]))->toThrow(ValidationException::class);
    expect(fn () => app(AdminSettingsService::class)->updatePublicContent($settings, [
        'menu_background_gradient_start' => 'url(javascript:alert(1))',
    ]))->toThrow(ValidationException::class);
});

it('autosaves Menu and Page colors independently using the shared Global controls', function (): void {
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();

    $component = Livewire::test(GlobalSettings::class)
        ->call('persistSurfaceColor', 'menu_background', 'primary', '#ABCDEF')
        ->assertHasNoErrors()
        ->call('persistSurfaceColor', 'page_background', 'primary', '#123456')
        ->assertHasNoErrors();

    $settings = PublicContentSetting::general();
    expect($settings->getAttribute('menu_background_mode'))->toBe('solid')
        ->and($settings->getAttribute('menu_background_color'))->toBe('#ABCDEF')
        ->and($settings->getAttribute('page_background_mode'))->toBe('solid')
        ->and($settings->getAttribute('page_background_color'))->toBe('#123456')
        ->and(generalSettingsAuditCount())->toBe($before + 2);

    $component->call('persistSurfaceColor', 'menu_background', 'primary', '#ABCDEF')
        ->assertNotDispatched('admin-header-notification');
    expect(generalSettingsAuditCount())->toBe($before + 2);
});

it('publishes global Menu and Page paints only on Commit, with nonce-authorized CSS', function (): void {
    $actor = User::query()->firstOrFail();

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'menu_background_mode' => 'solid',
        'menu_background_color' => '#AABBCC',
        'page_background_mode' => 'gradient',
        'page_background_gradient_start' => '#112233',
        'page_background_gradient_end' => '#445566',
        'page_background_gradient_angle' => 90,
    ]);

    $publicBefore = (string) $this->get(route('home'))->assertOk()->getContent();
    expect($publicBefore)->not->toContain('--public-menu-background: #AABBCC')
        ->and($publicBefore)->not->toContain('--public-content-background: linear-gradient(90deg, #112233, #445566)');
    $preview = (string) $this->get('/preview')->assertOk()->getContent();
    expect($preview)->toContain('--public-menu-background: #AABBCC')
        ->and($preview)->toContain('--public-content-background: linear-gradient(90deg, #112233, #445566)');

    app(PublicationService::class)->commit($actor, 'Publish global Menu and Page colors');

    $response = $this->get(route('home'))->assertOk();
    $html = (string) $response->getContent();
    $nonce = generalPublicStyleNonce($response);
    expect($html)->toContain('--public-menu-background: #AABBCC')
        ->and($html)->toContain('--public-content-background: linear-gradient(90deg, #112233, #445566)')
        ->and((string) $response->headers->get('Content-Security-Policy'))->not->toContain("'unsafe-inline'");
    generalAssertPublicStyleUsesNonce($html, $nonce, '--public-menu-background: #AABBCC');
    generalAssertPublicStyleUsesNonce($html, $nonce, '--public-content-background: linear-gradient(90deg, #112233, #445566)');
});

it('builds multistop Linear, Radial and Conic global paints with optional repetition', function (): void {
    $service = app(AdminSettingsService::class);
    $settings = PublicContentSetting::general();
    $stops = [
        ['color' => '#112233', 'position' => 0],
        ['color' => '#445566', 'position' => 40],
        ['color' => '#778899', 'position' => 100],
    ];

    $service->updatePublicContent($settings, [
        'background_mode' => 'gradient',
        'background_gradient_angle' => 45,
        'background_gradient_stops' => $stops,
        'menu_background_mode' => 'radial',
        'menu_background_gradient_shape' => 'ellipse',
        'menu_background_gradient_center_x' => 25,
        'menu_background_gradient_center_y' => 75,
        'menu_background_gradient_repeating' => true,
        'menu_background_gradient_repeat_span' => 80,
        'menu_background_gradient_stops' => $stops,
        'page_background_mode' => 'conic',
        'page_background_gradient_angle' => 30,
        'page_background_gradient_center_x' => 10,
        'page_background_gradient_center_y' => 80,
        'page_background_gradient_repeating' => true,
        'page_background_gradient_repeat_span' => 90,
        'page_background_gradient_stops' => $stops,
    ]);

    $settings = PublicContentSetting::general();
    expect(PublicAppearance::backgroundCss($settings))
        ->toBe('linear-gradient(45deg, #112233 0%, #445566 40%, #778899 100%) fixed')
        ->and(PublicAppearance::surfaceCss($settings, 'menu_background'))
        ->toBe('repeating-radial-gradient(ellipse at 25% 75%, #112233 0px, #445566 32px, #778899 80px)')
        ->and(PublicAppearance::surfaceCss($settings, 'page_background'))
        ->toBe('repeating-conic-gradient(from 30deg at 10% 80%, #112233 0deg, #445566 36deg, #778899 90deg)');
});

it('normalizes and validates variable color stops without permitting arbitrary CSS', function (): void {
    $settings = PublicContentSetting::general();
    $service = app(AdminSettingsService::class);

    $service->updatePublicContent($settings, [
        'menu_background_mode' => 'gradient',
        'menu_background_gradient_stops' => [
            ['color' => '#112233', 'position' => 0],
            ['color' => 'abcdef', 'position' => '70'],
            ['color' => '#445566', 'position' => '30'],
            ['color' => '#778899', 'position' => 100],
        ],
    ]);

    $saved = PublicContentSetting::general();
    expect($saved->getAttribute('menu_background_gradient_stops'))->toBe([
        ['color' => '#112233', 'position' => 0],
        ['color' => '#445566', 'position' => 30],
        ['color' => '#ABCDEF', 'position' => 70],
        ['color' => '#778899', 'position' => 100],
    ]);

    foreach ([
        [['color' => '#111111', 'position' => 0]],
        [
            ['color' => 'javascript:alert(1)', 'position' => 0],
            ['color' => '#FFFFFF', 'position' => 100],
        ],
        [
            ['color' => '#111111', 'position' => -1],
            ['color' => '#FFFFFF', 'position' => 100],
        ],
    ] as $invalid) {
        expect(fn () => $service->updatePublicContent(PublicContentSetting::general(), [
            'page_background_gradient_stops' => $invalid,
        ]))->toThrow(ValidationException::class);
    }
    expect(fn () => $service->updatePublicContent(PublicContentSetting::general(), [
        'page_background_gradient_center_x' => 101,
    ]))->toThrow(ValidationException::class);
    expect(fn () => $service->updatePublicContent(PublicContentSetting::general(), [
        'page_background_gradient_shape' => 'url(evil)',
    ]))->toThrow(ValidationException::class);
    expect(fn () => $service->updatePublicContent(PublicContentSetting::general(), [
        'page_background_gradient_repeat_span' => 0,
    ]))->toThrow(ValidationException::class);
});

it('leaves legacy two-color gradients unchanged until the new stops are edited', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'background_mode' => 'gradient',
        'background_gradient_start' => '#123456',
        'background_gradient_end' => '#AABBCC',
        'background_gradient_angle' => 24,
    ]);
    expect(PublicAppearance::backgroundCss(PublicContentSetting::general()))
        ->toBe('linear-gradient(24deg, #123456, #AABBCC) fixed');
    Livewire::test(GlobalSettings::class)
        ->assertSet('data.background_gradient_stops', static fn (array $state): bool => PublicAppearance::normalizeStops($state, 'gradient_stops') === [
            ['color' => '#123456', 'position' => 0],
            ['color' => '#AABBCC', 'position' => 100],
        ]);
    expect(PublicContentSetting::general()->getAttribute('background_gradient_stops'))->toBeNull();
});

it('keeps Working multi-stop appearance distinct from Committed until publication', function (): void {
    $actor = User::query()->firstOrFail();
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'page_background_mode' => 'conic',
        'page_background_gradient_stops' => [
            ['color' => '#FF0000', 'position' => 0],
            ['color' => '#00FF00', 'position' => 50],
            ['color' => '#0000FF', 'position' => 100],
        ],
    ]);
    expect((string) $this->get(route('home'))->assertOk()->getContent())
        ->not->toContain('conic-gradient(');
    expect((string) $this->get('/preview')->assertOk()->getContent())
        ->toContain('conic-gradient(');
    app(PublicationService::class)->commit($actor, 'Publish multi-stop Page appearance');
    expect((string) $this->get(route('home'))->assertOk()->getContent())
        ->toContain('conic-gradient(');
});

it('keeps Appearance gradient actions on the shared line-based admin control contract', function (): void {
    $component = Livewire::test(GlobalSettings::class);
    $component
        ->assertSet('data.background_gradient_stops', static fn (array $state): bool => PublicAppearance::normalizeStops($state, 'gradient_stops') === [
            ['color' => '#777777', 'position' => 0],
            ['color' => '#777777', 'position' => 100],
        ])
        ->set('data.menu_background_mode', 'gradient')
        ->assertHasNoErrors()
        ->set('data.menu_background_gradient_repeating', '1')
        ->assertHasNoErrors();

    expect(PublicContentSetting::general()->getAttribute('menu_background_gradient_repeating'))->toBeTrue();
    $component->set('data.menu_background_gradient_repeating', '0')->assertHasNoErrors();
    expect(PublicContentSetting::general()->getAttribute('menu_background_gradient_repeating'))->toBeFalse();
});

it('hydrates the effective gradient defaults without modifying stored settings', function (): void {
    $record = PublicContentSetting::general();
    $fields = [];

    foreach (PublicAppearance::SURFACE_PREFIXES as $surface) {
        foreach ([
            '_gradient_angle',
            '_gradient_repeating',
            '_gradient_center_x',
            '_gradient_center_y',
            '_gradient_shape',
            '_gradient_repeat_span',
        ] as $suffix) {
            $fields[] = $surface.$suffix;
        }
    }

    $stored = $record->only($fields);
    $page = Livewire::test(GlobalSettings::class)->assertHasNoErrors();

    foreach (PublicAppearance::SURFACE_PREFIXES as $surface) {
        $expected = [
            '_gradient_angle' => PublicAppearance::normalizeAngle($stored[$surface.'_gradient_angle'], $surface.'_gradient_angle')
                ?? PublicAppearance::DEFAULT_GRADIENT_ANGLE,
            '_gradient_repeating' => PublicAppearance::normalizeRepeating($stored[$surface.'_gradient_repeating'], $surface.'_gradient_repeating') ? '1' : '0',
            '_gradient_center_x' => PublicAppearance::normalizeCenter($stored[$surface.'_gradient_center_x'], $surface.'_gradient_center_x'),
            '_gradient_center_y' => PublicAppearance::normalizeCenter($stored[$surface.'_gradient_center_y'], $surface.'_gradient_center_y'),
            '_gradient_shape' => PublicAppearance::normalizeShape($stored[$surface.'_gradient_shape'], $surface.'_gradient_shape'),
            '_gradient_repeat_span' => PublicAppearance::normalizeRepeatSpan($stored[$surface.'_gradient_repeat_span'], $surface.'_gradient_repeat_span'),
        ];

        foreach ($expected as $suffix => $value) {
            $page->assertSet('data.'.$surface.$suffix, $value);
        }
    }

    expect(PublicContentSetting::general()->only($fields))->toBe($stored);
});

it('does not persist color defaults on mount', function (): void {
    Livewire::test(GlobalSettings::class)->assertHasNoErrors();
    expect(PublicContentSetting::general()->getAttribute('header_name_color'))->toBeNull()
        ->and(PublicContentSetting::general()->getAttribute('header_divider_color'))->toBeNull();
});

it('round-trips each Solid paint and a multi-stop gradient through fresh Global instances', function (): void {
    $page = Livewire::test(GlobalSettings::class);

    foreach (PublicAppearance::SURFACE_PREFIXES as $index => $surface) {
        $color = sprintf('#%06X', 0x113355 + (int) $index * 0x10101);
        $field = PublicAppearance::solidColorField($surface);

        $page->set('data.'.$field, $color)->assertHasNoErrors();
        expect(PublicContentSetting::general()->getAttribute($field))->toBe($color);
    }

    $fresh = Livewire::test(GlobalSettings::class);
    foreach (PublicAppearance::SURFACE_PREFIXES as $index => $surface) {
        $color = sprintf('#%06X', 0x113355 + (int) $index * 0x10101);
        $fresh->assertSet('data.'.PublicAppearance::solidColorField($surface), $color);
    }

    $stops = [
        ['color' => '#112233', 'position' => 0],
        ['color' => '#445566', 'position' => 50],
        ['color' => '#778899', 'position' => 100],
    ];

    $fresh->set('data.menu_background_mode', 'gradient')
        ->set('data.menu_background_gradient_stops', $stops)
        ->assertHasNoErrors();

    expect(PublicContentSetting::general()->getAttribute('menu_background_gradient_stops'))->toBe($stops);
    Livewire::test(GlobalSettings::class)
        ->assertSet('data.menu_background_mode', 'gradient')
        ->assertSet('data.menu_background_gradient_stops', static fn (array $state): bool => PublicAppearance::normalizeStops($state, 'gradient_stops') === $stops);
});

it('saves color stops sorted by the chosen numeric position', function (): void {
    Livewire::test(GlobalSettings::class)
        ->set('data.page_background_mode', 'gradient')
        ->set('data.page_background_gradient_stops', [
            ['color' => '#112233', 'position' => 10],
            ['color' => '#778899', 'position' => 75],
            ['color' => '#445566', 'position' => 50],
        ])
        ->call('persistAppearanceStops', 'page_background')
        ->assertHasNoErrors();

    expect(PublicAppearance::stops(PublicContentSetting::general(), 'page_background'))->toBe([
        ['color' => '#112233', 'position' => 10],
        ['color' => '#445566', 'position' => 50],
        ['color' => '#778899', 'position' => 75],
    ]);
});

it('preserves the inherited title color until the artist explicitly sets a title paint', function (): void {
    $settings = PublicContentSetting::general();
    $originalColor = $settings->getAttribute('header_name_color');
    expect($settings->getAttribute('header_name_mode'))->toBeNull()
        ->and(PublicAppearance::titleGradientCss($settings))->toBeNull();

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.header_name_mode', 'solid')
        ->assertSet('data.header_name_gradient_stops', static fn (array $state): bool => PublicAppearance::normalizeStops($state, 'gradient_stops') === [
            ['color' => $originalColor ?? PublicAppearance::DEFAULT_TITLE_GRADIENT_COLOR, 'position' => 0],
            ['color' => $originalColor ?? PublicAppearance::DEFAULT_TITLE_GRADIENT_COLOR, 'position' => 100],
        ]);
    expect(PublicContentSetting::general()->getAttribute('header_name_mode'))->toBeNull()
        ->and(PublicContentSetting::general()->getAttribute('header_name_color'))->toBe($originalColor);

    $public = (string) $this->get(route('home'))->assertOk()->getContent();
    expect($public)->not->toContain('site-header--gradient-title')
        ->not->toContain('--public-title-paint:');
});

it('publishes a multistop title gradient through the existing Working and Committed pipeline', function (): void {
    $actor = User::query()->firstOrFail();
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_name_mode' => 'conic',
        'header_name_gradient_angle' => 45,
        'header_name_gradient_center_x' => 35,
        'header_name_gradient_center_y' => 65,
        'header_name_gradient_stops' => [
            ['color' => '#112233', 'position' => 0],
            ['color' => '#445566', 'position' => 60],
            ['color' => '#778899', 'position' => 100],
        ],
    ]);

    $css = 'conic-gradient(from 45deg at 35% 65%, #112233 0%, #445566 60%, #778899 100%)';
    expect(PublicAppearance::titleGradientCss(PublicContentSetting::general()))->toBe($css);
    expect((string) $this->get(route('home'))->assertOk()->getContent())
        ->not->toContain('--public-title-paint: '.$css);

    $preview = $this->get('/preview')->assertOk();
    $previewHtml = (string) $preview->getContent();
    expect($previewHtml)->toContain('--public-title-paint: '.$css)
        ->toContain('site-header--gradient-title');
    generalAssertPublicStyleUsesNonce($previewHtml, generalPublicStyleNonce($preview), '--public-title-paint: '.$css);

    app(PublicationService::class)->commit($actor, 'Publish artist title gradient');
    $public = $this->get(route('home'))->assertOk();
    expect((string) $public->getContent())->toContain('--public-title-paint: '.$css)
        ->toContain('site-header--gradient-title');
    generalAssertPublicStyleUsesNonce((string) $public->getContent(), generalPublicStyleNonce($public), '--public-title-paint: '.$css);
});

it('reuses the same title color-stop persistence as Background, Menu and Page', function (): void {
    Livewire::test(GlobalSettings::class)
        ->set('data.header_name_mode', 'gradient')
        ->set('data.header_name_gradient_stops', [
            ['color' => '#AABBCC', 'position' => 0],
            ['color' => '#DDEEFF', 'position' => 50],
            ['color' => '#001122', 'position' => 100],
        ])
        ->call('persistAppearanceStops', 'header_name')
        ->assertHasNoErrors();

    expect(PublicAppearance::stops(PublicContentSetting::general(), 'header_name'))->toBe([
        ['color' => '#AABBCC', 'position' => 0],
        ['color' => '#DDEEFF', 'position' => 50],
        ['color' => '#001122', 'position' => 100],
    ]);
});

it('preserves the established solid menu divider color when the gradient editor opens', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_divider_mode' => 'menu',
        'header_divider_color' => '#ABCDEF',
    ]);
    $settings = PublicContentSetting::general();
    expect(PublicAppearance::dividerGradientCss($settings))->toBeNull();

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.header_divider_paint_mode', 'solid')
        ->assertSet('data.header_divider_color', '#ABCDEF');

    expect(PublicContentSetting::general()->header_divider_paint_mode)->toBeNull()
        ->and(PublicContentSetting::general()->header_divider_color)->toBe('#ABCDEF');

    Livewire::test(GlobalSettings::class)
        ->set('data.header_divider_color', '#112233')
        ->assertHasNoErrors();

    expect(PublicContentSetting::general()->header_divider_color)->toBe('#112233')
        ->and(PublicContentSetting::general()->header_divider_paint_mode)->toBe('solid');
});

it('publishes the menu divider gradient through existing nonce-based Working and Committed styles', function (): void {
    $actor = User::query()->firstOrFail();
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_divider_mode' => 'menu',
        'header_divider_color' => '#123456',
        'header_divider_paint_mode' => 'gradient',
        'header_divider_paint_gradient_angle' => 90,
        'header_divider_paint_gradient_stops' => [
            ['color' => '#112233', 'position' => 0],
            ['color' => '#445566', 'position' => 40],
            ['color' => '#778899', 'position' => 100],
        ],
    ]);

    $paint = 'linear-gradient(90deg, #112233 0%, #445566 40%, #778899 100%)';
    expect(PublicAppearance::dividerGradientCss(PublicContentSetting::general()))->toBe($paint);

    $publicBefore = (string) $this->get(route('home'))->assertOk()->getContent();
    expect($publicBefore)->not->toContain('--public-separator-gradient: '.$paint);

    $preview = $this->get('/preview')->assertOk();
    $previewHtml = (string) $preview->getContent();
    expect($previewHtml)->toContain('--public-separator-gradient: '.$paint)
        ->toContain('--public-separator-paint: '.$paint);
    generalAssertPublicStyleUsesNonce($previewHtml, generalPublicStyleNonce($preview), '--public-separator-gradient: '.$paint);

    app(PublicationService::class)->commit($actor, 'Publish menu divider gradient');
    $published = $this->get(route('home'))->assertOk();
    expect((string) $published->getContent())->toContain('--public-separator-gradient: '.$paint);
    generalAssertPublicStyleUsesNonce((string) $published->getContent(), generalPublicStyleNonce($published), '--public-separator-gradient: '.$paint);
});

it('uses the same gradient controls and stops for every global paint including Divider color', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'header_divider_paint_mode' => 'radial',
        'header_divider_paint_gradient_center_x' => 40,
        'header_divider_paint_gradient_center_y' => 65,
        'header_divider_paint_gradient_stops' => [
            ['color' => '#112233', 'position' => 0],
            ['color' => '#445566', 'position' => 100],
        ],
    ]);

    $settings = PublicContentSetting::general();
    expect(PublicAppearance::dividerGradientCss($settings))
        ->toBe('radial-gradient(circle at 40% 65%, #112233 0%, #445566 100%)');

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.header_divider_paint_mode', 'radial')
        ->assertSet('data.header_divider_paint_gradient_stops', static fn (array $state): bool => PublicAppearance::normalizeStops($state, 'gradient_stops') === [
            ['color' => '#112233', 'position' => 0],
            ['color' => '#445566', 'position' => 100],
        ])
        ->assertHasNoErrors();
});

it('materializes the Divider Solid fallback only when Solid is explicitly selected', function (): void {
    expect(PublicContentSetting::general()->header_divider_color)->toBeNull();

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.header_divider_paint_mode', 'solid')
        ->assertHasNoErrors();

    expect(PublicContentSetting::general()->header_divider_color)->toBeNull();

    Livewire::test(GlobalSettings::class)
        ->set('data.header_divider_paint_mode', 'gradient')
        ->set('data.header_divider_paint_mode', 'solid')
        ->call('persistSurfaceMode', 'header_divider_paint')
        ->assertHasNoErrors();

    expect(PublicContentSetting::general()->header_divider_color)->toBe(PublicAppearance::DEFAULT_DIVIDER_COLOR);
});

it('uses the single canonical divider Solid color for the shared direct-color update path', function (): void {
    Livewire::test(GlobalSettings::class)
        ->call('persistSurfaceColor', 'header_divider_paint', 'primary', '#AABBCC')
        ->assertHasNoErrors()
        ->assertSet('data.header_divider_color', '#AABBCC')
        ->assertSet('data.header_divider_paint_mode', 'solid');

    $setting = PublicContentSetting::general();
    expect($setting->getAttribute('header_divider_color'))->toBe('#AABBCC')
        ->and($setting->getAttribute('header_divider_paint_mode'))->toBe('solid')
        ->and($setting->getAttribute('header_divider_paint_color'))->toBeNull();
});

it('validates public header settings', function (): void {
    expect(PublicAppearance::headerText('  Neue Edition  '))->toBe('Neue Edition')
        ->and(PublicAppearance::normalizeColor('#ab12ff', 'header_name_color'))->toBe('#AB12FF')
        ->and(PublicAppearance::headerAlignment(null, 'header_name_mobile_alignment'))->toBe('center');

    expect(fn () => PublicAppearance::headerText(''))->toThrow(ValidationException::class);
    expect(fn () => PublicAppearance::headerText(str_repeat('X', 101)))->toThrow(ValidationException::class);
    expect(fn () => PublicAppearance::headerAlignment('diagonal'))->toThrow(ValidationException::class);
    expect(fn () => PublicAppearance::headerPosition('overlap'))->toThrow(ValidationException::class);
    expect(fn () => PublicAppearance::normalizeTitleMinSize(11))->toThrow(ValidationException::class);
    expect(fn () => PublicAppearance::normalizeTitleSize(65))->toThrow(ValidationException::class);
    expect(fn () => PublicAppearance::normalizeColor('red', 'header_name_color'))->toThrow(ValidationException::class);
});

it('disables and restores an authored paint without erasing its settings or changing LIVE before Commit', function (string $surface): void {
    $actor = auth('web')->user();
    $stops = [
        ['color' => '#123456', 'position' => 0],
        ['color' => '#654321', 'position' => 100],
    ];
    $mode = $surface.'_mode';
    $stopsField = $surface.'_gradient_stops';
    $colorField = PublicAppearance::solidColorField($surface);
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        $mode => 'gradient', $stopsField => $stops, $colorField => '#ABCDEF',
    ]);
    $publication = app(PublicationService::class);
    expect($publication->commit($actor))->not->toBeNull();
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();
    $notices = AdminNotification::query()->count();
    $css = PublicAppearance::surfaceCss(PublicContentSetting::general(), $surface);
    expect($css)->not->toBeNull();

    $editor = Livewire::test(GlobalSettings::class)
        ->assertSet('data.'.$surface.'_enabled', true)
        ->assertSet('data.'.$mode, 'gradient')
        ->set('data.'.$surface.'_enabled', false)->assertHasNoErrors();
    $saved = PublicContentSetting::general();
    expect(PublicAppearance::surfaceEnabled($saved, $surface))->toBeFalse()
        ->and(PublicAppearance::surfaceCss($saved, $surface))->toBeNull()
        ->and(PublicAppearance::solidColorOverride($saved, $surface))->toBeNull()
        ->and($saved->getAttribute($colorField))->toBe('#ABCDEF')
        ->and(PublicAppearance::stops($saved, $surface))->toBe($stops)
        ->and(generalSettingsAuditCount())->toBe($before + 1)
        ->and(AdminNotification::query()->count())->toBe($notices + 1)
        ->and(DB::table('committed.public_content_settings')->where('scope', 'general')->value($mode))->toBe('gradient');

    $editor = Livewire::test(GlobalSettings::class)
        ->assertSet('data.'.$surface.'_enabled', false)
        ->assertSet('data.'.$mode, 'gradient')
        ->assertSet('data.'.$stopsField, static fn (array $state): bool => PublicAppearance::normalizeStops($state, 'gradient_stops') === $stops);
    $editor->call('persistSurfaceEnabled', $surface, false)->assertNotDispatched('admin-header-notification');
    expect(generalSettingsAuditCount())->toBe($before + 1);
    $editor->set('data.'.$surface.'_enabled', true)->assertHasNoErrors();
    expect(PublicAppearance::surfaceCss(PublicContentSetting::general(), $surface))->toBe($css)
        ->and(PublicAppearance::stops(PublicContentSetting::general(), $surface))->toBe($stops)
        ->and(generalSettingsAuditCount())->toBe($before + 2);
})->with(PublicAppearance::SURFACE_PREFIXES);

it('persists shared chrome and Legal page settings in Working without changing LIVE until Commit', function (): void {
    $actor = auth('web')->user();
    $home = route('home');
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'legal_imprint' => 'The authored imprint appears on the Legal page.',
        'legal_privacy' => 'The authored Privacy Policy remains separate.',
        'legal_usage_rights' => 'An unselected copyright section.',
        'legal_disclaimer' => 'An unselected external links notice.',
    ]);

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.footer_enabled', false)
        ->set('data.navigation_width', 'full')
        ->set('data.footer_enabled', true)
        ->set('data.footer_show_contact_form', true)
        ->set('data.footer_width', 'full')
        ->set('data.page_width', 'full')
        ->set('data.footer_divider_mode', 'full_gap')
        ->mountAction('constantsSettings')
        ->set('mountedActions.0.data.legal_page_enabled', true)
        ->set('mountedActions.0.data.time_format', (int) PublicContentSetting::general()->time_format)
        ->set('mountedActions.0.data.legal_page_sections', ['legal_imprint', 'legal_privacy'])
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertDontSee('Published sections')
        ->assertDontSee('Preview Legal page');

    $this->get($home)->assertOk()->assertDontSee('id="site-footer"', false);
    $this->get(route('legal'))->assertNotFound();

    $preview = (string) $this->get('/preview')->assertOk()->getContent();
    expect($preview)->toContain('site-header--navigation-full')
        ->toContain('class="site-footer site-footer--full"')
        ->toContain('public-page-surface--full')
        ->toContain('data-sheet-edge="full_gap"')
        ->toContain(route('preview.legal').'#legal-imprint')
        ->toContain('role="group" aria-label="Contact form preview"')
        ->toContain('id="footer-contact-email"')
        ->not->toContain('The authored imprint appears on the Legal page.')
        ->not->toContain('data-site-footer-mode');

    $this->get(route('preview.legal'))->assertOk()
        ->assertSee('The authored imprint appears on the Legal page.')
        ->assertDontSee('An unselected copyright section.');

    app(PublicationService::class)->commit($actor, 'Publish compact Footer and Legal page');
    $this->get($home)->assertOk()
        ->assertSee(route('legal').'#legal-imprint')
        ->assertSee('id="footer-contact-email"', false)
        ->assertDontSee('The authored imprint appears on the Legal page.')
        ->assertDontSee('data-site-footer-mode', false);
    $this->get(route('legal'))->assertOk()->assertSee('The authored Privacy Policy remains separate.');

    Mail::fake();
    $messages = ContactMessage::query()->count();
    $this->from($home)->post(route('contact.submit'), [
        'name' => 'Footer visitor',
        'email' => 'footer@example.com',
        'message' => 'Sent using the shared public footer form.',
    ])->assertRedirect($home)->assertSessionHas('contact_success');
    expect(ContactMessage::query()->count())->toBe($messages + 1);
});

it('edits saved public formats without changing admin format defaults', function (): void {
    $choices = [
        'regional_format' => 'de-DE',
        'number_format' => 'de-DE',
        'time_format' => '24',
        'time_zone' => 'Europe/Berlin',
    ];
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), $choices);
    Livewire::test(GlobalSettings::class)
        ->mountAction('constantsSettings')
        ->assertSet('mountedActions.0.data.regional_format', 'de-DE')
        ->set('mountedActions.0.data.regional_format', 'en-US')
        ->set('mountedActions.0.data.number_format', 'en-US')
        ->set('mountedActions.0.data.time_format', '12')
        ->callMountedAction()
        ->assertHasNoErrors();

    expect(RegionalFormats::publicRegion())->toBe('en-US')
        ->and(RegionalFormats::publicNumberRegion())->toBe('en-US')
        ->and(RegionalFormats::publicTimeFormat())->toBe('12')
        ->and(RegionalFormats::publicTimeZone())->toBe('Europe/Berlin')
        ->and(RegionalFormats::adminRegion())->toBe('de-DE')
        ->and(RegionalFormats::adminTimeFormat())->toBe('24');
});

it('includes the authored Legal text color in the nonce-authorized head in Preview and Public', function (): void {
    $actor = auth('web')->user();
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'footer_enabled' => true,
        'footer_show_contact_form' => false,
        'legal_page_enabled' => true,
        'legal_page_sections' => ['legal_imprint'],
        'legal_imprint' => '<p>Hamburg, <span class="color" data-color="#ffffff">Deutschland</span></p>',
        'legal_privacy' => 'Privacy.',
        'legal_usage_rights' => 'Copyright.',
        'legal_disclaimer' => 'External links.',
    ]);

    $assertColor = static function ($response): void {
        $html = (string) $response->assertOk()->getContent();
        $head = strstr($html, '</head>', true);
        $nonce = $response->baseResponse->headers->get('Content-Security-Policy');
        expect(preg_match("/'nonce-([^']+)'/", $nonce, $matches))->toBe(1);
        expect($head)->toContain('<style nonce="'.$matches[1].'">.rich-text .color[data-color="#ffffff" i]{color:#ffffff;}</style>');
        expect($html)->toMatch('/<span\b[^>]*data-color="#ffffff"[^>]*>Deutschland<\/span>/');
    };

    $assertColor($this->get('/preview/legal'));
    app(PublicationService::class)->commit($actor, 'Publish Footer text color');
    auth('web')->logout();
    $assertColor($this->get('/legal'));
});

it('offers only all-four complete legal editions despite displaying fewer sections', function (): void {
    $actor = auth('web')->user();
    $settings = PublicContentSetting::general();
    $service = app(AdminSettingsService::class);
    $service->updatePublicContent($settings, [
        'footer_enabled' => true,
        'footer_show_contact_form' => true,
        'legal_page_enabled' => true,
        'legal_page_sections' => ['legal_imprint', 'legal_privacy'],
        'legal_imprint' => '<p>English imprint specimen.</p>',
        'legal_privacy' => '<p>English privacy specimen.</p>',
        'legal_usage_rights' => '<p>English copyright specimen.</p>',
        'legal_disclaimer' => '<p>English external links specimen.</p>',
        'legal_translations' => [
            'de' => ['legal_imprint' => '<p>Deutsches Impressum.</p>'],
            'fr' => [
                'legal_imprint' => '<p>Mentions françaises.</p>',
                'legal_privacy' => '<p>Confidentialité française.</p>',
                'legal_usage_rights' => '<p>Droits d’auteur.</p>',
                'legal_disclaimer' => '<p>Liens externes.</p>',
            ],
            'es' => ['legal_privacy' => '<p>Privacidad en español.</p>'],
        ],
    ]);

    $this->get('/preview/legal?lang=de')->assertOk()
        ->assertSee('English privacy specimen.')
        ->assertDontSee('Deutsches Impressum.');
    app(PublicationService::class)->commit($actor, 'Publish English and French legal editions');
    $this->get('/legal?lang=de')->assertOk()
        ->assertSee('English privacy specimen.')
        ->assertDontSee('Deutsches Impressum.')
        ->assertDontSee('hreflang="de"', false)
        ->assertDontSee('hreflang="es"', false);
    $this->get('/legal?lang=fr')->assertOk()
        ->assertSee('Confidentialité française.')
        ->assertSee('Send message')
        ->assertDontSee('Envoyer le message')
        ->assertDontSee('English privacy specimen.');
});

it('persists native document scrollbar appearance without losing disabled or system-mode colors', function (): void {
    $general = Livewire::test(GlobalSettings::class);
    $general->assertSet('data.scrollbar_enabled', true)
        ->assertSet('data.scrollbar_width', 'thin')
        ->assertSet('data.scrollbar_show_arrows', true)
        ->assertSet('data.scrollbar_color_mode', 'custom')
        ->set('data.scrollbar_width', 'auto')
        ->set('data.scrollbar_thumb_color', '#123456')
        ->set('data.scrollbar_track_hex', '#14283C')
        ->set('data.scrollbar_track_opacity', '50')
        ->set('data.scrollbar_color_mode', 'system')
        ->assertDispatched('global-appearance-updated')
        ->assertHasNoErrors();

    $settings = PublicContentSetting::general()->fresh();
    expect(PublicAppearance::scrollbarCss($settings))->toBe([
        'width' => 'auto', 'color' => 'auto', 'variant' => 'normal', 'thumb' => 'GrayText', 'track' => 'Canvas', 'arrows' => true,
    ])
        ->and($settings->getAttribute('scrollbar_thumb_color'))->toBe('#123456')
        ->and($settings->getAttribute('scrollbar_track_color'))->toBe('rgba(20, 40, 60, 0.5)');

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.scrollbar_color_mode', 'system')
        ->assertSet('data.scrollbar_track_hex', '#14283C')
        ->set('data.scrollbar_color_mode', 'custom')
        ->set('data.scrollbar_enabled', false)
        ->assertDispatched('global-appearance-updated');
    $settings = PublicContentSetting::general()->fresh();
    expect(PublicAppearance::scrollbarCss($settings))->toBe([
        'width' => 'none', 'color' => '#123456 rgba(20, 40, 60, 0.5)',
        'variant' => 'native', 'thumb' => '#123456', 'track' => 'rgba(20, 40, 60, 0.5)', 'arrows' => false,
    ]);

    $this->get(route('home'))->assertOk()
        ->assertSee('--public-scrollbar-width: thin;', false)
        ->assertSee('--public-scrollbar-color: #686868 rgba(0, 0, 0, 0);', false);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('--public-scrollbar-width: none;', false)
        ->assertSee('--public-scrollbar-color: #123456 rgba(20, 40, 60, 0.5);', false);
    app(PublicationService::class)->commit(auth()->user(), 'Publish scrollbar appearance');
    $this->get(route('home'))->assertOk()
        ->assertSee('--public-scrollbar-width: none;', false)
        ->assertSee('--public-scrollbar-color: #123456 rgba(20, 40, 60, 0.5);', false);

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.scrollbar_enabled', false)
        ->set('data.scrollbar_enabled', true);
    expect(PublicAppearance::scrollbarCss(PublicContentSetting::general()->fresh()))->toBe([
        'width' => 'auto', 'color' => '#123456 rgba(20, 40, 60, 0.5)',
        'variant' => 'normal', 'thumb' => '#123456', 'track' => 'rgba(20, 40, 60, 0.5)', 'arrows' => true,
    ]);
});

it('rejects invalid scrollbar dimensions, modes and unsafe color declarations', function (string $field, mixed $value): void {
    expect(fn () => app(AdminSettingsService::class)->updatePublicContent(
        PublicContentSetting::general(), [$field => $value],
    ))->toThrow(ValidationException::class);
})->with([
    ['scrollbar_width', '12px'],
    ['scrollbar_width', 'plain'],
    ['scrollbar_show_arrows', 'invalid'],
    ['scrollbar_color_mode', 'arbitrary'],
    ['scrollbar_thumb_color', '#FFFFFF; display:none'],
    ['scrollbar_track_color', 'rgba(256, 0, 0, 1)'],
    ['scrollbar_track_color', 'rgba(0, 0, 0, 1.5)'],
    ['scrollbar_track_color', 'rgba(0, 0, 0, 0); display:none'],
]);

it('round trips the existing scrollbar track paint through a hex picker and separate opacity value', function (): void {
    foreach ([
        'rgba(0, 0, 0, 0)' => ['#000000', '0'],
        'rgba(20, 40, 60, 0.5)' => ['#14283C', '50'],
        'rgba(255, 255, 255, 1)' => ['#FFFFFF', '100'],
        'rgba(20, 40, 60, 0.1234567890123456)' => ['#14283C', '12.34567890123456'],
        'rgba(0, 1, 2, 0.0000000000000001)' => ['#000102', '0.00000000000001'],
    ] as $rgba => [$hex, $opacity]) {
        expect(PublicAppearance::scrollbarTrackEditor($rgba))->toBe(['hex' => $hex, 'opacity' => $opacity])
            ->and(PublicAppearance::scrollbarTrackColorFromEditor($hex, $opacity))->toBe($rgba);
    }

    expect(PublicAppearance::scrollbarTrackColorFromEditor('#FFFFFF', 25))->toBe('rgba(255, 255, 255, 0.25)')
        ->and(fn () => PublicAppearance::scrollbarTrackColorFromEditor('#FFFFFF', 101))->toThrow(ValidationException::class)
        ->and(fn () => PublicAppearance::scrollbarTrackColorFromEditor('#FFFFFF', -1))->toThrow(ValidationException::class)
        ->and(fn () => PublicAppearance::scrollbarTrackColorFromEditor('#FFFFFF', '100.1'))->toThrow(ValidationException::class);
});

it('independently persists all five widths and both arrow states and projects the public appearance', function (): void {
    $general = Livewire::test(GlobalSettings::class);
    foreach ([
        'xthin' => ['extra-thin', 'thin'],
        'thin' => ['thin', 'thin'],
        'auto' => ['normal', 'auto'],
        'medium' => ['medium-wide', 'auto'],
        'wide' => ['wide', 'auto'],
    ] as $width => [$variant, $fallback]) {
        $general->set('data.scrollbar_width', $width)->assertHasNoErrors();

        foreach ([false, true] as $arrows) {
            $general->set('data.scrollbar_show_arrows', $arrows)
                ->assertDispatched('global-appearance-updated')
                ->assertHasNoErrors();

            $settings = PublicContentSetting::general()->fresh();
            expect($settings->getAttribute('scrollbar_width'))->toBe($width)
                ->and($settings->getAttribute('scrollbar_show_arrows'))->toBe($arrows)
                ->and(PublicAppearance::scrollbarCss($settings))->toBe([
                    'width' => $fallback,
                    'color' => '#686868 rgba(0, 0, 0, 0)',
                    'variant' => $variant,
                    'thumb' => '#686868',
                    'track' => 'rgba(0, 0, 0, 0)',
                    'arrows' => $arrows,
                ]);
            $this->get(route('preview.home'))->assertOk()
                ->assertSee('public-site--scrollbar-'.$variant, false)
                ->assertSee('data-public-layout-scrollbar-arrows="'.($arrows ? '1' : '0').'"', false);
        }
    }

    $general->set('data.scrollbar_color_mode', 'system');
    expect(PublicAppearance::scrollbarCss(PublicContentSetting::general()->fresh()))->toBe([
        'width' => 'auto', 'color' => 'auto', 'variant' => 'wide',
        'thumb' => 'GrayText', 'track' => 'Canvas', 'arrows' => true,
    ]);

    $general->set('data.scrollbar_enabled', false);
    $settings = PublicContentSetting::general()->fresh();
    expect($settings->getAttribute('scrollbar_width'))->toBe('wide')
        ->and($settings->getAttribute('scrollbar_show_arrows'))->toBeTrue()
        ->and(PublicAppearance::scrollbarCss($settings))->toBe([
            'width' => 'none', 'color' => 'auto', 'variant' => 'native',
            'thumb' => 'GrayText', 'track' => 'Canvas', 'arrows' => false,
        ]);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('public-site--scrollbar-native', false)
        ->assertDontSee('public-site--scrollbar-wide', false);
});
