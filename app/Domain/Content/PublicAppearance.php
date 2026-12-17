<?php

namespace App\Domain\Content;

use App\Models\PublicContentSetting;
use Illuminate\Validation\ValidationException;
use LogicException;

final class PublicAppearance
{
    public const SCROLLBAR_WIDTHS = [
        'xthin' => 'Extra thin',
        'thin' => 'Thin',
        'auto' => 'Normal',
        'medium' => 'Medium wide',
        'wide' => 'Wide',
    ];

    public const SCROLLBAR_COLOR_MODES = ['system' => 'System default', 'custom' => 'Custom'];

    public const SCROLLBAR_DEFAULTS = [
        'scrollbar_enabled' => true,
        'scrollbar_width' => 'thin',
        'scrollbar_color_mode' => 'custom',
        'scrollbar_thumb_color' => '#686868',
        'scrollbar_track_color' => 'rgba(0, 0, 0, 0)',
        'scrollbar_show_arrows' => true,
    ];

    /** @param key-of<self::SCROLLBAR_DEFAULTS> $field */
    public static function normalizeScrollbarField(string $field, mixed $value): bool|string
    {
        $value ??= self::SCROLLBAR_DEFAULTS[$field];

        return match ($field) {
            'scrollbar_enabled', 'scrollbar_show_arrows' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
                ?? throw ValidationException::withMessages([$field => 'Choose On or Off.']),
            'scrollbar_width' => self::scrollbarChoice($field, $value, self::SCROLLBAR_WIDTHS),
            'scrollbar_color_mode' => self::scrollbarChoice($field, $value, self::SCROLLBAR_COLOR_MODES),
            'scrollbar_thumb_color' => self::normalizeColor($value, $field) ?? self::SCROLLBAR_DEFAULTS[$field],
            'scrollbar_track_color' => self::normalizeScrollbarTrackColor($value),
        };
    }

    private static function scrollbarChoice(string $field, mixed $value, array $choices): string
    {
        if (! is_string($value) || ! array_key_exists($value, $choices)) {
            throw ValidationException::withMessages([$field => 'Choose a supported scrollbar option.']);
        }

        return $value;
    }

    private static function normalizeScrollbarTrackColor(mixed $value): string
    {
        // The stored RGBA value is a single paint. Restrict every channel
        // before the value enters the nonce-authorized stylesheet.
        if (! is_string($value) || preg_match('/^rgba\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(0(?:\.\d{1,16})?|1(?:\.0{1,16})?|\.\d{1,16})\s*\)$/iD', trim($value), $parts) !== 1
            || max((int) $parts[1], (int) $parts[2], (int) $parts[3]) > 255) {
            throw ValidationException::withMessages(['scrollbar_track_color' => 'Choose a valid track color and opacity.']);
        }

        $alpha = str_starts_with($parts[4], '.') ? '0'.$parts[4] : $parts[4];
        if (str_contains($alpha, '.')) {
            $alpha = rtrim(rtrim($alpha, '0'), '.');
        }

        return sprintf('rgba(%d, %d, %d, %s)', $parts[1], $parts[2], $parts[3], $alpha);
    }

    /** @return array{hex: string, opacity: string} */
    public static function scrollbarTrackEditor(mixed $value): array
    {
        $rgba = self::normalizeScrollbarField('scrollbar_track_color', $value);
        [$red, $green, $blue, $alpha] = explode(', ', substr($rgba, 5, -1));
        [$whole, $fraction] = array_pad(explode('.', $alpha, 2), 2, '');
        $fraction = str_pad($fraction, 2, '0');
        $opacity = (string) ((int) $whole * 100 + (int) substr($fraction, 0, 2));
        $remainder = rtrim(substr($fraction, 2), '0');

        return [
            'hex' => sprintf('#%02X%02X%02X', $red, $green, $blue),
            'opacity' => $opacity.($remainder === '' ? '' : '.'.$remainder),
        ];
    }

    /** Recombine the ordinary Hex picker and opacity field into one stored paint. */
    public static function scrollbarTrackColorFromEditor(mixed $hex, mixed $opacity): string
    {
        $color = self::normalizeColor($hex, 'scrollbar_track_color');
        if ($color === null) {
            throw ValidationException::withMessages(['scrollbar_track_color' => 'Choose a track color.']);
        }

        // Decimal shifting preserves the existing alpha exactly; no rounding
        // when only the color is edited. The field displays percent, not RGBA.
        $percent = is_string($opacity) || is_int($opacity) || is_float($opacity) ? trim((string) $opacity) : '';
        if (preg_match('/^(\d{1,3})(?:\.(\d{1,14}))?$/D', $percent, $parts) !== 1
            || (int) $parts[1] > 100
            || ((int) $parts[1] === 100 && trim($parts[2] ?? '', '0') !== '')) {
            throw ValidationException::withMessages(['scrollbar_track_opacity' => 'Opacity must be between 0 and 100 percent.']);
        }

        $alpha = (int) $parts[1] === 100
            ? '1'
            : '0.'.str_pad((string) (int) $parts[1], 2, '0', STR_PAD_LEFT).($parts[2] ?? '');

        return self::normalizeScrollbarTrackColor(sprintf(
            'rgba(%d, %d, %d, %s)',
            hexdec(substr($color, 1, 2)),
            hexdec(substr($color, 3, 2)),
            hexdec(substr($color, 5, 2)),
            $alpha,
        ));
    }

    /** @return array{width: string, color: string, variant: string, thumb: string, track: string, arrows: bool} */
    public static function scrollbarCss(PublicContentSetting $settings): array
    {
        $values = [];
        foreach (self::SCROLLBAR_DEFAULTS as $field => $default) {
            $values[$field] = self::normalizeScrollbarField($field, $settings->getAttribute($field));
        }

        $enabled = $values['scrollbar_enabled'];
        $variant = $enabled ? match ($values['scrollbar_width']) {
            'xthin' => 'extra-thin',
            'thin' => 'thin',
            'auto' => 'normal',
            'medium' => 'medium-wide',
            'wide' => 'wide',
            default => throw new LogicException('Normalized scrollbar width is not supported.'),
        } : 'native';
        $custom = $values['scrollbar_color_mode'] === 'custom';

        return [
            'width' => ! $enabled ? 'none' : (in_array($values['scrollbar_width'], ['xthin', 'thin'], true) ? 'thin' : 'auto'),
            'color' => $custom ? $values['scrollbar_thumb_color'].' '.$values['scrollbar_track_color'] : 'auto',
            'variant' => $variant,
            'thumb' => $custom ? $values['scrollbar_thumb_color'] : 'GrayText',
            'track' => $custom ? $values['scrollbar_track_color'] : 'Canvas',
            'arrows' => $enabled && $values['scrollbar_show_arrows'],
        ];
    }

    public const MODE_DEFAULT = 'default';

    public const MODE_SOLID = 'solid';

    public const MODE_GRADIENT = 'gradient';

    public const MODE_RADIAL = 'radial';

    public const MODE_CONIC = 'conic';

    public const MODE_TRANSPARENT = 'transparent';

    private const DISABLED_MODE_PREFIX = 'off:';

    public const MAX_STOPS = 12;

    public const DEFAULT_REPEAT_SPAN = 120;

    public const DEFAULT_PAGE_COLOR = '#777777';

    public const DEFAULT_SURFACE_COLOR = '#FFFFFF';

    public const SURFACE_PREFIXES = ['background', 'menu_background', 'page_background', 'header_name', 'header_divider_paint'];

    public const DEFAULT_DIVIDER_COLOR = '#D8D5D2';

    // Title is a text paint rather than a panel background.
    public const DEFAULT_TITLE_GRADIENT_COLOR = '#E5E9E6';

    public const DEFAULT_GRADIENT_ANGLE = 180;

    public const HEADER_POSITIONS = ['inside' => 'Inside menu', 'above' => 'Above menu', 'below' => 'Below menu'];

    public const HEADER_CAPS = ['small-caps' => 'Small caps', 'normal' => 'Original case'];

    public const HEADER_ALIGNMENT = ['left' => 'Left', 'center' => 'Center', 'right' => 'Right'];

    /** Menu placement is independent of title position and alignment. */
    public const MENU_ALIGNMENTS = [
        'left' => 'Left',
        'center' => 'Center',
        'right' => 'Right',
    ];

    public static function menuAlignment(mixed $value): string
    {
        $value ??= 'right';
        if (! is_string($value) || ! array_key_exists($value, self::MENU_ALIGNMENTS)) {
            throw ValidationException::withMessages(['menu_alignment' => 'Choose Left, Center or Right.']);
        }

        return $value;
    }

    public static function headerAlignmentOptions(string $position): array
    {
        return $position === 'inside'
            ? ['left' => 'Left', 'right' => 'Right']
            : self::HEADER_ALIGNMENT;
    }

    public static function presentedHeaderAlignment(mixed $value, mixed $position): string
    {
        $alignment = self::headerAlignment($value);

        return self::headerPosition($position) === 'inside' && $alignment === 'center'
            ? 'left'
            : $alignment;
    }

    public const DEFAULT_HEADER_TEXT = 'Lars Möller';

    public const HEADER_TEXT_MAX_LENGTH = 100;

    public static function headerText(mixed $value): string
    {
        $value ??= self::DEFAULT_HEADER_TEXT;
        if (! is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > self::HEADER_TEXT_MAX_LENGTH) {
            throw ValidationException::withMessages(['header_name_text' => 'Enter a title of up to 100 characters.']);
        }

        return trim($value);
    }

    public static function headerAlignment(mixed $value, string $field = 'header_name_alignment'): string
    {
        $value ??= $field === 'header_name_mobile_alignment' ? 'center' : 'left';
        if (! is_string($value) || ! array_key_exists($value, self::HEADER_ALIGNMENT)) {
            throw ValidationException::withMessages([$field => 'Choose Left, Center or Right.']);
        }

        return $value;
    }

    public const FRAME_STYLES = [
        'plain' => 'Plain',
        'backing' => 'Backing',
    ];

    public static function frameStyle(mixed $value, bool $fromStorage = false): string
    {
        $value ??= 'plain';

        // Historical checkpoints remain immutable. Normalize former options
        // only when reading saved values, never for a new editor selection.
        if ($fromStorage) {
            $value = match ($value) {
                'layered', 'continuous' => 'backing',
                'contours' => 'plain',
                default => $value,
            };
        }

        if (! is_string($value) || ! array_key_exists($value, self::FRAME_STYLES)) {
            throw ValidationException::withMessages(['frame_style' => 'Choose Plain or Backing.']);
        }

        return $value;
    }

    /** Currently implemented public navigation presentation. */
    public const MENU_TYPES = [
        'cyclic_inline' => 'Cyclic inline',
    ];

    public static function menuType(mixed $value): string
    {
        $value ??= 'cyclic_inline';
        if (! is_string($value) || ! array_key_exists($value, self::MENU_TYPES)) {
            throw ValidationException::withMessages(['menu_type' => 'Choose a supported menu type.']);
        }

        return $value;
    }

    public const HEADER_DIVIDERS = [
        'fine' => 'No divider',
        'menu' => 'Content-width divider',
        'full' => 'Full-width divider',
        'separate' => 'Separate surfaces',
        'full_gap' => 'Full-width divider and separate surfaces',
    ];

    public static function headerDivider(mixed $value): string
    {
        $value ??= 'fine';
        if (! is_string($value) || ! array_key_exists($value, self::HEADER_DIVIDERS)) {
            throw ValidationException::withMessages(['header_divider_mode' => 'Choose a supported menu-to-page transition.']);
        }

        return $value;
    }

    public static function headerPosition(mixed $value): string
    {
        $value ??= 'inside';

        // Immutable publication checkpoints may still contain the retired
        // persisted value. Render it using the remaining Inside position.
        if ($value === 'outside') {
            return 'inside';
        }

        if (! is_string($value) || ! array_key_exists($value, self::HEADER_POSITIONS)) {
            throw ValidationException::withMessages(['header_name_position' => 'Choose a supported name position.']);
        }

        return $value;
    }

    public static function headerCaps(mixed $value): string
    {
        $value ??= 'small-caps';
        if (! is_string($value) || ! array_key_exists($value, self::HEADER_CAPS)) {
            throw ValidationException::withMessages(['header_name_caps' => 'Choose a supported letter style.']);
        }

        return $value;
    }

    public const DEFAULT_TITLE_SIZE = 25;

    public const DEFAULT_TITLE_MIN_SIZE = 18;

    public const MIN_RESPONSIVE_TITLE_SIZE = 12;

    public const MIN_TITLE_SIZE = 16;

    public const MAX_TITLE_SIZE = 64;

    public static function normalizeTitleSize(mixed $value): int
    {
        return self::normalizeDimension(
            $value,
            self::DEFAULT_TITLE_SIZE,
            self::MIN_TITLE_SIZE,
            self::MAX_TITLE_SIZE,
            'header_name_size',
            'Artist name size',
        );
    }

    public static function normalizeTitleMinSize(mixed $value): int
    {
        return self::normalizeDimension(
            $value,
            self::DEFAULT_TITLE_MIN_SIZE,
            self::MIN_RESPONSIVE_TITLE_SIZE,
            self::MAX_TITLE_SIZE,
            'header_name_min_size',
            'Minimum artist name size',
        );
    }

    public const DEFAULT_PAGE_WIDTH = 800;

    public const DEFAULT_CONTENT_PADDING = 75;

    public const MIN_PAGE_WIDTH = 560;

    public const MAX_PAGE_WIDTH = 1920;

    public const MIN_CONTENT_PADDING = 12;

    public const MAX_CONTENT_PADDING = 320;

    /** @return array<string, string> */
    public static function modeOptions(): array
    {
        return [
            self::MODE_DEFAULT => 'Default',
            self::MODE_SOLID => 'Solid color',
            self::MODE_GRADIENT => 'Linear gradient',
            self::MODE_RADIAL => 'Radial gradient',
            self::MODE_CONIC => 'Conic gradient',
        ];
    }

    public static function normalizeMode(mixed $value, string $field = 'background_mode'): ?string
    {
        if ($value === null || $value === '' || $value === self::MODE_DEFAULT) {
            return null;
        }

        if (! is_string($value) || ! in_array(self::editableMode($value), [self::MODE_SOLID, self::MODE_GRADIENT, self::MODE_RADIAL, self::MODE_CONIC, ...($field === 'page_background_mode' ? [self::MODE_TRANSPARENT] : [])], true)) {
            throw ValidationException::withMessages([
                $field => 'Choose Solid, Linear, Radial or Conic gradient.',
            ]);
        }

        return $value;
    }

    /**
     * The existing mode column owns both active and inactive paint variants.
     * Inactive variants retain the selected type and all color parameters.
     * Historical null modes remain untouched and keep their legacy meaning.
     */
    public static function isDisabledMode(?string $mode): bool
    {
        return $mode !== null && str_starts_with($mode, self::DISABLED_MODE_PREFIX);
    }

    public static function editableMode(?string $mode): string
    {
        return self::isDisabledMode($mode)
            ? substr($mode, strlen(self::DISABLED_MODE_PREFIX))
            : ($mode ?? self::MODE_SOLID);
    }

    public static function disabledMode(mixed $mode, string $field): string
    {
        return self::DISABLED_MODE_PREFIX.self::editableMode(self::normalizeMode($mode, $field));
    }

    public static function surfaceEnabled(PublicContentSetting $settings, string $surface): bool
    {
        $modeField = $surface.'_mode';
        $mode = self::normalizeMode($settings->getAttribute($modeField), $modeField);
        if ($mode !== null) {
            return ! self::isDisabledMode($mode);
        }

        // Legacy title and divider colors predate the optional paint mode.
        return in_array($surface, ['header_name', 'header_divider_paint'], true)
            && self::solidColorOverride($settings, $surface) !== null;
    }

    public static function solidColorOverride(PublicContentSetting $settings, string $surface): ?string
    {
        $modeField = $surface.'_mode';
        if (self::isDisabledMode(self::normalizeMode($settings->getAttribute($modeField), $modeField))) {
            return null;
        }

        $colorField = self::solidColorField($surface);

        return self::normalizeColor($settings->getAttribute($colorField), $colorField);
    }

    public static function normalizeColor(mixed $value, string $field): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Use a six-digit hexadecimal color.']);
        }

        $candidate = strtoupper(trim($value));
        if (! str_starts_with($candidate, '#')) {
            $candidate = '#'.$candidate;
        }

        if (preg_match('/^#[0-9A-F]{6}$/', $candidate) !== 1) {
            throw ValidationException::withMessages([$field => 'Use a six-digit hexadecimal color such as #777777.']);
        }

        return $candidate;
    }

    public static function normalizeAngle(mixed $value, string $field = 'background_gradient_angle'): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw ValidationException::withMessages([
                $field => 'Gradient angle must be a whole number from 0 to 360.',
            ]);
        }

        $angle = (int) $value;
        if ($angle < 0 || $angle > 360) {
            throw ValidationException::withMessages([
                $field => 'Gradient angle must be between 0 and 360 degrees.',
            ]);
        }

        return $angle;
    }

    public static function normalizePageWidth(mixed $value): int
    {
        return self::normalizeDimension(
            $value,
            self::DEFAULT_PAGE_WIDTH,
            self::MIN_PAGE_WIDTH,
            self::MAX_PAGE_WIDTH,
            'public_page_width',
            'Page width',
        );
    }

    public static function normalizeContentPadding(mixed $value): int
    {
        return self::normalizeDimension(
            $value,
            self::DEFAULT_CONTENT_PADDING,
            self::MIN_CONTENT_PADDING,
            self::MAX_CONTENT_PADDING,
            'public_content_padding',
            'Content padding',
        );
    }

    public static function backgroundCss(PublicContentSetting $settings): ?string
    {
        return self::surfaceCss($settings, 'background');
    }

    public static function titleGradientCss(PublicContentSetting $settings): ?string
    {
        $mode = self::normalizeMode($settings->getAttribute('header_name_mode'), 'header_name_mode');

        return self::isGradient($mode) ? self::surfaceCss($settings, 'header_name') : null;
    }

    public static function dividerGradientCss(PublicContentSetting $settings): ?string
    {
        $mode = self::normalizeMode($settings->getAttribute('header_divider_paint_mode'), 'header_divider_paint_mode');

        return self::isGradient($mode) ? self::surfaceCss($settings, 'header_divider_paint') : null;
    }

    // Keep the established Solid divider color in one authoritative column.
    public static function solidColorField(string $surface): string
    {
        return $surface === 'header_divider_paint' ? 'header_divider_color' : $surface.'_color';
    }

    /**
     * The same validated paint contract owns all global public surfaces.
     * Null preserves the existing CSS defaults. Future page overrides can
     * shadow the Page CSS custom property without modifying this record.
     */
    public static function isGradient(?string $mode): bool
    {
        return in_array($mode, [self::MODE_GRADIENT, self::MODE_RADIAL, self::MODE_CONIC], true);
    }

    /** @return list<array{color:string,position:int}> */
    public static function stops(PublicContentSetting $settings, string $surface): array
    {
        $current = $settings->getAttribute($surface.'_gradient_stops');
        if (is_array($current)) {
            return self::normalizeStops($current, $surface.'_gradient_stops');
        }

        $fallback = match ($surface) {
            'background' => self::DEFAULT_PAGE_COLOR,
            'header_name' => self::normalizeColor($settings->getAttribute('header_name_color'), 'header_name_color')
                ?? self::DEFAULT_TITLE_GRADIENT_COLOR,
            'header_divider_paint' => self::normalizeColor($settings->getAttribute('header_divider_color'), 'header_divider_color')
                ?? self::DEFAULT_DIVIDER_COLOR,
            default => self::DEFAULT_SURFACE_COLOR,
        };

        return [
            ['color' => self::normalizeColor($settings->getAttribute($surface.'_gradient_start'), $surface.'_gradient_start') ?? $fallback, 'position' => 0],
            ['color' => self::normalizeColor($settings->getAttribute($surface.'_gradient_end'), $surface.'_gradient_end') ?? $fallback, 'position' => 100],
        ];
    }

    /**
     * @return list<array{color:string,position:int}>|null
     */
    public static function normalizeStops(mixed $value, string $field): ?array
    {
        if ($value === null) {
            return null;
        }
        if (! is_array($value) || count($value) < 2 || count($value) > self::MAX_STOPS) {
            throw ValidationException::withMessages([$field => 'Choose between 2 and '.self::MAX_STOPS.' color stops.']);
        }

        $result = [];
        foreach (array_values($value) as $stop) {
            if (! is_array($stop) || ! array_key_exists('position', $stop)) {
                throw ValidationException::withMessages([$field => 'Each stop needs a color and position.']);
            }
            $color = self::normalizeColor($stop['color'] ?? null, $field);
            $position = filter_var($stop['position'], FILTER_VALIDATE_INT);
            if ($color === null || $position === false || $position < 0 || $position > 100) {
                throw ValidationException::withMessages([$field => 'Color stops require a color and a position between 0 and 100 percent.']);
            }
            $result[] = ['color' => $color, 'position' => $position];
        }

        // Position, rather than insertion order, defines the color sequence.
        // Stable order for identical positions preserves deliberate hard edges.
        usort($result, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return $result;
    }

    public static function normalizeRepeating(mixed $value, string $field): bool
    {
        if ($value === null || $value === '') {
            return false;
        }
        if (! in_array($value, [true, false, 0, 1, '0', '1'], true)) {
            throw ValidationException::withMessages([$field => 'Repeating must be enabled or disabled.']);
        }

        return (bool) $value;
    }

    public static function normalizeRepeatSpan(mixed $value, string $field): int
    {
        return self::normalizeInteger($value, 120, 16, 360, $field, 'Repeat span');
    }

    public static function normalizeCenter(mixed $value, string $field): int
    {
        return self::normalizeInteger($value, 50, 0, 100, $field, 'Center');
    }

    public static function normalizeShape(mixed $value, string $field): string
    {
        if ($value === null || $value === '') {
            return 'circle';
        }
        if (! is_string($value) || ! in_array($value, ['circle', 'ellipse'], true)) {
            throw ValidationException::withMessages([$field => 'Choose circle or ellipse.']);
        }

        return $value;
    }

    private static function normalizeInteger(mixed $value, int $default, int $min, int $max, string $field, string $label): int
    {
        if ($value === null || $value === '') {
            return $default;
        }
        $number = filter_var($value, FILTER_VALIDATE_INT);
        if ($number === false || $number < $min || $number > $max) {
            throw ValidationException::withMessages([$field => $label.' must be between '.$min.' and '.$max.'.']);
        }

        return $number;
    }

    public static function surfaceCss(PublicContentSetting $settings, string $surface): ?string
    {
        if (! in_array($surface, self::SURFACE_PREFIXES, true)) {
            throw new \InvalidArgumentException('Unsupported public appearance surface.');
        }

        $modeField = $surface.'_mode';
        $mode = self::normalizeMode($settings->getAttribute($modeField), $modeField);
        if ($mode === null || self::isDisabledMode($mode)) {
            return null;
        }

        $fallback = match ($surface) {
            'background' => self::DEFAULT_PAGE_COLOR,
            'header_name' => self::normalizeColor($settings->getAttribute('header_name_color'), 'header_name_color')
                ?? self::DEFAULT_TITLE_GRADIENT_COLOR,
            'header_divider_paint' => self::normalizeColor($settings->getAttribute('header_divider_color'), 'header_divider_color')
                ?? self::DEFAULT_DIVIDER_COLOR,
            default => self::DEFAULT_SURFACE_COLOR,
        };
        if ($mode === self::MODE_TRANSPARENT) {
            return 'transparent';
        }
        if ($mode === self::MODE_SOLID) {
            $colorField = self::solidColorField($surface);

            return self::normalizeColor($settings->getAttribute($colorField), $colorField) ?? $fallback;
        }

        $repeating = self::normalizeRepeating($settings->getAttribute($surface.'_gradient_repeating'), $surface.'_gradient_repeating');
        $span = self::normalizeRepeatSpan($settings->getAttribute($surface.'_gradient_repeat_span'), $surface.'_gradient_repeat_span');
        $angle = self::normalizeAngle($settings->getAttribute($surface.'_gradient_angle'), $surface.'_gradient_angle')
            ?? self::DEFAULT_GRADIENT_ANGLE;
        $centerX = self::normalizeCenter($settings->getAttribute($surface.'_gradient_center_x'), $surface.'_gradient_center_x');
        $centerY = self::normalizeCenter($settings->getAttribute($surface.'_gradient_center_y'), $surface.'_gradient_center_y');
        $shape = self::normalizeShape($settings->getAttribute($surface.'_gradient_shape'), $surface.'_gradient_shape');
        $stops = self::stops($settings, $surface);
        $parts = array_map(static function (array $stop) use ($repeating, $span, $mode): string {
            $position = $stop['position'];
            if ($repeating) {
                $value = ($position * $span) / 100;
                $unit = $mode === self::MODE_CONIC ? 'deg' : 'px';
                $point = rtrim(rtrim(sprintf('%.2f', $value), '0'), '.').$unit;
            } else {
                $point = $position.'%';
            }

            return $stop['color'].' '.$point;
        }, $stops);

        // Keep old two-color gradients byte-identical until a stop list is
        // edited, so existing publication checkpoints remain stable.
        if (! $repeating && $settings->getAttribute($surface.'_gradient_stops') === null) {
            $parts = array_column($stops, 'color');
        }

        $prefix = $repeating ? 'repeating-' : '';
        $css = match ($mode) {
            self::MODE_GRADIENT => $prefix.'linear-gradient('.$angle.'deg, '.implode(', ', $parts).')',
            self::MODE_RADIAL => $prefix.'radial-gradient('.$shape.' at '.$centerX.'% '.$centerY.'%, '.implode(', ', $parts).')',
            self::MODE_CONIC => $prefix.'conic-gradient(from '.$angle.'deg at '.$centerX.'% '.$centerY.'%, '.implode(', ', $parts).')',
            default => throw new LogicException('Unexpected gradient mode.'),
        };

        return $surface === 'background' ? $css.' fixed' : $css;
    }

    /** @return array{shell:string,art:string,padding:string,paddingRatio:string} */
    public static function layoutCss(PublicContentSetting $settings): array
    {
        $width = self::normalizePageWidth($settings->getAttribute('public_page_width'));
        $padding = min(self::normalizeContentPadding($settings->getAttribute('public_content_padding')), (int) floor(($width - 320) / 2));
        $artWidth = max(320, $width - (2 * $padding));

        return [
            'shell' => $width.'px',
            'art' => $artWidth.'px',
            'padding' => $padding.'px',
            // Unitless, locale-independent ratio of the normalized geometry.
            'paddingRatio' => sprintf('%.8F', $padding / $width),
        ];
    }

    private static function normalizeDimension(
        mixed $value,
        int $default,
        int $min,
        int $max,
        string $field,
        string $label,
    ): int {
        if ($value === null || $value === '') {
            return $default;
        }

        if (filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw ValidationException::withMessages([$field => $label.' must be a whole number.']);
        }

        $dimension = (int) $value;
        if ($dimension < $min || $dimension > $max) {
            throw ValidationException::withMessages([$field => sprintf('%s must be between %d and %d pixels.', $label, $min, $max)]);
        }

        return $dimension;
    }
}
