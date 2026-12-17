<?php

namespace App\Domain\Content;

use App\Models\PublicContentSetting;
use Illuminate\Validation\ValidationException;
use LogicException;

final class PublicSiteChrome
{
    public const WIDTHS = ['content' => 'Content width', 'full' => 'Full width'];

    public const PRESENTATIONS = ['standard' => 'Standard', 'reveal' => 'Reveal on scroll', 'overlay' => 'Overlay on scroll'];

    public const FOOTER_CONTACT_MODES = [
        'always' => 'Always visible',
        'collapsible' => 'Collapsible (embedded)',
        'popover' => 'Collapsible (popover)',
    ];

    public const FOOTER_VISIBILITY_DEFAULTS = [
        'footer_show_external_links' => true,
        'footer_show_site_title' => false,
        'footer_show_copyright' => true,
        'footer_show_contact_form' => false,
        'footer_show_legal_links' => true,
    ];

    private const BASE_CHROME_DEFAULTS = [
        'navigation_visible' => true,
        'navigation_width' => 'content',
        'footer_enabled' => false,
        'footer_presentation' => 'standard',
        'footer_width' => 'content',
    ];

    public const ORIGINAL_DEFAULTS = [...self::BASE_CHROME_DEFAULTS, 'footer_template' => 'legal-contact'];

    private const CHROME_DEFAULTS = [...self::BASE_CHROME_DEFAULTS, 'footer_contact_mode' => 'always'];

    public const SHEET_DEFAULTS = [
        'page_width' => 'content',
        'footer_divider_mode' => 'separate',
    ];

    public const FOOTER_LEGAL_OPEN_MODES = [
        'closed' => 'All closed',
        'privacy' => 'First open',
        'all' => 'All open',
        'continuous' => 'Continuous text',
    ];

    public const FOOTER_DISCLOSURE_DEFAULTS = ['footer_legal_open_mode' => 'closed'];

    public const DEFAULTS = [...self::CHROME_DEFAULTS, ...self::FOOTER_VISIBILITY_DEFAULTS, ...self::SHEET_DEFAULTS, ...self::FOOTER_DISCLOSURE_DEFAULTS, 'footer_column_dividers' => false];

    public static function normalize(array $settings): array
    {
        foreach (self::DEFAULTS as $field => $default) {
            $settings[$field] ??= $default;
            if (is_bool($default)) {
                $settings[$field] = (bool) $settings[$field];

                continue;
            }

            $choices = match ($field) {
                'navigation_width', 'page_width', 'footer_width' => self::WIDTHS,
                'footer_divider_mode' => PublicAppearance::HEADER_DIVIDERS,
                'footer_presentation' => self::PRESENTATIONS,
                'footer_contact_mode' => self::FOOTER_CONTACT_MODES,
                'footer_legal_open_mode' => self::FOOTER_LEGAL_OPEN_MODES,
                default => throw new LogicException('Missing supported options for public site appearance field '.$field),
            };

            if (! is_string($settings[$field]) || ! array_key_exists($settings[$field], $choices)) {
                throw ValidationException::withMessages([$field => 'Choose a supported appearance option.']);
            }
        }

        return $settings;
    }

    public static function footerHasExternalLinks(PublicContentSetting $settings): bool
    {
        return $settings->footer_enabled && $settings->footer_show_external_links;
    }

    public static function footerContactActionLabel(?string $text = null): string
    {
        return $text ?? PublicLegalContent::label('write_message', PublicLegalContent::DEFAULT_LOCALE);
    }

    public static function footerHasContact(PublicContentSetting $settings): bool
    {
        return $settings->footer_enabled && $settings->footer_show_contact_form;
    }

    public static function footerHasLegal(PublicContentSetting $settings, bool $preview = false): bool
    {
        return $settings->footer_enabled && $settings->footer_show_legal_links
            && ($preview ? $settings->legal_page_enabled : PublicLegalContent::pageIsPublished($settings));
    }
}
