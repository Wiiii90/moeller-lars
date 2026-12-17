<?php

namespace App\Domain\Content;

use App\Models\PublicContentSetting;
use App\Models\SiteSection;
use Illuminate\Validation\ValidationException;

/**
 * One content-heading contract for all public SiteSection pages.
 * Navigation/title identity remains independent of the visible heading.
 */
final class SitePageHeading
{
    public const ALIGNMENTS = ['left' => 'Left', 'center' => 'Center', 'right' => 'Right'];

    public const DIVIDERS = [
        'none' => 'None',
        'thin' => 'Thin',
        'subtle' => 'Subtle',
        'strong' => 'Strong',
        'dotted' => 'Dotted',
    ];

    public const MODES = [
        'inherit' => 'Use Pages defaults',
        'show' => 'Show on this page',
        'hide' => 'Hide on this page',
    ];

    public static function mode(SiteSection $section): string
    {
        $mode = $section->getAttribute('content_heading_mode');

        return is_string($mode) && array_key_exists($mode, self::MODES)
            ? $mode
            : ((bool) $section->getAttribute('content_heading_enabled') ? 'show' : 'inherit');
    }

    /** @return array{enabled:bool, alignment:string, divider:string, text:string} */
    public static function resolved(SiteSection $section): array
    {
        $mode = self::mode($section);
        if ($mode === 'inherit') {
            return self::forPageTitle((string) $section->getAttribute('title'));
        }

        return self::presentation(
            $mode === 'show',
            $section->getAttribute('content_heading_alignment'),
            $section->getAttribute('content_heading_divider'),
            self::text($section),
        );
    }

    /** @return array{enabled:bool, alignment:string, divider:string, text:string} */
    public static function forPageTitle(string $title): array
    {
        $general = PublicContentSetting::general();

        return self::presentation(
            (bool) $general->getAttribute('page_heading_enabled'),
            $general->getAttribute('page_heading_alignment'),
            $general->getAttribute('page_heading_divider'),
            $title,
        );
    }

    /** @return array{enabled:bool, alignment:string, divider:string, text:string} */
    private static function presentation(bool $enabled, mixed $alignment, mixed $divider, string $text): array
    {
        return [
            'enabled' => $enabled,
            'alignment' => is_string($alignment) && array_key_exists($alignment, self::ALIGNMENTS) ? $alignment : 'left',
            'divider' => is_string($divider) && array_key_exists($divider, self::DIVIDERS) ? $divider : 'none',
            'text' => $text,
        ];
    }

    /** @return array<string, mixed> */
    public static function formState(SiteSection $section): array
    {
        return [
            // The editor toggle is a local override, not effective visibility.
            'content_heading_enabled' => self::mode($section) === 'show',
            'content_heading_mode' => self::mode($section),
            'content_heading_override' => $section->getAttribute('content_heading_override'),
            'content_heading_alignment' => $section->getAttribute('content_heading_alignment') ?: 'left',
            'content_heading_divider' => $section->getAttribute('content_heading_divider') ?: 'none',
        ];
    }

    /** @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    public static function validated(array $data): array
    {
        $override = $data['content_heading_override'] ?? null;
        if ($override !== null && ! is_string($override)) {
            throw ValidationException::withMessages(['content_heading_override' => 'Enter a valid heading.']);
        }
        $override = is_string($override) ? trim($override) : null;
        if ($override === '') {
            $override = null;
        }
        if ($override !== null && mb_strlen($override) > 160) {
            throw ValidationException::withMessages(['content_heading_override' => 'The heading must not exceed 160 characters.']);
        }
        $alignment = $data['content_heading_alignment'] ?? 'left';
        $divider = $data['content_heading_divider'] ?? 'none';
        if (! is_string($alignment) || ! array_key_exists($alignment, self::ALIGNMENTS)) {
            throw ValidationException::withMessages(['content_heading_alignment' => 'Choose a supported alignment.']);
        }
        if (! is_string($divider) || ! array_key_exists($divider, self::DIVIDERS)) {
            throw ValidationException::withMessages(['content_heading_divider' => 'Choose a supported divider.']);
        }

        $mode = $data['content_heading_mode'] ?? 'inherit';
        if (! is_string($mode) || ! array_key_exists($mode, self::MODES)) {
            throw ValidationException::withMessages([
                'content_heading_mode' => 'Choose whether this page inherits or overrides the heading.',
            ]);
        }

        return [
            'content_heading_mode' => $mode,
            // The persisted compatibility flag always matches the local mode,
            // never the globally resolved enabled state.
            'content_heading_enabled' => $mode === 'show',
            'content_heading_override' => $override,
            'content_heading_alignment' => $alignment,
            'content_heading_divider' => $divider,
        ];
    }

    public static function text(SiteSection $section): string
    {
        $override = trim((string) ($section->getAttribute('content_heading_override') ?? ''));

        return $override !== '' ? $override : (string) $section->getAttribute('title');
    }
}
