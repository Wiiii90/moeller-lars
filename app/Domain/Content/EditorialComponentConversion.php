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

        $published = CustomPageSetting::componentPublished($block);

        $converted = match ($targetType) {
            'image' => ['type' => 'image', 'published' => $published, 'media_asset_id' => null, 'image_decorative' => false],
            'video' => ['type' => 'video', 'published' => $published, 'media_asset_id' => null, 'image_decorative' => false],
            'gallery' => ['type' => 'gallery', 'published' => $published],
            'hero_artworks', 'exhibitions', 'blog' => ['type' => $targetType, 'published' => $published],
            'text' => ['type' => 'text', 'published' => $published, 'body' => null],
            'layout' => CustomPageSetting::layoutBlock($published),
            'empty_space' => ['type' => 'empty_space', 'published' => $published, ...CustomPageSetting::emptySpaceDimensions([])],
            'contact' => [
                'type' => 'contact',
                'published' => $published,
                'children' => [
                    ['type' => 'public_email', 'published' => true],
                    ['type' => 'social_links', 'published' => true, 'social_platforms' => array_keys(SocialLinks::options())],
                    ['type' => 'contact_form', 'published' => true, 'form_state' => 'enabled', 'status_text' => null],
                ],
            ],
            'legal_disclaimer' => ['type' => 'legal_disclaimer', 'published' => $published],
        };

        // Name is the only public heading. Preserve legacy Heading text as
        // a Name during conversion when no canonical Name exists yet.
        $name = trim((string) ($block['name'] ?? ''));
        if ($name === '') {
            $name = trim((string) ($block['title'] ?? ''));
        }
        if ($name !== '' && $targetType !== 'layout') {
            $converted['name'] = $name;
        }

        if (! in_array($targetType, ['layout', 'legal_disclaimer', 'empty_space'], true)) {
            $override = (new CustomPageSetting)->componentHeadingOverride($block);
            if ($override !== null) {
                $converted['heading_enabled'] = $override;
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

    /** @phpstan-assert value-of<CustomPageSetting::COMPONENT_TYPES> $type */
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
