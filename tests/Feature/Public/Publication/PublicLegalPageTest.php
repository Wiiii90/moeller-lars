<?php

use App\Domain\Admin\AdminSettingsService;
use App\Domain\Content\LegalPageSettings;
use App\Domain\Content\LegalStarterContent;
use App\Domain\Content\RichTextConstantSnapshot;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SiteSectionPathPolicy;
use App\Domain\Publication\PublicationService;
use App\Livewire\Admin\PublicationStateControl;
use App\Models\AdminNotification;
use App\Models\PublicationCheckpoint;
use App\Models\PublicContentSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

it('serves committed legal sections despite the public gate and keeps the working edition private', function (): void {
    foreach (['public' => 'Working', 'committed' => 'Published'] as $schema => $edition) {
        DB::table($schema.'.public_content_settings')
            ->where('scope', PublicContentSetting::SCOPE_GENERAL)
            ->update([
                'legal_imprint' => '<p>'.$edition.' imprint.</p>',
                'legal_privacy' => '<p>'.$edition.' privacy.</p>',
                'legal_usage_rights' => '<p>'.$edition.' rights.</p>',
                'legal_disclaimer' => '<p>'.$edition.' external links.</p>',
                'legal_translations' => json_encode([
                    'de' => [
                        'legal_imprint' => '<p>'.$edition.' Impressum.</p>',
                        'legal_privacy' => '<p>'.$edition.' Datenschutz.</p>',
                        'legal_usage_rights' => '<p>'.$edition.' Urheberrecht.</p>',
                        'legal_disclaimer' => '<p>'.$edition.' externe Verweise.</p>',
                    ],
                ], JSON_THROW_ON_ERROR),
                'footer_enabled' => false,
                'legal_page_enabled' => true,
                'legal_page_sections' => json_encode(['legal_imprint', 'legal_privacy'], JSON_THROW_ON_ERROR),
                'page_heading_enabled' => true,
                'page_heading_alignment' => 'center',
                'page_heading_divider' => 'subtle',
            ]);

        DB::table($schema.'.site_sections')->where('is_home', true)->update(['public_site_gate' => true]);
    }

    expect(app(SiteSectionPathPolicy::class)->isReserved('legal'))->toBeTrue();
    $this->get(route('legal'))->assertOk()
        ->assertSee('id="legal-imprint"', false)->assertSee('id="legal-privacy"', false)
        ->assertSee('public-page-heading--center', false)
        ->assertSee('custom-page__divider--subtle', false)
        ->assertSee('Published imprint.')->assertDontSee('Working imprint.');
    $this->get(route('legal', ['lang' => 'de']))->assertOk()
        ->assertSee('Published Impressum.')->assertSee('Published Datenschutz.');
    $this->get(route('preview.legal'))->assertNotFound();

    $this->actingAs(User::factory()->admin()->create(), 'web')
        ->get(route('preview.legal', ['lang' => 'de']))->assertOk()
        ->assertSee('Working Impressum.')->assertSee('Working Datenschutz.')
        ->assertDontSee('Published Impressum.')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
});

it('renders compact footer links without an extra gesture and only adds the selected contact form', function (): void {
    $actor = User::factory()->admin()->create();
    $settings = PublicContentSetting::general();
    $initial = [
        'footer_enabled' => true,
        'footer_presentation' => 'overlay',
        'footer_show_contact_form' => false,
        'legal_page_enabled' => true,
        'legal_page_sections' => LegalPageSettings::defaultSections(),
        'public_email' => 'artist@example.invalid',
        'external_links' => [[
            'id' => '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8',
            'name' => 'Instagram',
            'url' => 'https://www.instagram.com/example.artist/',
            'icon' => 'instagram',
        ]],
        'legal_imprint' => '<p>Artist identification.</p>',
        'legal_privacy' => '<p>Privacy content.</p>',
        'legal_usage_rights' => '<p>Copyright text.</p>',
        'legal_disclaimer' => '<p>External links notice.</p>',
    ];
    $editor = app(AdminSettingsService::class);
    $this->actingAs($actor, 'web');
    $editor->updatePublicContent($settings, $initial);
    app(PublicationService::class)->commit($actor, 'Publish compact links Footer');

    $this->get(route('home'))->assertOk()
        ->assertSee('mailto:artist@example.invalid')
        ->assertSee('https://www.instagram.com/example.artist/')
        ->assertSeeInOrder(array_map(static fn (string $slug): string => 'href="'.route('legal').'#legal-'.$slug.'"',
            ['imprint', 'privacy', 'copyright-ai', 'external-links']), false)
        ->assertDontSee('data-footer-contact-toggle', false)
        ->assertDontSee('data-site-footer-mode', false)
        ->assertDontSee('id="footer-contact-name"', false);

    foreach ([['home', 'legal'], ['preview.home', 'preview.legal']] as [$home, $legal]) {
        $slugs = ['imprint', 'privacy', 'copyright-ai', 'external-links'];
        $this->get(route($home))->assertOk()->assertSeeInOrder(array_map(
            static fn (string $slug): string => 'href="'.route($legal).'#legal-'.$slug.'"', $slugs,
        ), false);
        $this->get(route($legal))->assertOk()->assertSeeInOrder(array_map(
            static fn (string $slug): string => 'id="legal-'.$slug.'"', $slugs,
        ), false);
    }

    $editor->updatePublicContent($settings, ['legal_page_sections' => ['legal_imprint', 'legal_privacy', 'legal_usage_rights']]);
    $this->get(route('preview.home'))->assertOk()->assertDontSee('href="'.route('preview.legal').'#legal-external-links"', false);
    $this->get(route('preview.legal'))->assertOk()->assertDontSee('id="legal-external-links"', false);
    $this->get(route('home'))->assertOk()->assertSee('href="'.route('legal').'#legal-external-links"', false);
    $editor->updatePublicContent($settings, ['legal_page_sections' => LegalPageSettings::defaultSections()]);

    $editor->updatePublicContent($settings, ['footer_show_contact_form' => true, 'footer_contact_mode' => 'always']);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee(route('preview.legal').'#legal-privacy')
        ->assertSee('id="footer-contact-name"', false)
        ->assertSee('type="button" disabled', false)
        ->assertDontSee('data-site-footer-mode', false);
    $this->get(route('home'))->assertOk()->assertDontSee('id="footer-contact-name"', false);

    app(PublicationService::class)->commit($actor, 'Publish compact Footer with Form');
    $this->get(route('home'))->assertOk()
        ->assertSee('id="footer-contact-name"', false)
        ->assertSee('action="'.route('contact.submit').'"', false)
        ->assertDontSee('data-footer-contact-closed', false)
        ->assertDontSee('data-footer-contact-toggle', false)
        ->assertSee(route('legal').'#legal-privacy');

    $editor->updatePublicContent($settings, ['footer_show_contact_form' => true, 'footer_contact_mode' => 'collapsible']);
    $this->get(route('preview.home'))->assertOk()
        ->assertSee('id="footer-contact-name"', false)
        ->assertSee('data-footer-contact-toggle', false)
        ->assertSee('data-footer-contact-closed', false);
    $this->get(route('home'))->assertOk()->assertDontSee('data-footer-contact-toggle', false);

    app(PublicationService::class)->commit($actor, 'Publish footer with collapsible form');
    $this->get(route('home'))->assertOk()
        ->assertSee('data-footer-contact-toggle', false)
        ->assertSee('data-footer-contact-closed', false)
        ->assertSee('action="'.route('contact.submit').'"', false);

    $submission = $this->from(route('home'))->post(route('contact.submit'), [
        'contact_source' => 'footer',
        'message' => 'Keep an invalid draft.',
    ])->assertRedirect(route('home'))->assertSessionHasErrors(['email'])->assertSessionDoesntHaveErrors(['name']);

    // The test client does not carry cookies across requests as a browser does.
    $cookie = $submission->getCookie(config('session.cookie'), decrypt: false);
    expect($cookie)->not->toBeNull();
    $this->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get(route('home'))->assertOk()
        ->assertDontSee('data-footer-contact-closed', false)
        ->assertSee('The email field is required.')
        ->assertSee('Keep an invalid draft.');
});

it('publishes the shared legal section order independently of visibility, locale and link order', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    Filament::setCurrentPanel('admin');
    Filament::bootCurrentPanel();

    $settings = app(AdminSettingsService::class);
    $publication = app(PublicationService::class);
    $visible = ['legal_imprint', 'legal_privacy'];
    $links = [[
        'id' => '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8',
        'name' => 'Gallery',
        'url' => 'https://gallery.example.invalid',
        'icon' => null,
    ]];
    $settings->updatePublicContent(PublicContentSetting::general(), [
        'legal_page_enabled' => true,
        'legal_page_sections' => $visible,
        'legal_imprint' => '<p>Artist identification.</p>',
        'legal_privacy' => '<p>Privacy content.</p>',
        'legal_usage_rights' => '<p>Copyright text.</p>',
        'legal_disclaimer' => '<p>External links notice.</p>',
        'legal_translations' => ['de' => [
            'legal_imprint' => '<p>Atelier in Hamburg.</p>',
            'legal_privacy' => '<p>Hinweise zum Datenschutz.</p>',
            'legal_usage_rights' => '<p>Urheberrechtshinweis.</p>',
            'legal_disclaimer' => '<p>Externe Verweise.</p>',
        ]],
        'external_links' => $links,
    ]);
    $publication->commit($actor, 'Publish initial legal page');

    $ordered = ['legal_privacy', 'legal_imprint', 'legal_usage_rights', 'legal_disclaimer'];
    $settings->updatePublicContent(PublicContentSetting::general(), ['legal_page_order' => $ordered]);

    $working = PublicContentSetting::general();
    expect($working->legal_page_order)->toBe($ordered)
        ->and($working->legal_page_sections)->toBe($visible)
        ->and(array_column($working->external_links, 'id'))->toBe(array_column($links, 'id'));
    $this->get(route('legal'))->assertOk()
        ->assertSeeInOrder(['id="legal-imprint"', 'id="legal-privacy"'], false);
    $this->get(route('preview.legal', ['lang' => 'de']))->assertOk()
        ->assertSeeInOrder(['id="legal-privacy"', 'id="legal-imprint"'], false)
        ->assertDontSee('id="legal-external-links"', false);

    $publication->commit($actor, 'Publish reordered legal sections');
    foreach (['en', 'de'] as $locale) {
        $this->get(route('legal', ['lang' => $locale]))->assertOk()
            ->assertSeeInOrder(['id="legal-privacy"', 'id="legal-imprint"'], false);
    }

    $settings->updatePublicContent(PublicContentSetting::general(), ['legal_page_sections' => ['legal_imprint']]);
    expect(PublicContentSetting::general()->legal_page_order)->toBe($ordered);
    $settings->updatePublicContent(PublicContentSetting::general(), ['legal_page_sections' => $visible]);
    $this->get(route('preview.legal'))->assertOk()
        ->assertSeeInOrder(['id="legal-privacy"', 'id="legal-imprint"'], false);
});

it('requires complete English before activation and never exposes a partially translated edition', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(AdminSettingsService::class);
    $publication = app(PublicationService::class);
    $save = fn (array $changes) => $service->updatePublicContent(PublicContentSetting::general(), $changes);
    $completeGerman = [
        'legal_imprint' => '<p>Vollständiges Impressum.</p>',
        'legal_privacy' => '<p>Vollständiger Datenschutz.</p>',
        'legal_usage_rights' => '<p>Vollständiger Urheberrechtshinweis.</p>',
        'legal_disclaimer' => '<p>Vollständiger Linkhinweis.</p>',
    ];
    $save([
        'footer_enabled' => true,
        'legal_page_sections' => ['legal_imprint', 'legal_privacy'],
        'legal_imprint' => '<p>English imprint.</p>',
        'legal_privacy' => '<p>English privacy.</p>',
        'legal_usage_rights' => '<p>English copyright.</p>',
        'legal_disclaimer' => null,
        'legal_translations' => ['de' => $completeGerman],
    ]);

    expect(fn () => $save(['legal_page_enabled' => true]))->toThrow(ValidationException::class);
    expect(PublicContentSetting::general()->legal_page_enabled)->toBeFalse();
    $this->get(route('preview.home'))->assertOk()->assertDontSee(route('preview.legal').'#legal-imprint', false);
    $this->get(route('preview.legal', ['lang' => 'de']))->assertOk()
        ->assertDontSee('data-legal-languages', false)->assertSee('Vollständiges Impressum.')
        ->assertDontSee('is not visible on the public site', false);

    $save([
        'legal_page_enabled' => true,
        'legal_disclaimer' => '<p>English external links notice.</p>',
        'legal_translations' => ['de' => array_diff_key($completeGerman, ['legal_disclaimer' => true])],
    ]);
    $publication->commit($actor, 'Publish only the complete English edition');
    $this->get(route('legal', ['lang' => 'de']))->assertOk()
        ->assertSee('English imprint.')->assertDontSee('Vollständiges Impressum.')
        ->assertDontSee('data-legal-languages', false);
    $this->get(route('home'))->assertOk()->assertSee(route('legal').'#legal-imprint', false);

    $save(['legal_translations' => ['de' => $completeGerman]]);
    $publication->commit($actor, 'Publish complete German edition');
    $this->get(route('legal', ['lang' => 'de']))->assertOk()
        ->assertSee('data-legal-languages', false)
        ->assertSee('Vollständiges Impressum.')->assertDontSee('English imprint.');

    $save(['legal_disclaimer' => null]);
    $this->get(route('legal'))->assertOk();
    $this->get(route('home'))->assertOk()->assertSee(route('legal').'#legal-imprint', false);
    $this->get(route('preview.legal'))->assertOk()
        ->assertSee('Vollständiges Impressum.')->assertDontSee('English imprint.')
        ->assertDontSee('data-legal-languages', false);

    $message = 'Complete all four English Legal texts in General, or turn the Legal page off before committing.';
    expect($publication->preflight())->toMatchArray(['status' => 'blocked', 'blockers' => [$message]]);
    $count = PublicationCheckpoint::query()->count();

    Livewire::test(PublicationStateControl::class)
        ->call('commitPublication')
        ->assertDispatched('admin-header-notification');

    $notification = AdminNotification::query()->where('user_id', $actor->getKey())->latest('id')->firstOrFail();
    expect($notification->title)->toBe('Publication failed')
        ->and($notification->body)->toBe($message)
        ->and(PublicationCheckpoint::query()->count())->toBe($count)
        ->and(PublicContentSetting::forScope(PublicContentSetting::SCOPE_GENERAL)->legal_disclaimer)->toBeNull();

    $this->get(route('legal', ['lang' => 'de']))->assertOk()->assertSee('Vollständiges Impressum.');
    $this->get(route('home'))->assertOk()->assertSee(route('legal').'#legal-imprint', false);

    $save(['legal_disclaimer' => '<p>English external links notice.</p>', 'legal_page_sections' => []]);
    $emptyMessage = 'Select at least one section in General → Settings → Legal page, or turn the Legal page off before committing.';
    expect($publication->preflight())->toMatchArray(['status' => 'blocked', 'blockers' => [$emptyMessage]]);
    expect(fn () => $publication->commit($actor))->toThrow(ValidationException::class, $emptyMessage);
    expect(PublicationCheckpoint::query()->count())->toBe($count);

    $save(['legal_page_enabled' => false, 'legal_disclaimer' => null]);
    expect($publication->preflight()['status'])->toBe('ready');
    $publication->commit($actor, 'Explicitly disable the public Legal page');
    $this->get(route('legal'))->assertNotFound();
    $this->get(route('home'))->assertOk()->assertDontSee(route('legal').'#legal-imprint', false);
});

it('rejects invalid legal section permutations without changing the saved order', function (): void {
    $this->actingAs(User::factory()->admin()->create(), 'web');

    expect(fn () => app(AdminSettingsService::class)->updatePublicContent(PublicContentSetting::general(), [
        'legal_page_order' => ['legal_imprint', 'legal_privacy', 'legal_privacy', 'legal_disclaimer'],
    ]))->toThrow(ValidationException::class);

    expect(LegalPageSettings::normalizeOrder(PublicContentSetting::general()->legal_page_order))
        ->toBe(LegalPageSettings::defaultSections());
});

it('renders inline and block references from Current Settings without exposing private or disabled constants', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor);
    $id = '1d2b3121-a4c1-4ad2-9474-29fa00ec70b8';
    $settings = app(AdminSettingsService::class);
    $update = fn (array $values) => $settings->updatePublicContent(PublicContentSetting::general(), $values);

    $update([
        'public_email' => 'first@example.test',
        'contact_recipient_email' => 'never-publish@example.test',
        'legal_page_enabled' => false,
        'legal_privacy' => '<p>Not a public section.</p>',
        'text_constants' => [['id' => $id, 'type' => 'rich-text', 'name' => 'Studio note', 'value' => '<p><strong>A studio visit.</strong></p>']],
    ]);

    $source = '<p>Contact <span data-artist-constant="public_email" data-artist-constant-label="Email">Email</span>'
        .'<span data-artist-constant="contact_recipient_email" data-artist-constant-label="Private">Private</span></p>'
        .'<div data-artist-constant="legal_privacy" data-artist-constant-label="Privacy">Privacy</div>'
        .'<div data-artist-constant="'.$id.'" data-artist-constant-label="Studio note">Studio note</div>';
    $renderer = app(SafeRichTextRenderer::class);
    $html = $renderer->render($source)->toHtml();

    expect($html)->toContain('mailto:first@example.test', '<strong>A studio visit.</strong>')
        ->not->toContain('never-publish@example.test', 'Not a public section.', 'data-artist-constant');
    expect(array_keys(array_replace(...array_values(RichTextConstantSnapshot::options(false)))))
        ->toContain('legal_privacy')
        ->not->toContain('contact_recipient_email');

    $update(['public_email' => 'second@example.test']);
    expect($renderer->render($source)->toHtml())->toContain('mailto:second@example.test')->not->toContain('first@example.test');
});

it('previews authored German independently of English starter copy without embedding diagnostics', function (): void {
    $actor = User::factory()->admin()->create();
    $this->actingAs($actor, 'web');
    $service = app(AdminSettingsService::class);
    $settings = $service->updatePublicContent(PublicContentSetting::general(), [
        ...LegalStarterContent::bodies(),
        'legal_page_sections' => LegalPageSettings::defaultSections(),
        'legal_translations' => [
            'de' => [
                'legal_imprint' => '<p>Vollständiges Impressum.</p>',
                'legal_privacy' => '<p>Vollständiger Datenschutz.</p>',
                'legal_usage_rights' => '<p>Urheberrechtshinweis.</p>',
                'legal_disclaimer' => '<p>Hinweis zu externen Verweisen.</p>',
            ],
            'fr' => ['legal_imprint' => '<p>Partial French marker.</p>'],
        ],
    ]);

    expect($settings->legal_page_enabled)->toBeFalse();
    $this->get(route('preview.legal'))->assertOk()
        ->assertSee('data-legal-languages', false)->assertSee('hreflang="de"', false)
        ->assertDontSee('hreflang="fr"', false)->assertDontSee('Partial French marker.', false)
        ->assertDontSee('This legal edition is disabled or incomplete', false);
    $this->get(route('preview.legal', ['lang' => 'de']))->assertOk()
        ->assertSee('hreflang="en"', false)->assertSee('Vollständiges Impressum.')
        ->assertDontSee('Hosting provider', false)->assertDontSee('Diese Fassung ist deaktiviert oder unvollständig', false);

    $public = $this->get(route('legal', ['lang' => 'de']));
    $public->assertNotFound()
        ->assertDontSee('Hosting provider', false)->assertDontSee('Vollständiges Impressum.', false)
        ->assertDontSee('is not visible on the public site', false);
});
