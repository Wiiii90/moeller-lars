<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\CustomPageEditorialService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Stage editor for the current member of a table selection. */
trait CustomPageWorkspaceSelectedStage
{
    /** Unsaved form data belongs only to the currently displayed component. */
    public array $customStageSelectedData = [];

    /** @var array<string,array{form:array<string,mixed>}> */
    public array $customStageSelectedDrafts = [];

    /** Server-owned baseline; never accept an optimistic original from form state. */
    #[Locked]
    public array $customStageSelectedOriginals = [];

    public ?string $selectedCustomComponentTarget = null;

    /** @return list<string> */
    public function customStageSelectedTargets(): array
    {
        $selected = array_values(array_unique($this->selectedComponentTargets));
        $visible = [];
        foreach ($this->componentHierarchyItems() as $item) {
            $visible[] = $item['row']['target'];
            foreach ($item['children'] as $child) {
                $visible[] = $child['target'];
            }
        }

        return array_values(array_intersect($visible, $selected));
    }

    public function customStageSelectedPosition(): int
    {
        $index = array_search($this->selectedCustomComponentTarget, $this->customStageSelectedTargets(), true);

        return $index === false ? 0 : $index + 1;
    }

    private function loadCustomSelectedComponent(string $target): void
    {
        if (! preg_match('/^(\d+):([a-z_]+)$/', $target, $matches)) {
            throw ValidationException::withMessages(['component' => 'The selected component is invalid.']);
        }

        $block = $this->componentAt((int) $matches[1], $matches[2]);
        $this->selectedCustomComponentTarget = $target;
        if (! isset($this->customStageSelectedDrafts[$target])) {
            $this->customStageSelectedDrafts[$target] = [
                'form' => $this->componentEditorData($block),
            ];
            $this->customStageSelectedOriginals[$target] = $block;
        }

        $this->customStageSelectedForm->fill($this->customStageSelectedDrafts[$target]['form']);
    }

    public function rememberCustomSelectedEdit(bool $refreshPreview = true): void
    {
        $target = $this->selectedCustomComponentTarget;
        if ($target === null || ! isset($this->customStageSelectedDrafts[$target])) {
            return;
        }

        $state = $this->customStageSelectedForm->getRawState();
        if (is_array($state)) {
            // A disabled Component type or an invisible conditional field is
            // not dehydrated; preserve its draft value across navigation.
            $this->customStageSelectedDrafts[$target]['form'] = [
                ...$this->customStageSelectedDrafts[$target]['form'],
                ...$state,
            ];
            if ($refreshPreview && $this->customStagePanel === 'selected') {
                $this->syncCustomPreviewFocus(forceRefresh: true);
            }
        }
    }

    private function onCustomStageSelectionChanged(): void
    {
        $targets = $this->customStageSelectedTargets();
        if ($targets === []) {
            $this->selectedCustomComponentTarget = null;
            if ($this->customStagePanel === 'selected') {
                $this->customStagePanel = 'create';
            }
            $this->syncCustomPreviewFocus();

            return;
        }

        if (! in_array($this->selectedCustomComponentTarget, $targets, true)) {
            if ($this->customStagePanel === 'selected') {
                $this->rememberCustomSelectedEdit();
            }
            $this->loadCustomSelectedComponent($targets[0]);
        }
        $this->customStagePanel = 'selected';
        $this->syncCustomPreviewFocus(forceRefresh: true);
    }

    public function navigateSelectedCustomComponent(int $direction): void
    {
        $targets = $this->customStageSelectedTargets();
        if ($targets === []) {
            return;
        }

        $this->rememberCustomSelectedEdit();
        $index = array_search($this->selectedCustomComponentTarget, $targets, true);
        $current = $index === false ? 0 : $index;
        $next = ($current + ($direction < 0 ? -1 : 1) + count($targets)) % count($targets);
        $this->loadCustomSelectedComponent($targets[$next]);
        $this->customStagePanel = 'selected';
        $this->syncCustomPreviewFocus(forceRefresh: true);
    }

    public function discardCustomSelectedEdit(): void
    {
        $target = $this->selectedCustomComponentTarget;
        if ($target === null) {
            return;
        }

        unset($this->customStageSelectedDrafts[$target], $this->customStageSelectedOriginals[$target]);
        $this->loadCustomSelectedComponent($target);
        $this->syncCustomPreviewFocus(forceRefresh: true);
    }

    public function discardAllCustomSelectedEdits(): void
    {
        $target = $this->selectedCustomComponentTarget;
        $this->customStageSelectedDrafts = [];
        $this->customStageSelectedOriginals = [];
        if ($target !== null) {
            $this->loadCustomSelectedComponent($target);
        }
        $this->syncCustomPreviewFocus(forceRefresh: true);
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
        $active = $this->selectedCustomComponentTarget;
        $this->rememberCustomSelectedEdit();
        $selected = $this->customStageSelectedTargets();
        $targets = array_values(array_filter($all ? $selected : [$active], fn ($target): bool =>
            $target !== null && in_array($target, $selected, true)
            && isset($this->customStageSelectedDrafts[$target], $this->customStageSelectedOriginals[$target])));
        if ($targets === []) {
            return;
        }

        $failedTarget = $active;
        try {
            $changed = DB::transaction(function () use ($targets, &$failedTarget): int {
                $payloads = [];
                foreach ($targets as $target) {
                    $failedTarget = $target;
                    [$index, $type] = explode(':', $target, 2);
                    $current = $this->componentAt((int) $index, $type);
                    $this->selectedCustomComponentTarget = $target;
                    $this->customStageSelectedForm->fill($this->customStageSelectedDrafts[$target]['form']);
                    $state = $this->customStageSelectedForm->getState();
                    $payloads[$target] = [
                        'block' => $this->componentPayload([...$state, 'type' => $type], $current),
                        'placement' => $this->componentPlacement($state),
                    ];
                }

                $changed = 0;
                foreach ($payloads as $target => $entry) {
                    $failedTarget = $target;
                    [$index, $type] = explode(':', $target, 2);
                    $changed += (int) app(CustomPageEditorialService::class)->updateBlock(
                        $this->settings(), (int) $index, $type, $entry['block'],
                        $this->customStageSelectedOriginals[$target], $entry['placement'],
                    );
                }

                return $changed;
            });
        } catch (ValidationException $exception) {
            $this->selectedCustomComponentTarget = $failedTarget;
            if ($failedTarget !== null) {
                $this->customStageSelectedForm->fill($this->customStageSelectedDrafts[$failedTarget]['form']);
            }
            $this->syncCustomPreviewFocus(forceRefresh: true);
            $this->stageValidationFailure($all ? 'Selected components unchanged' : 'Component unchanged', $exception);

            return;
        }

        foreach ($targets as $target) {
            unset($this->customStageSelectedDrafts[$target], $this->customStageSelectedOriginals[$target]);
        }
        $this->selectedCustomComponentTarget = $active;
        $this->reloadWorkspace();
        if ($active !== null && in_array($active, $this->customStageSelectedTargets(), true)) {
            $this->loadCustomSelectedComponent($active);
        } else {
            $this->onCustomStageSelectionChanged();
        }
        $this->syncCustomPreviewFocus(forceRefresh: true);
        if ($changed > 0) {
            app(AdminNotifier::class)->notification(
                title: $changed === 1 ? 'Component updated' : $changed.' components updated',
                status: 'success',
            );
        }
    }
}
