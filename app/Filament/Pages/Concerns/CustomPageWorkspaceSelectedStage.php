<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\CustomPageEditorialService;
use App\Models\CustomPageSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Selected Stage drafts belong to persistent component IDs, never row positions. */
trait CustomPageWorkspaceSelectedStage
{
    public array $customStageSelectedData = [];

    /** @var array<string,array{form:array<string,mixed>,initial:array<string,mixed>}> */
    #[Locked]
    public array $customStageSelectedDrafts = [];

    #[Locked]
    public array $customStageSelectedOriginals = [];

    #[Locked]
    public ?string $selectedCustomComponentId = null;

    /** @return list<string> */
    public function customStageSelectedIds(): array
    {
        $selected = array_fill_keys($this->selectedComponentTargets, true);
        $ids = [];
        foreach ($this->componentHierarchyItems() as $item) {
            foreach ([$item['row'], ...$item['children']] as $row) {
                if (isset($selected[$row['target']])) {
                    $ids[] = $row['component_id'];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    public function customStageSelectedPosition(): int
    {
        $index = array_search($this->selectedCustomComponentId, $this->customStageSelectedIds(), true);

        return $index === false ? 0 : $index + 1;
    }

    private function customSelectedDraftIsDirty(string $id): bool
    {
        $draft = $this->customStageSelectedDrafts[$id] ?? null;

        return $draft !== null && $draft['form'] !== $draft['initial'];
    }

    private function loadCustomSelectedComponent(string $id): void
    {
        $settings = $this->settings();
        $index = $settings->componentIndex($id);
        if ($index === null) {
            throw ValidationException::withMessages(['component' => 'This component no longer exists.']);
        }
        $block = $settings->components()[$index];
        $this->selectedCustomComponentId = $id;
        if (! $this->customSelectedDraftIsDirty($id)) {
            $this->customStageSelectedForm->fill($this->componentEditorData($block));
            $form = $this->customStageSelectedForm->getRawState();
            $this->customStageSelectedDrafts[$id] = ['form' => $form, 'initial' => $form];
            $this->customStageSelectedOriginals[$id] = $block;

            return;
        }

        $this->customStageSelectedForm->fill($this->customStageSelectedDrafts[$id]['form']);
    }

    public function rememberCustomSelectedEdit(bool $refreshPreview = true): void
    {
        $id = $this->selectedCustomComponentId;
        if ($id === null || ! isset($this->customStageSelectedDrafts[$id])) {
            return;
        }

        $state = $this->customStageSelectedForm->getRawState();
        if (! is_array($state)) {
            return;
        }
        $next = [...$this->customStageSelectedDrafts[$id]['form'], ...$state];
        if ($next === $this->customStageSelectedDrafts[$id]['form']) {
            return;
        }
        $this->customStageSelectedDrafts[$id]['form'] = $next;
        if ($refreshPreview && $this->customStagePanel === 'selected') {
            $this->syncCustomPreviewFocus();
        }
    }

    private function onCustomStageSelectionChanged(bool $activateSelected = true, bool $refreshPreview = true): void
    {
        $ids = $this->customStageSelectedIds();
        $active = $this->selectedCustomComponentId;
        $next = in_array($active, $ids, true) ? $active : ($ids[0] ?? null);
        $panel = $this->customStagePanel;
        $nextPanel = $next === null
            ? ($panel === 'selected' ? 'create' : $panel)
            : ($activateSelected ? 'selected' : $panel);
        if ($next === $active && $nextPanel === $panel) {
            return;
        }
        $this->rememberCustomSelectedEdit(false);
        if ($next !== $active) {
            if ($next === null) {
                $this->selectedCustomComponentId = null;
            } else {
                $this->loadCustomSelectedComponent($next);
            }
        }
        $this->customStagePanel = $nextPanel;
        if ($refreshPreview) {
            $this->syncCustomPreviewFocus();
        }
    }

    public function navigateSelectedCustomComponent(int $direction): void
    {
        $ids = $this->customStageSelectedIds();
        if (! in_array($direction, [-1, 1], true) || count($ids) < 2) {
            return;
        }
        $this->rememberCustomSelectedEdit(false);
        $index = array_search($this->selectedCustomComponentId, $ids, true);
        $current = $index === false ? 0 : $index;
        $next = ($current + $direction + count($ids)) % count($ids);
        $this->loadCustomSelectedComponent($ids[$next]);
        $this->customStagePanel = 'selected';
        $this->syncCustomPreviewFocus();
    }

    public function discardCustomSelectedEdit(): void
    {
        $id = $this->selectedCustomComponentId;
        if ($id === null) {
            return;
        }
        unset($this->customStageSelectedDrafts[$id], $this->customStageSelectedOriginals[$id]);
        $this->loadCustomSelectedComponent($id);
        $this->syncCustomPreviewFocus();
    }

    public function discardAllCustomSelectedEdits(): void
    {
        $active = $this->selectedCustomComponentId;
        foreach ($this->customStageSelectedIds() as $id) {
            unset($this->customStageSelectedDrafts[$id], $this->customStageSelectedOriginals[$id]);
        }
        if ($active !== null) {
            $this->loadCustomSelectedComponent($active);
        }
        $this->syncCustomPreviewFocus();
    }

    public function submitCustomSelectedEdit(): void
    {
        $this->submitCustomSelectedEdits(false);
    }

    public function submitAllCustomSelectedEdits(): void
    {
        $this->submitCustomSelectedEdits(true);
    }

    private function submitCustomSelectedEdits(bool $all): void
    {
        $active = $this->selectedCustomComponentId;
        $this->rememberCustomSelectedEdit(false);
        $selected = $this->customStageSelectedIds();
        $ids = array_values(array_filter($all ? $selected : [$active], fn ($id): bool =>
            $id !== null && in_array($id, $selected, true) && $this->customSelectedDraftIsDirty($id)));
        if ($ids === []) {
            return;
        }

        $failedId = $active;
        try {
            $changed = DB::transaction(function () use ($ids, &$failedId): int {
                /** @var CustomPageSetting $settings */
                $settings = CustomPageSetting::query()->whereKey($this->settingsId)->lockForUpdate()->firstOrFail();
                $payloads = [];
                foreach ($ids as $id) {
                    $failedId = $id;
                    $index = $settings->componentIndex($id);
                    $current = $index !== null ? $settings->components()[$index] : null;
                    $original = $this->customStageSelectedOriginals[$id];
                    if ($current === null || ($current['type'] ?? null) !== ($original['type'] ?? null)) {
                        throw ValidationException::withMessages(['component' => 'This component changed or was removed. Discard its draft to reload it.']);
                    }
                    $this->selectedCustomComponentId = $id;
                    $this->customStageSelectedForm->fill($this->customStageSelectedDrafts[$id]['form']);
                    $state = $this->customStageSelectedForm->getState();
                    $payloads[$id] = [
                        'block' => $this->componentPayload([...$state, 'type' => $original['type']], $original),
                        'placement' => $this->componentPlacement([...$state, 'type' => $original['type']]),
                    ];
                }

                $changed = 0;
                foreach ($payloads as $id => $entry) {
                    $failedId = $id;
                    $original = $this->customStageSelectedOriginals[$id];
                    // Resolve the ID under the domain lock for every write.
                    // An earlier placement in this batch may change indices.
                    $changed += (int) app(CustomPageEditorialService::class)->updateBlock(
                        $settings, $id, $original['type'], $entry['block'], $original, $entry['placement'],
                    );
                }

                return $changed;
            });
        } catch (ValidationException $exception) {
            $this->selectedCustomComponentId = $failedId;
            if ($failedId !== null) {
                $this->customStageSelectedForm->fill($this->customStageSelectedDrafts[$failedId]['form']);
            }
            $this->syncCustomPreviewFocus();
            $this->stageValidationFailure(
                $all ? 'Selected components unchanged' : 'Component unchanged',
                $exception,
                $this->customStageSelectedForm->getStatePath(),
            );

            return;
        }

        foreach ($ids as $id) {
            unset($this->customStageSelectedDrafts[$id], $this->customStageSelectedOriginals[$id]);
        }
        if ($active !== null) {
            $this->loadCustomSelectedComponent($active);
        }
        $this->reloadWorkspace(navigationChanged: $changed > 0);
        $this->syncCustomPreviewFocus(forceRefresh: $changed > 0);
        if ($changed > 0) {
            app(AdminNotifier::class)->notification(
                title: $changed === 1 ? 'Component updated' : $changed.' components updated',
                status: 'success',
            );
        }
    }
}
