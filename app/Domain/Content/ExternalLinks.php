<?php

namespace App\Domain\Content;

use App\Domain\Media\MediaPreviewVariant;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ExternalLinks
{
    public const TYPES = ['external' => 'External link', 'social' => 'Social media profile'];

    public const BRAND_COLOR = 'brand';

    public static function type(array $row): mixed
    {
        return $row['type'] ?? (filled($row['icon'] ?? null) ? 'social' : 'external');
    }

    public static function usesBrandColor(array $row): bool
    {
        return self::type($row) === 'social' && is_string($row['icon'] ?? null)
            && isset(ArtistSocialIcon::catalogue()[$row['icon']])
            && ($row['icon_color'] ?? null) === self::BRAND_COLOR;
    }

    public static function storageIconId(array $row): ?int
    {
        if (self::type($row) !== 'external') {
            return null;
        }
        $id = $row['icon_media_asset_id'] ?? null;

        return (is_int($id) || is_string($id)) && (string) (int) $id === (string) $id && (int) $id > 0
            ? (int) $id : null;
    }

    /** @return array<int,MediaVariant> */
    public static function storageIconThumbnails(array $links): array
    {
        $ids = array_values(array_unique(array_filter(array_map(
            static fn (mixed $row): ?int => is_array($row) ? self::storageIconId($row) : null,
            $links,
        ))));
        if ($ids === []) {
            return [];
        }

        $thumbnails = [];
        foreach (MediaAsset::query()->whereIn('id', $ids)->where('state', 'available')->with('variants')->get() as $asset) {
            $thumbnail = MediaPreviewVariant::imageThumbnail($asset);
            if ($thumbnail instanceof MediaVariant) {
                $thumbnails[(int) $asset->getKey()] = $thumbnail;
            }
        }

        return $thumbnails;
    }

    /** @return list<array{id:string,type:string,name:string,url:string,icon:?string,icon_color?:string,icon_media_asset_id?:int}> */
    public static function normalize(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > 100) {
            throw ValidationException::withMessages(['external_links' => 'Keep at most 100 external links.']);
        }

        $thumbnails = self::storageIconThumbnails($value);
        $ids = [];
        $links = [];
        foreach ($value as $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages(['external_links' => 'Choose valid external links.']);
            }
            $id = $row['id'] ?? null;
            $name = is_string($row['name'] ?? null) ? trim($row['name']) : '';
            $url = is_string($row['url'] ?? null) ? trim($row['url']) : '';
            $icon = $row['icon'] ?? null;
            $icon = $icon === '' ? null : $icon;

            if (! is_string($id) || ! Str::isUuid($id) || isset($ids[$id])) {
                throw ValidationException::withMessages(['external_links' => 'The link identity is invalid or duplicated.']);
            }
            if ($name === '' || mb_strlen($name) > 120 || preg_match('/[[:cntrl:]]/', $name)) {
                throw ValidationException::withMessages(['name' => 'Enter a name of at most 120 characters.']);
            }
            if (strlen($url) > 2048 || ! preg_match('~^https?://~i', $url)
                || ! filter_var($url, FILTER_VALIDATE_URL) || ! (new SafeLinkPolicy)->isAllowed($url)) {
                throw ValidationException::withMessages(['url' => 'Enter a complete web address starting with https:// or http://.']);
            }
            if (self::type($row) === 'external') {
                $icon = null;
            }
            if ($icon !== null && (! is_string($icon) || ! isset(ArtistSocialIcon::catalogue()[$icon]))) {
                throw ValidationException::withMessages(['icon' => 'Choose an available social media icon.']);
            }
            $type = self::type($row);
            if (! is_string($type) || ! isset(self::TYPES[$type])) {
                throw ValidationException::withMessages(['type' => 'Choose an available constant type.']);
            }
            $iconColor = $row['icon_color'] ?? null;
            if ($iconColor !== null && $iconColor !== self::BRAND_COLOR) {
                throw ValidationException::withMessages(['icon_color' => 'Choose an available social media icon color.']);
            }
            $storageIconId = self::storageIconId($row);
            if ($type === 'external' && filled($row['icon_media_asset_id'] ?? null)
                && ($storageIconId === null || ! isset($thumbnails[$storageIconId]))) {
                throw ValidationException::withMessages(['icon_media_asset_id' => 'Choose an available Storage image with a thumbnail.']);
            }
            $ids[$id] = true;
            $links[] = ['id' => $id, 'type' => $type, 'name' => $name, 'url' => $url, 'icon' => $icon]
                + ($icon !== null && $iconColor === self::BRAND_COLOR ? ['icon_color' => self::BRAND_COLOR] : [])
                + ($storageIconId === null ? [] : ['icon_media_asset_id' => $storageIconId]);
        }

        return $links;
    }
}
