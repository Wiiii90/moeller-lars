<?php

use App\Domain\Contact\ContactDeliveryReadiness;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Domain\Publication\PublicationService;
use App\Mail\WebsiteContactMessage;
use App\Models\ContactMessage;
use App\Models\CustomPageSetting;
use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Mail;

function commitContactWorkingState(): void
{
    app(PublicationService::class)->commit(User::factory()->admin()->create());
}

function contactComponentBlocks(bool $formPublished = true): array
{
    return [[
        'type' => 'contact',
        'published' => true,
        'children' => [
            ['type' => 'contact_form', 'published' => $formPublished],
        ],
    ]];
}

function enablePublishedContactForm(?array $blocks = null, string $slug = 'contact-test-page'): CustomPageSetting
{
    $position = ((int) (SiteSection::query()->whereNull('parent_id')->max('position') ?? 0)) + 10;

    $section = SiteSection::query()->create([
        'type' => SiteSection::TYPE_CUSTOM,
        'template' => null,
        'title' => 'Contact test page',
        'navigation_label' => 'Contact test page',
        'slug' => $slug,
        'state' => 'published',
        'position' => $position,
        'parent_id' => null,
        'artwork_category_id' => null,
    ]);

    $settings = new CustomPageSetting;
    $settings->setAttribute('site_section_id', $section->id);
    $settings->setAttribute('blocks', $blocks ?? contactComponentBlocks());
    $settings->save();
    commitContactWorkingState();

    return $settings;
}

function contactPayload(array $overrides = []): array
{
    return array_merge([
        'name' => 'Visitor',
        'email' => 'visitor@example.test',
        'message' => 'Hello Lars',
        'company' => '',
    ], $overrides);
}

it('persists contact before the mail attempt', function (): void {
    config([
        'contact.recipient' => 'fallback@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
        'mail.from.name' => 'Lars Möller Website',
    ]);
    enablePublishedContactForm();

    $pendingMail = Mockery::mock(PendingMail::class);
    $pendingMail->shouldReceive('send')
        ->once()
        ->with(Mockery::type(WebsiteContactMessage::class))
        ->andReturnUsing(function (): void {
            $message = ContactMessage::query()->sole();

            expect($message->getAttribute('mail_delivery_status'))->toBe(ContactMessage::DELIVERY_PENDING)
                ->and($message->getAttribute('read_at'))->toBeNull();
        });

    Mail::shouldReceive('to')
        ->once()
        ->with('fallback@example.test')
        ->andReturn($pendingMail);

    $this->post('/contact', contactPayload())
        ->assertRedirect()
        ->assertSessionHas('contact_success', 'Your message was received.');

    expect(ContactMessage::query()->sole()->getAttribute('mail_delivery_status'))
        ->toBe(ContactMessage::DELIVERY_DELIVERED);
});

it('delivers to the private General recipient with the configured sender and visitor Reply-To', function (): void {
    config([
        'contact.recipient' => 'fallback@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
        'mail.from.name' => 'Lars Möller Website',
    ]);
    Mail::fake();
    enablePublishedContactForm();
    PublicContentSetting::general()->update([
        'contact_recipient_email' => 'private@example.test',
    ]);
    commitContactWorkingState();

    $this->post('/contact', contactPayload())
        ->assertRedirect()
        ->assertSessionHas('contact_success', 'Your message was received.');

    Mail::assertSent(WebsiteContactMessage::class, function (WebsiteContactMessage $mail): bool {
        $envelope = $mail->envelope();
        $from = $envelope->from;
        $replyTo = $envelope->replyTo[0] ?? null;

        return $mail->hasTo('private@example.test')
            && $from instanceof Address
            && $from->address === 'website@moeller-lars.de'
            && $replyTo instanceof Address
            && $replyTo->address === 'visitor@example.test';
    });

    $message = ContactMessage::query()->sole();
    expect($message->getAttribute('sender_name'))->toBe('Visitor')
        ->and($message->getAttribute('sender_email'))->toBe('visitor@example.test')
        ->and($message->getAttribute('message'))->toBe('Hello Lars')
        ->and($message->getAttribute('read_at'))->toBeNull()
        ->and($message->getAttribute('mail_delivery_status'))->toBe(ContactMessage::DELIVERY_DELIVERED)
        ->and($message->getAttribute('mail_delivered_at'))->not->toBeNull();
});

it('stores and delivers a message without a name on a committed Custom Page', function (): void {
    config([
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@example.test',
        'mail.mailers.smtp.host' => 'smtp.example.test',
        'mail.mailers.smtp.port' => 587,
    ]);
    Mail::fake();
    enablePublishedContactForm();
    $settings = PublicContentSetting::general();
    $settings->update(['contact_recipient_email' => 'recipient@example.test']);
    commitContactWorkingState();

    $this->get('/contact-test-page')->assertOk()->assertSee('data-contact-composer', false);
    $this->from('/contact-test-page')->post('/contact', [
        'email' => 'visitor@example.test',
        'message' => 'May I visit the exhibition?',
    ])->assertRedirect('/contact-test-page')->assertSessionHas('contact_success');

    expect(ContactMessage::query()->sole()->sender_name)->toBe('');
    Mail::assertSent(WebsiteContactMessage::class, function (WebsiteContactMessage $mail): bool {
        $reply = $mail->envelope()->replyTo[0];

        return $mail->hasTo('recipient@example.test') && $reply->address === 'visitor@example.test'
            && $mail->visitorName === '' && ! str_contains($mail->render(), 'Name:');
    });
});

it('falls back to the runtime recipient when General has no private recipient', function (): void {
    config([
        'contact.recipient' => 'fallback@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
        'mail.from.name' => 'Website',
    ]);
    Mail::fake();
    enablePublishedContactForm();
    PublicContentSetting::general()->update(['contact_recipient_email' => null]);
    commitContactWorkingState();

    $this->post('/contact', contactPayload())->assertSessionHas('contact_success');

    Mail::assertSent(WebsiteContactMessage::class, fn (WebsiteContactMessage $mail): bool => $mail->hasTo('fallback@example.test'));
    expect(ContactMessage::query()->sole()->getAttribute('mail_delivery_status'))->toBe(ContactMessage::DELIVERY_DELIVERED);
});

it('keeps a locally received contact when mail delivery is unavailable', function (): void {
    config([
        'contact.recipient' => null,
        'mail.from.address' => null,
    ]);
    Mail::fake();
    enablePublishedContactForm();
    PublicContentSetting::general()->update(['contact_recipient_email' => null]);
    commitContactWorkingState();

    $this->post('/contact', contactPayload())
        ->assertRedirect()
        ->assertSessionHas('contact_success', 'Your message was received.')
        ->assertSessionDoesntHaveErrors('contact');

    Mail::assertNothingSent();

    $message = ContactMessage::query()->sole();
    expect($message->getAttribute('mail_delivery_status'))->toBe(ContactMessage::DELIVERY_UNAVAILABLE)
        ->and($message->getAttribute('mail_delivered_at'))->toBeNull()
        ->and($message->getAttribute('read_at'))->toBeNull();
});

it('keeps a locally received contact when mail delivery fails', function (): void {
    config([
        'contact.recipient' => 'fallback@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
        'mail.from.name' => 'Website',
    ]);
    enablePublishedContactForm();

    $pendingMail = Mockery::mock(PendingMail::class);
    $pendingMail->shouldReceive('send')
        ->once()
        ->andThrow(new RuntimeException('secret SMTP diagnostic'));

    Mail::shouldReceive('to')
        ->once()
        ->with('fallback@example.test')
        ->andReturn($pendingMail);

    $this->post('/contact', contactPayload())
        ->assertRedirect()
        ->assertSessionHas('contact_success', 'Your message was received.')
        ->assertSessionDoesntHaveErrors('contact');

    $message = ContactMessage::query()->sole();
    expect($message->getAttribute('mail_delivery_status'))->toBe(ContactMessage::DELIVERY_FAILED)
        ->and($message->getAttribute('mail_delivered_at'))->toBeNull()
        ->and($message->getAttribute('message'))->toBe('Hello Lars');
});

it('validates required fields and rejects the honeypot without persisting', function (): void {
    config(['contact.recipient' => 'artist@example.test']);
    enablePublishedContactForm();

    $this->post('/contact', contactPayload([
        'name' => '',
        'email' => 'not-an-email',
        'message' => '   ',
    ]))->assertSessionHasErrors(['email', 'message'])->assertSessionDoesntHaveErrors('name');

    $this->post('/contact', contactPayload(['company' => 'spam']))
        ->assertSessionHasErrors('company');

    expect(ContactMessage::query()->count())->toBe(0);
});

it('rate limits repeated contact submissions', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
    ]);
    Mail::fake();
    enablePublishedContactForm();

    foreach (range(1, 5) as $attempt) {
        $this->post('/contact', contactPayload(['message' => "Attempt {$attempt}"]))
            ->assertRedirect();
    }

    $this->post('/contact', contactPayload(['message' => 'Attempt 6']))
        ->assertTooManyRequests();

    expect(ContactMessage::query()->count())->toBe(5);
});

it('does not use an uncommitted private Contact recipient for public submissions', function (): void {
    config([
        'contact.recipient' => 'fallback@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
        'mail.from.name' => 'Lars Möller Website',
    ]);
    Mail::fake();
    enablePublishedContactForm();

    PublicContentSetting::general()->update([
        'contact_recipient_email' => 'private-working@example.test',
    ]);

    $this->post('/contact', contactPayload(['message' => 'Before recipient Commit']))
        ->assertRedirect()
        ->assertSessionHas('contact_success');

    Mail::assertSent(WebsiteContactMessage::class, 1);
    Mail::assertSent(WebsiteContactMessage::class, fn (WebsiteContactMessage $mail): bool => $mail->hasTo('fallback@example.test'));

    commitContactWorkingState();

    $this->post('/contact', contactPayload(['message' => 'After recipient Commit']))
        ->assertRedirect()
        ->assertSessionHas('contact_success');

    Mail::assertSent(WebsiteContactMessage::class, 2);
    Mail::assertSent(WebsiteContactMessage::class, fn (WebsiteContactMessage $mail): bool => $mail->hasTo('private-working@example.test'));

    expect(ContactMessage::query()->count())->toBe(2);
});

it('keeps accepting public Contact submissions until disabling the form is committed', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
    ]);
    Mail::fake();
    enablePublishedContactForm();

    $settings = CustomPageSetting::query()
        ->whereHas('siteSection', fn ($query) => $query->where('slug', 'contact-test-page'))
        ->sole();
    $settings->update(['blocks' => contactComponentBlocks(formPublished: false)]);

    // The editor has removed the form from Working, but public submissions
    // still use the already committed component configuration.
    $this->post('/contact', contactPayload(['message' => 'Still enabled in Committed']))
        ->assertRedirect()
        ->assertSessionHas('contact_success');

    expect(ContactMessage::query()->count())->toBe(1);
    Mail::assertSent(WebsiteContactMessage::class, 1);

    commitContactWorkingState();

    $this->post('/contact', contactPayload(['message' => 'Disabled after Commit']))
        ->assertNotFound();

    expect(ContactMessage::query()->count())->toBe(1);
    Mail::assertSent(WebsiteContactMessage::class, 1);
});

it('uses Committed ancestor Layout visibility for Contact submissions and restores eligibility when republished', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
    ]);
    Mail::fake();
    $layout = CustomPageSetting::layoutBlock(true, columns: 1);
    $contact = [...contactComponentBlocks()[0], 'layout_area_id' => $layout['areas'][0]['id']];
    $settings = enablePublishedContactForm([$layout, $contact]);

    $this->get('/contact-test-page')->assertOk()->assertSee('data-contact-composer', false);
    $this->post('/contact', contactPayload())->assertSessionHas('contact_success');

    $blocks = $settings->fresh()->components();
    $blocks[0]['published'] = false;
    $settings->update(['blocks' => $blocks]);
    $this->get('/contact-test-page')->assertOk()->assertSee('data-contact-composer', false);
    $this->post('/contact', contactPayload())->assertSessionHas('contact_success');

    commitContactWorkingState();
    $this->get('/contact-test-page')->assertOk()->assertDontSee('data-contact-composer', false);
    $this->post('/contact', contactPayload())->assertNotFound();
    expect(ContactMessage::query()->count())->toBe(2);
    Mail::assertSent(WebsiteContactMessage::class, 2);
    expect($settings->fresh()->components()[1]['published'])->toBeTrue();

    $blocks[0]['published'] = true;
    $settings->update(['blocks' => $blocks]);
    $this->get('/contact-test-page')->assertOk()->assertDontSee('data-contact-composer', false);
    commitContactWorkingState();
    $this->get('/contact-test-page')->assertOk()->assertSee('data-contact-composer', false);
    $this->post('/contact', contactPayload())->assertSessionHas('contact_success');
    expect(ContactMessage::query()->count())->toBe(3);
    Mail::assertSent(WebsiteContactMessage::class, 3);
});

it('keeps the global Contact endpoint available when a different published form is eligible', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
    ]);
    Mail::fake();
    $layout = CustomPageSetting::layoutBlock(false, columns: 1);
    enablePublishedContactForm([$layout, [...contactComponentBlocks()[0], 'layout_area_id' => $layout['areas'][0]['id']]]);
    enablePublishedContactForm(slug: 'other-contact-page');

    $this->get('/contact-test-page')->assertOk()->assertDontSee('data-contact-composer', false);
    $this->get('/other-contact-page')->assertOk()->assertSee('data-contact-composer', false);
    $this->post('/contact', contactPayload())->assertSessionHas('contact_success');
    expect(ContactMessage::query()->count())->toBe(1);
    Mail::assertSent(WebsiteContactMessage::class, 1);
});

it('requires an enabled Contact component on a published Custom Page', function (): void {
    Mail::fake();

    $this->post('/contact', contactPayload())->assertNotFound();

    $section = SiteSection::query()->create([
        'type' => SiteSection::TYPE_CUSTOM,
        'template' => null,
        'title' => 'Private Contact',
        'navigation_label' => 'Private Contact',
        'slug' => 'private-contact',
        'state' => 'hidden',
        'position' => 901,
        'parent_id' => null,
        'artwork_category_id' => null,
    ]);
    $settings = new CustomPageSetting;
    $settings->setAttribute('site_section_id', $section->id);
    $settings->setAttribute('blocks', contactComponentBlocks(formPublished: true));
    $settings->save();
    commitContactWorkingState();

    $this->post('/contact', contactPayload())->assertNotFound();

    $section->update(['state' => 'published']);
    $settings->update(['blocks' => contactComponentBlocks(formPublished: false)]);
    commitContactWorkingState();

    $this->post('/contact', contactPayload())->assertNotFound();

    expect(ContactMessage::query()->count())->toBe(0);
});

it('limits repeated contact submissions across distinct client IP addresses', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
    ]);
    Mail::fake();
    enablePublishedContactForm();

    // Every source stays below the existing five-per-minute IP threshold.
    // A new sender on each request keeps the sender quota independent.
    foreach (range(1, 60) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.(($attempt % 200) + 1)])
            ->post('/contact', contactPayload([
                'email' => "visitor{$attempt}@example.test",
                'message' => "Distributed attempt {$attempt}",
            ]))->assertRedirect();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
        ->post('/contact', contactPayload([
            'email' => 'next-visitor@example.test',
            'message' => 'Should be blocked by site quota',
        ]))->assertTooManyRequests();

    expect(ContactMessage::query()->count())->toBe(60);
});

it('limits one sender across changing addresses without a plain-text email cache key', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
    ]);
    Mail::fake();
    enablePublishedContactForm();

    foreach (range(1, 6) as $attempt) {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($attempt + 100)])
            ->post('/contact', contactPayload([
                'email' => 'One.Sender@example.test',
                'message' => "Sender attempt {$attempt}",
            ]))->assertRedirect();
    }

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.100'])
        ->post('/contact', contactPayload([
            'email' => 'one.sender@EXAMPLE.test',
            'message' => 'Over sender limit',
        ]))->assertTooManyRequests();

    expect(ContactMessage::query()->count())->toBe(6);
});

it('does not turn a successfully persisted Contact submission into an error when tracking is malformed', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@moeller-lars.de',
        'analytics.matomo.tracking_enabled' => true,
        'analytics.matomo.base_url' => null,
        'analytics.matomo.site_id' => 1,
        'analytics.matomo.event_site_id' => 3,
    ]);
    Mail::fake();
    enablePublishedContactForm();
    $response = $this->from('/contact-test-page')->post('/contact', contactPayload())
        ->assertRedirect('/contact-test-page')
        ->assertSessionHas('contact_success', 'Your message was received.');
    expect((string) $response->headers->get('Content-Security-Policy'))->toContain("connect-src 'self'");
    expect(ContactMessage::query()->count())->toBe(1)
        ->and(ContactMessage::query()->sole()->getAttribute('mail_delivery_status'))->toBe(ContactMessage::DELIVERY_DELIVERED);
    Mail::assertSent(WebsiteContactMessage::class, 1);
    $this->get('/contact-test-page')->assertOk()
        ->assertSee('Your message was received.')
        ->assertDontSee('data-matomo-tracking', false);
});

it('retains the received message without attempting a structurally unconfigured SMTP transport', function (array $invalid): void {
    config(array_replace([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@example.test',
        'mail.mailers.smtp.url' => null,
        'mail.mailers.smtp.host' => 'smtp.example.test',
        'mail.mailers.smtp.port' => 587,
        'mail.mailers.smtp.scheme' => 'smtp',
    ], $invalid));
    Mail::fake();
    enablePublishedContactForm();
    expect(app(ContactDeliveryReadiness::class)->snapshot()['ready'])->toBeFalse();
    $this->post('/contact', contactPayload())
        ->assertRedirect()
        ->assertSessionHas('contact_success', 'Your message was received.');
    Mail::assertNothingSent();
    expect(ContactMessage::query()->sole()->mail_delivery_status)->toBe(ContactMessage::DELIVERY_UNAVAILABLE);
})->with([
    'missing host' => [['mail.mailers.smtp.host' => '']],
    'invalid port' => [['mail.mailers.smtp.port' => 0]],
    'wrong URL scheme' => [['mail.mailers.smtp.url' => 'https://smtp.example.test']],
]);

it('accepts a Contact form on the native Custom Page Home', function (): void {
    config([
        'contact.recipient' => 'artist@example.test',
        'mail.default' => 'smtp',
        'mail.from.address' => 'website@example.test',
    ]);
    Mail::fake();
    $this->actingAs(User::factory()->admin()->create(), 'web');
    $home = SiteSection::query()->where('is_home', true)->sole();
    $page = app(SiteSectionEditorialService::class)
        ->convertType($home, SiteSectionType::CustomPage->value);
    $page->customPageSetting()->firstOrFail()->update(['blocks' => contactComponentBlocks()]);
    commitContactWorkingState();
    auth('web')->logout();

    $this->get('/')->assertOk()->assertSee('data-contact-composer', false);
    $this->post('/contact', contactPayload())
        ->assertRedirect()->assertSessionHas('contact_success', 'Your message was received.');
    Mail::assertSent(WebsiteContactMessage::class, 1);
    expect(ContactMessage::query()->sole()->mail_delivery_status)->toBe(ContactMessage::DELIVERY_DELIVERED);
});

it('retires the Custom Page email child without enabling a previously absent form', function (): void {
    PublicContentSetting::general()->update(['public_email' => 'artist@example.test']);
    $settings = enablePublishedContactForm([[
        'type' => 'contact',
        'published' => true,
        'children' => [['type' => 'public_email', 'published' => true]],
    ]], 'retired-contact-email');

    expect($settings->fresh()->contactChildren($settings->fresh()->components()[0]))->toBe([]);
    $this->get('/retired-contact-email')->assertOk()
        ->assertDontSee('mailto:artist@example.test', false)
        ->assertDontSee('action="'.route('contact.submit').'"', false);
    $this->post('/contact', contactPayload())->assertNotFound();
});
