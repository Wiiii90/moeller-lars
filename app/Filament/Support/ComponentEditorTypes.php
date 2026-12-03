<?php

namespace App\Filament\Support;

use App\Domain\Content\DividerVariant;

/**
 * One editorial component label map for Custom Page and Home dialogs.
 * Persistence eligibility remains owned by CustomPageSetting.
 */
final class ComponentEditorTypes
{
    public const LABELS = [
        'image' => 'Image',
        'video' => 'Video',
        'text' => 'Rich Text',
        'layout' => 'Layout',
        'empty_space' => 'Empty Space',
        'gallery' => 'Gallery',
        'hero_artworks' => 'Hero Artworks',
        'exhibitions' => 'Exhibitions',
        'blog' => 'Blog',
        'contact' => 'Contact',
        'legal_disclaimer' => 'Legal Disclaimer',
    ];

    public const DIVIDER_LABELS = DividerVariant::LABELS;
}
