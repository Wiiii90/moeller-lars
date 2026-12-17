<?php

namespace App\Domain\Content;

use Tiptap\Core\Extension;

final class ArtistTextSpacing extends Extension
{
    public static $name = 'artistTextSpacing';

    private const LEGACY = [
        'default' => '1.5',
        'none' => '1.0',
        'compact' => '1.15',
        'relaxed' => '2.0',
    ];

    // Stored HTML without the attribute predates the new authoring default.
    // Keep that meaning in Working, Committed and restored snapshots.
    public const DEFAULT = '1.15';

    public const UNMARKED = '1.5';

    public const OPTIONS = ['1.0', '1.15', '1.5', '2.0', '3.0'];

    private static function normalize(mixed $value): string
    {
        if (! is_string($value)) {
            return self::UNMARKED;
        }

        $value = self::LEGACY[$value] ?? $value;

        return in_array($value, self::OPTIONS, true) ? $value : self::UNMARKED;
    }

    public function addGlobalAttributes(): array
    {
        return [[
            'types' => ['paragraph', 'heading'],
            'attributes' => [
                'artistSpacing' => [
                    'default' => self::DEFAULT,
                    'parseHTML' => static fn ($node) => self::normalize($node->getAttribute('data-artist-line-spacing')),
                    'renderHTML' => static function ($attributes): array {
                        $value = self::normalize($attributes->artistSpacing ?? self::DEFAULT);

                        // Only the historical 1.5 shorthand is omitted.
                        // Newly authored 1.15 must survive every HTML round trip.
                        return $value === self::UNMARKED ? [] : ['data-artist-line-spacing' => $value];
                    },
                ],
                // Derived only by the public renderer from the actual final
                // hardBreak node. Never accept this flag from stored HTML or
                // include it in the editing/persistence schema.
                ...(($this->options['publicRendering'] ?? false) ? [
                    'artistTrailingBreak' => [
                        'default' => false,
                        'parseHTML' => static fn (): bool => false,
                        'renderHTML' => static fn ($attributes): array => ($attributes->artistTrailingBreak ?? false)
                            ? ['class' => 'rich-text__trailing-break']
                            : [],
                    ],
                ] : []),
            ],
        ]];
    }
}
