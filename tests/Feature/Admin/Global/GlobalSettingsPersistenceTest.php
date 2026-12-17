<?php

use App\Domain\Admin\AdminActivityNotificationContext;
use App\Domain\Admin\AdminAuditService;
use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\RegionalFormats;
use App\Domain\Publication\PublicationService;
use App\Filament\Pages\GlobalSettings;
use App\Models\AdminNotification;
use App\Models\AuditEvent;
use App\Models\PublicContentSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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
    $component = Livewire::test(GlobalSettings::class)->call('updateFixedConstant', 'public_email', 'after@example.invalid', 'before@example.invalid')
        ->assertDispatched('admin-header-notification', static fn (string $event, array $params): bool => ($params['notification']['status'] ?? null) === 'danger');
    expect(PublicContentSetting::query()->findOrFail(1)->public_email)->toBe('before@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($before)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(0)
        ->and(AdminNotification::query()->where('status', 'danger')->count())->toBe(1);
    app()->forgetInstance(AdminAuditService::class);
    app()->forgetInstance(AdminSettingsService::class);
    $component->call('updateFixedConstant', 'public_email', 'after@example.invalid', 'before@example.invalid')->assertHasNoErrors()->assertDispatched('admin-header-notification');
    expect(PublicContentSetting::query()->findOrFail(1)->public_email)->toBe('after@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($before + 1)
        ->and(AdminNotification::query()->where('status', 'success')->count())->toBe(1);
});

require_once __DIR__.'/GlobalFixtures.php';

it('keeps public Dates and Numbers independently editable', function (): void {
    $auditBefore = generalSettingsAuditCount();
    $notificationBefore = AdminNotification::query()->count();

    $page = Livewire::test(GlobalSettings::class)
        ->mountAction('constantsSettings')
        ->assertSet('mountedActions.0.data.regional_format', 'de-DE')
        ->assertSet('mountedActions.0.data.number_format', 'de-DE')
        ->set('mountedActions.0.data.number_format', 'en-US')
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertDispatched('admin-header-notification')
        ->set('mountedActions.0.data.regional_format', 'en-GB')
        ->callMountedAction()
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

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.regional_format', 'en-GB')
        ->assertSet('data.number_format', 'en-US');
});

it('persists changed text once and skips normalized no-op commits', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['public_email' => 'before@example.invalid']);
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(GlobalSettings::class)
        ->call('updateFixedConstant', 'public_email', 'after@example.invalid', 'before@example.invalid')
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

    Livewire::test(GlobalSettings::class)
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

it('saves distinct Global layout changes with one audit and one success feedback each', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'public_page_width' => 1080,
        'public_content_padding' => 48,
    ]);
    // Domain fixture setup and Livewire mutations represent separate user requests.
    app(AdminActivityNotificationContext::class)->discard();
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(GlobalSettings::class)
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

it('persists contact and legal edits with success feedback and unchanged-value no-ops', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'contact_recipient_email' => 'before@example.invalid',
        'legal_disclaimer' => 'Before legal text.',
    ]);
    app(AdminActivityNotificationContext::class)->discard();
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(GlobalSettings::class)
        ->call('updateFixedConstant', 'contact_recipient_email', 'after@example.invalid', 'before@example.invalid')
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
        });

    $saved = PublicContentSetting::general();
    expect($saved->getAttribute('contact_recipient_email'))->toBe('after@example.invalid')
        ->and($saved->getAttribute('legal_disclaimer'))->toBe('<p>After legal text.</p>')
        ->and(generalSettingsAuditCount())->toBe($auditBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 2);

    $component->call('persistChangedField', 'contact_recipient_email')
        ->call('persistActiveLegalEditor');

    expect(generalSettingsAuditCount())->toBe($auditBefore + 2)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 2);
});

it('keeps invalid event persistence visible without replacing persisted data', function (): void {
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['public_email' => 'valid@example.invalid']);
    $auditBefore = generalSettingsAuditCount();
    $notificationsBefore = AdminNotification::query()->count();

    $component = Livewire::test(GlobalSettings::class)->call('updateFixedConstant', 'public_email', 'not-an-email', 'valid@example.invalid');

    expect(PublicContentSetting::general()->getAttribute('public_email'))->toBe('valid@example.invalid')
        ->and(generalSettingsAuditCount())->toBe($auditBefore)
        ->and(AdminNotification::query()->count())->toBe($notificationsBefore + 1);

    expect(AdminNotification::query()->latest('id')->value('status'))->toBe('danger');
    expect(collect($component->effects['dispatches'] ?? [])->where('name', 'admin-header-notification')
        ->pluck('params.notification.status')->all())->toBe(['danger']);
});

it('loads a persisted legal disclaimer unchanged without writing on mount', function (): void {
    $legalDisclaimer = 'Obwohl ich die Inhalte sowie die hier aufgeführten Verweise regelmäßig pflege, kann ich für diese nicht haften.';
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'legal_disclaimer' => $legalDisclaimer,
    ]);
    $auditBefore = generalSettingsAuditCount();

    Livewire::test(GlobalSettings::class)
        ->assertSet('data.legal_disclaimer', $legalDisclaimer);

    expect(PublicContentSetting::general()->getAttribute('legal_disclaimer'))->toBe($legalDisclaimer)
        ->and(generalSettingsAuditCount())->toBe($auditBefore);
});

it('persists media copyright and legal settings through event-driven controls', function (): void {
    $favicon = generalStatusFavicon();
    $auditBefore = generalSettingsAuditCount();

    Livewire::test(GlobalSettings::class)
        ->mountAction('editFavicon')
        ->set('mountedActions.0.data.value', (string) $favicon->id)
        ->unmountAction()
        ->call('updateFixedConstant', 'default_media_copyright_notice', '<p>Copyright notice</p>', (string) PublicContentSetting::normalizeDefaultCopyrightNotice(PublicContentSetting::general()->default_media_copyright_notice))
        ->call('selectLegalPane', 'links')
        ->set('data.legal_disclaimer', '<p>Legal text.</p>')
        ->call('persistActiveLegalEditor');

    $fresh = PublicContentSetting::general();
    expect((int) $fresh->getAttribute('favicon_media_asset_id'))->toBe((int) $favicon->id)
        ->and($fresh->getAttribute('default_media_copyright_notice'))->toBe('Copyright notice')
        ->and($fresh->getAttribute('legal_disclaimer'))->toBe('<p>Legal text.</p>')
        ->and(generalSettingsAuditCount())->toBeGreaterThan($auditBefore);
});

it('autosaves legal copy only on real changes, including notification and audit', function (): void {
    $settings = PublicContentSetting::general();
    $audits = generalSettingsAuditCount();
    $notifications = AdminNotification::query()->count();

    $page = Livewire::test(GlobalSettings::class)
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

    $reopened = Livewire::test(GlobalSettings::class);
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
    ]))->toThrow(ValidationException::class);

    expect($settings->fresh()->getAttribute('legal_privacy'))->toBe('Existing privacy text')
        ->and(generalSettingsAuditCount())->toBe($before);
});

it('does not rewrite archived disclaimer whitespace when another Global field changes', function (): void {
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

it('changes the language of the single Legal editor without overwriting the original text', function (): void {
    $settings = PublicContentSetting::general();
    $settings->update(['legal_imprint' => '<p>English imprint.</p>', 'footer_enabled' => true]);
    $page = Livewire::test(GlobalSettings::class)
        ->call('selectLegalPane', 'imprint')
        ->call('selectLegalRowLocale', 'imprint', 'de')
        ->assertSet('legalLanguage', 'de')
        ->set('data.legal_editor_de_imprint', '<p>Deutsches Impressum.</p>')
        ->call('selectLegalRowLocale', 'imprint', 'en')
        ->assertSet('legalLanguage', 'en')
        ->assertSet('data.legal_imprint.content.0.content.0.text', 'English imprint.')
        ->call('persistActiveLegalEditor', 'imprint', 'de')
        ->assertNotDispatched('admin-header-notification');

    $fresh = $settings->fresh();
    expect($fresh->getAttribute('legal_imprint'))->toBe('<p>English imprint.</p>')
        ->and($fresh->getAttribute('legal_translations'))->toBe(['de' => ['legal_imprint' => '<p>Deutsches Impressum.</p>']]);
    $page->call('selectLegalRowLocale', 'imprint', 'de')
        ->set('data.legal_editor_de_imprint', '<p></p>')
        ->call('persistActiveLegalEditor');
    expect($settings->fresh()->getAttribute('legal_translations'))->toBe(['de' => []]);
});

it('labels the Legal rows in the text language independently of the Admin language', function (): void {
    app()->setLocale('de');

    $page = Livewire::test(GlobalSettings::class)
        ->assertSee('aria-label="Bearbeiten Imprint"', false)
        ->assertSee('aria-label="Bearbeiten Privacy Policy"', false)
        ->call('selectLegalRowLocale', 'imprint', 'de')
        ->assertSee('aria-label="Bearbeiten Impressum"', false)
        ->assertSee('aria-label="Bearbeiten Privacy Policy"', false)
        ->assertSee('aria-label="Bearbeiten Copyright &amp; AI Use"', false)
        ->assertSee('aria-label="Bearbeiten External Links Notice"', false)
        ->assertDontSee('aria-label="Bearbeiten Imprint"', false);

    expect(app()->getLocale())->toBe('de');
    $page->call('selectLegalRowLocale', 'imprint', 'en')->assertSee('aria-label="Bearbeiten Imprint"', false);
    expect(app()->getLocale())->toBe('de');
});

it('offers four Legal editing languages independently of the Footer', function (): void {
    $settings = PublicContentSetting::general();
    $page = Livewire::test(GlobalSettings::class)
        ->assertDontSee('Additional legal languages')
        ->call('selectLegalRowLocale', 'imprint', 'de')
        ->assertSet('legalLanguage', 'de')
        ->call('selectLegalRowLocale', 'imprint', 'fr')
        ->assertSet('legalLanguage', 'fr')
        ->call('selectLegalRowLocale', 'imprint', 'es')
        ->assertSet('legalLanguage', 'es')
        ->call('selectLegalRowLocale', 'imprint', 'en')
        ->assertSet('legalLanguage', 'en');

    expect(array_keys(PublicLegalContent::LOCALES))->toBe(['en', 'de', 'fr', 'es'])
        ->and($settings->fresh()->getAttribute('legal_translations'))->toBeNull();
});

it('lets Global filter and edit external links without publishing or reordering them', function (): void {
    $one = '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8';
    $two = '79778b54-fa2f-4a2d-b06f-1e1d49a98199';
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['external_links' => [
        ['id' => $one, 'name' => 'Instagram', 'url' => 'https://www.instagram.com/artist/', 'icon' => 'instagram'],
        ['id' => $two, 'name' => 'Gallery', 'url' => 'https://gallery.example.test/', 'icon' => null],
    ]]);

    Livewire::test(GlobalSettings::class)
        ->assertSee('Constants')
        ->assertDontSee('Footer Instagram profile')
        ->assertSee('data-artist-social-icon="instagram"', false)
        ->call('selectConstantType', 'contact')
        ->assertSee('id="constant-group-contact"', false)
        ->assertDontSee('id="constant-group-links"', false)
        ->call('selectConstantType', 'links')
        ->assertDontSee('id="constant-group-contact"', false)
        ->assertSeeInOrder(['Gallery', 'Instagram'])
        ->call('selectConstantType', 'social')
        ->assertSet('constantType', 'links')
        ->set('constantSearch', 'no matching hostname')
        ->assertSee('No matching constants')
        ->set('constantSearch', '')
        ->call('updateConstantCell', $two, 'name', 'Studio gallery', 'Gallery')
        ->call('updateConstantCell', $two, 'url', 'javascript:alert(0)', 'https://gallery.example.test/')
        ->assertDontSee('aria-label="Edit Links"', false)
        ->assertSeeInOrder(['Instagram', 'Studio gallery']);

    $working = PublicContentSetting::forScope('general')->external_links;
    expect(array_column($working, 'name'))->toBe(['Instagram', 'Studio gallery'])
        ->and($working[1]['url'])->toBe('https://gallery.example.test/')
        ->and(DB::table('committed.public_content_settings')->where('scope', 'general')->value('external_links'))->toBe('[]');
});

it('limits Constants multi-selection and confirmed deletion to links', function (): void {
    $id = '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8';
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'public_email' => 'protected@example.invalid',
        'external_links' => [['id' => $id, 'name' => 'Gallery', 'url' => 'https://gallery.example.test/', 'icon' => null]],
    ]);

    $page = Livewire::test(GlobalSettings::class)
        ->call('toggleConstantSelection', 'contact', 'public_email')
        ->call('toggleConstantSelection', 'legal', 'privacy')
        ->assertSet('selectedConstantRows', [])
        ->call('toggleVisibleConstantGroup', 'links')
        ->assertSet('selectedConstantRows.links', [$id])
        ->call('selectConstantType', 'legal')
        ->assertSet('selectedConstantRows', [])
        ->call('selectConstantType', 'all')
        ->call('toggleConstantSelection', 'links', $id)
        ->call('mountAction', 'deleteSelectedConstants', ['group' => 'links'])
        ->call('callMountedAction')
        ->assertSet('selectedConstantRows.links', []);

    $general = PublicContentSetting::forScope('general');
    expect($general->external_links)->toBe([])
        ->and($general->public_email)->toBe('protected@example.invalid');
});

it('adds independent text and Rich Text constants without publishing them', function (): void {
    $general = Livewire::test(GlobalSettings::class)
        ->call('mountAction', 'addConstant')
        ->set('mountedActions.0.data.type', 'text')
        ->set('mountedActions.0.data.name', 'Site tagline')
        ->set('mountedActions.0.data.plain_value', 'Independent artist')
        ->call('callMountedAction')
        ->assertHasNoErrors();

    $id = PublicContentSetting::general()->getAttribute('text_constants')[0]['id'];
    $general->call('updateConstantCell', $id, 'value', 'Artist and printmaker', 'Independent artist')
        ->assertHasNoErrors()
        ->call('mountAction', 'addConstant')
        ->set('mountedActions.0.data.type', 'rich-text')
        ->set('mountedActions.0.data.name', 'Studio note')
        ->set('mountedActions.0.data.rich_value', '<p><strong>Visits by appointment.</strong></p>')
        ->call('callMountedAction')
        ->assertHasNoErrors();

    $rows = PublicContentSetting::general()->getAttribute('text_constants');
    expect(array_column($rows, 'name'))->toBe(['Site tagline', 'Studio note'])
        ->and($rows[0]['value'])->toBe('Artist and printmaker')
        ->and($rows[1]['value'])->toContain('<strong>Visits by appointment.</strong>')
        ->and(DB::table('committed.public_content_settings')->where('scope', 'general')->value('text_constants'))->toBe('[]');
});

it('deletes selected texts without deleting the independent link selection', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);
    $link = '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8';
    $text = '79778b54-fa2f-4a2d-b06f-1e1d49a98199';
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'external_links' => [['id' => $link, 'name' => 'Gallery', 'url' => 'https://gallery.example.test/', 'icon' => null]],
        'text_constants' => [['id' => $text, 'type' => 'text', 'name' => 'Tagline', 'value' => 'Studio']],
    ]);

    Livewire::test(GlobalSettings::class)
        ->call('toggleVisibleConstantGroup', 'links')
        ->call('toggleVisibleConstantGroup', 'texts')
        ->call('mountAction', 'deleteSelectedConstants', ['group' => 'texts'])
        ->call('callMountedAction')
        ->assertSet('selectedConstantRows.links', [$link])
        ->assertSet('selectedConstantRows.texts', []);

    $record = PublicContentSetting::general();
    expect($record->getAttribute('text_constants'))->toBe([])
        ->and(array_column($record->external_links, 'id'))->toBe([$link]);
});

it('edits the existing site title as a fixed constant without replacing the Footer copyright', function (): void {
    $actor = auth()->user();
    $settings = PublicContentSetting::general();
    app(AdminSettingsService::class)->updatePublicContent($settings, [
        'header_name_text' => 'Original Studio',
        'default_media_copyright_notice' => '© Original Studio',
        'public_email' => 'studio@example.invalid',
        'footer_enabled' => true,
        'footer_show_contact_form' => false,
    ]);
    $publication = app(PublicationService::class);
    $publication->commit($actor, 'Publish original site title');
    $appearance = $settings->fresh()->only(['header_name_alignment', 'header_name_visible', 'header_name_caps']);

    Livewire::test(GlobalSettings::class)
        ->assertSee('id="constant-group-site"', false)
        ->assertSee('data-constant-id="header_name_text"', false)
        ->assertDontSee('data.header_name_text', false)
        ->call('selectConstantType', 'site')
        ->call('updateFixedConstant', 'header_name_text', '', 'Original Studio')
        ->assertSee('Original Studio')
        ->call('updateFixedConstant', 'header_name_text', 'New Studio', 'Original Studio')
        ->assertDispatched('global-appearance-updated')
        ->assertSee('New Studio');

    expect($settings->fresh()->only(array_keys($appearance)))->toBe($appearance)
        ->and($settings->fresh()->header_name_text)->toBe('New Studio');

    $this->get(route('preview.home'))->assertOk()
        ->assertSee('New Studio')
        ->assertSee('class="site-footer__copyright">© Original Studio</p>', false);
    $this->get(route('home'))->assertOk()
        ->assertSee('class="site-footer__copyright">© Original Studio</p>', false);

    Livewire::test(GlobalSettings::class)
        ->call('selectConstantType', 'texts')
        ->call('updateFixedConstant', 'default_media_copyright_notice', '© Updated notice', '© Original Studio');
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('class="site-footer__copyright">© Updated notice</p>', false);
    $this->get(route('home'))->assertOk()
        ->assertSee('class="site-footer__copyright">© Original Studio</p>', false);

    $publication->commit($actor, 'Publish new site title and copyright');
    $this->get(route('home'))->assertOk()
        ->assertSee('New Studio')
        ->assertSee('class="site-footer__copyright">© Updated notice</p>', false);
});

it('paginates Constants without empty groups and keeps the fixed copyright in Texts', function (): void {
    $rows = [];
    foreach (range(1, 26) as $index) {
        $rows[] = ['id' => (string) Str::uuid(), 'type' => 'text',
            'name' => 'Reusable value '.$index, 'value' => 'Text '.$index];
    }

    $page = Livewire::test(GlobalSettings::class)
        ->assertSee('id="constant-group-texts"', false)
        ->assertDontSee('id="constant-group-links"', false)
        ->call('selectConstantType', 'texts')
        ->assertSee('Copyright Notice')
        ->assertDontSee('Delete Copyright Notice')
        ->call('toggleVisibleConstantGroup', 'texts')
        ->assertSet('selectedConstantRows', [])
        ->call('selectConstantType', 'legal')
        ->assertDontSee('Copyright Notice')
        ->assertDontSee('Contact form recipient')
        ->assertSee('aria-label="Language: Imprint"', false);

    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), ['text_constants' => $rows]);

    $page->call('selectConstantType', 'texts')
        ->assertSee('Reusable value 24')
        ->assertDontSee('Reusable value 25')
        ->call('moveConstantPage', 1)
        ->assertSee('Reusable value 26')
        ->assertSee('Reusable value 25')
        ->assertDontSee('Reusable value 24')
        ->call('setConstantPageSize', 50)
        ->assertSee('Reusable value 25')
        ->assertSee('Reusable value 26');
});

it('creates an image constant from Storage and edits a link without changing its type', function (): void {
    $icon = generalStatusFavicon();
    $linkId = (string) Str::uuid();
    app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'external_links' => [['id' => $linkId, 'name' => 'Studio', 'url' => 'https://studio.example.invalid/', 'type' => 'social', 'icon' => 'instagram']],
    ]);
    $page = Livewire::test(GlobalSettings::class)
        ->mountAction('addConstant')
        ->set('mountedActions.0.data.type', 'image')
        ->set('mountedActions.0.data.name', 'Studio mark')
        ->set('mountedActions.0.data.image_value', (string) $icon->id)
        ->callMountedAction()
        ->assertHasNoErrors()
        ->assertSee('Studio mark')
        ->mountAction('editConstant', ['id' => $linkId])
        ->set('mountedActions.0.data.name', 'Studio site')
        ->set('mountedActions.0.data.brand_icon', true)
        ->callMountedAction()
        ->assertHasNoErrors();

    $record = PublicContentSetting::forScope('general');
    expect($record->text_constants[0]['value'])->toBe((string) $icon->id)
        ->and($record->external_links[0]['name'])->toBe('Studio site')
        ->and($record->external_links[0]['type'])->toBe('social')
        ->and($record->external_links[0]['icon_color'])->toBe('brand');
});
