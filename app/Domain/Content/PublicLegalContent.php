<?php

namespace App\Domain\Content;

use App\Models\PublicContentSetting;
use Illuminate\Validation\ValidationException;

/**
 * General is the only authority for authored legal copy. English retains
 * the original fields; other editions are independently authored.
 */
final class PublicLegalContent
{
    public const DEFAULT_LOCALE = 'en';

    public const LOCALES = [
        'en' => 'English',
        'de' => 'Deutsch',
        'fr' => 'Français',
        'es' => 'Español',
    ];

    public const EDITORIAL_FIELDS = [
        'legal_imprint' => 'Imprint',
        'legal_privacy' => 'Privacy Policy',
        'legal_usage_rights' => 'Copyright & AI Use',
        'legal_disclaimer' => 'External Links Notice',
    ];

    private const SLUGS = [
        'legal_imprint' => 'imprint',
        'legal_privacy' => 'privacy',
        'legal_usage_rights' => 'copyright-ai',
        'legal_disclaimer' => 'external-links',
    ];

    public static function label(string $key, string $locale): string
    {
        return trans('footer.'.$key, [], $locale);
    }

    /** @return array<string,array<string,string>> */
    public static function translations(PublicContentSetting $settings): array
    {
        return $settings->getAttribute('legal_translations') ?? [];
    }

    public static function normalizeTranslations(?array $translations, ?array $original = null): ?array
    {
        if ($translations === null) {
            return null;
        }

        $normalized = [];
        foreach ($translations as $locale => $fields) {
            // Preserve already-authored historical editions without exposing
            // them as editable or selectable languages.
            if (! isset(self::LOCALES[$locale]) && array_key_exists($locale, $original ?? [])
                && $fields === $original[$locale]) {
                $normalized[$locale] = $fields;

                continue;
            }

            if ($locale === self::DEFAULT_LOCALE || ! isset(self::LOCALES[$locale]) || ! is_array($fields)) {
                throw ValidationException::withMessages(['legal_translations' => 'Choose a supported translation language.']);
            }

            $normalized[$locale] = [];
            foreach ($fields as $field => $content) {
                if (! isset(self::EDITORIAL_FIELDS[$field]) || ! is_string($content)) {
                    throw ValidationException::withMessages(['legal_translations' => 'Choose a valid Legal section and enter text.']);
                }
                $content = trim($content);
                try {
                    app(SafeRichTextRenderer::class)->assertValid($content, allowEmbeddedMedia: false);
                } catch (UnsafeRichTextException $exception) {
                    throw ValidationException::withMessages(['legal_translations' => $exception->getMessage()]);
                }
                if (RichTextDocument::plainText($content) !== '') {
                    $normalized[$locale][$field] = $content;
                }
            }
        }

        return $normalized === [] ? null : $normalized;
    }

    /** @return list<array{field:string,slug:string,label:string,text:string}> */
    public static function sections(PublicContentSetting $settings, string $locale = self::DEFAULT_LOCALE, ?array $fields = null): array
    {
        $sections = [];
        $translation = $locale === self::DEFAULT_LOCALE ? null : (self::translations($settings)[$locale] ?? []);
        foreach ($fields ?? array_keys(self::SLUGS) as $field) {
            $slug = self::SLUGS[$field];

            $value = $translation === null ? $settings->getAttribute($field) : ($translation[$field] ?? null);
            if (is_string($value) && RichTextDocument::plainText($value) !== '') {
                $sections[] = ['field' => $field, 'slug' => $slug, 'label' => self::label($field, $locale), 'text' => trim($value)];
            }
        }

        return $sections;
    }

    /** @return list<array{field:string,slug:string,label:string,text:string}> */
    public static function embeddedSections(PublicContentSetting $settings, bool $preview): array
    {
        $sections = self::sections($settings);

        return $preview ? $sections : array_values(array_filter(
            $sections,
            static fn (array $section): bool => ! LegalStarterContent::hasUnresolvedPlaceholder($section['text']),
        ));
    }

    /** @return list<string> */
    public static function pageFields(PublicContentSetting $settings): array
    {
        $visible = LegalPageSettings::normalizeSections($settings->getAttribute('legal_page_sections'));

        return array_values(array_intersect(
            LegalPageSettings::normalizeOrder($settings->getAttribute('legal_page_order')),
            $visible,
        ));
    }

    /** @return list<array{field:string,slug:string,label:string,text:string}> */
    public static function pageSections(PublicContentSetting $settings, string $locale): array
    {
        return self::sections($settings, $locale, self::pageFields($settings));
    }

    public static function hasCompleteEnglish(PublicContentSetting $settings): bool
    {
        return self::unfinishedFields($settings, self::DEFAULT_LOCALE) === [];
    }

    /** @return list<string> */
    public static function unfinishedFields(PublicContentSetting $settings, string $locale, bool $allowStarterCopy = false): array
    {
        $complete = array_filter(self::sections($settings, $locale),
            static fn (array $section): bool => $allowStarterCopy || ! LegalStarterContent::hasUnresolvedPlaceholder($section['text']));

        return array_values(array_diff(array_keys(self::EDITORIAL_FIELDS), array_column($complete, 'field')));
    }

    public static function pageIsPublished(PublicContentSetting $settings): bool
    {
        return (bool) $settings->legal_page_enabled
            && self::pageFields($settings) !== []
            && self::hasCompleteEnglish($settings);
    }

    /** @return array<string,string> */
    public static function pageLocales(PublicContentSetting $settings, bool $preview = false): array
    {
        if (self::pageFields($settings) === [] || (! $preview && ! self::hasCompleteEnglish($settings))) {
            return [];
        }

        // Draft editions can be reviewed independently. Public language
        // availability still requires finished copy and the English baseline.
        return array_filter(self::LOCALES, static fn (string $locale): bool => (! $preview && $locale === self::DEFAULT_LOCALE)
            || self::unfinishedFields($settings, $locale, allowStarterCopy: $preview) === [], ARRAY_FILTER_USE_KEY);
    }

    /** @param array<string,string> $locales */
    public static function resolvePageLocale(array $locales, mixed $requested): string
    {
        return is_string($requested) && isset($locales[$requested])
            ? $requested
            : (array_key_first($locales) ?? self::DEFAULT_LOCALE);
    }

    public static function resolveLocale(array $available, mixed $requested): string
    {
        return is_string($requested) && isset($available[$requested]) ? $requested : self::DEFAULT_LOCALE;
    }
}
