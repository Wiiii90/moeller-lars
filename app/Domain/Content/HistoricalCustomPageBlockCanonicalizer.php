<?php

namespace App\Domain\Content;

use Ramsey\Uuid\Uuid;

/**
 * Converts historical component payloads at database migration and checkpoint
 * restore boundaries. Live application code only consumes the current shape.
 */
final class HistoricalCustomPageBlockCanonicalizer
{
    public static function canonicalize(mixed $blocks, ?callable $isVideoMedia = null, string $path = 'root'): mixed
    {
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            return $blocks;
        }

        // Keep historical stable-ID seed strings across the visible Layout rename:
        // previously materialized checkpoints may already reference these IDs.
        $normalized = [];
        foreach ($blocks as $blockIndex => $block) {
            if (! is_array($block)) {
                $normalized[] = $block;

                continue;
            }

            $identity = $path.'.'.$blockIndex;
            if (($block['type'] ?? null) === 'grid') {
                $block['type'] = 'layout';
                $block['layout_mode'] = 'rows';
            }

            if (($block['type'] ?? null) === 'divider') {
                $layoutId = self::stableId('divider-grid', $identity);
                $areaId = self::stableId('divider-area', $identity);
                $layout = [
                    'type' => 'layout',
                    'layout_mode' => 'rows',
                    'published' => ($block['published'] ?? true) === true,
                    'id' => $layoutId,
                    'columns' => 1,
                    'rows' => 1,
                    'gap' => 'none',
                    'areas' => [['id' => $areaId, 'border' => $block['variant'] ?? 'thin']],
                ];
                if (is_string($block['layout_area_id'] ?? null)) {
                    $layout['layout_area_id'] = $block['layout_area_id'];
                }
                $normalized[] = $layout;

                continue;
            }

            if (($block['type'] ?? null) === 'image'
                && is_numeric($block['media_asset_id'] ?? null)
                && $isVideoMedia !== null
                && $isVideoMedia((int) $block['media_asset_id'])) {
                $block['type'] = 'video';
            }

            if (in_array($block['type'] ?? null, ['image', 'video'], true)
                && is_array($block['children'] ?? null) && $block['children'] !== []) {
                $children = self::canonicalize($block['children'], $isVideoMedia, $identity.'.children');
                $mediaRight = ($block['image_alignment'] ?? 'left') === 'right';
                $imageArea = self::stableId('media-image', $identity);
                $copyArea = self::stableId('media-copy', $identity);
                $layout = [
                    'type' => 'layout',
                    'layout_mode' => 'rows',
                    'published' => ($block['published'] ?? true) === true,
                    'id' => self::stableId('media-grid', $identity),
                    'columns' => 2,
                    'column_layout' => $mediaRight ? 'left-wide' : 'right-wide',
                    'rows' => 1,
                    'gap' => 'medium',
                    'areas' => [
                        ['id' => $mediaRight ? $copyArea : $imageArea, 'border' => 'none'],
                        ['id' => $mediaRight ? $imageArea : $copyArea, 'border' => 'none'],
                    ],
                ];
                if (is_string($block['layout_area_id'] ?? null)) {
                    $layout['layout_area_id'] = $block['layout_area_id'];
                }
                if (isset($block['layout_divider_before'])) {
                    $layout['layout_divider_before'] = $block['layout_divider_before'];
                    unset($block['layout_divider_before']);
                }
                unset($block['children'], $block['layout_area_id']);
                $block['layout_area_id'] = $imageArea;
                $normalized[] = $layout;
                $normalized[] = $block;
                foreach ($children as $child) {
                    $child['layout_area_id'] = $copyArea;
                    $normalized[] = $child;
                }

                continue;
            }
            // Empty historical children do not become a separate layout.
            if (in_array($block['type'] ?? null, ['image', 'video'], true)) {
                unset($block['children']);
            }

            if (($block['type'] ?? null) === 'contact') {
                $block = self::canonicalizeContact($block);
            }

            $normalized[] = $block;
        }

        return $normalized;
    }

    /**
     * Assign missing identities only at the historical import boundary.
     * The old documents cannot express identity across reordered versions.
     * A deterministic seed makes identical legacy Working/Committed documents
     * and repeated restores agree without changing already persisted IDs.
     */
    public static function withComponentIds(mixed $blocks, int $settingsId): mixed
    {
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            throw new \RuntimeException("Invalid component document in Custom Page settings {$settingsId}.");
        }

        $seen = [];
        foreach ($blocks as $index => &$block) {
            if (! is_array($block)) {
                throw new \RuntimeException("Invalid component {$index} in Custom Page settings {$settingsId}.");
            }
            $id = $block['id'] ?? (string) Uuid::uuid5(
                Uuid::NAMESPACE_URL,
                'moeller-lars/custom-page-settings/'.$settingsId.'/legacy-component/'.$index.'/'.($block['type'] ?? ''),
            );
            if (! is_string($id) || ! preg_match('/^[a-z0-9-]{8,64}$/i', $id) || isset($seen[$id])) {
                throw new \RuntimeException("Invalid or duplicate component identity at {$settingsId}:{$index}.");
            }
            $seen[$id] = true;
            $block['id'] = $id;
        }
        unset($block);

        return $blocks;
    }

    /**
     * Stable IDs must survive repeat migration and checkpoint restore for the
     * same historical page. Paths distinguish multiple identical components.
     */
    private static function stableId(string $kind, string $path): string
    {
        return $kind.'-'.substr(hash('sha256', $path), 0, 24);
    }

    /** @param array<string, mixed> $block
     * @return array<string, mixed>
     */
    private static function canonicalizeContact(array $block): array
    {
        $children = $block['children'] ?? null;
        if (! is_array($children) || ! array_is_list($children)) {
            $formState = is_string($block['form_state'] ?? null) ? $block['form_state'] : 'enabled';
            $platforms = array_values(array_unique(array_filter(
                is_array($block['social_platforms'] ?? null) ? $block['social_platforms'] : [],
                static fn (mixed $platform): bool => is_string($platform),
            )));
            $block['children'] = [
                ['type' => 'public_email', 'published' => (bool) ($block['show_email'] ?? true)],
                ['type' => 'social_links', 'published' => true, 'social_platforms' => $platforms],
                ['type' => 'contact_form', 'published' => (bool) ($block['show_form'] ?? true) && $formState !== 'hidden'],
            ];
        }

        unset($block['show_email'], $block['show_form'], $block['form_state'],
            $block['social_platforms'], $block['status_text']);

        return $block;
    }

    /** Preserve all unrelated options, component fields and component identities. */
    public static function withoutRetiredContactProfiles(array $block): array
    {
        if (($block['type'] ?? null) !== 'contact') {
            return $block;
        }

        unset($block['social_platforms']);
        if (is_array($block['children'] ?? null) && array_is_list($block['children'])) {
            $block['children'] = array_values(array_filter(
                $block['children'],
                static fn (mixed $child): bool => ! is_array($child) || ($child['type'] ?? null) !== 'social_links',
            ));
        }

        return $block;
    }

    /** Project historical Contact documents onto the only supported child. */
    public static function withoutRetiredContactChildren(array $block): array
    {
        if (($block['type'] ?? null) !== 'contact' || ! is_array($block['children'] ?? null)) {
            return $block;
        }

        $block['children'] = array_values(array_filter(
            $block['children'],
            static fn (mixed $child): bool => is_array($child) && ($child['type'] ?? null) === 'contact_form',
        ));

        return $block;
    }
}
