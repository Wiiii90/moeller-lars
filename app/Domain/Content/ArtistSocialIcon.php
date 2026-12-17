<?php

namespace App\Domain\Content;

use Tiptap\Core\Node;

final class ArtistSocialIcon extends Node
{
    public static $name = 'artistSocialIcon';

    /** @return array<string, string> */
    public static function catalogue(): array
    {
        static $catalogue;

        return $catalogue ??= json_decode(
            file_get_contents(dirname(__DIR__, 3).'/resources/social-icons/catalogue.json'),
            associative: true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    public function parseHTML(): array
    {
        return [[
            'tag' => 'span[data-artist-social-icon]',
            'getAttrs' => static function ($element): array|false {
                $platform = $element->getAttribute('data-artist-social-icon');
                if (! isset(self::catalogue()[$platform])) {
                    return false;
                }

                return [
                    'platform' => $platform,
                    'brandColors' => $element->getAttribute('data-artist-icon-color') === 'brand',
                    'decorative' => $element->getAttribute('data-artist-icon-decorative') === 'true',
                ];
            },
        ]];
    }

    public function renderHTML($node): ?array
    {
        $platform = $node->attrs->platform ?? null;
        if (! is_string($platform) || ! isset(self::catalogue()[$platform])) {
            return null;
        }
        $decorative = ($node->attrs->decorative ?? false) === true;
        $attributes = ['data-artist-social-icon' => $platform];
        if (($node->attrs->brandColors ?? false) === true) {
            $attributes['data-artist-icon-color'] = 'brand';
        }

        $attributes += $decorative
            ? ['data-artist-icon-decorative' => 'true', 'aria-hidden' => 'true']
            : ['role' => 'img', 'aria-label' => self::catalogue()[$platform]];

        return ['span', $attributes];
    }
}
