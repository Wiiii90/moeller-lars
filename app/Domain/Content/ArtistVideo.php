<?php

namespace App\Domain\Content;

use Tiptap\Core\Node;

final class ArtistVideo extends Node
{
    public static $name = 'artistVideo';

    public function parseHTML(): array
    {
        return [[
            'tag' => 'div[data-artist-video-id]',
            'getAttrs' => static function ($element): array|false {
                $id = RichTextMediaReference::videoId($element->getAttribute('data-artist-video-id'));

                return $id === null ? false : ['id' => (string) $id];
            },
        ]];
    }

    public function renderHTML($node): ?array
    {
        $id = RichTextMediaReference::videoId($node->attrs->id ?? null);

        return $id === null ? null : ['div', ['data-artist-video-id' => (string) $id]];
    }
}
