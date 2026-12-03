<?php

namespace App\Models;

use App\Domain\Content\CustomPageComponentPageService;
use App\Domain\Content\CustomPageEmbeddedContent;
use App\Domain\Content\DividerVariant;
use App\Domain\Content\LayoutColumnWidths;
use App\Domain\Content\SafeRichTextRenderer;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\SocialLinks;
use App\Domain\Media\MediaPreviewVariant;
use App\Domain\Media\MediaTypePolicy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

#[Fillable(['blocks', 'component_heading_enabled', 'component_heading_alignment', 'component_heading_divider'])]
#[Guarded(['id', 'site_section_id'])]
final class CustomPageSetting extends Model
{
    public const COMPONENT_TYPES = [
        'image',
        'video',
        'text',
        'layout',
        'empty_space',
        'gallery',
        'hero_artworks',
        'exhibitions',
        'blog',
        'contact',
        'legal_disclaimer',
    ];

    /** Media kinds share the same canonical asset lifecycle. */
    public const MEDIA_COMPONENT_TYPES = ['image', 'video'];

    public const EMBEDDED_COMPONENT_TYPES = ['gallery', 'hero_artworks', 'exhibitions', 'blog'];

    public const DEFAULT_SPACE_HEIGHT = 80;

    public const DEFAULT_SPACE_UNIT = 'px';

    public const SPACE_HEIGHT_LIMITS = ['px' => 2000, 'vh' => 100];

    public const LAYOUT_GAPS = ['none', 'small', 'medium', 'large'];

    public const LAYOUT_COLUMN_LAYOUTS = ['equal', 'left-wide', 'right-wide'];

    public const LAYOUT_MODES = ['rows', 'columns'];

    public const IMAGE_ALIGNMENTS = ['left', 'center', 'right'];

    public const CONTACT_CHILD_TYPES = [
        'public_email',
        'social_links',
        'contact_form',
    ];

    public const DIVIDER_VARIANTS = DividerVariant::VALUES;

    public const DEFAULT_IMAGE_SCALE_PERCENT = 100;

    public const MIN_IMAGE_SCALE_PERCENT = 25;

    public const MAX_IMAGE_SCALE_PERCENT = 200;

    protected function casts(): array
    {
        return ['blocks' => 'array', 'component_heading_enabled' => 'boolean'];
    }

    protected static function booted(): void
    {
        self::saving(function (self $settings): void {
            $settings->setAttribute('blocks', $settings->normalizedBlocks());
            $settings->validateBlocks(requirePublicMedia: false);
        });
    }

    /** @return BelongsTo<SiteSection, $this> */
    public function siteSection(): BelongsTo
    {
        return $this->belongsTo(SiteSection::class);
    }

    /** @return HasMany<CustomPageModule, $this> */
    public function modules(): HasMany
    {
        return $this->hasMany(CustomPageModule::class);
    }

    public function assertReadyForPublic(): void
    {
        $this->validateBlocks(requirePublicMedia: true);
    }

    /** Shared editorial validation for Custom Page and Home component sequences. */
    public function assertEditableComponents(): void
    {
        $this->validateBlocks(requirePublicMedia: false);
    }

    /** Per-Custom-Page defaults, independent from Page Heading in General. */
    public function componentHeadingDefault(): bool
    {
        return (bool) $this->getAttribute('component_heading_enabled');
    }

    public function componentHeadingAlignment(): string
    {
        $value = $this->getAttribute('component_heading_alignment');

        return is_string($value) && in_array($value, ['left', 'center', 'right'], true)
            ? $value : 'left';
    }

    public function componentHeadingDivider(): string
    {
        $value = $this->getAttribute('component_heading_divider');

        return is_string($value) && in_array($value, ['none', ...self::DIVIDER_VARIANTS], true)
            ? $value : 'none';
    }

    /** Per-component heading style inherits its Custom Page defaults until
     * an explicit block-level override exists.
     *
     * @param  array<string,mixed>  $block
     */
    public function componentHeadingAlignmentFor(array $block): string
    {
        // Inherited components must not retain an old partial style override.
        if ($this->componentHeadingOverride($block) !== true) {
            return $this->componentHeadingAlignment();
        }

        $value = $block['heading_alignment'] ?? null;

        return is_string($value) && array_key_exists($value, SitePageHeading::ALIGNMENTS)
            ? $value : $this->componentHeadingAlignment();
    }

    /** @param array<string,mixed> $block */
    public function componentHeadingDividerFor(array $block): string
    {
        if ($this->componentHeadingOverride($block) !== true) {
            return $this->componentHeadingDivider();
        }

        $value = $block['heading_divider'] ?? null;

        return is_string($value) && array_key_exists($value, SitePageHeading::DIVIDERS)
            ? $value : $this->componentHeadingDivider();
    }

    /** Legacy mode values are read once and normalized to the existing
     * nullable heading_enabled override. No new heading mode is authored.
     */
    public function componentHeadingOverride(array $block): ?bool
    {
        return match ($block['heading_mode'] ?? null) {
            'inherit' => null,
            'show' => true,
            'hide' => false,
            default => array_key_exists('heading_enabled', $block)
                ? (bool) $block['heading_enabled']
                : ((($block['type'] ?? null) === 'contact' || filled($block['title'] ?? null)) ? true : null),
        };
    }

    public function componentHeadingVisible(array $block): bool
    {
        return ($block['type'] ?? null) !== 'empty_space'
            && ($this->componentHeadingOverride($block) ?? $this->componentHeadingDefault());
    }

    public function componentHeadingText(array $block): string
    {
        $name = trim((string) ($block['name'] ?? ''));
        if ($name === '') {
            // Read-only compatibility until the next canonical save moves this
            // historic title into the existing Name field.
            $name = trim((string) ($block['title'] ?? ''));
        }
        if ($name !== '') {
            return $name;
        }

        return match ($block['type'] ?? null) {
            'text' => 'Rich Text',
            'hero_artworks' => 'Hero Artworks',
            'legal_disclaimer' => 'Legal Disclaimer',
            default => ucwords(str_replace('_', ' ', (string) ($block['type'] ?? 'Component'))),
        };
    }

    /** @return list<array<string, mixed>> */
    public function components(): array
    {
        $blocks = $this->getAttribute('blocks');

        return is_array($blocks) && array_is_list($blocks) ? $blocks : [];
    }

    /** @return list<int> The existing component document owns embedded page identities. */
    public function componentPageIds(): array
    {
        $ids = [];
        foreach ($this->components() as $block) {
            if (in_array($block['type'] ?? null, self::EMBEDDED_COMPONENT_TYPES, true)
                && is_numeric($block['page_id'] ?? null)) {
                $ids[] = (int) $block['page_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Existing broken references may be retained or unpublished for cleanup.
     * Never create a new broken reference or turn a hidden one back on.
     *
     * @param  array<string,mixed>  $block
     */
    public function canRetainUnavailableComponent(array $block): bool
    {
        $id = $block['id'] ?? null;
        if (! $this->exists || ! is_string($id)) {
            return false;
        }
        $original = $this->getOriginal('blocks');
        foreach (is_array($original) ? $original : [] as $previous) {
            if (is_array($previous)
                && ($previous['id'] ?? null) === $id
                && ($previous['type'] ?? null) === ($block['type'] ?? null)
                && ($previous['page_id'] ?? null) === ($block['page_id'] ?? null)
                && ($previous['module_id'] ?? null) === ($block['module_id'] ?? null)) {
                return ! self::componentPublished($block) || self::componentPublished($previous);
            }
        }

        return false;
    }

    /** Resolve a persistent component identity in the current ordered document. */
    public function componentIndex(string $id): ?int
    {
        foreach ($this->components() as $index => $block) {
            if (($block['id'] ?? null) === $id) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Project stored content into layout areas without duplicating data ownership.
     * Each projected block retains its root index for the existing Preview anchors.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return list<array<string, mixed>>
     */
    public static function layoutProjection(array $blocks): array
    {
        $areas = [];
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) !== 'layout') {
                continue;
            }
            foreach ($block['areas'] ?? [] as $area) {
                if (is_array($area) && is_string($area['id'] ?? null)) {
                    // Nested Blade includes may receive an already-projected
                    // Layout. Preserve its descendants instead of replacing
                    // those assigned blocks with an empty cell.
                    $areas[$area['id']] = is_array($area['blocks'] ?? null)
                        ? $area['blocks']
                        : [];
                }
            }
        }

        $roots = [];
        foreach ($blocks as $index => $block) {
            $block['_root_index'] ??= $index;
            $areaId = $block['layout_area_id'] ?? null;
            if (is_string($areaId) && array_key_exists($areaId, $areas)) {
                $areas[$areaId][] = $block;
            } else {
                $roots[] = $block;
            }
        }

        $expand = static function (array $block) use (&$expand, $areas): array {
            if (($block['type'] ?? null) !== 'layout') {
                return $block;
            }
            $block['areas'] = array_map(static fn (array $area): array => [
                ...$area,
                'blocks' => array_map($expand, $areas[$area['id']] ?? []),
            ], $block['areas']);

            return $block;
        };

        return array_map($expand, $roots);
    }

    /**
     * Author new layout areas in the existing component document. Resizing
     * reuses every surviving stable cell ID; deleting a referenced cell is
     * rejected by document validation.
     *
     * @param  array<string, mixed>|null  $existing
     * @return array<string, mixed>
     */
    public static function layoutBlock(bool $published, int $columns = 2, int $rows = 1, string $gap = 'medium', ?array $existing = null, string $columnLayout = 'equal', string $layoutMode = 'rows', ?array $columnWidths = null, ?string $name = null): array
    {
        if ($columns < 1 || $columns > 4 || $rows < 1 || $rows > 12
            || ! in_array($gap, self::LAYOUT_GAPS, true)
            || ! in_array($columnLayout, self::LAYOUT_COLUMN_LAYOUTS, true)
            || ! in_array($layoutMode, self::LAYOUT_MODES, true)
            || ($layoutMode === 'columns' && $rows !== 1)) {
            throw ValidationException::withMessages(['columns' => 'Choose one to four columns and one to twelve rows.']);
        }

        $widths = $columnWidths === null
            ? ($existing !== null && (int) ($existing['columns'] ?? 0) === $columns
                ? LayoutColumnWidths::forBlock($existing)
                : LayoutColumnWidths::forBlock(['columns' => $columns, 'column_layout' => $columnLayout]))
            : LayoutColumnWidths::validated($columnWidths, $columns);
        $label = trim($name ?? (string) ($existing['name'] ?? ''));
        if (mb_strlen($label) > 160) {
            throw ValidationException::withMessages(['name' => 'Layout name must not exceed 160 characters.']);
        }

        $count = $columns * $rows;
        $areas = array_slice(is_array($existing['areas'] ?? null) ? $existing['areas'] : [], 0, $count);
        while (count($areas) < $count) {
            $areas[] = ['id' => (string) Str::uuid(), 'border' => 'none'];
        }

        return [
            'type' => 'layout',
            'published' => $published,
            'id' => $existing['id'] ?? (string) Str::uuid(),
            'columns' => $columns,
            'layout_mode' => $layoutMode,
            'rows' => $rows,
            'gap' => $gap,
            'column_layout' => $columns === 2 ? $columnLayout : 'equal',
            'column_widths' => $widths,
            // An empty string explicitly clears a previously named Layout.
            'name' => $label,
            'areas' => $areas,
        ];
    }

    /** Names are editor labels. Existing unnamed Layouts keep an unambiguous numbered fallback. */
    public static function layoutLabel(array $layout, array $blocks): string
    {
        $name = trim((string) ($layout['name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        $number = 0;
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) !== 'layout') {
                continue;
            }
            $number++;
            if (($block['id'] ?? null) === ($layout['id'] ?? null)) {
                return 'Layout '.$number;
            }
        }

        return 'Layout';
    }

    /** A missing or malformed historical value must never break public layout. */
    public static function imageScalePercent(array $block): int
    {
        $value = $block['image_scale_percent'] ?? self::DEFAULT_IMAGE_SCALE_PERCENT;

        return is_int($value) && $value >= self::MIN_IMAGE_SCALE_PERCENT && $value <= self::MAX_IMAGE_SCALE_PERCENT
            ? $value
            : self::DEFAULT_IMAGE_SCALE_PERCENT;
    }

    /** Historical images default to left without storing a redundant value. */
    public static function imageAlignment(array $block): string
    {
        $alignment = $block['image_alignment'] ?? 'left';

        return is_string($alignment) && in_array($alignment, self::IMAGE_ALIGNMENTS, true) ? $alignment : 'left';
    }

    public static function videoControls(array $block): bool
    {
        return ($block['video_controls_enabled'] ?? true) !== false;
    }

    /** @return array{height:int,unit:string} */
    public static function emptySpaceDimensions(array $block): array
    {
        $unit = array_key_exists('unit', $block) ? $block['unit'] : self::DEFAULT_SPACE_UNIT;
        if (! is_string($unit) || ! array_key_exists($unit, self::SPACE_HEIGHT_LIMITS)) {
            throw ValidationException::withMessages(['unit' => 'Choose px or vh.']);
        }

        $raw = array_key_exists('height', $block) ? $block['height'] : self::DEFAULT_SPACE_HEIGHT;
        // Filament numeric fields dehydrate to floats, including whole numbers.
        // Accept an integral finite float only within range before casting.
        $maximum = self::SPACE_HEIGHT_LIMITS[$unit];
        if (is_float($raw) && is_finite($raw) && floor($raw) === $raw
            && $raw >= 1 && $raw <= $maximum) {
            $raw = (int) $raw;
        }
        $height = is_int($raw) || is_string($raw)
            ? filter_var($raw, FILTER_VALIDATE_INT, ['options' => [
                'min_range' => 1,
                'max_range' => $maximum,
            ]]) : false;
        if ($height === false) {
            throw ValidationException::withMessages(['height' => self::emptySpaceHeightMessage($unit)]);
        }

        return ['height' => $height, 'unit' => $unit];
    }

    public static function emptySpaceHeightMessage(string $unit): string
    {
        $unit = array_key_exists($unit, self::SPACE_HEIGHT_LIMITS) ? $unit : self::DEFAULT_SPACE_UNIT;

        return 'Height must be a whole number from 1 to '.self::SPACE_HEIGHT_LIMITS[$unit].' '.$unit.'.';
    }

    public static function componentPublished(array $block): bool
    {
        return ($block['published'] ?? true) === true;
    }

    /**
     * Published components use the same presentation rule in Preview and LIVE.
     * Only the protected Stage editor may expose its unsaved target and an
     * enclosing Layout, without changing stored publication state.
     *
     * @param  array<string,mixed>  $block  Projected component
     */
    public static function componentVisibleInPresentation(array $block, ?int $editorDraftIndex = null): bool
    {
        if (self::componentPublished($block)) {
            return true;
        }

        return $editorDraftIndex !== null && self::containsEditorDraft($block, $editorDraftIndex);
    }

    /**
     * Traverse the same projected visibility boundary as the public renderer.
     * An unpublished Layout suppresses its entire subtree unless the protected
     * Stage is explicitly presenting the selected draft.
     *
     * @param  list<array<string,mixed>>  $blocks
     * @return \Generator<int,array<string,mixed>>
     */
    public static function visibleComponents(array $blocks, ?int $editorDraftIndex = null): \Generator
    {
        yield from self::visibleProjectedComponents(self::layoutProjection($blocks), $editorDraftIndex);
    }

    /**
     * @param  list<array<string,mixed>>  $nodes
     * @return \Generator<int,array<string,mixed>>
     */
    private static function visibleProjectedComponents(array $nodes, ?int $editorDraftIndex): \Generator
    {
        foreach ($nodes as $node) {
            if (! self::componentVisibleInPresentation($node, $editorDraftIndex)) {
                continue;
            }
            yield $node;
            if (($node['type'] ?? null) === 'layout') {
                foreach ($node['areas'] ?? [] as $area) {
                    yield from self::visibleProjectedComponents($area['blocks'] ?? [], $editorDraftIndex);
                }
            }
        }
    }

    /** @param array<string,mixed> $block */
    private static function containsEditorDraft(array $block, int $index): bool
    {
        if (($block['_root_index'] ?? null) === $index) {
            return true;
        }

        if (($block['type'] ?? null) !== 'layout') {
            return false;
        }

        foreach ($block['areas'] ?? [] as $area) {
            if (! is_array($area)) {
                continue;
            }

            foreach ($area['blocks'] ?? [] as $child) {
                if (is_array($child) && self::containsEditorDraft($child, $index)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * A Layout cannot be removed while it still owns page components.
     * Supply the remaining component sequence for an exact deletion check.
     *
     * @param  list<mixed>  $remaining
     */
    public static function canDeleteComponent(array $component, array $remaining = []): bool
    {
        if (self::componentPublished($component)) {
            return false;
        }
        if (($component['type'] ?? null) !== 'layout') {
            return true;
        }

        $areaIds = array_column($component['areas'] ?? [], 'id');
        foreach ($remaining as $other) {
            if (is_array($other) && in_array($other['layout_area_id'] ?? null, $areaIds, true)) {
                return false;
            }
        }

        return true;
    }

    /** Reused by Home and Custom Page mutation owners, including bulk actions. */
    public static function assertComponentDeletable(array $component, array $remaining = []): void
    {
        if (self::componentPublished($component)) {
            throw ValidationException::withMessages(['component' => 'Unpublish the component before deleting it.']);
        }
        if (! self::canDeleteComponent($component, $remaining)) {
            throw ValidationException::withMessages([
                'component' => 'Move or delete the components inside this Layout before deleting the Layout.',
            ]);
        }
    }

    public static function contactChildPublished(array $child): bool
    {
        return ($child['published'] ?? true) === true;
    }

    /** @param array<string, mixed> $block
     * @return list<array<string, mixed>>
     */
    public function contactChildren(array $block): array
    {
        return $this->normalizeContactChildren($block);
    }

    /** @return list<array<string, mixed>> */
    public function normalizedBlocks(): array
    {
        $blocks = $this->getAttribute('blocks');
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            return [];
        }

        $normalized = [];
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = $block['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::COMPONENT_TYPES, true)) {
                $normalized[] = ['type' => $type];

                continue;
            }

            if (in_array($type, self::EMBEDDED_COMPONENT_TYPES, true)
                && $this->canRetainUnavailableComponent($block)
                && app(CustomPageComponentPageService::class)->resolve($this, $block, required: false) === null) {
                // Keep the complete historical payload intact until the
                // editor explicitly removes it. No implicit migration or
                // loss of the old source/module identifiers.
                $normalized[] = $block;

                continue;
            }

            if (in_array($type, self::EMBEDDED_COMPONENT_TYPES, true)
                && isset($block['module_id']) && ! isset($block['page_id'])) {
                throw ValidationException::withMessages([
                    'blocks' => 'An older local module must be moved to a real child Page before editing.',
                ]);
            }

            $published = self::componentPublished($block);
            $canonical = match ($type) {
                'image', 'video' => [
                    'type' => $type,
                    'published' => $published,
                    'media_asset_id' => is_numeric($block['media_asset_id'] ?? null) ? (int) $block['media_asset_id'] : null,
                    'image_decorative' => (bool) ($block['image_decorative'] ?? false),
                    ...($this->validatedImageAlignment($block) !== 'left' ? ['image_alignment' => $this->validatedImageAlignment($block)] : []),
                    ...($type === 'video' && ! self::videoControls($block) ? ['video_controls_enabled' => false] : []),
                    ...$this->normalizedImageScale($block),
                ],
                'layout' => [
                    'type' => 'layout',
                    'published' => $published,
                    'id' => $block['id'] ?? null,
                    'columns' => $block['columns'] ?? 2,
                    'layout_mode' => $block['layout_mode'] ?? 'rows',
                    'rows' => $block['rows'] ?? 1,
                    'gap' => $block['gap'] ?? 'medium',
                    'column_layout' => $block['column_layout'] ?? 'equal',
                    ...(array_key_exists('column_widths', $block) ? ['column_widths' => $block['column_widths']] : []),
                    ...($this->nullableTrimmedString($block['name'] ?? null) !== null
                        ? ['name' => $this->nullableTrimmedString($block['name'] ?? null)] : []),
                    'areas' => $this->normalizedLayoutAreas($block),
                ],
                'gallery' => [
                    'type' => 'gallery',
                    'published' => $published,
                    'page_id' => is_numeric($block['page_id'] ?? null) ? (int) $block['page_id'] : null,
                ],
                'hero_artworks', 'exhibitions', 'blog' => [
                    'type' => $type,
                    'published' => $published,
                    'page_id' => is_numeric($block['page_id'] ?? null) ? (int) $block['page_id'] : null,
                ],
                'text' => [
                    'type' => 'text',
                    'published' => $published,
                    ...($this->componentHeadingOverride($block) !== null
                        ? ['heading_enabled' => $this->componentHeadingOverride($block)] : []),
                    'body' => $block['body'] ?? null,
                ],
                'contact' => [
                    'type' => 'contact',
                    'published' => $published,
                    ...($this->componentHeadingOverride($block) !== null
                        ? ['heading_enabled' => $this->componentHeadingOverride($block)] : []),
                    'children' => $this->normalizeContactChildren($block),
                ],
                'empty_space' => ['type' => 'empty_space', 'published' => $published, ...self::emptySpaceDimensions($block)],
                'legal_disclaimer' => ['type' => 'legal_disclaimer', 'published' => $published],
            };
            if (! in_array($type, ['layout', 'legal_disclaimer', 'empty_space'], true)) {
                if (! in_array($type, ['text', 'contact'], true)
                    && $this->componentHeadingOverride($block) !== null) {
                    $canonical['heading_enabled'] = $this->componentHeadingOverride($block);
                }
                foreach (['heading_alignment', 'heading_divider'] as $field) {
                    if (array_key_exists($field, $block)) {
                        $canonical[$field] = $block[$field];
                    }
                }
            }
            if ($type !== 'layout') {
                $name = $this->nullableTrimmedString($block['name'] ?? null);
                if ($name === null) {
                    // Preserve historical titles when retiring the redundant
                    // Heading text control; future edits use Name exclusively.
                    $name = $this->nullableTrimmedString($block['title'] ?? null);
                }
                if ($name !== null) {
                    $canonical['name'] = $name;
                }
            }
            if (array_key_exists('layout_area_id', $block) && $block['layout_area_id'] !== null) {
                $canonical['layout_area_id'] = $block['layout_area_id'];
            }
            if (array_key_exists('layout_divider_before', $block) && $block['layout_divider_before'] !== null) {
                $canonical['layout_divider_before'] = $block['layout_divider_before'];
            }
            // Layouts already own a persistent identity. All other components
            // receive one on creation, never on a read or a reorder.
            $canonical['id'] = $block['id'] ?? ($type === 'layout' ? null : (string) Str::uuid());
            $normalized[] = $canonical;
        }

        return $normalized;
    }

    /** @return list<array<string, mixed>> */
    private function normalizedLayoutAreas(array $layout): array
    {
        $areas = $layout['areas'] ?? [];
        if (! is_array($areas) || ! array_is_list($areas)) {
            throw ValidationException::withMessages(['blocks' => 'Layout areas must be an ordered list.']);
        }

        return array_map(static function (mixed $area): array {
            if (! is_array($area)) {
                throw ValidationException::withMessages(['blocks' => 'Layout cells must be structured data.']);
            }

            return ['id' => $area['id'] ?? null, 'border' => $area['border'] ?? 'none'];
        }, $areas);
    }

    private function validateLayoutComponent(array $block): void
    {
        $id = $block['id'] ?? null;
        $columns = $block['columns'] ?? null;
        $rows = $block['rows'] ?? null;
        $gap = $block['gap'] ?? null;
        $columnLayout = $block['column_layout'] ?? 'equal';
        $layoutMode = $block['layout_mode'] ?? 'rows';
        if (array_key_exists('column_widths', $block)) {
            LayoutColumnWidths::validated($block['column_widths'], (int) $columns);
        }
        if (isset($block['name'])
            && (! is_string($block['name']) || mb_strlen($block['name']) > 160)) {
            throw ValidationException::withMessages(['blocks' => 'Layout name is invalid.']);
        }
        if (! in_array($layoutMode, self::LAYOUT_MODES, true)
            || ($layoutMode === 'columns' && $rows !== 1)
            || ! in_array($columnLayout, self::LAYOUT_COLUMN_LAYOUTS, true)
            || ($columns !== 2 && $columnLayout !== 'equal')) {
            throw ValidationException::withMessages(['blocks' => 'Layout column proportions are invalid.']);
        }
        if (! is_string($id) || ! preg_match('/^[a-z0-9-]{8,64}$/i', $id)
            || ! is_int($columns) || $columns < 1 || $columns > 4
            || ! is_int($rows) || $rows < 1 || $rows > 12
            || ! in_array($gap, self::LAYOUT_GAPS, true)) {
            throw ValidationException::withMessages(['blocks' => 'Layout configuration is invalid.']);
        }

        $areas = $block['areas'] ?? null;
        if (! is_array($areas) || ! array_is_list($areas) || count($areas) !== $columns * $rows) {
            throw ValidationException::withMessages(['blocks' => 'Layout areas must match the number of columns and rows.']);
        }
        $seen = [];
        foreach ($areas as $area) {
            $areaId = is_array($area) ? ($area['id'] ?? null) : null;
            $border = is_array($area) ? ($area['border'] ?? null) : null;
            if (! is_string($areaId) || ! preg_match('/^[a-z0-9-]{8,64}$/i', $areaId)
                || isset($seen[$areaId])
                || ! in_array($border, ['none', ...self::DIVIDER_VARIANTS], true)) {
                throw ValidationException::withMessages(['blocks' => 'Layout area identity or border is invalid.']);
            }
            $seen[$areaId] = true;
        }
    }

    private function validatedImageAlignment(array $block): string
    {
        $alignment = $block['image_alignment'] ?? 'left';
        if (! is_string($alignment) || ! in_array($alignment, self::IMAGE_ALIGNMENTS, true)) {
            throw ValidationException::withMessages(['blocks' => 'Image alignment must be Left, Center or Right.']);
        }

        return $alignment;
    }

    /**
     * Keep the historical 100% size implicit so an unchanged legacy image
     * remains a no-op when its component editor is opened and submitted.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, int>
     */
    private function normalizedImageScale(array $block): array
    {
        if (! array_key_exists('image_scale_percent', $block)) {
            return [];
        }

        $scale = filter_var($block['image_scale_percent'], FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => self::MIN_IMAGE_SCALE_PERCENT,
                'max_range' => self::MAX_IMAGE_SCALE_PERCENT,
            ],
        ]);
        if ($scale === false) {
            throw ValidationException::withMessages(['blocks' => 'Image size must be a whole percentage between 25 and 200.']);
        }

        return $scale === self::DEFAULT_IMAGE_SCALE_PERCENT ? [] : ['image_scale_percent' => $scale];
    }

    private function validateBlocks(bool $requirePublicMedia): void
    {
        $blocks = $this->getAttribute('blocks');
        if (! is_array($blocks) || ! array_is_list($blocks)) {
            throw ValidationException::withMessages(['blocks' => 'Page components must be an ordered list.']);
        }

        $legalDisclaimerCount = 0;
        $layoutAreas = [];
        $layoutOwners = [];
        $layoutBlocks = [];
        // Existing published revisions may contain nested Layouts. Honor
        // their exact original parent until the editor explicitly flattens
        // them; never invent or change a nested Layout relationship.
        $legacyNestedParents = [];
        $original = $this->exists ? $this->getOriginal('blocks') : null;
        if (is_array($original)) {
            foreach ($original as $previous) {
                if (is_array($previous)
                    && ($previous['type'] ?? null) === 'layout'
                    && is_string($previous['id'] ?? null)
                    && is_string($previous['layout_area_id'] ?? null)) {
                    $legacyNestedParents[$previous['id']] = $previous['layout_area_id'];
                }
            }
        }
        foreach ($blocks as $layoutBlock) {
            if (! is_array($layoutBlock) || ($layoutBlock['type'] ?? null) !== 'layout') {
                continue;
            }
            $this->validateLayoutComponent($layoutBlock);
            if (($layoutBlock['layout_area_id'] ?? null) !== null
                && ($legacyNestedParents[$layoutBlock['id']] ?? null) !== $layoutBlock['layout_area_id']) {
                throw ValidationException::withMessages([
                    'blocks' => 'Layouts must be top-level components; only content can belong to a Layout area.',
                ]);
            }
            if (isset($layoutBlocks[$layoutBlock['id']])) {
                throw ValidationException::withMessages(['blocks' => 'Layout IDs must be unique across the page.']);
            }
            $layoutBlocks[$layoutBlock['id']] = $layoutBlock;
            foreach ($layoutBlock['areas'] as $area) {
                $areaId = $area['id'];
                if (isset($layoutAreas[$areaId])) {
                    throw ValidationException::withMessages(['blocks' => 'Layout area IDs must be unique.']);
                }
                $layoutAreas[$areaId] = true;
                $layoutOwners[$areaId] = $layoutBlock['id'];
            }
        }

        // Legacy parent chains must still be finite for the Public renderer.
        foreach ($layoutBlocks as $layoutId => $layoutBlock) {
            $seen = [$layoutId => true];
            $parent = $layoutBlock['layout_area_id'] ?? null;
            while (is_string($parent) && isset($layoutOwners[$parent])) {
                $ownerId = $layoutOwners[$parent];
                if (isset($seen[$ownerId])) {
                    throw ValidationException::withMessages([
                        'blocks' => 'A Layout cannot contain itself.',
                    ]);
                }
                $seen[$ownerId] = true;
                $parent = $layoutBlocks[$ownerId]['layout_area_id'] ?? null;
            }
        }

        // All newly authored Layouts remain top-level; content has one parent.
        $areaVisible = static function (string $areaId) use ($layoutOwners, $layoutBlocks): bool {
            $ownerId = $layoutOwners[$areaId] ?? null;
            while (is_string($ownerId) && isset($layoutBlocks[$ownerId])) {
                $layout = $layoutBlocks[$ownerId];
                if (! self::componentPublished($layout)) {
                    return false;
                }
                $parentId = $layout['layout_area_id'] ?? null;
                $ownerId = is_string($parentId) ? ($layoutOwners[$parentId] ?? null) : null;
            }

            return true;
        };

        $componentIds = [];
        foreach ($blocks as $blockIndex => $block) {
            if (! is_array($block)) {
                throw ValidationException::withMessages(['blocks' => 'Each page component must be structured data.']);
            }

            $type = $block['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::COMPONENT_TYPES, true)) {
                throw ValidationException::withMessages(['blocks' => 'A page component has an unsupported type.']);
            }
            $id = $block['id'] ?? null;
            if (! is_string($id) || ! preg_match('/^[a-z0-9-]{8,64}$/i', $id) || isset($componentIds[$id])) {
                throw ValidationException::withMessages([
                    'blocks' => 'Component identities must be valid and unique across the page.',
                ]);
            }
            $componentIds[$id] = true;
            if (! is_bool($block['published'] ?? true)) {
                throw ValidationException::withMessages(['blocks' => 'Component publication state must be boolean.']);
            }
            if (isset($block['name'])
                && (! is_string($block['name']) || mb_strlen($block['name']) > 160)) {
                throw ValidationException::withMessages(['blocks' => 'Component name must not exceed 160 characters.']);
            }

            $areaId = $block['layout_area_id'] ?? null;
            if ($areaId !== null && (! is_string($areaId) || ! isset($layoutAreas[$areaId]))) {
                throw ValidationException::withMessages(['blocks' => 'Choose a valid Layout area for this component.']);
            }
            $divider = $block['layout_divider_before'] ?? 'none';
            if (! is_string($divider) || ! in_array($divider, ['none', ...self::DIVIDER_VARIANTS], true)) {
                throw ValidationException::withMessages(['blocks' => 'Choose a supported layout separator.']);
            }

            if (! in_array($type, ['layout', 'legal_disclaimer', 'empty_space'], true)) {
                $alignment = $block['heading_alignment'] ?? null;
                if ($alignment !== null && (! is_string($alignment)
                    || ! array_key_exists($alignment, SitePageHeading::ALIGNMENTS))) {
                    throw ValidationException::withMessages([
                        'blocks' => 'Choose a supported component heading alignment.',
                    ]);
                }
                $headingDivider = $block['heading_divider'] ?? null;
                if ($headingDivider !== null && (! is_string($headingDivider)
                    || ! array_key_exists($headingDivider, SitePageHeading::DIVIDERS))) {
                    throw ValidationException::withMessages([
                        'blocks' => 'Choose a supported component heading divider.',
                    ]);
                }
            }

            $public = $requirePublicMedia && self::componentPublished($block)
                && ($areaId === null || $areaVisible($areaId));

            if ($type === 'layout') {
                continue;
            }
            if (in_array($type, self::EMBEDDED_COMPONENT_TYPES, true)) {
                app(CustomPageEmbeddedContent::class)->assertValid($block, $public, $this);

                continue;
            }
            if (in_array($type, self::MEDIA_COMPONENT_TYPES, true)) {
                if (array_key_exists('children', $block)) {
                    throw ValidationException::withMessages(['blocks' => 'Move older media children into Layout areas before editing this page.']);
                }
                $this->validateMediaComponent($block, $public);
            }
            if (! in_array($type, ['layout', 'legal_disclaimer', 'empty_space'], true)
                && array_key_exists('heading_enabled', $block)
                && ! is_bool($block['heading_enabled'])) {
                throw ValidationException::withMessages(['blocks' => 'Heading visibility must be enabled or disabled.']);
            }
            if ($type === 'empty_space') {
                self::emptySpaceDimensions($block);
            }
            if ($type === 'text') {
                $this->validateRichText($block['body'] ?? null, 'blocks.'.$blockIndex.'.body', $public);
            }
            if ($type === 'contact') {
                $this->validateContactComponent($block);
            }
            if ($type === 'legal_disclaimer') {
                $legalDisclaimerCount++;
                if ($legalDisclaimerCount > 1) {
                    throw ValidationException::withMessages(['blocks' => 'A page can contain at most one Legal Disclaimer component.']);
                }
            }
        }
    }

    /** @param array<string, mixed> $block */
    private function validateMediaComponent(array $block, bool $requirePublicMedia): void
    {
        $this->validatedImageAlignment($block);
        if (array_key_exists('video_controls_enabled', $block) && ! is_bool($block['video_controls_enabled'])) {
            throw ValidationException::withMessages(['blocks' => 'Video playback controls must be enabled or disabled.']);
        }
        $scale = $block['image_scale_percent'] ?? self::DEFAULT_IMAGE_SCALE_PERCENT;
        if (! is_int($scale) || $scale < self::MIN_IMAGE_SCALE_PERCENT || $scale > self::MAX_IMAGE_SCALE_PERCENT) {
            throw ValidationException::withMessages(['blocks' => 'Image size must be a whole percentage between 25 and 200.']);
        }

        $mediaId = $block['media_asset_id'] ?? null;
        if ($mediaId === null) {
            if ($requirePublicMedia) {
                throw ValidationException::withMessages(['blocks' => 'Published media components must reference an image or video from Storage.']);
            }

            return;
        }

        if (filter_var($mediaId, FILTER_VALIDATE_INT) === false) {
            throw ValidationException::withMessages(['blocks' => 'Media components must reference an image or video from Storage.']);
        }

        /** @var MediaAsset|null $asset */
        $asset = MediaAsset::query()->find((int) $mediaId);
        $type = $block['type'] ?? null;
        $mimeType = $asset instanceof MediaAsset ? (string) $asset->getAttribute('mime_type') : '';
        if (! $asset instanceof MediaAsset
            || ($type === 'image' && ! MediaTypePolicy::isImage($mimeType))
            || ($type === 'video' && ! MediaTypePolicy::isVideo($mimeType))) {
            throw ValidationException::withMessages(['blocks' => 'Choose a Storage asset matching the component media type.']);
        }
        if (! is_bool($block['image_decorative'] ?? false)) {
            throw ValidationException::withMessages(['blocks' => 'Image presentation settings must be boolean.']);
        }
        if (! $requirePublicMedia) {
            return;
        }

        $decorative = (bool) ($block['image_decorative'] ?? false);
        $alt = $asset->getAttribute('alt_text');
        if ((string) $asset->getAttribute('state') !== 'available') {
            throw ValidationException::withMessages(['blocks' => 'Published custom-page media must be available.']);
        }
        if (! $decorative && (! is_string($alt) || trim($alt) === '')) {
            throw ValidationException::withMessages(['blocks' => 'Published non-decorative media must have canonical ALT text in Storage.']);
        }
        if (MediaTypePolicy::isImage((string) $asset->getAttribute('mime_type'))
            && MediaPreviewVariant::imageThumbnail($asset) === null) {
            throw ValidationException::withMessages(['blocks' => 'Published Custom Page images require one available public thumbnail.']);
        }
    }

    /** @param array<string, mixed> $block */
    private function validateContactComponent(array $block): void
    {
        $children = $this->normalizeContactChildren($block);
        $seen = [];
        foreach ($children as $child) {
            $type = $child['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::CONTACT_CHILD_TYPES, true)) {
                throw ValidationException::withMessages(['blocks' => 'Contact contains an unsupported child component.']);
            }
            if (isset($seen[$type])) {
                throw ValidationException::withMessages(['blocks' => 'Each Contact child component can only be used once.']);
            }
            $seen[$type] = true;
            if (! is_bool($child['published'] ?? true)) {
                throw ValidationException::withMessages(['blocks' => 'Contact child publication state must be boolean.']);
            }
            if ($type === 'social_links') {
                $platforms = $child['social_platforms'] ?? [];
                if (! is_array($platforms) || ! array_is_list($platforms)) {
                    throw ValidationException::withMessages(['blocks' => 'Contact social links must be an ordered selection.']);
                }
                foreach ($platforms as $platform) {
                    if (! is_string($platform) || ! SocialLinks::supports($platform)) {
                        throw ValidationException::withMessages(['blocks' => 'A Contact component references an unsupported social platform.']);
                    }
                }
            }
        }
    }

    /** @param array<string, mixed> $block
     * @return list<array<string, mixed>>
     */
    private function normalizeContactChildren(array $block): array
    {
        $children = $block['children'] ?? null;
        if (! is_array($children) || ! array_is_list($children)) {
            return [];
        }

        $normalized = [];
        $seen = [];
        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }
            $type = $child['type'] ?? null;
            if (! is_string($type) || ! in_array($type, self::CONTACT_CHILD_TYPES, true) || isset($seen[$type])) {
                continue;
            }
            $seen[$type] = true;
            $published = self::contactChildPublished($child);
            $normalized[] = match ($type) {
                'public_email' => ['type' => 'public_email', 'published' => $published],
                'social_links' => [
                    'type' => 'social_links',
                    'published' => $published,
                    'social_platforms' => array_values(array_unique(array_filter(
                        is_array($child['social_platforms'] ?? null) ? $child['social_platforms'] : [],
                        static fn (mixed $platform): bool => is_string($platform),
                    ))),
                ],
                'contact_form' => [
                    'type' => 'contact_form',
                    'published' => $published,
                ],
            };
        }

        return $normalized;
    }

    private function nullableTrimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function validateRichText(mixed $value, string $field, bool $requirePublicMedia): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (! is_string($value)) {
            throw ValidationException::withMessages([$field => 'Component rich text must be text.']);
        }

        app(SafeRichTextRenderer::class)->assertValid($value, allowEmbeddedMedia: true, requirePublicMedia: $requirePublicMedia);
    }
}
