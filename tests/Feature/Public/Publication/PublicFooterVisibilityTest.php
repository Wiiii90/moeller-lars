<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Publication\PublicationService;
use App\Models\PublicContentSetting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

it('publishes footer choices independently without discarding their sources or hiding the Legal page', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(AdminSettingsService::class);
    $settings = PublicContentSetting::general();
    $links = [[
        'id' => '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8',
        'name' => 'Artist on Instagram',
        'url' => 'https://www.instagram.com/example.artist/',
        'icon' => 'instagram',
    ]];
    $on = [
        'footer_show_external_links' => true,
        'footer_show_site_title' => true,
        'footer_show_copyright' => true,
        'footer_show_contact_form' => true,
        'footer_show_legal_links' => true,
    ];
    $service->updatePublicContent($settings, [
        ...$on,
        'footer_enabled' => true,
        'footer_contact_mode' => 'collapsible',
        'header_name_visible' => false,
        'header_name_text' => 'Footer Title Specimen',
        'default_media_copyright_notice' => 'Footer Copyright Specimen',
        'public_email' => 'artist@example.invalid',
        'public_email_show_icon' => true,
        'external_links' => $links,
        'legal_page_enabled' => true,
        'legal_page_sections' => ['legal_imprint'],
        'legal_imprint' => '<p>Artist identification.</p>',
        'legal_privacy' => '<p>Privacy content.</p>',
        'legal_usage_rights' => '<p>Rights content.</p>',
        'legal_disclaimer' => '<p>External links notice.</p>',
    ]);
    $publication = app(PublicationService::class);
    $publication->commit($actor, 'Publish all Footer parts');

    $this->get(route('home'))->assertOk()
        ->assertSee('Footer Title Specimen')
        ->assertSee('Footer Copyright Specimen')
        ->assertSee('mailto:artist@example.invalid')
        ->assertSee('data-footer-email-icon', false)
        ->assertSee('Artist on Instagram')
        ->assertSee(route('legal').'#legal-imprint')
        ->assertSeeInOrder([
            'Artist on Instagram',
            'data-footer-contact-toggle',
            'id="footer-contact-form"',
            route('legal').'#legal-imprint',
        ], false);

    $service->updatePublicContent($settings, ['public_email_show_icon' => false]);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('mailto:artist@example.invalid')
        ->assertDontSee('data-footer-email-icon', false);
    $this->get(route('home'))->assertOk()->assertSee('data-footer-email-icon', false);

    $service->updatePublicContent($settings, [
        'footer_show_external_links' => false,
        'footer_show_contact_form' => false,
        'footer_show_legal_links' => false,
    ]);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('Footer Title Specimen')
        ->assertSee('Footer Copyright Specimen')
        ->assertDontSee('Artist on Instagram')
        ->assertDontSee('mailto:artist@example.invalid')
        ->assertDontSee('data-footer-contact-toggle', false)
        ->assertDontSee('id="footer-contact-name"', false)
        ->assertDontSee(route('preview.legal').'#legal-imprint');
    $this->get(route('home'))->assertOk()->assertSee('Artist on Instagram')
        ->assertSee('data-footer-contact-toggle', false)
        ->assertSee(route('legal').'#legal-imprint');

    $service->updatePublicContent($settings, [
        'footer_show_site_title' => false,
        'footer_show_copyright' => false,
    ]);
    $publication->commit($actor, 'Hide all Footer parts');
    $this->get(route('home'))->assertOk()->assertDontSee('id="site-footer"', false);
    $this->get(route('legal'))->assertOk()->assertSee('Artist identification.');

    $saved = PublicContentSetting::general();
    expect($saved->footer_contact_mode)->toBe('collapsible')
        ->and($saved->external_links[0]['name'])->toBe('Artist on Instagram')
        ->and($saved->header_name_text)->toBe('Footer Title Specimen')
        ->and($saved->default_media_copyright_notice)->toBe('Footer Copyright Specimen');

    $service->updatePublicContent($saved, ['footer_show_contact_form' => true]);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('data-footer-contact-toggle', false)
        ->assertSee('data-footer-contact-closed', false)
        ->assertDontSee('Artist on Instagram')
        ->assertDontSee('class="site-footer__site-title"', false)
        ->assertDontSee('class="site-footer__copyright"', false);
});

it('rejects enabling footer legal links while the Legal page setting is off', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(AdminSettingsService::class);
    $settings = $service->updatePublicContent(PublicContentSetting::general(), ['footer_show_legal_links' => false]);

    expect(fn () => $service->updatePublicContent($settings, ['footer_show_legal_links' => true]))
        ->toThrow(ValidationException::class, 'Enable the Legal page before showing its links.');
    expect($settings->fresh()->footer_show_legal_links)->toBeFalse();
});

it('re-enables draft footer legal links without publishing an incomplete English edition', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(AdminSettingsService::class);
    $publication = app(PublicationService::class);
    $settings = $service->updatePublicContent(PublicContentSetting::general(), [
        'footer_enabled' => true,
        'footer_show_legal_links' => true,
        'legal_page_enabled' => true,
        'legal_page_sections' => ['legal_imprint', 'legal_privacy'],
        'legal_imprint' => '<p>Artist identification.</p>',
        'legal_privacy' => '<p>Privacy content.</p>',
        'legal_usage_rights' => '<p>Rights content.</p>',
        'legal_disclaimer' => '<p>External links notice.</p>',
    ]);
    $publication->commit($actor, 'Publish a complete edition');

    $settings = $service->updatePublicContent($settings, [
        'legal_disclaimer' => null,
        'footer_show_legal_links' => false,
    ]);
    $this->get(route('preview.home'))->assertOk()
        ->assertDontSee(route('preview.legal').'#legal-imprint');

    $service->updatePublicContent($settings, ['footer_show_legal_links' => true]);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee(route('preview.legal').'#legal-imprint')
        ->assertSee(route('preview.legal').'#legal-privacy');
    $this->get(route('preview.legal'))->assertOk()->assertSee('id="legal-imprint"', false);

    // Saved drafts do not mutate Committed. Committing incomplete text
    // must not expose either a partial public page or links to a dead target.
    $this->get(route('home'))->assertOk()->assertSee(route('legal').'#legal-imprint');
    expect(fn () => $publication->commit($actor, 'Try to publish the incomplete edition'))
        ->toThrow(ValidationException::class, 'Complete all four English Legal texts in General, or turn the Legal page off before committing.');
    $this->get(route('home'))->assertOk()->assertSee(route('legal').'#legal-imprint');
    $this->get(route('legal'))->assertOk()->assertSee('Artist identification.');
});

it('publishes the chosen contact popover without changing the existing modes', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(AdminSettingsService::class);
    $publication = app(PublicationService::class);
    $settings = $service->updatePublicContent(PublicContentSetting::general(), [
        'footer_enabled' => true,
        'footer_show_contact_form' => true,
        'footer_contact_mode' => 'collapsible',
    ]);
    $publication->commit($actor, 'Publish embedded contact');

    $settings = $service->updatePublicContent($settings, ['footer_contact_mode' => 'popover']);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('data-footer-contact-popover', false)
        ->assertSee('data-footer-contact-closed', false)
        ->assertDontSee('action="'.route('contact.submit').'"', false);
    $this->get(route('home'))->assertOk()
        ->assertSee('data-footer-contact-closed', false)
        ->assertDontSee('data-footer-contact-popover', false);

    $publication->commit($actor, 'Publish contact popover');
    $this->get(route('home'))->assertOk()
        ->assertSee('data-footer-contact-popover', false)
        ->assertSee('action="'.route('contact.submit').'"', false);

    $service->updatePublicContent($settings, ['footer_contact_mode' => 'always']);
    $this->get(route('preview.home'))->assertOk()
        ->assertDontSee('data-footer-contact-closed', false)
        ->assertDontSee('data-footer-contact-toggle', false)
        ->assertDontSee('data-footer-contact-popover', false);
});
