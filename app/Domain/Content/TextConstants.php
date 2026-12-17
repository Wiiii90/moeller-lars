<?php

namespace App\Domain\Content;

use App\Domain\Media\MediaTypePolicy;
use App\Models\MediaAsset;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class TextConstants
{
    public const TEXT_TYPES = ['text' => 'Text', 'rich-text' => 'Rich Text'];

    public const MEDIA_TYPES = ['image' => 'Image', 'video' => 'Video'];

    public const TYPES = self::TEXT_TYPES + self::MEDIA_TYPES;

    public static function group(array $row): string
    {
        return isset(self::MEDIA_TYPES[$row['type'] ?? '']) ? 'media' : 'texts';
    }

    public static function mediaAssetId(array $row): ?int
    {
        $value = $row['value'] ?? null;
        $type = $row['type'] ?? null;

        return is_string($type) && isset(self::MEDIA_TYPES[$type]) && is_string($value)
            && preg_match('/\A[1-9][0-9]*\z/D', $value) === 1
            && (string) (int) $value === $value ? (int) $value : null;
    }

    public static function normalize(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > 100) {
            self::invalid('Keep at most 100 custom constants.');
        }

        $assetIds = array_values(array_filter(array_map(
            static fn (mixed $row): ?int => is_array($row) ? self::mediaAssetId($row) : null,
            $value,
        )));
        $assets = $assetIds === [] ? collect() : MediaAsset::query()->whereIn('id', $assetIds)
            ->where('state', 'available')->pluck('mime_type', 'id');
        $ids = [];
        $result = [];
        foreach ($value as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null) || ! Str::isUuid($row['id'])
                || isset($ids[$row['id']]) || ! is_string($row['type'] ?? null) || ! isset(self::TYPES[$row['type']])
                || ! is_string($row['name'] ?? null) || ! is_string($row['value'] ?? null)) {
                self::invalid('Choose a supported constant type, name and value.');
            }
            $name = trim($row['name']);
            $body = trim($row['value']);
            if ($name === '' || mb_strlen($name) > 120 || preg_match('/[[:cntrl:]]/', $name)) {
                self::invalid('Enter a single-line name of at most 120 characters.');
            }
            if ($row['type'] === 'text' && (mb_strlen($body) > 2048 || preg_match('/[[:cntrl:]]/', $body))) {
                self::invalid('Enter single-line text of at most 2,048 characters.');
            }
            if ($row['type'] === 'rich-text') {
                if (strlen($body) > 100000 || stripos($body, 'data-artist-constant') !== false) {
                    self::invalid('Rich Text constants cannot contain other constants and must be at most 100,000 bytes.');
                }
                try {
                    app(SafeRichTextRenderer::class)->assertValid($body, allowEmbeddedMedia: false);
                } catch (UnsafeRichTextException $exception) {
                    self::invalid($exception->getMessage());
                }
            }

            if (isset(self::MEDIA_TYPES[$row['type']])) {
                $id = self::mediaAssetId($row);
                $mime = $id === null ? null : $assets->get($id);
                if (! is_string($mime) || ($row['type'] === 'image' ? ! MediaTypePolicy::isImage($mime) : ! MediaTypePolicy::isVideo($mime))) {
                    self::invalid('Choose an available Storage file of the selected type.');
                }
            }

            $ids[$row['id']] = true;
            $result[] = ['id' => $row['id'], 'type' => $row['type'], 'name' => $name, 'value' => $body];
        }

        return $result;
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['text_constants' => $message]);
    }
}
