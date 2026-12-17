<?php

namespace App\Domain\Content;

use DOMDocument;
use DOMElement;
use DOMXPath;

final class RichTextMediaReference
{
    /** Capture authored ALT text and numeric asset ID from stored Markdown. */
    public const MARKDOWN_PATTERN = '/!\[([^\r\n]*?)\]\(media:(\d+)\)/';

    // New visual rich content stores the canonical MediaAsset id in data-id.
    private const HTML_IMAGE_PATTERN = '/<img\\b(?=[^>]*\\bdata-id\\s*=\\s*[\"\\\'](\\d+)[\"\\\'])[^>]*>/i';

    public const VIDEO_NODE_PATTERN = '~<div\b(?P<attributes>(?:[^<>"\']|"[^"]*"|\'[^\']*\')*)>\s*</div>~i';

    // Accept only the renderer's actual attribute list, never a lookalike
    // inside a quoted attribute. Reference discovery also gates delivery.
    private const VIDEO_ID_ATTRIBUTE = '~\A\s+data-artist-video-id\s*=\s*(["\'])([1-9][0-9]*)\1(?:\s+contenteditable\s*=\s*(["\'])false\3)?\s*\z~i';

    private const URL_PATTERN = '/\Amedia:(\d+)\z/';

    public static function url(int $mediaAssetId): string
    {
        return 'media:'.$mediaAssetId;
    }

    public static function markdown(int $mediaAssetId, ?string $altTextOverride = null): string
    {
        $alt = $altTextOverride === null ? '' : self::escapeAlt($altTextOverride);

        return '!['.$alt.']('.self::url($mediaAssetId).')';
    }

    public static function token(int $mediaAssetId): string
    {
        return self::markdown($mediaAssetId);
    }

    public static function idFromUrl(string $url): ?int
    {
        if (preg_match(self::URL_PATTERN, $url, $matches) !== 1) {
            return null;
        }

        $id = (int) $matches[1];

        return $id > 0 ? $id : null;
    }

    /** @return list<array{media_asset_id:int,alt_text_override:?string}> */
    public static function references(string $source): array
    {
        if ($source === '') {
            return [];
        }

        preg_match_all(self::MARKDOWN_PATTERN, $source, $matches, PREG_SET_ORDER);
        $references = [];

        foreach ($matches as $match) {
            $id = (int) $match[2];
            if ($id <= 0) {
                continue;
            }

            $alt = self::unescapeAlt($match[1]);
            $references[] = [
                'media_asset_id' => $id,
                'alt_text_override' => $alt === '' ? null : $alt,
            ];
        }

        return $references;
    }

    public static function videoId(mixed $value): ?int
    {
        if (! is_string($value) || preg_match('/\A[1-9][0-9]{0,15}\z/D', $value) !== 1) {
            return null;
        }
        $id = (int) $value;

        return $id <= 9007199254740991 ? $id : null;
    }

    public static function videoIdFromAttributes(string $attributes): ?int
    {
        return preg_match(self::VIDEO_ID_ATTRIBUTE, $attributes, $match) === 1
            ? self::videoId($match[2])
            : null;
    }

    /** @return list<int> */
    public static function videoIds(string $source): array
    {
        if (! str_contains(strtolower($source), 'data-artist-video-id')) {
            return [];
        }

        // This read is part of the public delivery authorization path.
        // Parse real HTML elements, not strings in attributes/comments.
        $document = new DOMDocument;
        if (! $document->loadHTML('<!doctype html><meta charset="UTF-8">'.$source, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            return [];
        }

        $ids = [];
        $nodes = (new DOMXPath($document))->query('//div[@data-artist-video-id and not(ancestor::template or ancestor::script or ancestor::style or ancestor::textarea)]');
        foreach ($nodes ?: [] as $node) {
            if (! $node instanceof DOMElement || trim($node->textContent) !== '' || $node->childElementCount !== 0) {
                continue;
            }

            $id = self::videoId($node->getAttribute('data-artist-video-id'));
            if ($id === null || $node->attributes->length !== ($node->hasAttribute('contenteditable') ? 2 : 1)
                || ($node->hasAttribute('contenteditable') && $node->getAttribute('contenteditable') !== 'false')) {
                continue;
            }

            $ids[] = $id;
        }

        return $ids;
    }

    /** @return list<int> */
    public static function ids(string $source): array
    {
        return array_values(array_unique([...self::imageIds($source), ...self::videoIds($source)]));
    }

    /** @return list<int> */
    public static function imageIds(string $source): array
    {
        preg_match_all(self::MARKDOWN_PATTERN, $source, $markdownMatches);
        preg_match_all(self::HTML_IMAGE_PATTERN, $source, $visualMatches);
        $legacy = array_map('intval', $markdownMatches[2]);
        $visual = array_map('intval', $visualMatches[1]);

        return array_values(array_unique(array_filter([...$legacy, ...$visual], static fn (int $id): bool => $id > 0)));
    }

    public static function remove(string $source, int $mediaAssetId): string
    {
        $clean = preg_replace_callback(
            self::MARKDOWN_PATTERN,
            static fn (array $matches): string => (int) $matches[2] === $mediaAssetId ? '' : (string) $matches[0],
            $source,
        );
        if (! is_string($clean)) {
            return $source;
        }

        // MediaAssets are shared across Journal, Home and Custom Pages.
        // Deletion must also remove visual-editor nodes, not just Markdown.
        $clean = preg_replace_callback(
            self::HTML_IMAGE_PATTERN,
            static fn (array $match): string => (int) $match[1] === $mediaAssetId ? '' : $match[0],
            $clean,
        );
        if (! is_string($clean)) {
            return $source;
        }

        $clean = preg_replace_callback(
            self::VIDEO_NODE_PATTERN,
            static fn (array $match): string => self::videoIdFromAttributes($match['attributes']) === $mediaAssetId ? '' : $match[0],
            $clean,
        ) ?? $clean;

        $clean = preg_replace('/(?:\R[ \t]*){3,}/', "\n\n", $clean);

        return trim(is_string($clean) ? $clean : '');
    }

    private static function escapeAlt(string $alt): string
    {
        $alt = preg_replace('/\s+/u', ' ', trim($alt)) ?? trim($alt);

        return str_replace(['\\', ']'], ['\\\\', '\\]'], $alt);
    }

    private static function unescapeAlt(string $alt): string
    {
        return preg_replace('/\\\\(.)/u', '$1', $alt) ?? $alt;
    }
}
