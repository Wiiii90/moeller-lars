<?php

namespace App\Domain\Content;

use App\Models\PublicContentSetting;

final class PublicConstantReferences
{
    /** @return array<string,array<string,array{label:string,value:string,format:string}>> */
    public static function groups(bool $picker = false, ?string $legalLocale = null): array
    {
        $settings = PublicContentSetting::general();
        $site = [
            'header_name_text' => ['label' => __('Title'), 'value' => PublicAppearance::headerText($settings->header_name_text), 'format' => 'text'],
        ];
        $contact = [
            'public_email' => ['label' => __('Public email'), 'value' => (string) $settings->public_email, 'format' => 'email'],
            'footer_contact_action_text' => ['label' => __('Contact form button'),
                'value' => PublicSiteChrome::footerContactActionLabel($settings->footer_contact_action_text), 'format' => 'text'],
        ];
        $links = [];
        foreach ($settings->external_links ?? [] as $row) {
            $links[$row['id']] = ['label' => $row['name'], 'value' => $row['url'], 'format' => 'link'];
        }

        $legal = [];
        if ($picker) {
            $locale = PublicLegalContent::resolveLocale(PublicLegalContent::LOCALES, $legalLocale ?? request()->query('lang'));
            foreach (array_keys(PublicLegalContent::EDITORIAL_FIELDS) as $field) {
                $legal[$field] = ['label' => PublicLegalContent::label($field, $locale), 'value' => '', 'format' => 'rich-text'];
            }
        } elseif ($settings->getAttribute('legal_page_enabled')) {
            $locales = PublicLegalContent::pageLocales($settings);
            if ($locales !== []) {
                $locale = PublicLegalContent::resolvePageLocale($locales, request()->query('lang'));
                foreach (PublicLegalContent::pageSections($settings, $locale) as $entry) {
                    $legal[$entry['field']] = ['label' => $entry['label'], 'value' => $entry['text'], 'format' => 'rich-text'];
                }
            }
        }

        $texts = [
            'default_media_copyright_notice' => ['label' => __('Copyright Notice'),
                'value' => (string) PublicContentSetting::normalizeDefaultCopyrightNotice($settings->default_media_copyright_notice), 'format' => 'text'],
        ];
        $media = [];
        foreach ($settings->getAttribute('text_constants') ?? [] as $row) {
            $entry = ['label' => $row['name'], 'value' => $row['value'], 'format' => $row['type']];
            if (TextConstants::group($row) === 'media') {
                if ($picker) {
                    $media[$row['id']] = $entry;
                }
            } else {
                $texts[$row['id']] = $entry;
            }
        }

        return array_filter([__('Site') => $site, __('Contact') => $contact, __('Legal') => $legal,
            __('Links') => $links, __('Texts') => $texts, __('Media') => $media]);
    }
}
