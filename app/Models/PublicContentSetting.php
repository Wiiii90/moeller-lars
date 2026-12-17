<?php

namespace App\Models;

use App\Domain\Content\ExternalLinks;
use App\Domain\Content\LegalPageSettings;
use App\Domain\Content\PublicAppearance;
use App\Domain\Content\PublicLegalContent;
use App\Domain\Content\PublicSiteChrome;
use App\Domain\Content\RegionalFormats;
use App\Domain\Content\RichTextDocument;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\TextConstants;
use App\Domain\Content\UnsafeRichTextException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * @property string|null $frame_style
 * @property string|null $menu_type
 * @property string|null $menu_alignment
 * @property bool|null $header_name_visible
 * @property string|null $header_name_text
 * @property string|null $header_name_alignment
 * @property string|null $header_name_mobile_alignment
 * @property string|null $header_name_position
 * @property string|null $header_name_caps
 * @property string|null $header_name_color
 * @property int|null $header_name_size
 * @property int|null $header_name_min_size
 * @property string|null $header_divider_mode
 * @property string|null $header_divider_color
 * @property bool|null $header_name_auto_scale
 * @property int|null $public_page_width
 * @property int|null $public_content_padding
 * @property array $external_links
 * @property string $navigation_width
 * @property string $page_width
 * @property bool $footer_enabled
 * @property bool $footer_show_external_links
 * @property bool $footer_show_site_title
 * @property bool $footer_show_copyright
 * @property bool $footer_show_contact_form
 * @property bool $footer_show_legal_links
 * @property bool $public_email_show_icon
 * @property string|null $footer_contact_action_text
 * @property bool $footer_contact_action_show_icon
 * @property string $footer_contact_mode
 * @property bool $legal_page_enabled
 * @property list<string>|null $legal_page_order
 * @property list<string> $legal_page_sections
 */
#[Fillable([
    'regional_format',
    'number_format',
    'time_format',
    'time_zone',
    'contact_recipient_email',
    'public_email',
    'public_email_show_icon',
    'footer_contact_action_text',
    'footer_contact_action_show_icon',
    'show_public_email',
    'legal_disclaimer',
    'legal_imprint',
    'legal_privacy',
    'legal_usage_rights',
    'legal_translations',
    'legal_page_enabled',
    'legal_page_sections',
    'legal_page_order',
    'favicon_media_asset_id',
    'default_media_copyright_notice',
    'frame_style',
    'scrollbar_enabled',
    'scrollbar_width',
    'scrollbar_color_mode',
    'scrollbar_thumb_color',
    'scrollbar_track_color',
    'scrollbar_show_arrows',
    'menu_type',
    'menu_alignment',
    'navigation_visible',
    'navigation_width',
    'footer_enabled',
    'footer_presentation',
    'footer_width',
    'footer_contact_mode',
    'footer_show_external_links',
    'footer_show_site_title',
    'footer_show_copyright',
    'footer_show_contact_form',
    'footer_show_legal_links',
    'external_links',
    'text_constants',
    'page_width',
    'footer_divider_mode',
    'footer_legal_open_mode',
    'footer_column_dividers',
    'background_mode',
    'background_color',
    'background_gradient_start',
    'background_gradient_end',
    'background_gradient_angle',
    'menu_background_mode',
    'menu_background_color',
    'menu_background_gradient_start',
    'menu_background_gradient_end',
    'menu_background_gradient_angle',
    'page_background_mode',
    'page_background_color',
    'page_background_gradient_start',
    'page_background_gradient_end',
    'page_background_gradient_angle',
    'background_gradient_stops',
    'background_gradient_repeating',
    'background_gradient_repeat_span',
    'background_gradient_center_x',
    'background_gradient_center_y',
    'background_gradient_shape',
    'menu_background_gradient_stops',
    'menu_background_gradient_repeating',
    'menu_background_gradient_repeat_span',
    'menu_background_gradient_center_x',
    'menu_background_gradient_center_y',
    'menu_background_gradient_shape',
    'page_background_gradient_stops',
    'page_background_gradient_repeating',
    'page_background_gradient_repeat_span',
    'page_background_gradient_center_x',
    'page_background_gradient_center_y',
    'page_background_gradient_shape',
    'header_name_visible',
    'header_name_text',
    'header_name_alignment',
    'header_name_mobile_alignment',
    'header_name_position',
    'header_name_caps',
    'header_name_color',
    'header_name_mode',
    'header_name_gradient_start',
    'header_name_gradient_end',
    'header_name_gradient_angle',
    'header_name_gradient_stops',
    'header_name_gradient_repeating',
    'header_name_gradient_repeat_span',
    'header_name_gradient_center_x',
    'header_name_gradient_center_y',
    'header_name_gradient_shape',
    'header_name_size',
    'header_name_min_size',
    'header_divider_mode',
    'header_divider_color',
    'header_divider_paint_mode',
    'header_divider_paint_gradient_start',
    'header_divider_paint_gradient_end',
    'header_divider_paint_gradient_angle',
    'header_divider_paint_gradient_stops',
    'header_divider_paint_gradient_repeating',
    'header_divider_paint_gradient_repeat_span',
    'header_divider_paint_gradient_center_x',
    'header_divider_paint_gradient_center_y',
    'header_divider_paint_gradient_shape',
    'header_name_auto_scale',
    'public_page_width',
    'public_content_padding',
    'page_heading_enabled',
    'page_heading_alignment',
    'page_heading_divider',
])]
#[Guarded(['id', 'scope'])]
class PublicContentSetting extends Model
{
    public const SCOPE_GENERAL = 'general';

    public const SCOPES = [self::SCOPE_GENERAL];

    private const REQUEST_CACHE_KEY = 'public_content_setting.general';

    protected $table = 'public_content_settings';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'show_public_email' => 'boolean',
            'public_email_show_icon' => 'boolean',
            'footer_contact_action_show_icon' => 'boolean',
            'legal_translations' => 'array',
            'external_links' => 'array',
            'text_constants' => 'array',
            'legal_page_enabled' => 'boolean',
            'legal_page_sections' => 'array',
            'legal_page_order' => 'array',
            'background_gradient_angle' => 'integer',
            'menu_background_gradient_angle' => 'integer',
            'page_background_gradient_angle' => 'integer',
            'header_name_gradient_angle' => 'integer',
            'header_name_gradient_stops' => 'array',
            'header_name_gradient_repeating' => 'boolean',
            'header_name_gradient_repeat_span' => 'integer',
            'header_name_gradient_center_x' => 'integer',
            'header_name_gradient_center_y' => 'integer',
            'header_divider_paint_gradient_angle' => 'integer',
            'header_divider_paint_gradient_stops' => 'array',
            'header_divider_paint_gradient_repeating' => 'boolean',
            'header_divider_paint_gradient_repeat_span' => 'integer',
            'header_divider_paint_gradient_center_x' => 'integer',
            'header_divider_paint_gradient_center_y' => 'integer',
            'background_gradient_stops' => 'array',
            'background_gradient_repeating' => 'boolean',
            'background_gradient_repeat_span' => 'integer',
            'background_gradient_center_x' => 'integer',
            'background_gradient_center_y' => 'integer',
            'menu_background_gradient_stops' => 'array',
            'menu_background_gradient_repeating' => 'boolean',
            'menu_background_gradient_repeat_span' => 'integer',
            'menu_background_gradient_center_x' => 'integer',
            'menu_background_gradient_center_y' => 'integer',
            'page_background_gradient_stops' => 'array',
            'page_background_gradient_repeating' => 'boolean',
            'page_background_gradient_repeat_span' => 'integer',
            'page_background_gradient_center_x' => 'integer',
            'page_background_gradient_center_y' => 'integer',
            'header_name_visible' => 'boolean',
            'scrollbar_enabled' => 'boolean',
            'scrollbar_show_arrows' => 'boolean',
            'navigation_visible' => 'boolean',
            'footer_enabled' => 'boolean',
            'footer_show_external_links' => 'boolean',
            'footer_show_site_title' => 'boolean',
            'footer_show_copyright' => 'boolean',
            'footer_show_contact_form' => 'boolean',
            'footer_show_legal_links' => 'boolean',
            'footer_column_dividers' => 'boolean',
            'header_name_size' => 'integer',
            'header_name_min_size' => 'integer',
            'header_name_auto_scale' => 'boolean',
            'public_page_width' => 'integer',
            'public_content_padding' => 'integer',
            'page_heading_enabled' => 'boolean',
        ];
    }

    public static function forScope(string $scope): self
    {
        if (! in_array($scope, self::SCOPES, true)) {
            throw new InvalidArgumentException('Unsupported public content settings scope.');
        }

        /** @var self $setting */
        $setting = self::query()->where('scope', $scope)->firstOrFail();

        return $setting;
    }

    public static function general(): self
    {
        if (app()->bound('request')) {
            $cached = request()->attributes->get(self::REQUEST_CACHE_KEY);
            if ($cached instanceof self) {
                return $cached;
            }
        }

        $setting = self::forScope(self::SCOPE_GENERAL);
        self::cacheGeneralForRequest($setting);

        return $setting;
    }

    /** A single-line attribution, including notices restored from older snapshots. */
    public static function normalizeDefaultCopyrightNotice(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = RichTextDocument::plainText($value);
        $text = trim(preg_replace('/\s*\R\s*/u', ' ', $text) ?? $text);

        return $text === '' ? null : $text;
    }

    /** @return BelongsTo<MediaAsset, $this> */
    public function faviconMediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'favicon_media_asset_id');
    }

    protected static function booted(): void
    {
        static::saving(function (self $setting): void {
            if ((string) $setting->getAttribute('scope') !== self::SCOPE_GENERAL) {
                throw ValidationException::withMessages(['scope' => 'The settings scope is invalid.']);
            }

            self::validateGeneral($setting);
        });

        static::saved(function (self $setting): void {
            self::cacheGeneralForRequest($setting);
        });

        static::deleting(function (): never {
            throw new LogicException('Global public content settings cannot be deleted.');
        });
    }

    private static function cacheGeneralForRequest(self $setting): void
    {
        if (! app()->bound('request')) {
            return;
        }

        request()->attributes->set(self::REQUEST_CACHE_KEY, $setting);
    }

    private static function validateGeneral(self $setting): void
    {
        $region = $setting->getAttribute('regional_format');
        if (! is_string($region) || ! array_key_exists($region, RegionalFormats::OPTIONS)) {
            throw ValidationException::withMessages(['regional_format' => 'Choose a supported date format.']);
        }
        $numberFormat = $setting->getAttribute('number_format');
        if (! is_string($numberFormat) || ! array_key_exists($numberFormat, RegionalFormats::NUMBER_OPTIONS)) {
            throw ValidationException::withMessages(['number_format' => 'Choose a supported number format.']);
        }
        $timeFormat = $setting->getAttribute('time_format');
        if (! is_string($timeFormat) || ! array_key_exists($timeFormat, RegionalFormats::TIME_OPTIONS)) {
            throw ValidationException::withMessages(['time_format' => 'Choose a supported time format.']);
        }
        $timeZone = $setting->getAttribute('time_zone');
        if (! is_string($timeZone) || ! array_key_exists($timeZone, RegionalFormats::timeZoneOptions())) {
            throw ValidationException::withMessages(['time_zone' => 'Choose a supported time zone.']);
        }

        if (array_intersect_key($setting->getAttributes(), PublicSiteChrome::DEFAULTS) !== []) {
            // Validate current records without imposing new columns on migrations
            // that run against the preceding physical schema.
            foreach (PublicSiteChrome::normalize(array_intersect_key($setting->getAttributes(), PublicSiteChrome::DEFAULTS)) as $field => $value) {
                $setting->setAttribute($field, $value);
            }
        }

        // Earlier migrations can still save models against the pre-scrollbar schema.
        foreach (PublicAppearance::SCROLLBAR_DEFAULTS as $field => $default) {
            if (array_key_exists($field, $setting->getAttributes())) {
                $setting->setAttribute($field, PublicAppearance::normalizeScrollbarField($field, $setting->getAttribute($field)));
            }
        }

        foreach (PublicAppearance::SURFACE_PREFIXES as $surface) {
            $mode = $surface.'_mode';
            $setting->setAttribute($mode, PublicAppearance::normalizeMode($setting->getAttribute($mode), $mode));
            foreach (['_gradient_start', '_gradient_end'] as $suffix) {
                $field = $surface.$suffix;
                $setting->setAttribute($field, PublicAppearance::normalizeColor($setting->getAttribute($field), $field));
            }
            $colorField = PublicAppearance::solidColorField($surface);
            $setting->setAttribute($colorField, PublicAppearance::normalizeColor($setting->getAttribute($colorField), $colorField));
            $angle = $surface.'_gradient_angle';
            $setting->setAttribute($angle, PublicAppearance::normalizeAngle($setting->getAttribute($angle), $angle));
            foreach ([
                '_gradient_stops' => 'normalizeStops',
                '_gradient_repeating' => 'normalizeRepeating',
                '_gradient_repeat_span' => 'normalizeRepeatSpan',
                '_gradient_center_x' => 'normalizeCenter',
                '_gradient_center_y' => 'normalizeCenter',
                '_gradient_shape' => 'normalizeShape',
            ] as $suffix => $method) {
                $field = $surface.$suffix;
                $setting->setAttribute($field, PublicAppearance::$method($setting->getAttribute($field), $field));
            }
        }
        $setting->setAttribute('header_name_visible', $setting->getAttribute('header_name_visible') === null ? true : (bool) $setting->getAttribute('header_name_visible'));
        $setting->setAttribute('header_name_text', PublicAppearance::headerText($setting->getAttribute('header_name_text')));
        $setting->setAttribute('header_name_alignment', PublicAppearance::headerAlignment($setting->getAttribute('header_name_alignment')));
        $setting->setAttribute('header_name_mobile_alignment', PublicAppearance::headerAlignment($setting->getAttribute('header_name_mobile_alignment'), 'header_name_mobile_alignment'));
        $setting->setAttribute('header_name_position', PublicAppearance::headerPosition($setting->getAttribute('header_name_position')));
        $setting->setAttribute('header_name_caps', PublicAppearance::headerCaps($setting->getAttribute('header_name_caps')));
        $setting->setAttribute('header_name_color', PublicAppearance::normalizeColor($setting->getAttribute('header_name_color'), 'header_name_color'));
        $setting->setAttribute('header_name_size', PublicAppearance::normalizeTitleSize($setting->getAttribute('header_name_size')));
        $setting->setAttribute('header_name_min_size', PublicAppearance::normalizeTitleMinSize($setting->getAttribute('header_name_min_size')));
        $setting->setAttribute('frame_style', PublicAppearance::frameStyle($setting->getAttribute('frame_style'), fromStorage: true));
        $setting->setAttribute('menu_type', PublicAppearance::menuType($setting->getAttribute('menu_type')));
        $setting->setAttribute('menu_alignment', PublicAppearance::menuAlignment($setting->getAttribute('menu_alignment')));
        $setting->setAttribute('header_divider_mode', PublicAppearance::headerDivider($setting->getAttribute('header_divider_mode')));
        $setting->setAttribute('header_name_auto_scale', $setting->getAttribute('header_name_auto_scale') === null ? true : (bool) $setting->getAttribute('header_name_auto_scale'));
        $setting->setAttribute('public_page_width', PublicAppearance::normalizePageWidth($setting->getAttribute('public_page_width')));
        $setting->setAttribute('public_content_padding', PublicAppearance::normalizeContentPadding($setting->getAttribute('public_content_padding')));
        $alignment = $setting->getAttribute('page_heading_alignment');
        if (! is_string($alignment) || ! array_key_exists($alignment, SitePageHeading::ALIGNMENTS)) {
            throw ValidationException::withMessages(['page_heading_alignment' => 'Choose a supported default heading alignment.']);
        }
        $divider = $setting->getAttribute('page_heading_divider');
        if (! is_string($divider) || ! array_key_exists($divider, SitePageHeading::DIVIDERS)) {
            throw ValidationException::withMessages(['page_heading_divider' => 'Choose a supported default heading divider.']);
        }

        if ($setting->isDirty('text_constants')) {
            $setting->setAttribute('text_constants', TextConstants::normalize($setting->getAttribute('text_constants')));
        }
        if ($setting->isDirty('external_links')) {
            $setting->setAttribute('external_links', ExternalLinks::normalize($setting->getAttribute('external_links')));
        }

        if ($setting->isDirty('footer_contact_action_text')) {
            $label = $setting->getAttribute('footer_contact_action_text');
            if ($label !== null && ! is_string($label)) {
                throw ValidationException::withMessages([
                    'footer_contact_action_text' => 'The contact form button label must be text.',
                ]);
            }
            $setting->setAttribute('footer_contact_action_text', filled($label) ? trim($label) : null);
        }

        $publicEmail = $setting->getAttribute('public_email');
        if ($publicEmail !== null && (! is_string($publicEmail) || filter_var($publicEmail, FILTER_VALIDATE_EMAIL) === false)) {
            throw ValidationException::withMessages([
                'public_email' => 'The public email address is invalid.',
            ]);
        }

        $contactRecipientEmail = $setting->getAttribute('contact_recipient_email');
        if ($contactRecipientEmail !== null && (! is_string($contactRecipientEmail) || filter_var($contactRecipientEmail, FILTER_VALIDATE_EMAIL) === false)) {
            throw ValidationException::withMessages([
                'contact_recipient_email' => 'The contact form recipient email address is invalid.',
            ]);
        }

        $defaultCopyright = $setting->getAttribute('default_media_copyright_notice');
        if ($defaultCopyright !== null) {
            if (! is_string($defaultCopyright)) {
                throw ValidationException::withMessages([
                    'default_media_copyright_notice' => 'The copyright notice must be text.',
                ]);
            }

            // Unrelated General edits must not rewrite a historical notice.
            // Every newly saved notice is plain, single-line text.
            if ($setting->isDirty('default_media_copyright_notice')) {
                $setting->setAttribute('default_media_copyright_notice', self::normalizeDefaultCopyrightNotice($defaultCopyright));
            }
        }

        $faviconId = $setting->getAttribute('favicon_media_asset_id');
        if ($faviconId !== null) {
            $favicon = MediaAsset::query()->find($faviconId);
            $mimeType = $favicon?->getAttribute('mime_type');
            if (! $favicon instanceof MediaAsset || $favicon->getAttribute('state') !== 'available' || ! is_string($mimeType) || ! str_starts_with($mimeType, 'image/')) {
                throw ValidationException::withMessages([
                    'favicon_media_asset_id' => 'The favicon must be an available image from Media.',
                ]);
            }
        }

        if ($setting->isDirty('legal_page_order')) {
            $order = LegalPageSettings::normalizeOrder($setting->getAttribute('legal_page_order'));
            $setting->setAttribute('legal_page_order', $order === LegalPageSettings::defaultSections() ? null : $order);
        }
        if ($setting->isDirty('legal_page_sections')) {
            $setting->setAttribute('legal_page_sections', LegalPageSettings::normalizeSections($setting->getAttribute('legal_page_sections')));
        }

        if ($setting->isDirty('legal_translations')) {
            $setting->setAttribute('legal_translations', PublicLegalContent::normalizeTranslations(
                $setting->getAttribute('legal_translations'),
                $setting->getOriginal('legal_translations'),
            ));
        }

        if ($setting->exists && $setting->isDirty('footer_show_legal_links')
            && $setting->footer_show_legal_links && $setting->getOriginal('footer_show_legal_links') === false
            && ! $setting->legal_page_enabled) {
            throw ValidationException::withMessages([
                'footer_show_legal_links' => 'Enable the Legal page before showing its links.',
            ]);
        }

        foreach (PublicLegalContent::EDITORIAL_FIELDS as $field => $label) {
            $value = $setting->getAttribute($field);
            if ($value === null) {
                continue;
            }
            if (! is_string($value)) {
                throw ValidationException::withMessages([$field => $label.' must contain text.']);
            }
            // The historical external-links note stays byte-for-byte unchanged
            // until its own content is edited.
            if ($field === 'legal_disclaimer' && ! $setting->isDirty($field)) {
                continue;
            }

            self::validateChangedRichText($setting, $field, $value);
            $normalized = trim($value);
            $setting->setAttribute($field, RichTextDocument::plainText($normalized) === '' ? null : $normalized);
        }

        if ($setting->isDirty('legal_page_enabled') && $setting->legal_page_enabled
            && ! PublicLegalContent::hasCompleteEnglish($setting)) {
            throw ValidationException::withMessages([
                'legal_page_enabled' => __('Complete all four English Legal texts before enabling the Legal page.'),
            ]);
        }
    }

    private static function validateChangedRichText(self $setting, string $field, string $value): void
    {
        if (! $setting->isDirty($field) || ! RichTextDocument::isVisual($value)) {
            return;
        }

        try {
            app(SafeRichTextRenderer::class)->assertValid($value, allowEmbeddedMedia: false);
        } catch (UnsafeRichTextException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
    }
}
