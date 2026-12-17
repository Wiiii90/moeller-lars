<?php

namespace App\Domain\Content;

use Tiptap\Core\Node;

abstract class ArtistConstantReference extends Node
{
    protected const TAG = 'span';

    public function parseHTML(): array
    {
        return [[
            'tag' => static::TAG.'[data-artist-constant]',
            'getAttrs' => static function ($element): array|false {
                $id = $element->getAttribute('data-artist-constant');
                if (! self::validId($id)) {
                    return false;
                }

                return ['id' => $id, 'label' => mb_substr($element->getAttribute('data-artist-constant-label'), 0, 120)];
            },
        ]];
    }

    public function renderHTML($node): ?array
    {
        $id = $node->attrs->id ?? null;
        if (! is_string($id) || ! self::validId($id)) {
            return null;
        }
        $label = (string) ($node->attrs->label ?? '');

        return [static::TAG, ['data-artist-constant' => $id, 'data-artist-constant-label' => $label]];
    }

    public function renderText($node): string
    {
        return htmlspecialchars((string) ($node->attrs->label ?? ''), ENT_QUOTES, 'UTF-8');
    }

    private static function validId(string $id): bool
    {
        return preg_match('/\A[a-z0-9_-]{1,60}\z/D', $id) === 1;
    }
}
