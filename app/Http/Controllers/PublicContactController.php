<?php

namespace App\Http\Controllers;

use App\Domain\Contact\ContactDeliveryReadiness;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\PublicSiteChrome;
use App\Domain\Content\SiteSectionType;
use App\Domain\Publication\CommittedRead;
use App\Mail\WebsiteContactMessage;
use App\Models\ContactMessage;
use App\Models\CustomPageSetting;
use App\Models\PublicContentSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class PublicContactController extends Controller
{
    public function __construct(
        private readonly ContactDeliveryReadiness $deliveryReadiness,
        private readonly CommittedRead $committedRead,
    ) {}

    public function submit(Request $request): RedirectResponse
    {
        $deliveryContext = $this->committedRead->run(function () use ($request): array {
            $generalSettings = PublicContentSetting::general();
            if (! PublicSiteChrome::footerHasContact($generalSettings) && ! $this->publishedContactFormExists()) {
                return ['form_exists' => false];
            }

            $delivery = $this->deliveryReadiness->snapshot($generalSettings);
            $candidateLocale = $request->input('footer_locale');

            return [
                'form_exists' => true,
                'locale' => is_string($candidateLocale) && isset(PublicLegalContent::LOCALES[$candidateLocale])
                    && PublicSiteChrome::footerHasContact($generalSettings) && PublicSiteChrome::footerHasLegal($generalSettings)
                    ? PublicLegalContent::resolvePageLocale(PublicLegalContent::pageLocales($generalSettings), $candidateLocale)
                    : PublicLegalContent::DEFAULT_LOCALE,
                'recipient' => $this->deliveryReadiness->resolveRecipient($generalSettings),
                'sender_address' => $this->deliveryReadiness->senderAddress(),
                'sender_name' => $this->deliveryReadiness->senderName(),
                'mailer_ready' => $delivery['mailer_ready'],
            ];
        });

        abort_unless($deliveryContext['form_exists'], 404);

        $locale = $deliveryContext['locale'];
        $messages = $locale === PublicLegalContent::DEFAULT_LOCALE ? [] : [
            'required' => PublicLegalContent::label('required', $locale),
            'email' => PublicLegalContent::label('invalid_email', $locale),
            'max' => PublicLegalContent::label('too_long', $locale),
            'string' => PublicLegalContent::label('invalid', $locale),
        ];
        $received = PublicLegalContent::label('received', $locale);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:320'],
            'message' => ['required', 'string', 'max:5000'],
            'company' => ['nullable', 'string', 'max:0'],
        ], $messages);

        $name = $data['name'] ?? '';
        $contactMessage = ContactMessage::query()->create([
            'sender_name' => $name,
            'sender_email' => $data['email'],
            'message' => $data['message'],
            'mail_delivery_status' => ContactMessage::DELIVERY_PENDING,
        ]);

        $recipient = $deliveryContext['recipient'] ?? null;
        $senderAddress = $deliveryContext['sender_address'] ?? null;
        $senderName = $deliveryContext['sender_name'] ?? null;
        $mailerReady = (bool) ($deliveryContext['mailer_ready'] ?? false);

        if (! is_string($recipient) || ! is_string($senderAddress) || ! $mailerReady) {
            $contactMessage->markMailUnavailable();

            return back()->with(['contact_success' => $received, 'contact_success_locale' => $locale]);
        }

        try {
            Mail::to($recipient)->send(new WebsiteContactMessage(
                visitorName: $name,
                visitorEmail: $data['email'],
                messageBody: $data['message'],
                senderAddress: $senderAddress,
                senderName: is_string($senderName) ? $senderName : (string) config('app.name', 'Website'),
            ));
            $contactMessage->markMailDelivered();
        } catch (Throwable $exception) {
            $contactMessage->markMailFailed();
            Log::warning('Contact delivery failed.', [
                'exception_type' => $exception::class,
                'contact_message_id' => $contactMessage->getKey(),
            ]);
        }

        return back()->with(['contact_success' => $received, 'contact_success_locale' => $locale]);
    }

    private function publishedContactFormExists(): bool
    {
        return CustomPageSetting::query()
            ->whereHas('siteSection', static fn ($query) => $query
                ->where('type', SiteSectionType::CustomPage->value)
                ->where('state', 'published'))
            ->get(['blocks'])
            ->contains(function (CustomPageSetting $settings): bool {
                foreach (CustomPageSetting::visibleComponents($settings->components()) as $block) {
                    if (($block['type'] ?? null) !== 'contact') {
                        continue;
                    }

                    foreach ($settings->contactChildren($block) as $child) {
                        if (($child['type'] ?? null) === 'contact_form'
                            && CustomPageSetting::contactChildPublished($child)) {
                            return true;
                        }
                    }
                }

                return false;
            });
    }
}
