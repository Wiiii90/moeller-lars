<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Analytics\ArtistReportingService;
use App\Domain\Content\CustomPageComponentPageService;
use App\Domain\Content\GalleryHeroConfigurationService;
use App\Domain\Content\RegionalFormats;
use App\Domain\Content\SitePreviewContext;
use App\Filament\Support\SiteNodePresentation;
use App\Models\BlogPost;
use App\Models\CustomPageSetting;
use App\Models\Exhibition;
use App\Models\GalleryHeroSetting;
use App\Models\MediaAsset;
use App\Models\SiteSection;
use App\Routing\SiteNodeRoute;
use Filament\Forms\Components\RichEditor;
use Illuminate\Validation\ValidationException;

trait CustomPageWorkspaceProjectionState
{
    private function loadAnalyticsSnapshot(SiteSection $section): void
    {
        $path = app(SiteNodeRoute::class)->path($section);
        if (! is_string($path) || $path === '') {
            $this->analytics = [];

            return;
        }

        $this->analytics = app(ArtistReportingService::class)->customPage($path, '30d');
    }

    private function reloadWorkspace(bool $navigationChanged = false): void
    {
        $section = $this->section();
        $this->pageTitle = (string) ($section->getAttribute('title') ?: $section->getAttribute('navigation_label') ?: 'Custom Page');
        $this->publicUrl = (string) $section->getAttribute('state') === 'published'
            ? app(SiteNodeRoute::class)->url($section)
            : null;
        $this->previewUrl = (string) $section->getAttribute('state') === 'published'
            ? app(SitePreviewContext::class)->previewUrlFor($section) : null;

        $this->loadComponentProjection(contentChanged: true);
        if ($navigationChanged) {
            // Filament's native Sidebar component listens to the same event
            // used after Pages mutations, so child editors appear immediately.
            $this->dispatch('refresh-sidebar');
        }
    }

    public function toggleCustomPreviewAutoFocus(): void
    {
        $this->customPreviewAutoFocus = ! $this->customPreviewAutoFocus;
        if ($this->customPreviewAutoFocus) {
            $this->syncCustomPreviewFocus(forceRefresh: true);
        }
    }

    /** The New and Selected editor preview the unsaved current component. */
    public function customStagePreviewUrl(): ?string
    {
        $snapshot = session()->get('custom-page.stage.preview.'.$this->getId());
        if (is_array($snapshot)) {
            $url = route('preview.custom-page.staged-component', [
                'section' => $this->sectionId, 'token' => $this->getId(),
            ]);
            if (! $this->customPreviewAutoFocus) {
                return $url;
            }

            $target = ($snapshot['index'] ?? '').':'.str_replace('reference:', '', (string) ($snapshot['type'] ?? ''));
            if (is_string($target) && preg_match('/^(\\d+):([a-z_]+)$/', $target, $matches)) {
                $anchor = in_array($matches[2], CustomPageSetting::MEDIA_COMPONENT_TYPES, true)
                    ? 'custom-page-image-'.$matches[1]
                    : 'custom-page-component-page-'.$matches[1];

                return $url.'#'.$anchor;
            }

            return $url;
        }

        if ($this->previewUrl === null) {
            return route('preview.home');
        }
        if (! $this->customPreviewAutoFocus || $this->customPreviewFocusedTarget === null) {
            return $this->previewUrl;
        }
        if (! preg_match('/^(\\d+):([a-z_]+)$/', $this->customPreviewFocusedTarget, $matches)) {
            return $this->previewUrl;
        }

        $anchor = in_array($matches[2], CustomPageSetting::MEDIA_COMPONENT_TYPES, true)
            ? 'custom-page-image-'.$matches[1]
            : 'custom-page-component-page-'.$matches[1];

        return $this->previewUrl.'#'.$anchor;
    }

    /** Reuse Journal/Gallery's authenticated session-snapshot preview pattern.
     * Only the existing Custom Page component payload and Public renderer own
     * interpretation; never persist or publish an unfinished editor draft.
     */
    private function updateCustomStagePreviewSnapshot(bool $focus): bool
    {
        $key = 'custom-page.stage.preview.'.$this->getId();
        $previous = session()->get($key);
        $next = null;
        $mode = $this->customStagePanel;
        $id = $mode === 'selected' ? $this->selectedCustomComponentId : null;

        // A shared Stage address must not silently switch to another draft
        // during a background mutation or while Auto-focus is disabled.
        if (! $focus) {
            if (! is_array($previous)) {
                return false;
            }
            $blocks = $this->settings()->components();
            $previousId = $previous['component_id'] ?? null;
            if (($previous['mode'] ?? null) === 'selected') {
                $index = is_string($previousId) ? $this->settings()->componentIndex($previousId) : null;
                if ($index === null || ($blocks[$index]['type'] ?? null) !== ($previous['type'] ?? null)) {
                    session()->forget($key);

                    return true;
                }
                $previous['index'] = $index;
            } elseif (($previous['mode'] ?? null) === 'create') {
                $previous['index'] = count($blocks);
            }
            if (($previous['mode'] ?? null) !== $mode || $previousId !== $id) {
                $changed = session()->get($key) !== $previous;
                if ($changed) {
                    session()->put($key, $previous);
                }

                return $changed;
            }
        }

        if ($mode === 'create' || ($mode === 'selected' && $id !== null)) {
            $schema = $mode === 'create' ? $this->customStageNewForm : $this->customStageSelectedForm;
            $raw = $schema->getRawState();
            $existing = null;
            $index = count($this->settings()->components());
            $type = is_array($raw) ? ($raw['type'] ?? null) : null;

            if ($mode === 'selected') {
                $settings = $this->settings();
                $selectedIndex = $settings->componentIndex($id);
                if ($selectedIndex !== null) {
                    $index = $selectedIndex;
                    $block = $settings->components()[$index];
                    $original = $this->customStageSelectedOriginals[$id] ?? null;
                    if (($block['type'] ?? null) === ($original['type'] ?? null)) {
                        $existing = $block;
                        $type = $block['type'];
                    }
                }
            }

            $block = null;
            if (is_array($raw) && is_string($type)
                && ($mode === 'create' || $existing !== null)
                && array_key_exists(str_replace('reference:', '', $type), self::COMPONENT_LABELS)) {
                $raw['type'] = $type;
                if ($type === 'text') {
                    // RichEditor holds a TipTap document in Livewire. Its own
                    // state cast is the only supported source of HTML.
                    $editor = $schema->getComponentByStatePath('body');
                    $source = $editor instanceof RichEditor ? $editor->getState() : ($raw['body'] ?? null);
                    $raw['body'] = is_string($source) ? $source : null;
                }
                try {
                    $block = $this->componentPayload($raw, $existing);
                } catch (ValidationException) {
                    // While an optional/required control is incomplete, Public
                    // preview keeps the saved components without mutating them.
                }
            }

            $next = [
                'section_id' => $this->sectionId,
                'mode' => $mode,
                'index' => $index,
                'type' => $block['type'] ?? $type,
                'block' => $block,
                'placement' => $block !== null ? $this->componentPlacement($raw) : null,
                'component_id' => $id,
            ];
        }

        if (session()->get($key) === $next) {
            return false;
        }
        if ($next === null) {
            session()->forget($key);
        } else {
            session()->put($key, $next);
        }

        return true;
    }

    public function updatedCustomStageNewData(): void
    {
        $this->rememberStageNewComponent();
    }

    public function rememberStageNewComponent(): void
    {
        if ($this->customStagePanel === 'create') {
            $this->syncCustomPreviewFocus();
        }
    }

    public function updatedCustomStageSelectedData(): void
    {
        if ($this->customStagePanel === 'selected') {
            $this->rememberCustomSelectedEdit();
        }
    }

    private function syncCustomPreviewFocus(bool $forceRefresh = false, bool $focus = true): void
    {
        $validTargets = [];
        $activeTarget = null;
        foreach ($this->settings()->components() as $index => $block) {
            if (is_string($block['type'] ?? null)) {
                $target = $index.':'.$block['type'];
                $validTargets[] = $target;
                if (($block['id'] ?? null) === $this->selectedCustomComponentId) {
                    $activeTarget = $target;
                }
            }
        }
        $selected = array_values(array_intersect($this->selectedComponentTargets, $validTargets));
        // The Selected Stage previews its active component. Table bulk
        // selection previews one component only when exactly one is checked.
        $stageFocused = $this->customStagePanel === 'selected' ? $activeTarget : null;
        $next = $this->customStagePanel === 'settings' ? null : ($stageFocused ?? (
            count($this->selectedComponentTargets) === 1 && count($selected) === 1
                ? $selected[0] : null
        ));
        $changed = $next !== $this->customPreviewFocusedTarget;
        $this->customPreviewFocusedTarget = $next;
        // Settings does not replace the editor snapshot or navigate the frame.
        $key = 'custom-page.stage.preview.'.$this->getId();
        $hadSnapshot = session()->has($key);
        $canFocus = $focus && $this->customPreviewAutoFocus && $this->customStagePanel !== 'settings';
        $previewChanged = $this->updateCustomStagePreviewSnapshot($canFocus);
        $draftUrl = route('preview.custom-page.staged-component', [
            'section' => $this->sectionId, 'token' => $this->getId(),
        ]);
        if ($canFocus && ($changed || $forceRefresh || $previewChanged)) {
            $this->dispatch('admin-live-preview-updated', url: $this->customStagePreviewUrl(),
                focusOnly: ! $previewChanged && ! $forceRefresh);
        } elseif ($hadSnapshot && ! session()->has($key)) {
            $this->dispatch('admin-live-preview-updated',
                invalidatedUrls: [$draftUrl], replacementUrl: $this->previewUrl ?? route('preview.home'));
        } elseif ($forceRefresh) {
            $this->dispatch('admin-live-preview-updated');
        } elseif ($previewChanged) {
            $this->dispatch('admin-live-preview-updated', onlyIfViewing: $draftUrl);
        }
    }

    /**
     * The table action must evaluate the same atomic deletion set as
     * CustomPageEditorialService::deleteBlocks(): selected Layout members
     * do not prevent their owning Layout from being removed together.
     */
    public function canDeleteSelectedComponents(): bool
    {
        $targets = $this->selectedComponentTargetData();
        if ($targets === [] || count($targets) !== count($this->selectedComponentTargets)) {
            return false;
        }

        $blocks = $this->settings()->components();
        $indices = array_column($targets, 'index');
        if (count(array_unique($indices)) !== count($indices)) {
            return false;
        }

        $selected = array_fill_keys($indices, true);
        $remaining = array_values(array_filter(
            $blocks,
            static fn (int $index): bool => ! isset($selected[$index]),
            ARRAY_FILTER_USE_KEY,
        ));

        foreach ($targets as $target) {
            $block = $blocks[$target['index']] ?? null;
            if (! is_array($block) || ($block['type'] ?? null) !== $target['type']
                || ! CustomPageSetting::canDeleteComponent($block, $remaining)) {
                return false;
            }
        }

        return true;
    }

    private function refreshFromFirstPage(): void
    {
        $this->page = 1;
        $this->loadComponentProjection();
    }

    private function componentReorderEnabled(): bool
    {
        return trim($this->componentSearch) === ''
            && $this->componentType === 'any'
            && $this->page === 1
            && $this->total <= $this->pageSize;
    }

    /**
     * Match the Pages root/children table shape without nesting row columns
     * or inventing a second component document. Only Layouts own children.
     *
     * @return list<array{row:array<string,mixed>,children:list<array<string,mixed>>}>
     */
    public function componentHierarchyItems(): array
    {
        $owners = [];
        $layouts = [];
        $layoutAreaOrder = [];
        foreach ($this->components as $component) {
            if ($component['type'] !== 'layout' || ! is_string($component['layout_id'] ?? null)) {
                continue;
            }
            $layoutId = $component['layout_id'];
            $layouts[$layoutId] = $component;
        }

        foreach ($this->settings()->components() as $block) {
            if (($block['type'] ?? null) !== 'layout'
                || ! isset($layouts[$block['id'] ?? ''])) {
                continue;
            }
            $areaIds = [];
            foreach ($block['areas'] ?? [] as $area) {
                if (is_string($area['id'] ?? null)) {
                    $owners[$area['id']] = $block['id'];
                    $areaIds[] = $area['id'];
                }
            }
            $layoutAreaOrder[$block['id']] = array_flip($areaIds);
        }

        $children = [];
        $roots = [];
        foreach ($this->components as $component) {
            $ownerId = $owners[$component['layout_area_id'] ?? ''] ?? null;
            if ($component['type'] !== 'layout' && $ownerId !== null) {
                $children[$ownerId][] = $component;
            } else {
                $roots[] = $component;
            }
        }

        $items = [];
        foreach ($roots as $index => $root) {
            $root['position_label'] = (string) ($index + 1);
            $members = $root['type'] === 'layout'
                ? ($children[$root['layout_id'] ?? ''] ?? [])
                : [];
            if ($members !== []) {
                $areaOrder = $layoutAreaOrder[$root['layout_id']] ?? [];
                usort($members, static fn (array $a, array $b): int => ($areaOrder[$a['layout_area_id']] ?? PHP_INT_MAX)
                        <=> ($areaOrder[$b['layout_area_id']] ?? PHP_INT_MAX)
                    ?: $a['index'] <=> $b['index']);
                foreach ($members as $childIndex => &$member) {
                    $member['position_label'] = ($index + 1).'.'.($childIndex + 1);
                }
                unset($member);
            }
            $items[] = ['row' => $root, 'children' => $members];
        }

        return $items;
    }

    private function loadComponentProjection(bool $contentChanged = false): void
    {
        $settings = $this->settings();
        // Table targets encode presentation positions. Carry selection across
        // a projection refresh by the previous rows' canonical identities.
        $selectedIds = array_column(array_filter($this->components, fn (array $row): bool => in_array($row['target'], $this->selectedComponentTargets, true)), 'component_id');
        $blocks = $settings->components();
        $this->unfilteredComponentCount = count($blocks);
        // The last Layout can disappear while a New draft is still open.
        // With no Layout left, its only available placement is Full width.
        // Do not rewrite Selected drafts: stale edits must still conflict.
        if (array_key_exists('layout_area_id', $this->customStageNewData)
            && ! $this->hasLayoutComponents($blocks)) {
            $this->customStageNewData['layout_area_id'] = 'root';
        }

        $imageIds = collect($blocks)
            ->filter(static fn (array $block): bool => in_array($block['type'] ?? null, CustomPageSetting::MEDIA_COMPONENT_TYPES, true))
            ->pluck('media_asset_id')
            ->filter(static fn (mixed $id): bool => is_numeric($id))
            ->map(static fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $imageNames = $imageIds === [] ? [] : MediaAsset::query()
            ->whereIn('id', $imageIds)
            ->pluck('original_filename', 'id')
            ->mapWithKeys(static fn (mixed $name, mixed $id): array => [(int) $id => (string) $name])
            ->all();

        $pageIds = array_values(array_unique([...$settings->componentPageIds(), ...collect($blocks)->pluck('reference_page_id')->filter()->map(fn ($id): int => (int) $id)->all()]));
        $childPages = $pageIds === [] ? collect() : SiteSection::query()
            ->whereIn('id', $pageIds)
            ->with(['artworkCategory' => static fn ($query) => $query->withCount('artworks')])
            ->get()->keyBy('id');
        $blogCounts = $pageIds === [] ? collect() : BlogPost::query()->whereIn('site_section_id', $pageIds)
            ->selectRaw('site_section_id, count(*) as entry_count')->groupBy('site_section_id')
            ->pluck('entry_count', 'site_section_id');
        $exhibitionCounts = $pageIds === [] ? collect() : Exhibition::query()->whereIn('site_section_id', $pageIds)
            ->selectRaw('site_section_id, count(*) as entry_count')->groupBy('site_section_id')
            ->pluck('entry_count', 'site_section_id');
        $heroSettings = $pageIds === [] ? collect() : GalleryHeroSetting::query()->whereIn('site_section_id', $pageIds)
            ->get()->keyBy('site_section_id');

        $counts = array_fill_keys(array_keys(self::COMPONENT_LABELS), 0);
        $projected = [];
        $needle = mb_strtolower(trim($this->componentSearch));

        foreach ($blocks as $index => $block) {
            $type = is_string($block['type'] ?? null) ? $block['type'] : '';
            if (isset($counts[$type])) {
                $counts[$type]++;
            }
            if ($this->componentType !== 'any' && $type !== $this->componentType) {
                continue;
            }

            $retired = $type === CustomPageSetting::RETIRED_LEGAL_COMPONENT;
            $published = CustomPageSetting::componentPublished($block);
            $mediaId = is_numeric($block['media_asset_id'] ?? null) ? (int) $block['media_asset_id'] : null;
            $imageName = $mediaId !== null ? ($imageNames[$mediaId] ?? null) : null;
            $reference = CustomPageComponentPageService::isReference($block);
            $page = $childPages->get((int) ($reference ? $block['reference_page_id'] : ($block['page_id'] ?? 0)));
            $validChildPage = $page instanceof SiteSection
                && ($reference || (int) $page->getAttribute('parent_id') === (int) $settings->getAttribute('site_section_id'))
                && in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)
                && [$page->getAttribute('type'), $page->getAttribute('template')]
                    === CustomPageComponentPageService::template($type);
            $sourceTitle = $validChildPage ? (string) $page->getAttribute('title') : null;
            if ($needle !== '' && ! str_contains(
                mb_strtolower($this->componentSearchText($settings, $block, $imageName, $sourceTitle)),
                $needle,
            )) {
                continue;
            }

            $content = $this->componentContent($settings, $block, $imageName);
            if ($validChildPage) {
                $id = (int) $page->getKey();
                if ($reference) {
                    $content['secondary'] = $sourceTitle.' ('.((string) $page->getAttribute('state') === 'published' ? 'Published' : 'Unpublished').')';
                }
                $content['primary'] = match ($type) {
                    'gallery' => $this->componentCountLabel((int) $page->artworkCategory?->artworks_count, 'Artwork', 'Artworks'),
                    'blog' => $this->componentCountLabel((int) $blogCounts->get($id, 0), 'Post', 'Posts'),
                    'exhibitions' => $this->componentCountLabel((int) $exhibitionCounts->get($id, 0), 'Exhibition', 'Exhibitions'),
                    'hero_artworks' => $heroSettings->has($id)
                        ? match (app(GalleryHeroConfigurationService::class)->configuration($heroSettings->get($id))['group_source']) {
                            'manual' => 'Manual selection',
                            'semi_automatic' => 'Semi-automatic selection',
                            default => 'Automatic selection',
                        } : 'Configuration unavailable',
                };
            }
            $areaId = $block['layout_area_id'] ?? null;

            $projected[] = [
                'workspace_url' => $validChildPage
                    ? app(SiteNodePresentation::class)->workspaceUrl($page) : null,
                'component_id' => $block['id'],
                'index' => $index,
                'position' => $index + 1,
                'type' => $type,
                'layout_area_id' => is_string($areaId) ? $areaId : null,
                'layout_id' => $type === 'layout' ? ($block['id'] ?? null) : null,
                'type_label' => $retired ? __('Invalid component') : (self::COMPONENT_LABELS[$type] ?? 'Component').($reference ? '*' : ''),
                'name' => trim((string) ($block['name'] ?? '')) ?: match ($type) {
                    'layout' => CustomPageSetting::layoutLabel($block, $blocks),
                    CustomPageSetting::RETIRED_LEGAL_COMPONENT => $settings->componentHeadingText($block),
                    'text', 'contact' => trim((string) ($block['title'] ?? '')) ?: self::COMPONENT_LABELS[$type],
                    default => self::COMPONENT_LABELS[$type] ?? 'Component',
                },
                'content' => $content,
                'status' => $published ? 'Published' : 'Unpublished',
                'published' => $published,
                'target' => $index.':'.$type,
                'editable' => ! $retired,
                'retired' => $retired,
                'can_delete' => CustomPageSetting::canDeleteComponent($block, $blocks),
            ];
        }

        $this->setPagination(count($projected));
        $offset = ($this->page - 1) * $this->pageSize;
        $reorderEnabled = $this->componentReorderEnabled();
        $siblingsByArea = [];
        foreach ($blocks as $blockIndex => $block) {
            // Root Layouts share the same ordering group as full-width content.
            $area = ($block['type'] ?? null) === 'layout'
                ? 'root' : ($block['layout_area_id'] ?? 'root');
            $siblingsByArea[$area][] = $blockIndex;
        }
        $moveStates = [];
        foreach ($siblingsByArea as $indices) {
            foreach ($indices as $siblingIndex => $blockIndex) {
                $moveStates[$blockIndex] = [
                    'up' => $siblingIndex > 0,
                    'down' => $siblingIndex < count($indices) - 1,
                ];
            }
        }
        $visibleComponents = array_slice($projected, $offset, $this->pageSize);
        $this->components = array_map(
            static fn (array $component): array => [
                ...$component,
                'can_move_up' => $reorderEnabled && ($moveStates[$component['index']]['up'] ?? false),
                'can_move_down' => $reorderEnabled && ($moveStates[$component['index']]['down'] ?? false),
            ],
            $visibleComponents,
        );
        $this->selectedComponentTargets = array_column(array_filter($this->components, static fn (array $row): bool => ! $row['retired'] && in_array($row['component_id'], $selectedIds, true)), 'target');
        // Search/pagination may have removed the current member of Selected.
        if ($this->selectedCustomComponentId !== null
            && ! in_array($this->selectedCustomComponentId, $this->customStageSelectedIds(), true)) {
            $this->onCustomStageSelectionChanged(activateSelected: false, refreshPreview: false);
        }
        if ($contentChanged) {
            $id = $this->selectedCustomComponentId;
            if ($id !== null) {
                $this->rememberCustomSelectedEdit(false);
                if (! $this->customSelectedDraftIsDirty($id)) {
                    $this->loadCustomSelectedComponent($id);
                }
            }
        }
        $this->syncCustomPreviewFocus(forceRefresh: $contentChanged, focus: false);

        $this->metrics = [
            ['label' => 'Components', 'value' => RegionalFormats::adminNumber(count($blocks)), 'description' => 'Page sequence'],
            ['label' => 'Rich Text', 'value' => RegionalFormats::adminNumber($counts['text']), 'description' => 'Text components'],
            ['label' => 'Media', 'value' => RegionalFormats::adminNumber($counts['image'] + $counts['video']), 'description' => 'Image and video components'],
            ['label' => 'Visits', 'value' => RegionalFormats::adminMetric(ArtistReportingService::availableMetricValue($this->analytics['page']['visits'] ?? null)), 'description' => 'This page, last 30 days'],
            ['label' => 'Views', 'value' => RegionalFormats::adminMetric(ArtistReportingService::availableMetricValue($this->analytics['page']['views'] ?? null)), 'description' => 'This page, last 30 days'],
            ['label' => 'Contact messages', 'value' => RegionalFormats::adminMetric(ArtistReportingService::availableMetricValue($this->analytics['contact_messages'] ?? null)), 'description' => 'Site-wide, last 30 days'],
        ];
    }

    /**
     * @param  array<string,mixed>  $block
     * @return array{primary:string,secondary:string,meta:string}
     */
    private function componentContent(CustomPageSetting $settings, array $block, ?string $imageName): array
    {
        $type = $block['type'] ?? null;
        if (in_array($type, CustomPageSetting::MEDIA_COMPONENT_TYPES, true)) {
            return ['primary' => $imageName ?: ($type === 'video' ? 'Video unavailable' : 'Image unavailable'), 'secondary' => '', 'meta' => ''];
        }
        if ($type === 'text') {
            $title = is_string($block['title'] ?? null) ? trim($block['title']) : '';
            $body = $this->contentExcerpt($block['body'] ?? null);

            return ['primary' => $title !== '' ? $title : $body, 'secondary' => $title !== '' ? $body : '', 'meta' => ''];
        }
        if ($type === 'empty_space') {
            $space = CustomPageSetting::emptySpaceDimensions($block);

            return ['primary' => RegionalFormats::adminNumber($space['height']).' '.$space['unit'], 'secondary' => '', 'meta' => ''];
        }
        if ($type === 'layout') {
            $columns = (int) ($block['columns'] ?? 2);
            $rows = (int) ($block['rows'] ?? 1);

            return [
                'primary' => $columns.' '.($columns === 1 ? 'column' : 'columns')
                    .' × '.$rows.' '.($rows === 1 ? 'row' : 'rows'),
                'secondary' => '',
                'meta' => '',
            ];
        }
        if (in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            return [
                'primary' => 'Component page unavailable',
                'secondary' => '',
                'meta' => '',
            ];
        }
        if ($type === 'contact') {
            $enabled = [];
            foreach ($settings->contactChildren($block) as $child) {
                $type = $child['type'] ?? null;
                if (is_string($type) && CustomPageSetting::contactChildPublished($child)) {
                    $enabled[] = self::CONTACT_CHILD_LABELS[$type] ?? $type;
                }
            }
            $title = trim((string) ($block['title'] ?? ''));

            return [
                'primary' => $title !== '' ? $title : 'Contact',
                'secondary' => $enabled === [] ? 'Contact form disabled' : implode(', ', $enabled),
                'meta' => '',
            ];
        }
        if ($type === CustomPageSetting::RETIRED_LEGAL_COMPONENT) {
            return [
                'primary' => __('Legacy component'),
                'secondary' => __('Replace with Rich Text or remove it'),
                'meta' => '',
            ];
        }

        return ['primary' => '', 'secondary' => '', 'meta' => ''];
    }

    private function componentCountLabel(int $count, string $singular, string $plural): string
    {
        return RegionalFormats::adminNumber($count).' '.($count === 1 ? $singular : $plural);
    }

    private function contentExcerpt(mixed $value, int $limit = 170): string
    {
        if (! is_string($value)) {
            return '';
        }
        $value = preg_replace('/!\[\]\(media:\d+\)/', '[Image]', $value) ?? $value;
        $text = preg_replace('/\s+/u', ' ', trim(strip_tags($value))) ?? '';
        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        return rtrim(mb_substr($text, 0, max(1, $limit - 1))).'…';
    }

    private function componentSearchText(CustomPageSetting $settings, array $block, ?string $imageName, ?string $sourceTitle): string
    {
        $type = is_string($block['type'] ?? null) ? $block['type'] : '';
        $parts = [self::COMPONENT_LABELS[$type] ?? $type, CustomPageSetting::componentPublished($block) ? 'Published' : 'Unpublished'];
        $parts[] = $block['name'] ?? null;
        if (in_array($type, CustomPageSetting::MEDIA_COMPONENT_TYPES, true)) {
            $parts[] = $imageName;
        }
        if (in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
            $parts[] = $sourceTitle;
        }
        if ($type === 'text') {
            $parts[] = $block['title'] ?? null;
            $parts[] = $block['body'] ?? null;

        } elseif ($type === 'empty_space') {
            $parts[] = $this->componentContent($settings, $block, null)['primary'];
        } elseif ($type === 'contact') {
            $parts[] = implode(' ', array_map(
                static fn (array $child): string => self::CONTACT_CHILD_LABELS[(string) ($child['type'] ?? '')] ?? '',
                $settings->contactChildren($block),
            ));
        } elseif ($type === CustomPageSetting::RETIRED_LEGAL_COMPONENT) {
            $parts[] = $settings->componentHeadingText($block);
            $parts[] = __('Invalid component');
        }

        return implode(' ', array_filter($parts, static fn (mixed $part): bool => is_string($part) && trim($part) !== ''));
    }

    private function setPagination(int $total): void
    {
        $this->pageSize = $this->normalizePageSize($this->pageSize);
        $this->total = $total;
        $this->pages = max(1, (int) ceil($total / $this->pageSize));
        $this->page = min(max(1, $this->page), $this->pages);
    }

    private function normalizePageSize(mixed $value): int
    {
        $size = is_numeric($value) ? (int) $value : self::DEFAULT_PAGE_SIZE;

        return in_array($size, self::PAGE_SIZES, true) ? $size : self::DEFAULT_PAGE_SIZE;
    }

    private function clearSelections(): void
    {
        $this->rememberCustomSelectedEdit(false);
        $this->selectedComponentTargets = [];
        $this->selectedCustomComponentId = null;
        // Clearing a table selection is not a Discard command. Drafts are
        // retained by identity even when their components move or are hidden.
        if ($this->customStagePanel === 'selected') {
            $this->customStagePanel = 'create';
        }
    }
}
