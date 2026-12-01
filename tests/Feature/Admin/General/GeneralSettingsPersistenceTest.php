<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\RegionalFormats;
use App\Filament\Pages\General;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\PublicContentSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();
});

it('rolls back an autosave audit failure and successfully retries without false success', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['public_email' => 'before@example.invalid']);
    app(AdminActivityNotificationContext::class)->discard();
    $before = generalSettingsAuditCount();
    $audit = Mockery::mock(app(AdminAuditService::class));
    $audit->shouldReceive('record')->once()->andThrow(new RuntimeException('Audit unavailable'));
    app()->instance(AdminAuditService::class, $audit);
    app()->forgetInstance(AdminSettingsService::class);
    $component = Livewire::test(General::class)->set('data.public_email', 'after@example.invalid')
        ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'danger');
    expect(PublicContentSetting::query()->findOrFail(1)->public_email)->toBe('before@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($before)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(0)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe(1);
    app()->forgetInstance(AdminAuditService::class);
    app()->forgetInstance(AdminSettingsService::class);
    $component->call('persistChangedField', 'public_email')->assertHasNoErrors()->assertDispatched('admin-header-notification');
    expect(PublicContentSetting::query()->findOrFail(1)->public_email)->toBe('after@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($before + 1)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(1);
});

require_once __DIR__.'/GeneralFixtures.php';

it('keeps public Dates and Numbers independently editable', function (): void {
    $auditBefore = generalSettingsAuditCount();
    $notificationBefore = AdminNotification::query()->count();

    $page = Livewire::test(General::class)
        ->assertSet('data.regional_format', 'de-DE')
        ->assertSet('data.number_format', 'de-DE')
        ->set('data.number_format', 'en-US')
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification')
        ->set('data.regional_format', 'en-GB')
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification');

    expect(PublicContentSetting::general()->getAttribute('regional_format'))->toBe('en-GB')
        ->and(PublicContentSetting::general()->getAttribute('number_format'))->toBe('en-US')
        ->and(RegionalFormats::publicDate(new DateTimeImmutable('2026-10-20')))->toBe('20/10/2026')
        ->and(RegionalFormats::publicNumber(1234.56, 2))->toBe('1,234.56')
        ->and(generalSettingsAuditCount())->toBe($auditBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationBefore + 2);

    $page->call('persistChangedField', 'regional_format')
        ->call('persistChangedField', 'number_format');

    expect(generalSettingsAuditCount())->toBe($auditBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationBefore + 2);

    Livewire::test(General::class)
        ->assertSet('data.regional_format', 'en-GB')
        ->assertSet('data.number_format', 'en-US');
});

it('persists changed text once and skips normalized no-op commits', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['public_email' => 'before@example.invalid']);
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(General::class)
        ->set('data.public_email', 'after@example.invalid')
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        });

    expect(PublicContentSetting::general()->getAttribute('public_email'))->toBe('after@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($auditBefore + 1)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    $component->call('persistChangedField', 'public_email')
        ->call('persistChangedField', 'public_email');

    expect(generalSettingsAuditCount())->toBe($auditBefore + 1)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    Livewire::test(General::class)
        ->call('persistChangedField', 'public_email')
        ->assertNotDispatched('admin-header-notification');

    $component->set('data.background_color', 'aabbcc')
        ->call('persistChangedField', 'background_color');
    $auditAfterColor = generalSettingsAuditCount();
    $notificationsAfterColor = AdminNotification::query()->count();
    $component->set('data.background_color', '#AABBCC')
        ->call('persistChangedField', 'background_color');

    expect(PublicContentSetting::general()->getAttribute('background_color'))->toBe('#AABBCC')
        ->and(generalSettingsAuditCount())->toBe($auditAfterColor)
        ->and(AdminNotification::query()->count())->toBe($notificationsAfterColor);
});

it('saves distinct General layout changes with one audit and one success feedback each', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'public_page_width' => 1080,
        'public_content_padding' => 48,
    ]);
    // Domain fixture setup and Livewire mutations represent separate user requests.
    app(AdminActivityNotificationContext::class)->discard();
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(General::class)
        ->assertSet('data.public_page_width', 1080)
        ->assertSet('data.public_content_padding', 48)
        ->set('data.public_page_width', 1160)
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        })
        ->set('data.public_content_padding', 64)
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        });

    $fresh = PublicContentSetting::general();
    expect((int) $fresh->getAttribute('public_page_width'))->toBe(1160)
        ->and((int) $fresh->getAttribute('public_content_padding'))->toBe(64)
        ->and(generalSettingsAuditCount())->toBe($auditBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 2);

    $component->call('persistChangedField', 'public_page_width')
        ->call('persistChangedField', 'public_content_padding');

    expect(generalSettingsAuditCount())->toBe($auditBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 2);
});

it('persists contact legal and social edits with success feedback and unchanged-value no-ops', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'contact_recipient_email' => 'before@example.invalid',
        'legal_disclaimer' => 'Before legal text.',
        'social_links' => [
            ['platform' => 'instagram', 'url' => 'https://example.invalid/before'],
        ],
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(General::class)
        ->set('data.contact_recipient_email', 'after@example.invalid')
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        })
        ->call('selectLegalPane', 'links')
        ->set('data.legal_disclaimer', '<p>After legal text.</p>')
        ->call('persistActiveLegalEditor')
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        })
        ->call('updateSocialLink', 0, 'url', 'https://example.invalid/after')
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'success';
        });

    $saved = PublicContentSetting::general();
    expect($saved->getAttribute('contact_recipient_email'))->toBe('after@example.invalid')
        ->and($saved->getAttribute('legal_disclaimer'))->toBe('<p>After legal text.</p>')
        ->and($saved->getAttribute('social_links')[0]['url'])->toBe('https://example.invalid/after')
        ->and(generalSettingsAuditCount())->toBe($auditBefore + 3)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 3);

    $component->call('persistChangedField', 'contact_recipient_email')
        ->call('persistActiveLegalEditor')
        ->call('updateSocialLink', 0, 'url', 'https://example.invalid/after');

    expect(generalSettingsAuditCount())->toBe($auditBefore + 3)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 3);
});

it('keeps invalid event persistence visible without replacing persisted data', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['public_email' => 'valid@example.invalid']);
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    Livewire::test(General::class)
        ->set('data.public_email', 'not-an-email')
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && ($params['notification']['status'] ?? null) === 'danger';
        });

    expect(PublicContentSetting::general()->getAttribute('public_email'))->toBe('valid@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($auditBefore)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    expect(AdminNotification::query()->latest('id')->value('status'))->toBe('danger');
});

it('loads a persisted legal disclaimer unchanged without writing on mount', function (): void {
    $legalDisclaimer = 'Obwohl ich die Inhalte sowie die hier aufgeführten Verweise regelmäßig pflege, kann ich für diese nicht haften.';
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'legal_disclaimer' => $legalDisclaimer,
    ]);
    $auditBefore = generalSettingsAuditCount();

    Livewire::test(General::class)
        ->assertSet('data.legal_disclaimer', $legalDisclaimer);

    expect(PublicContentSetting::general()->getAttribute('legal_disclaimer'))->toBe($legalDisclaimer)
        ->and(generalSettingsAuditCount())->toBe($auditBefore);
});

it('persists media copyright and legal settings through event-driven controls', function (): void {
    $favicon = generalStatusFavicon();
    $auditBefore = generalSettingsAuditCount();

    Livewire::test(General::class)
        ->set('data.favicon_media_asset_id', $favicon->id)
        ->call('selectLegalPane', 'copyright')
        ->set('data.default_media_copyright_notice', '<p>Copyright notice</p>')
        ->call('persistActiveLegalEditor')
        ->call('selectLegalPane', 'links')
        ->set('data.legal_disclaimer', '<p>Legal text.</p>')
        ->call('persistActiveLegalEditor');

    $fresh = PublicContentSetting::general();
    expect((int) $fresh->getAttribute('favicon_media_asset_id'))->toBe((int) $favicon->id)
        ->and($fresh->getAttribute('default_media_copyright_notice'))->toBe('<p>Copyright notice</p>')
        ->and($fresh->getAttribute('legal_disclaimer'))->toBe('<p>Legal text.</p>')
        ->and(generalSettingsAuditCount())->toBeGreaterThan($auditBefore);
});

it('autosaves legal copy only on real changes, including notification and audit', function (): void {
    $settings = PublicContentSetting::general();
    $audits = generalSettingsAuditCount();
    $notifications = AdminNotification::query()->count();

    $page = Livewire::test(General::class)
        ->call('selectLegalPane', 'imprint')
        ->set('data.legal_imprint', '<p>Artist Name</p><p>Studio address</p>')
        ->call('persistActiveLegalEditor')
        ->assertDispatched('admin-header-notification', function (string $event, array $params): bool {
            return $event === 'admin-header-notification'
                && (int) (AdminNotification::query()->find($params['notification']['notification_id'] ?? null)?->getAttribute('audit_event_id') ?? 0) === (int) AuditEvent::query()->latest('id')->value('id')
                && ($params['notification']['status'] ?? null) === 'success';
        });

    expect($settings->fresh()->getAttribute('legal_imprint'))->toBe('<p>Artist Name</p><p>Studio address</p>')
        ->and(generalSettingsAuditCount())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $page->call('persistActiveLegalEditor')->assertNotDispatched('admin-header-notification');
    expect(generalSettingsAuditCount())->toBe($audits + 1)
        ->and(AdminNotification::query()->count())->toBe($notifications + 1);

    $page->call('selectLegalPane', 'privacy')
        ->set('data.legal_privacy', '<p>Test privacy information.</p>')
        ->call('persistActiveLegalEditor')
        ->call('selectLegalPane', 'usage')
        ->set('data.legal_usage_rights', '<p>Test rights reservation.</p>')
        ->call('persistActiveLegalEditor');

    expect($settings->fresh()->getAttribute('legal_privacy'))->toBe('<p>Test privacy information.</p>')
        ->and($settings->fresh()->getAttribute('legal_usage_rights'))->toBe('<p>Test rights reservation.</p>')
        ->and(generalSettingsAuditCount())->toBe($audits + 3)
        ->and(AdminNotification::query()->count())->toBe($notifications + 3);

    $reopened = Livewire::test(General::class);
    foreach (['imprint', 'privacy', 'usage'] as $pane) {
        $reopened->call('selectLegalPane', $pane)
            ->call('persistActiveLegalEditor')->assertNotDispatched('admin-header-notification');
    }
    expect(generalSettingsAuditCount())->toBe($audits + 3)
        ->and(AdminNotification::query()->count())->toBe($notifications + 3);
});

it('retains existing legal copy when disallowed embedded media reaches the persistence boundary', function (): void {
    $settings = PublicContentSetting::general();
    $settings->update(['legal_privacy' => 'Existing privacy text']);
    $before = generalSettingsAuditCount();

    expect(fn () => app(AdminSettingsService::class)->updatePublicContent($settings, [
        'legal_privacy' => '<p>Privacy</p><img data-id="1" alt="Not allowed">',
    ]))->toThrow(\Illuminate\Validation\ValidationException::class);

    expect($settings->fresh()->getAttribute('legal_privacy'))->toBe('Existing privacy text')
        ->and(generalSettingsAuditCount())->toBe($before);
});

it('does not rewrite archived disclaimer whitespace when another General field changes', function (): void {
    $settings = PublicContentSetting::general();
    $legacy = "  Archive note\n\n";
    // Seed legacy bytes without invoking the normalizing model save hook.
    DB::table('public_content_settings')->where('id', $settings->id)->update(['legal_disclaimer' => $legacy]);
    $settings->refresh();
    expect($settings->legal_disclaimer)->toBe($legacy);

    app(AdminSettingsService::class)->updatePublicContent($settings, [
        'public_email' => 'legal-editor@example.invalid',
    ]);

    expect($settings->fresh()->getAttribute('legal_disclaimer'))->toBe($legacy);
});
