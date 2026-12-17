<?php

namespace App\Domain\Content;

use Illuminate\Support\Str;

final class RichTextDocument
{
    /** Do not migrate stored legacy content just because the editor is opened. */
    public static function isVisual(string $source): bool
    {
        return preg_match('/^\\s*<(?:p|h[1-6]|blockquote|ul|ol|table|div|img|hr|pre|figure|details|section)\\b/i', $source) === 1;
    }

    /** Return readable text for metadata consumers of formatted editorial content. */
    public static function plainText(string $source): string
    {
        if (! self::isVisual($source)) {
            return trim($source);
        }

        // A linked icon without a visible label is still authored content.
        $source = preg_replace_callback(
            '/<span\b[^>]*\bdata-artist-social-icon\s*=\s*(["\'])([a-z]+)\1[^>]*>/i',
            static fn (array $match): string => preg_match('/\bdata-artist-icon-decorative\s*=\s*(["\'])true\1/i', $match[0]) === 1
                ? ''
                : (ArtistSocialIcon::catalogue()[$match[2]] ?? ''),
            $source,
        ) ?? $source;

        $source = preg_replace_callback(
            RichTextMediaReference::VIDEO_NODE_PATTERN,
            static fn (array $match): string => RichTextMediaReference::videoIdFromAttributes($match['attributes']) === null
                ? $match[0]
                : ' Video ',
            $source,
        ) ?? $source;

        $spaced = preg_replace('/<\\s*(?:br|hr)\\b[^>]*\\/?\\s*>|<\\s*\\/\\s*(?:p|div|h[1-6]|li|tr|blockquote)\\s*>/i', ' ', $source) ?? $source;
        $decoded = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/[\\p{Z}\\s]+/u', ' ', $decoded) ?? $decoded);
    }

    public static function forEditor(string $source): string
    {
        if ($source === '' || self::isVisual($source)) {
            return $source;
        }

        // The old canonical references must become TipTap image nodes with
        // stable MediaAsset IDs, not URLs or duplicate uploads.
        $references = [];
        $markdown = preg_replace_callback(
            RichTextMediaReference::MARKDOWN_PATTERN,
            static function (array $match) use (&$references): string {
                $key = 'RICHTEXTMEDIAREF'.count($references).'TOKEN';
                $references[$key] = '<img data-id="'.(int) $match[2].'" alt="'.e($match[1]).'">';

                return $key;
            },
            $source,
        );
        $html = Str::markdown(is_string($markdown) ? $markdown : $source, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        return str_replace(array_keys($references), array_values($references), $html);
    }
}
