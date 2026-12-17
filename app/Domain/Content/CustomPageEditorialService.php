<?php

namespace App\Domain\Content;

use App\Domain\Admin\AdminAuditService;
use App\Domain\Admin\AdminOrderingState;
use App\Models\CustomPageSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class CustomPageEditorialService
{
    public function __construct(private readonly AdminAuditService $audit) {}

    /** @param array<string, mixed> $block */
    public function addBlock(CustomPageSetting $settings, array $block, ?string $placement = null, mixed $copyFromPageId = null): bool
    {
        return DB::transaction(function () use ($settings, $block, $placement, $copyFromPageId): bool {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $type = $block['type'] ?? null;
            $this->assertWritableType(is_string($type) ? $type : '');
            if ($copyFromPageId !== null && $copyFromPageId !== ''
                && (! in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)
                    || CustomPageComponentPageService::isReference($block))) {
                throw ValidationException::withMessages(['copy_from_page_id' => 'Only a newly created native template can receive copied content.']);
            }
            if (in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                if (CustomPageComponentPageService::isReference($block)) {
                    app(CustomPageComponentPageService::class)->lockReference($fresh, $block);
                } else {
                    if (isset($block['page_id']) || isset($block['module_id'])) {
                        throw ValidationException::withMessages(['page_id' => 'A new component creates its own child Page.']);
                    }
                    $page = app(CustomPageComponentPageService::class)->create(
                        $fresh, $type, (string) ($block['name'] ?? ''),
                    );
                    app(SiteSectionTemplateContentService::class)->copyFromSelection($page, $copyFromPageId);
                    $block['page_id'] = (int) $page->getKey();
                }
            }
            $blocks[] = $block;
            if ($placement !== null) {
                $blocks = self::placeRelativeToLayout($blocks, count($blocks) - 1, $placement);
            }

            $changed = $this->persist($fresh, $blocks);
            if (in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                app(CustomPageComponentPageService::class)->synchronize($fresh, $block);
            }

            return $changed;
        });
    }

    /** @param array<string, mixed> $block */
    public function updateBlock(CustomPageSetting $settings, int|string $index, string $expectedType, array $block, ?array $expectedBlock = null, ?string $placement = null): bool
    {
        return DB::transaction(function () use ($settings, $index, $expectedType, $block, $expectedBlock, $placement): bool {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $index = is_int($index) ? $index : $fresh->componentIndex($index);
            if ($index === null) {
                throw ValidationException::withMessages(['component' => 'This component no longer exists.']);
            }
            $this->assertWritableType($expectedType);
            $this->assertTarget($blocks, $index, $expectedType);
            $this->assertUnchangedBlock($blocks[$index], $expectedBlock);

            if (($block['type'] ?? null) !== $expectedType) {
                throw ValidationException::withMessages(['component' => 'The component type changed while it was being edited.']);
            }

            // An edit cannot replace the identity, even when its payload is
            // reconstructed by a form that intentionally has no ID field.
            $block['id'] = $blocks[$index]['id'];
            if ($expectedType === 'layout') {
                $blocks = $this->reshapeLayout($blocks, $index, $block);
            } else {
                if (in_array($expectedType, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                    $reference = CustomPageComponentPageService::isReference($blocks[$index]);
                    if ($reference !== CustomPageComponentPageService::isReference($block)) {
                        throw ValidationException::withMessages(['component' => 'Create a new component to change Page ownership.']);
                    }
                    if ($reference && ($blocks[$index]['reference_page_id'] ?? null) !== ($block['reference_page_id'] ?? null)) {
                        app(CustomPageComponentPageService::class)->lockReference($fresh, $block);
                    }
                    if (($blocks[$index]['page_id'] ?? null) !== ($block['page_id'] ?? null)) {
                        throw ValidationException::withMessages(['page_id' => 'A component cannot be reassigned to another Page.']);
                    }
                    $pages = app(CustomPageComponentPageService::class);
                    $page = $pages->resolve($fresh, $block, required: false);
                    if ($page === null) {
                        // Only the existing block's explicit unpublish is
                        // permitted; do not reconstruct its legacy payload
                        // from the modern editor or invent a child Page.
                        if ($block !== [...$blocks[$index], 'published' => false]) {
                            throw ValidationException::withMessages([
                                'page_id' => 'The component page is unavailable. Unpublish and remove this component before replacing it.',
                            ]);
                        }
                    } else {
                        // Unrelated edits must not overwrite direct changes
                        // made in the complete child Page's own editor.
                        if (($blocks[$index]['name'] ?? null) !== ($block['name'] ?? null)) {
                            $pages->rename($fresh, $block);
                        }
                        if (CustomPageSetting::componentPublished($blocks[$index])
                            !== CustomPageSetting::componentPublished($block)) {
                            $pages->synchronize($fresh, $block);
                        }
                    }
                }
                $blocks[$index] = $block;
            }
            if ($placement !== null) {
                $blocks = self::placeRelativeToLayout($blocks, $index, $placement);
            }

            return $this->persist($fresh, $blocks);
        });
    }

    /**
     * A full-width component can be anchored immediately before or after a
     * Layout without creating a fictitious Layout Area or persisting a
     * second ordering representation. Working and Published keep the same
     * canonical ordered blocks document. This pure operation is also used
     * for the authenticated, non-persisted Stage preview.
     *
     * @param  list<array<string,mixed>>  $blocks
     * @return list<array<string,mixed>>
     */
    public static function placeRelativeToLayout(array $blocks, int $index, string $placement): array
    {
        if (! preg_match('/^(before|after):([a-z0-9-]{8,64})$/i', $placement, $matches)) {
            throw ValidationException::withMessages([
                'layout_area_id' => 'Choose a valid position relative to a Layout.',
            ]);
        }
        if (($blocks[$index]['type'] ?? null) === 'layout') {
            throw ValidationException::withMessages([
                'layout_area_id' => 'Layouts can only be placed at the top level.',
            ]);
        }
        $layoutId = $matches[2];
        $found = false;
        foreach ($blocks as $candidate) {
            if (($candidate['type'] ?? null) === 'layout'
                && ($candidate['id'] ?? null) === $layoutId) {
                $found = true;
                break;
            }
        }
        if (! $found) {
            throw ValidationException::withMessages([
                'layout_area_id' => 'The selected Layout no longer exists.',
            ]);
        }

        $component = $blocks[$index];
        unset($component['layout_area_id']);
        array_splice($blocks, $index, 1);
        foreach ($blocks as $targetIndex => $candidate) {
            if (($candidate['type'] ?? null) === 'layout'
                && ($candidate['id'] ?? null) === $layoutId) {
                $insert = $targetIndex + ($matches[1] === 'after' ? 1 : 0);
                array_splice($blocks, $insert, 0, [$component]);

                return $blocks;
            }
        }

        throw new \LogicException('The selected Layout disappeared during a single placement operation.');
    }

    /**
     * Reposition existing areas by their row/column coordinates rather than
     * their flat indices when a layout is resized. Every content reference
     * remains valid, including when several former cells merge.
     *
     * @param  list<array<string,mixed>>  $blocks
     * @param  array<string,mixed>  $requested
     * @return list<array<string,mixed>>
     */
    private function reshapeLayout(array $blocks, int $index, array $requested): array
    {
        $original = $blocks[$index];
        $oldColumns = (int) $original['columns'];
        $oldAreas = $original['areas'];
        $newColumns = (int) ($requested['columns'] ?? $oldColumns);
        $newRows = (int) ($requested['rows'] ?? $original['rows']);
        $replacement = CustomPageSetting::layoutBlock(
            CustomPageSetting::componentPublished($requested),
            $newColumns,
            $newRows,
            (string) ($requested['gap'] ?? $original['gap']),
            null,
            (string) ($requested['column_layout'] ?? $original['column_layout'] ?? 'equal'),
            (string) ($requested['layout_mode'] ?? $original['layout_mode'] ?? 'rows'),
            LayoutColumnWidths::resize(
                LayoutColumnWidths::forBlock($requested), $newColumns,
            ),
            (string) ($requested['name'] ?? $original['name'] ?? ''),
        );
        $replacement['id'] = $original['id'];
        $updated = array_replace($requested, $replacement);
        $newAreas = $replacement['areas'];
        $oldRows = (int) $original['rows'];
        $submittedAreas = is_array($requested['areas'] ?? null) ? $requested['areas'] : [];

        // Preserve stable IDs and per-area styling at matching coordinates.
        for ($row = 0; $row < $newRows; $row++) {
            for ($column = 0; $column < $newColumns; $column++) {
                if ($row >= $oldRows || $column >= $oldColumns) {
                    continue;
                }
                $oldIndex = ($row * $oldColumns) + $column;
                $newIndex = ($row * $newColumns) + $column;
                $newAreas[$newIndex] = $oldAreas[$oldIndex];
                foreach ($submittedAreas as $candidate) {
                    if (is_array($candidate) && ($candidate['id'] ?? null) === $oldAreas[$oldIndex]['id']) {
                        $newAreas[$newIndex]['border'] = $candidate['border'] ?? $oldAreas[$oldIndex]['border'];
                        break;
                    }
                }
            }
        }

        $survivingIds = array_fill_keys(array_column($newAreas, 'id'), true);
        $redirects = [];
        foreach ($oldAreas as $oldIndex => $area) {
            if (isset($survivingIds[$area['id']])) {
                continue;
            }
            $oldRow = intdiv($oldIndex, $oldColumns);
            $oldColumn = $oldIndex % $oldColumns;
            $newRow = min($oldRow, $newRows - 1);
            $newColumn = min($oldColumn, $newColumns - 1);
            $target = ($newRow * $newColumns) + $newColumn;
            $redirects[$area['id']] = $newAreas[$target]['id'];
            if (($newAreas[$target]['border'] ?? 'none') === 'none'
                && ($area['border'] ?? 'none') !== 'none') {
                $newAreas[$target]['border'] = $area['border'];
            }
        }

        foreach ($blocks as &$member) {
            $areaId = $member['layout_area_id'] ?? null;
            if (is_string($areaId) && isset($redirects[$areaId])) {
                $member['layout_area_id'] = $redirects[$areaId];
            }
        }
        unset($member);
        $updated['areas'] = $newAreas;
        $blocks[$index] = $updated;

        return $blocks;
    }

    private function assertUnchangedBlock(array $block, ?array $expectedBlock): void
    {
        if ($expectedBlock !== null && AdminOrderingState::fingerprints([$block]) !== AdminOrderingState::fingerprints([$expectedBlock])) {
            throw ValidationException::withMessages(['type' => 'This component changed since the editor was opened. Reopen the editor.']);
        }
    }

    /**
     * Native sortable groups place components at the root or inside Layout
     * areas in the same canonical document used by the Public renderer.
     */
    public function placeLayoutComponent(CustomPageSetting $settings, string $componentId, int $position, string $destination): bool
    {
        if (! preg_match('/^[a-z0-9-]{8,64}$/i', $componentId)
            || ($destination !== 'root'
                && ! preg_match('/^[a-z0-9-]{8,64}$/i', $destination)
                && ! preg_match('/^layout:[a-z0-9-]{8,64}$/i', $destination)
                && ! preg_match('/^(before|after):[a-z0-9-]{8,64}$/i', $destination))) {
            throw ValidationException::withMessages(['component' => 'Choose a valid layout destination.']);
        }

        return DB::transaction(function () use ($settings, $componentId, $position, $destination): bool {
            $fresh = $this->locked($settings);
            $index = $fresh->componentIndex($componentId);
            if ($index === null) {
                throw ValidationException::withMessages(['component' => 'This component changed. Reload the workspace and try again.']);
            }
            $blocks = $fresh->components();
            $component = $blocks[$index];
            $this->assertWritableType((string) ($component['type'] ?? ''));
            $relative = preg_match('/^(before|after):[a-z0-9-]{8,64}$/i', $destination) === 1;
            if ($relative) {
                $before = AdminOrderingState::fingerprints($blocks);
                $blocks = self::placeRelativeToLayout($blocks, $index, $destination);

                return $this->persist($fresh, $blocks, [
                    'action' => 'site_section.page_components_reordered',
                    'scope' => 'page-components:'.(int) $fresh->getAttribute('site_section_id'),
                    'before' => $before,
                    'after' => AdminOrderingState::fingerprints($blocks),
                ]);
            }
            $areaId = $destination === 'root' ? null : $destination;

            if (str_starts_with($destination, 'layout:')) {
                // A table child list represents a Layout's areas as one logical
                // parent, as in Pages. Choose the Area at the insertion seam,
                // or the first Area when the Layout has no children.
                if (($component['type'] ?? null) === 'layout') {
                    throw ValidationException::withMessages([
                        'component' => 'A Layout cannot be placed inside another Layout.',
                    ]);
                }
                $layoutId = substr($destination, strlen('layout:'));
                $layout = null;
                foreach ($blocks as $candidate) {
                    if (($candidate['type'] ?? null) === 'layout'
                        && ($candidate['id'] ?? null) === $layoutId) {
                        $layout = $candidate;
                        break;
                    }
                }
                if ($layout === null) {
                    throw ValidationException::withMessages(['component' => 'The target Layout no longer exists.']);
                }
                $areaIds = array_column($layout['areas'] ?? [], 'id');
                if ($areaIds === []) {
                    throw ValidationException::withMessages(['component' => 'The target Layout has no Areas.']);
                }

                $members = [];
                foreach ($areaIds as $candidateAreaId) {
                    foreach ($blocks as $candidateIndex => $candidate) {
                        if ($candidateIndex !== $index
                            && ($candidate['layout_area_id'] ?? null) === $candidateAreaId) {
                            $members[] = $candidate;
                        }
                    }
                }
                $position = max(0, min($position, count($members)));
                $areaId = $members[$position]['layout_area_id']
                    ?? ($members !== [] ? $members[count($members) - 1]['layout_area_id'] : $areaIds[0]);

                $localPosition = 0;
                foreach (array_slice($members, 0, $position) as $member) {
                    if (($member['layout_area_id'] ?? null) === $areaId) {
                        $localPosition++;
                    }
                }
                $position = $localPosition;
            }

            if (($component['type'] ?? null) === 'layout' && $areaId !== null) {
                throw ValidationException::withMessages([
                    'component' => 'A Layout cannot be placed inside another Layout.',
                ]);
            }

            $ownerIndex = null;
            if ($areaId !== null) {
                foreach ($blocks as $candidateIndex => $candidate) {
                    if (($candidate['type'] ?? null) === 'layout'
                        && in_array($areaId, array_column($candidate['areas'] ?? [], 'id'), true)) {
                        $ownerIndex = $candidateIndex;
                        break;
                    }
                }
                if ($ownerIndex === null) {
                    throw ValidationException::withMessages(['component' => 'The destination layout area no longer exists.']);
                }
            }

            $before = AdminOrderingState::fingerprints($blocks);
            array_splice($blocks, $index, 1);
            if ($areaId === null) {
                unset($component['layout_area_id']);
            } else {
                $component['layout_area_id'] = $areaId;
            }

            $siblings = [];
            foreach ($blocks as $candidateIndex => $candidate) {
                if (($candidate['layout_area_id'] ?? null) === $areaId) {
                    $siblings[] = $candidateIndex;
                }
            }
            $position = max(0, min($position, count($siblings)));
            if ($position < count($siblings)) {
                $insertion = $siblings[$position];
            } elseif ($siblings !== []) {
                $insertion = $siblings[count($siblings) - 1] + 1;
            } elseif ($areaId !== null) {
                // The owner may have moved when the source component was removed.
                $insertion = 0;
                foreach ($blocks as $candidateIndex => $candidate) {
                    if (($candidate['type'] ?? null) === 'layout'
                        && in_array($areaId, array_column($candidate['areas'] ?? [], 'id'), true)) {
                        $insertion = $candidateIndex + 1;
                        break;
                    }
                }
            } else {
                $insertion = count($blocks);
            }
            array_splice($blocks, $insertion, 0, [$component]);

            return $this->persist($fresh, $blocks, [
                'action' => 'site_section.page_components_reordered',
                'scope' => 'page-components:'.(int) $fresh->getAttribute('site_section_id'),
                'before' => $before,
                'after' => AdminOrderingState::fingerprints($blocks),
            ]);
        });
    }

    public function convertBlock(CustomPageSetting $settings, int $index, string $expectedType, string $targetType): bool
    {
        $this->assertWritableType($targetType);
        $this->assertWritableType($expectedType);

        return DB::transaction(function () use ($settings, $index, $expectedType, $targetType): bool {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $this->assertTarget($blocks, $index, $expectedType);
            if ($expectedType === $targetType) {
                return false;
            }
            $previous = $blocks[$index];
            $originalId = $previous['id'];
            $blocks[$index] = EditorialComponentConversion::convert($previous, $targetType);
            $blocks[$index]['id'] = $originalId;
            if (in_array($targetType, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                $page = app(CustomPageComponentPageService::class)->create(
                    $fresh, $targetType, (string) ($blocks[$index]['name'] ?? ''),
                );
                $blocks[$index]['page_id'] = (int) $page->getKey();
            }
            // A populated child Page must not disappear as an accidental side
            // effect of changing its parent component's type.
            if (in_array($expectedType, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                app(CustomPageComponentPageService::class)->delete($fresh, $previous);
            }

            $changed = $this->persist($fresh, $blocks);
            if (in_array($targetType, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                app(CustomPageComponentPageService::class)->synchronize($fresh, $blocks[$index]);
            }

            return $changed;
        });
    }

    /** @param array<string,mixed> $block */
    public function conversionLosesContent(array $block, string $targetType): bool
    {
        return EditorialComponentConversion::losesContent($block, $targetType);
    }

    public function moveBlock(CustomPageSetting $settings, int $index, string $expectedType, string $direction): bool
    {
        $this->assertDirection($direction);
        $this->assertWritableType($expectedType);

        return DB::transaction(function () use ($settings, $index, $expectedType, $direction): bool {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $this->assertTarget($blocks, $index, $expectedType);
            $area = ($blocks[$index]['type'] ?? null) === 'layout'
                ? null : ($blocks[$index]['layout_area_id'] ?? null);
            $siblings = [];
            foreach ($blocks as $candidateIndex => $candidate) {
                $candidateArea = ($candidate['type'] ?? null) === 'layout'
                    ? null : ($candidate['layout_area_id'] ?? null);
                if ($candidateArea === $area) {
                    $siblings[] = $candidateIndex;
                }
            }
            $siblingIndex = array_search($index, $siblings, true);
            $target = $siblings[$siblingIndex + ($direction === 'up' ? -1 : 1)] ?? null;
            if ($target === null) {
                return false;
            }
            $beforeOrder = AdminOrderingState::fingerprints($blocks);
            [$blocks[$index], $blocks[$target]] = [$blocks[$target], $blocks[$index]];

            return $this->persist($fresh, $blocks, [
                'action' => 'site_section.page_components_reordered',
                'scope' => 'page-components:'.(int) $fresh->getAttribute('site_section_id'),
                'before' => $beforeOrder,
                'after' => AdminOrderingState::fingerprints($blocks),
            ]);
        });
    }

    /** Only the already-authorized whole Page deletion may discard its outgoing links. */
    public function discardReferencesForPageDeletion(CustomPageSetting $settings): void
    {
        DB::transaction(function () use ($settings): void {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $remaining = array_values(array_filter($blocks,
                static fn (array $block): bool => ! CustomPageComponentPageService::isReference($block),
            ));
            if ($remaining !== $blocks) {
                $this->persist($fresh, $remaining);
            }
        });
    }

    public function deleteBlock(CustomPageSetting $settings, int $index, string $expectedType): bool
    {
        return $this->deleteBlocks($settings, [['index' => $index, 'type' => $expectedType]]);
    }

    /** @param list<array{index:int,type:string}> $targets */
    public function deleteBlocks(CustomPageSetting $settings, array $targets): bool
    {
        return DB::transaction(function () use ($settings, $targets): bool {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $indices = $this->validatedIndices($blocks, $targets);
            if ($indices === []) {
                return false;
            }
            $selected = array_fill_keys($indices, true);
            $remaining = array_values(array_filter(
                $blocks, static fn (int $index): bool => ! isset($selected[$index]),
                ARRAY_FILTER_USE_KEY,
            ));
            foreach ($indices as $index) {
                CustomPageSetting::assertComponentDeletable($blocks[$index], $remaining);
            }
            rsort($indices);
            foreach ($indices as $index) {
                if (in_array($blocks[$index]['type'] ?? null, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                    app(CustomPageComponentPageService::class)->delete($fresh, $blocks[$index]);
                }
                unset($blocks[$index]);
            }

            return $this->persist($fresh, array_values($blocks));
        });
    }

    /** @param list<array{index:int,type:string}> $targets */
    public function moveSelectedBlocks(CustomPageSetting $settings, array $targets, string $direction): bool
    {
        $this->assertDirection($direction);

        return DB::transaction(function () use ($settings, $targets, $direction): bool {
            $fresh = $this->locked($settings);
            $blocks = $fresh->components();
            $indices = $this->validatedIndices($blocks, $targets);
            if ($indices === []) {
                return false;
            }

            foreach ($indices as $index) {
                $this->assertWritableType((string) ($blocks[$index]['type'] ?? ''));
            }

            $selected = array_fill_keys($indices, true);
            $sequence = [];
            foreach ($blocks as $index => $block) {
                $sequence[] = ['block' => $block, 'selected' => isset($selected[$index])];
            }

            $groups = [];
            foreach ($blocks as $index => $block) {
                $area = ($block['type'] ?? null) === 'layout'
                    ? 'root' : ($block['layout_area_id'] ?? 'root');
                $groups[$area][] = $index;
            }
            foreach ($groups as $siblings) {
                if ($direction === 'up') {
                    for ($offset = 1; $offset < count($siblings); $offset++) {
                        $index = $siblings[$offset];
                        $previous = $siblings[$offset - 1];
                        if ($sequence[$index]['selected'] && ! $sequence[$previous]['selected']) {
                            [$sequence[$previous], $sequence[$index]] = [$sequence[$index], $sequence[$previous]];
                        }
                    }
                } else {
                    for ($offset = count($siblings) - 2; $offset >= 0; $offset--) {
                        $index = $siblings[$offset];
                        $next = $siblings[$offset + 1];
                        if ($sequence[$index]['selected'] && ! $sequence[$next]['selected']) {
                            [$sequence[$index], $sequence[$next]] = [$sequence[$next], $sequence[$index]];
                        }
                    }
                }
            }

            $next = array_map(static fn (array $item): array => $item['block'], $sequence);

            return $this->persist($fresh, $next, [
                'action' => 'site_section.page_components_reordered',
                'scope' => 'page-components:'.(int) $fresh->getAttribute('site_section_id'),
                'before' => AdminOrderingState::fingerprints($blocks),
                'after' => AdminOrderingState::fingerprints($next),
            ]);
        });
    }

    /** Every Custom Page heading setting is saved through the existing
     * audited editorial owner, not a second preferences store.
     */
    public function updateComponentHeadingSetting(CustomPageSetting $settings, string $field, mixed $value): bool
    {
        $allowed = [
            'component_heading_enabled' => [true, false],
            'component_heading_alignment' => SitePageHeading::ALIGNMENTS,
            'component_heading_divider' => SitePageHeading::DIVIDERS,
        ];
        if (! array_key_exists($field, $allowed)) {
            throw new InvalidArgumentException('Unsupported component heading setting.');
        }
        if ($field === 'component_heading_enabled') {
            if (! is_bool($value)) {
                throw ValidationException::withMessages([$field => 'Choose whether to display component headings.']);
            }
        } elseif (! is_string($value) || ! array_key_exists($value, $allowed[$field])) {
            throw ValidationException::withMessages([$field => 'Choose a supported heading appearance.']);
        }

        return DB::transaction(function () use ($settings, $field, $value): bool {
            $fresh = $this->locked($settings);
            $current = match ($field) {
                'component_heading_enabled' => $fresh->componentHeadingDefault(),
                'component_heading_alignment' => $fresh->componentHeadingAlignment(),
                default => $fresh->componentHeadingDivider(),
            };
            if ($current === $value) {
                return false;
            }
            $actor = $this->audit->requireActor();
            $fresh->forceFill([$field => $value])->save();
            $this->audit->record(
                $actor,
                'site_section.updated',
                'site_section',
                (int) $fresh->getAttribute('site_section_id'),
            );

            return true;
        });
    }

    public function updateVideoPlaybackSetting(CustomPageSetting $settings, string $field, bool $value): bool
    {
        if (! in_array($field, VideoPlaybackPolicy::FIELDS, true)) {
            throw new InvalidArgumentException('Unsupported video playback setting.');
        }

        return DB::transaction(function () use ($settings, $field, $value): bool {
            $fresh = $this->locked($settings);
            if (VideoPlaybackPolicy::values($fresh)[$field] === $value) {
                return false;
            }
            $actor = $this->audit->requireActor();
            $fresh->fill([$field => $value])->save();
            $this->audit->record($actor, 'site_section.updated', 'site_section', (int) $fresh->getAttribute('site_section_id'));

            return true;
        });
    }

    private function locked(CustomPageSetting $settings): CustomPageSetting
    {
        /** @var CustomPageSetting $fresh */
        $fresh = CustomPageSetting::query()->whereKey($settings->getKey())->lockForUpdate()->firstOrFail();

        return $fresh;
    }

    /**
     * @param  list<array<string,mixed>>  $blocks
     * @param  list<array{index:int,type:string}>  $targets
     * @return list<int>
     */
    private function validatedIndices(array $blocks, array $targets): array
    {
        $indices = [];
        foreach ($targets as $target) {
            $index = $target['index'];
            $type = $target['type'];
            $this->assertTarget($blocks, $index, $type);
            $indices[] = $index;
        }
        $unique = array_values(array_unique($indices));
        if (count($unique) !== count($indices)) {
            throw ValidationException::withMessages(['component' => 'The component sequence contains duplicates.']);
        }
        sort($unique);

        return $unique;
    }

    /** @param list<array<string,mixed>> $blocks */
    private function assertTarget(array $blocks, int $index, string $expectedType): void
    {
        $this->assertComponentType($expectedType);
        $block = $blocks[$index] ?? null;
        if (! is_array($block) || ($block['type'] ?? null) !== $expectedType) {
            throw ValidationException::withMessages(['component' => 'This component changed. Reload the workspace and try again.']);
        }
    }

    private function assertWritableType(string $type): void
    {
        if (! CustomPageSetting::isEditorComponentType($type)) {
            throw ValidationException::withMessages([
                'component' => $type === CustomPageSetting::RETIRED_LEGAL_COMPONENT
                    ? 'This legacy Legal Disclaimer can only be deleted.'
                    : 'Choose a supported component type.',
            ]);
        }
    }

    private function assertComponentType(string $type): void
    {
        if (! in_array($type, CustomPageSetting::COMPONENT_TYPES, true)) {
            throw ValidationException::withMessages(['component' => 'Choose a supported component type.']);
        }
    }

    /**
     * @param  list<array<string,mixed>>  $blocks
     * @param  array{action:string,scope:string,before:list<string>,after:list<string>}|null  $orderingState
     */
    private function persist(CustomPageSetting $settings, array $blocks, ?array $orderingState = null): bool
    {
        $before = AdminOrderingState::fingerprints($settings->components());
        $settings->fill(['blocks' => $blocks]);
        $settings->setAttribute('blocks', $settings->normalizedBlocks());
        if ($before === AdminOrderingState::fingerprints($settings->components())) {
            // No saving event runs for an unchanged document. Validate it here;
            // changed documents are validated by the model's saving hook.
            $settings->assertEditableComponents();

            return false;
        }

        $actor = $this->audit->requireActor();
        $settings->save();
        $sectionId = (int) $settings->getAttribute('site_section_id');
        if ($orderingState !== null) {
            $this->audit->recordOrdering(
                $actor,
                $orderingState['action'],
                'site_section',
                $sectionId,
                $orderingState['scope'],
                $orderingState['before'],
                $orderingState['after'],
            );
        } else {
            $this->audit->record(
                $actor,
                'site_section.updated',
                'site_section',
                $sectionId,
            );
        }

        return true;
    }

    private function assertDirection(string $direction): void
    {
        if (! in_array($direction, ['up', 'down'], true)) {
            throw new InvalidArgumentException('Editorial order direction must be up or down.');
        }
    }
}
