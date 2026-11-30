<?php

namespace App\Domain\Content;

use App\Models\CustomPageSetting;
use Illuminate\Validation\ValidationException;

/**
 * Shared loss-aware component conversion for Home and Custom Page.
 * Both editorial services retain their own transactional/audit boundaries.
 */
final class EditorialComponentConversion
{
    /** @param array<string,mixed> $block
     * @return array<string,mixed>
     */
    public static function convert(array $block, string $targetType): array
    {
        self::assertType($targetType);

        $title = ! in_array($block['type'] ?? null, ['layout', 'legal_disclaimer'], true)
            && is_string($block['title'] ?? null) ? $block['title'] : null;
        $published = CustomPageSetting::componentPublished($block);

        $converted = match ($targetType) {
            'image' => ['type' => 'image', 'published' => $published, 'media_asset_id' => null, 'image_decorative' => false],
            'video' => ['type' => 'video', 'published' => $published, 'media_asset_id' => null, 'image_decorative' => false],
            'gallery' => ['type' => 'gallery', 'published' => $published, 'source_page_id' => null, 'gallery_presentation' => 'sequence'],
            'hero_artworks', 'exhibitions', 'blog' => ['type' => $targetType, 'published' => $published, 'source_page_id' => null],
            'text' => ['type' => 'text', 'published' => $published, 'title' => $title, 'body' => null],
            'layout' => CustomPageSetting::layoutBlock($published),
            'contact' => [
                'type' => 'contact',
                'published' => $published,
                'title' => $title,
                'children' => [
                    ['type' => 'public_email', 'published' => true],
                    ['type' => 'social_links', 'published' => true, 'social_platforms' => array_keys(SocialLinks::options())],
                    ['type' => 'contact_form', 'published' => true, 'form_state' => 'enabled', 'status_text' => null],
                ],
            ],
            'legal_disclaimer' => ['type' => 'legal_disclaimer', 'published' => $published],
        };

        // Editorial identity and heading override survive any conversion
        // between content components; structural Layout and Legal remain exempt.
        if (is_string($block['name'] ?? null) && trim($block['name']) !== '') {
            $converted['name'] = $block['name'];
        }
        if (! in_array($targetType, ['layout', 'legal_disclaimer'], true)) {
            if (! in_array($targetType, ['text', 'contact'], true) && $title !== null) {
                $converted['title'] = $title;
            }
            if (in_array($block['heading_mode'] ?? null, ['inherit', 'show', 'hide'], true)) {
                $converted['heading_mode'] = $block['heading_mode'];
            } elseif (array_key_exists('heading_enabled', $block)) {
                $converted['heading_mode'] = $block['heading_enabled'] ? 'show' : 'hide';
            }
        }

        // Layout belongs to the containing Page, not the content type.
        // Conversion may discard type-specific fields but never reparent a
        // component or silently remove its separator.
        foreach (['layout_area_id', 'layout_divider_before'] as $key) {
            if ($targetType === 'layout' && $key === 'layout_area_id') {
                continue;
            }
            if (array_key_exists($key, $block)) {
                $converted[$key] = $block[$key];
            }
        }

        return $converted;
    }

    /** @param array<string,mixed> $block */
    public static function losesContent(array $block, string $targetType): bool
    {
        $next = self::convert($block, $targetType);
        if (($block['type'] ?? null) === $targetType) {
            return false;
        }
        foreach ($block as $key => $value) {
            if (in_array($key, ['type', 'published'], true)) {
                continue;
            }
            if (array_key_exists($key, $next) && $next[$key] === $value) {
                continue;
            }
            if (self::meaningfulValue($value)) {
                return true;
            }
        }

        return false;
    }

    private static function assertType(string $type): void
    {
        if (! in_array($type, CustomPageSetting::COMPONENT_TYPES, true)) {
            throw ValidationException::withMessages(['component' => 'Choose a supported component type.']);
        }
    }

    private static function meaningfulValue(mixed $value): bool
    {
        if ($value === null || $value === false || $value === '' || $value === []) {
            return false;
        }
        if (is_string($value)) {
            return trim($value) !== '';
        }
        if (is_array($value)) {
            foreach ($value as $nested) {
                if (self::meaningfulValue($nested)) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }
}
