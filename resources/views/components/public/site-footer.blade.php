@props(['settings', 'preview'])

@php
    $locale = \App\Domain\Content\PublicLegalContent::DEFAULT_LOCALE;
    $sections = \App\Domain\Content\PublicSiteChrome::footerHasLegal($settings, preview: $preview)
        ? \App\Domain\Content\PublicLegalContent::pageSections($settings, $locale)
        : [];
    $label = static fn (string $key): string => \App\Domain\Content\PublicLegalContent::label($key, $locale);
    $legalUrl = $sections === [] ? null : route($preview ? 'preview.legal' : 'legal');
    $hasForm = \App\Domain\Content\PublicSiteChrome::footerHasContact($settings);
    $collapsible = $hasForm && $settings->footer_contact_mode !== 'always';
    $popover = $hasForm && $settings->footer_contact_mode === 'popover';
    $formOpen = ! $collapsible || (old('contact_source') === 'footer' && $errors->hasAny(['contact', 'name', 'email', 'message']));
    $showExternalLinks = \App\Domain\Content\PublicSiteChrome::footerHasExternalLinks($settings);
    $externalLinks = $showExternalLinks ? ($settings->external_links ?? []) : [];
    $linkIcons = \App\Domain\Content\ExternalLinks::storageIconThumbnails($externalLinks);
    $hasContactLinks = $showExternalLinks && (filled($settings->public_email) || $externalLinks !== []);
    $siteTitle = $settings->footer_enabled && $settings->footer_show_site_title
        ? \App\Domain\Content\PublicAppearance::headerText($settings->header_name_text)
        : null;
    $copyright = $settings->footer_enabled && $settings->footer_show_copyright
        ? \App\Models\PublicContentSetting::normalizeDefaultCopyrightNotice($settings->default_media_copyright_notice)
        : null;
@endphp

@if ($hasForm || $hasContactLinks || $legalUrl !== null || $copyright !== null || $siteTitle !== null)
    <footer id="site-footer" lang="{{ $locale }}" class="site-footer site-footer--{{ $settings->footer_width }}">
        <x-public.sheet-edge :mode="$settings->footer_divider_mode ?? 'separate'" />
        <div class="site-footer__surface">
            <div class="site-footer__rail">
                <div class="site-footer__inset">
                    <div class="site-footer__colophon">
                        @if ($siteTitle !== null || $copyright !== null)
                            <div class="site-footer__note">
                                @if ($siteTitle !== null)
                                    <p class="site-footer__site-title">{{ $siteTitle }}</p>
                                @endif
                                @if ($copyright !== null)
                                    <p class="site-footer__copyright">{{ $copyright }}</p>
                                @endif
                            </div>
                        @endif
                        @if ($hasContactLinks || $hasForm || $legalUrl !== null)
                            <div class="site-footer__utility">
                                @if ($hasContactLinks || $collapsible)
                                    <div class="site-footer__link-row" role="group" aria-label="{{ $label('contact') }}">
                                        @if ($hasContactLinks && filled($settings->public_email))
                                            <a href="mailto:{{ $settings->public_email }}">
                                                @if ($settings->public_email_show_icon)
                                                    <x-heroicon-o-envelope class="site-footer__link-icon" data-footer-email-icon aria-hidden="true" />
                                                @endif
                                                <span class="site-footer__link-label">{{ $label('email') }}</span>
                                            </a>
                                        @endif
                                        @foreach ($externalLinks as $link)
                                            <a href="{{ $link['url'] }}">
                                                @php
                                                    $linkIcon = $linkIcons[\App\Domain\Content\ExternalLinks::storageIconId($link) ?? 0] ?? null;
                                                @endphp
                                                @if ($linkIcon !== null)
                                                    <img src="{{ app(\App\Domain\Media\PublicMedia::class)->variantUrl($linkIcon) }}"
                                                        class="site-footer__link-icon" alt="" width="16" height="16" decoding="async">
                                                @elseif (\App\Domain\Content\ExternalLinks::type($link) === 'social' && filled($link['icon'] ?? null))
                                                    <span data-artist-social-icon="{{ $link['icon'] }}"
                                                        @if (\App\Domain\Content\ExternalLinks::usesBrandColor($link)) data-artist-icon-color="brand" @endif
                                                        aria-hidden="true"></span>
                                                @endif
                                                <span class="site-footer__link-label">{{ $link['name'] }}</span>
                                            </a>
                                        @endforeach
                                        @if ($collapsible)
                                            <button class="site-footer__contact-action" type="button" aria-controls="footer-contact-form"
                                                aria-expanded="{{ $formOpen ? 'true' : 'false' }}" data-footer-contact-toggle hidden>
                                                @if ($settings->footer_contact_action_show_icon ?? true)
                                                    <x-public-icon name="message-square" class="site-footer__link-icon" />
                                                @endif
                                                <span class="site-footer__link-label">{{ \App\Domain\Content\PublicSiteChrome::footerContactActionLabel($settings->footer_contact_action_text) }}</span>
                                            </button>
                                        @endif
                                    </div>
                                @endif
                                @if ($hasForm)
                                    <div id="footer-contact-form" class="site-footer__form" role="region" aria-label="{{ $label('contact') }}"
                                        @if ($popover) data-footer-contact-popover @endif
                                        @unless ($formOpen) data-footer-contact-closed @endunless>
                                        <div class="site-footer__form-content">
                                            @if ($popover)
                                                <div class="site-footer__popover-heading">
                                                    {{ $label('contact') }}
                                                    <button type="button" class="site-footer__popover-close" aria-label="{{ __('Close contact form') }}" data-footer-contact-close>
                                                        <x-public-icon name="close" />
                                                    </button>
                                                </div>
                                            @endif
                                            <x-contact
                                                :locale="$locale" :show-heading="false" :footer-composer="true" submission-source="footer"
                                                field-prefix="footer-contact" :submittable="! $preview" />
                                        </div>
                                    </div>
                                @endif
                                @if ($legalUrl !== null)
                                    <nav class="site-footer__link-row" aria-label="{{ $label('heading') }}">
                                        @foreach ($sections as $section)
                                            <a href="{{ $legalUrl }}#legal-{{ $section['slug'] }}">{{ $label($section['field']) }}</a>
                                        @endforeach
                                    </nav>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </footer>
@endif
