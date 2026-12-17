<?php

namespace App\Domain\Content;

use App\Filament\Support\RichTextPopover;
use App\Models\MediaAsset;
use App\Models\PublicContentSetting;

final class RichTextConstantSnapshot
{
    /** @return array<string,array<string,string>> */
    public static function options(bool $allowEmbeddedMedia, ?string $legalLocale = null): array
    {
        $choices = [];
        foreach (PublicConstantReferences::groups(picker: true, legalLocale: $legalLocale ?? app()->getLocale()) as $group => $entries) {
            foreach ($entries as $id => $entry) {
                if (in_array($entry['format'], ['image', 'video'], true) && ! $allowEmbeddedMedia) {
                    continue;
                }
                $choices[$group][$id] = $entry['label'];
            }
        }

        return $choices;
    }

    /** @return array{html?: string, nodes?: list<array<string,mixed>>}|null */
    public static function content(string $id, bool $allowEmbeddedMedia, ?string $legalLocale = null): ?array
    {
        $record = PublicContentSetting::general();
        $entries = array_replace(...array_values(PublicConstantReferences::groups(picker: true, legalLocale: $legalLocale ?? app()->getLocale())));
        $entry = $entries[$id] ?? null;
        if ($entry === null) {
            // In particular, the private delivery address is never a source.
            return null;
        }
        $value = $entry['value'];
        if (isset(PublicLegalContent::EDITORIAL_FIELDS[$id])) {
            $locale = PublicLegalContent::resolveLocale(PublicLegalContent::LOCALES, $legalLocale ?? app()->getLocale());
            $value = $locale === PublicLegalContent::DEFAULT_LOCALE
                ? (string) $record->getAttribute($id)
                : (string) (PublicLegalContent::translations($record)[$locale][$id] ?? '');
            if (LegalStarterContent::hasUnresolvedPlaceholder($value)) {
                return null;
            }
        }
        if ($value === '') {
            return null;
        }

        return match ($entry['format']) {
            'text' => ['nodes' => [['type' => 'text', 'text' => $value]]],
            'email' => self::link($value, 'mailto:'.$value),
            'link' => self::externalLink($id, $entry['label'], $value, $record),
            'rich-text' => self::document($value, $allowEmbeddedMedia),
            'image' => $allowEmbeddedMedia ? self::image($value) : null,
            'video' => $allowEmbeddedMedia ? self::video($value) : null,
            default => null,
        };
    }

    private static function document(string $value, bool $allowEmbeddedMedia): ?array
    {
        $renderer = app(SafeRichTextRenderer::class);
        try {
            $renderer->assertValid($value, allowEmbeddedMedia: $allowEmbeddedMedia);
            $html = str_contains($value, 'data-artist-constant')
                ? $renderer->render($value)->toHtml()
                : RichTextDocument::forEditor($value);

            return trim($html) === '' ? null : ['html' => $html];
        } catch (UnsafeRichTextException) {
            return null;
        }
    }

    private static function image(string $value): ?array
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $attributes = $id === false ? null : RichTextPopover::storageImageAttributes($id);

        return $attributes === null ? null : ['nodes' => [['type' => 'image', 'attrs' => $attributes]]];
    }

    private static function video(string $value): ?array
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || ! MediaAsset::query()->whereKey($id)->where('state', 'available')
            ->where('mime_type', 'like', 'video/%')->exists()) {
            return null;
        }

        return ['nodes' => [['type' => 'artistVideo', 'attrs' => ['id' => (string) $id]]]];
    }

    private static function externalLink(string $id, string $label, string $url, PublicContentSetting $record): ?array
    {
        foreach ($record->external_links ?? [] as $row) {
            if ($row['id'] !== $id) {
                continue;
            }

            $icon = ExternalLinks::type($row) === 'social' ? ($row['icon'] ?? null) : null;

            return self::link($label, $url, $icon, ExternalLinks::usesBrandColor($row));
        }

        return null;
    }

    private static function link(string $label, string $url, ?string $icon = null, bool $brandColors = false): ?array
    {
        if (! app(SafeLinkPolicy::class)->isAllowed($url)) {
            return null;
        }
        $marks = [['type' => 'link', 'attrs' => ['href' => $url]]];
        $nodes = [];
        if ($icon !== null && isset(ArtistSocialIcon::catalogue()[$icon])) {
            $nodes[] = [
                'type' => 'artistSocialIcon',
                'attrs' => ['platform' => $icon, 'decorative' => true, 'brandColors' => $brandColors],
                'marks' => $marks,
            ];
            $label = ' '.$label;
        }
        $nodes[] = ['type' => 'text', 'text' => $label, 'marks' => $marks];

        return ['nodes' => $nodes];
    }
}
