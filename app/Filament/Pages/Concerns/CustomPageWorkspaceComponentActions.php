<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\CustomPageEditorialService;
use App\Domain\Content\LayoutColumnWidths;
use App\Filament\Support\AdminRowAction;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\CustomPageSetting;
use Filament\Actions\Action;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait CustomPageWorkspaceComponentActions
{
    #[Locked]
    public ?array $editingComponentOriginal = null;

    public function moveComponent(int $index, string $type, string $direction): void
    {
        if (! $this->componentReorderEnabled()) {
            return;
        }

        $changed = app(CustomPageEditorialService::class)->moveBlock($this->settings(), $index, $type, $direction);
        $this->clearSelections();
        $this->reloadWorkspace();

        if ($changed) {
            app(AdminNotifier::class)->notification(
                title: 'Component order updated',
                status: 'success',
            );
        }
    }

    /** One native Livewire Sortable entry for every hierarchy level.
     * The destination group ID alone determines the new parent. */
    private function placeSortedComponent(string $target, int $position, int|string|null $groupId): void
    {
        if (! $this->componentReorderEnabled()) {
            return;
        }
        try {
            $changed = app(CustomPageEditorialService::class)->placeLayoutComponent(
                $this->settings(), $target, $position, (string) ($groupId ?? 'root'),
            );
            $this->clearSelections();
            $this->reloadWorkspace();
            if ($changed) {
                app(AdminNotifier::class)->notification(title: 'Component placement updated', status: 'success');
            }
        } catch (ValidationException $exception) {
            $this->reloadWorkspace();
            $this->stageValidationFailure('Component placement unchanged', $exception);
        }
    }

    public function sortComponent(string $target, int $position, int|string|null $groupId = null): void
    {
        $this->placeSortedComponent($target, $position, $groupId ?? 'root');
    }

    public function moveSelected(string $direction): void
    {
        if (! $this->componentReorderEnabled()) {
            return;
        }
        if (! in_array($direction, ['up', 'down'], true)) {
            throw ValidationException::withMessages(['component' => 'Invalid move direction.']);
        }
        $targets = $this->selectedComponentTargetData();
        if ($targets === []) {
            return;
        }
        $changed = app(CustomPageEditorialService::class)->moveSelectedBlocks(
            $this->settings(), $targets, $direction,
        );
        $count = count($targets);
        $this->clearSelections();
        $this->reloadWorkspace();
        if ($changed) {
            app(AdminNotifier::class)->notification(
                title: 'Selection moved',
                body: $count.' selected '.($count === 1 ? 'component' : 'components').' moved.',
                status: 'success',
            );
        }
    }

    public function setComponentPublished(int $index, string $type, bool $published): void
    {
        $block = $this->componentAt($index, $type);
        $block['published'] = $published;
        $changed = app(CustomPageEditorialService::class)->updateBlock($this->settings(), $index, $type, $block);
        $this->loadComponentProjection();
        if ($changed) {
            if (in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                $this->dispatch('refresh-sidebar');
            }
            app(AdminNotifier::class)->notification(
                $published ? 'Component published' : 'Component unpublished',
                status: 'success',
            );
        }
    }

    public function publishSelected(): void
    {
        $this->setSelectedPublished(true);
    }

    public function unpublishSelected(): void
    {
        $this->setSelectedPublished(false);
    }

    private function setSelectedPublished(bool $published): void
    {
        $targets = $this->selectedComponentTargetData();
        if ($targets === []) {
            return;
        }
        $changed = DB::transaction(function () use ($targets, $published): bool {
            $changed = false;
            foreach ($targets as $target) {
                $block = $this->componentAt($target['index'], $target['type']);
                if (CustomPageSetting::componentPublished($block) === $published) {
                    continue;
                }
                $block['published'] = $published;
                $changed = app(CustomPageEditorialService::class)->updateBlock(
                    $this->settings(), $target['index'], $target['type'], $block,
                ) || $changed;            }

            return $changed;
        });
        $this->clearSelections();
        $this->reloadWorkspace(navigationChanged: $changed);
        if ($changed) {
            app(AdminNotifier::class)->notification(
                title: $published ? 'Selection published' : 'Selection unpublished',
                status: 'success',
            );
        }
    }

    /** A single canonical Layout canvas, mounted as a Viewer-style dialog. */
    public function layoutCanvasAction(): Action
    {
        $action = Action::make('layoutCanvas')
            ->label('Layout')
            ->modalHeading(__('Layout'))
            ->modalContent(fn () => view('filament.pages.partials.custom-page-layout-dialog'));

        return AdminDialog::viewer($action, AdminDialogSize::Large);
    }

    public function showCustomStagePanel(string $panel): void
    {
        if (! in_array($panel, ['create', 'selected', 'settings'], true)
            || ($panel === 'selected' && $this->customStageSelectedIds() === [])) {
            return;
        }

        // Tabs are locally visible first. Deferred Livewire synchronization
        // may already have set this panel before its action is invoked.
        if ($this->selectedCustomComponentId !== null) {
            $this->rememberCustomSelectedEdit(false);
        }
        $this->customStagePanel = $panel;
        $needsSelectedMount = $panel === 'selected'
            && ! in_array($this->selectedCustomComponentId, $this->customStageSelectedIds(), true);
        if ($panel === 'settings') {
            $this->refreshCustomStageSettings();
        } elseif ($needsSelectedMount) {
            $this->loadCustomSelectedComponent($this->customStageSelectedIds()[0]);
        }
        $this->syncCustomPreviewFocus();

        // Only a missing Selected editor or freshly reloaded Settings data
        // needs a full Filament/Workspace morph. The pane already switched.
        if (! $needsSelectedMount && $panel !== 'settings') {
            $this->skipRender();
        }
    }

    public function focusStageComponent(int $index, string $type): void
    {
        try {
            $block = $this->componentAt($index, $type);
        } catch (ValidationException $exception) {
            $this->stageValidationFailure('Component selection changed', $exception);
            return;
        }

        $this->stageLayoutFocusedTarget = $index.':'.$type;
        $this->stageSelectedLayoutId = $type === 'layout' ? (string) ($block['id'] ?? '') : null;
        $this->refreshCustomStageLayoutForm();
        $this->syncCustomPreviewFocus(forceRefresh: true);
    }

    /** Canvas drag changes the canonical layout-area relationship, not table markup. */
    public function sortStageComponent(string $target, int $position, int|string|null $groupId = null): void
    {
        try {
            $selectedLayoutId = $this->stageSelectedLayoutId;
            $changed = app(CustomPageEditorialService::class)->placeLayoutComponent(
                $this->settings(), $target, $position, (string) ($groupId ?? 'root'),
            );
            if (! $changed) {
                return;
            }

            // Index-based table targets must be cleared after reordering.
            // A selected Layout, however, has a persistent ID: restore that
            // inspector after refreshing rather than collapsing it on drop.
            $this->clearSelections();
            $this->reloadWorkspace();
            if ($selectedLayoutId !== null && ($selected = $this->stageLayoutById($selectedLayoutId)) !== null) {
                $this->stageSelectedLayoutId = $selectedLayoutId;
                $this->stageLayoutFocusedTarget = $selected['index'].':layout';
                $this->refreshCustomStageLayoutForm();
            }

            app(AdminNotifier::class)->notification(title: 'Layout placement updated', status: 'success');
        } catch (ValidationException $exception) {
            $this->reloadWorkspace();
            $this->stageValidationFailure('Layout placement unchanged', $exception);
        }
    }

    /** Immediate Layout edits share the same domain resize/validation owner as Edit. */
    public function setStageLayoutProperty(string $field, mixed $value): void
    {
        if (! in_array($field, ['name', 'layout_mode', 'columns', 'rows'], true)
            || $this->stageSelectedLayoutId === null) {
            return;
        }

        $selected = $this->stageLayoutById($this->stageSelectedLayoutId);
        if ($selected === null) {
            $this->stageSelectedLayoutId = null;
            $this->refreshCustomStageLayoutForm();

            return;
        }

        $old = $selected['block'];
        $name = $field === 'name' ? (string) $value : (string) ($old['name'] ?? '');
        $columns = $field === 'columns' ? (int) $value : (int) $old['columns'];
        $mode = $field === 'layout_mode' ? (string) $value : (string) ($old['layout_mode'] ?? 'rows');
        $rows = $mode === 'columns' ? 1 : ($field === 'rows' ? (int) $value : (int) $old['rows']);
        $widths = LayoutColumnWidths::resize(LayoutColumnWidths::forBlock($old), $columns);

        try {
            $updated = array_replace($old, CustomPageSetting::layoutBlock(
                CustomPageSetting::componentPublished($old),
                $columns, $rows, (string) ($old['gap'] ?? 'medium'),
                $old, (string) ($old['column_layout'] ?? 'equal'), $mode,
                $widths, $name,
            ));
            $changed = app(CustomPageEditorialService::class)->updateBlock(
                $this->settings(), $selected['index'], 'layout', $updated, $old,
            );
            $this->reloadWorkspace();
            $this->refreshCustomStageLayoutForm();
            if ($changed) {
                app(AdminNotifier::class)->notification(title: 'Layout updated', status: 'success');
            }
        } catch (ValidationException $exception) {
            $this->refreshCustomStageLayoutForm();
            $this->stageValidationFailure('Layout unchanged', $exception);
        }
    }

    /** @param list<int> $widths */
    public function setStageLayoutColumnWidths(array $widths): void
    {
        if ($this->stageSelectedLayoutId === null) {
            return;
        }
        $selected = $this->stageLayoutById($this->stageSelectedLayoutId);
        if ($selected === null) {
            return;
        }

        $original = $selected['block'];
        try {
            $validated = LayoutColumnWidths::validated($widths, (int) $original['columns']);
            $changed = app(CustomPageEditorialService::class)->updateBlock(
                $this->settings(), $selected['index'], 'layout',
                [...$original, 'column_widths' => $validated], $original,
            );
            $this->reloadWorkspace();
            $this->refreshCustomStageLayoutForm();
            if ($changed) {
                app(AdminNotifier::class)->notification(title: 'Layout updated', status: 'success');
            }
        } catch (ValidationException $exception) {
            $this->refreshCustomStageLayoutForm();
            $this->stageValidationFailure('Layout unchanged', $exception);
        }
    }

    public function discardStageComponent(): void
    {
        $this->customStageNewForm->fill($this->defaultCustomStageNew());
        $this->syncCustomPreviewFocus(forceRefresh: true);
    }

    public function createStageComponent(): void
    {
        try {
            $data = $this->customStageNewForm->getState();
            $changed = app(CustomPageEditorialService::class)->addBlock(
                $this->settings(),
                $this->componentPayload($data),
                $this->componentPlacement($data),
            );
            if (! $changed) {
                return;
            }

            $this->discardStageComponent();
            $this->reloadWorkspace(navigationChanged: true);
            app(AdminNotifier::class)->notification(title: 'Component created', status: 'success');
        } catch (ValidationException $exception) {
            $this->stageValidationFailure('Component was not created', $exception);
        }
    }

    public function setTableComponentLayout(int $index, string $type, string $destination): void
    {
        try {
            $this->componentAt($index, $type);
            if ($type === 'layout') {
                throw ValidationException::withMessages([
                    'component' => 'Layouts must remain at the top level.',
                ]);
            }
            if ($destination !== '' && ! array_key_exists($destination, $this->layoutAreaOptions())) {
                throw ValidationException::withMessages([
                    'component' => 'Choose a valid Layout and Area.',
                ]);
            }
            // The same domain service owns table drag, visual Layout drag,
            // and explicit parent/Area choices. Drop-down placement appends
            // to the chosen Area; the root value restores Full width.
            $changed = app(CustomPageEditorialService::class)->placeLayoutComponent(
                $this->settings(), $index.':'.$type, PHP_INT_MAX,
                $destination === '' ? 'root' : $destination,
            );
            $this->reloadWorkspace();
            if ($changed) {
                app(AdminNotifier::class)->notification(title: 'Layout assignment updated', status: 'success');
            }
        } catch (ValidationException $exception) {
            $this->reloadWorkspace();
            $this->stageValidationFailure('Layout assignment unchanged', $exception);
        }
    }

    private function stageValidationFailure(string $title, ValidationException $exception): void
    {
        $messages = array_merge(...array_values($exception->errors()));
        app(AdminNotifier::class)->notification(
            title: $title,
            body: $messages[0] ?? 'The change could not be saved.',
            status: 'danger',
        );
    }

    public function addComponentAction(): Action
    {
        $action = Action::make('addComponent')
            ->label('Add component')
            ->fillForm(fn (array $arguments): array => [
                'type' => ($arguments['initialType'] ?? null) === 'layout' ? 'layout' : 'text',
                'layout_area_id' => is_string($arguments['layoutAreaId'] ?? null) ? $arguments['layoutAreaId'] : null,
                'layout_divider_before' => 'none',
                'publication_state' => app(AdminAutoPublishPreferences::class)->enabled(AdminAutoPublishPreferences::CUSTOM_PAGE)
                    ? 'published' : 'unpublished',
                'media_asset_id' => null,
            ])
            ->schema($this->componentEditorSchema())
            ->modalHeading(__('Add component'))
            ->action(function (array $data): void {
                app(CustomPageEditorialService::class)->addBlock(
                    $this->settings(), $this->componentPayload($data), $this->componentPlacement($data),
                );

                $this->clearSelections();
                $this->reloadWorkspace(navigationChanged: true);
                app(AdminNotifier::class)->notification(
                    title: 'Component added',
                    status: 'success',
                );
            });

        return AdminDialog::create($action, 'Add component', AdminDialogSize::Large);
    }

    public function editComponentAction(): Action
    {
        $action = Action::make('editComponent')
            ->label('Edit')
            ->fillForm(function (array $arguments): array {
                $block = $this->actionComponent($arguments);
                $this->editingComponentOriginal = $block;

                return $this->componentEditorData($block);
            })
            ->schema(fn (array $arguments): array => $this->componentEditorSchema(
                onTypeChange: function (mixed $state) use ($arguments): void {
                    $target = is_string($state) ? $state : '';
                    [, $currentType] = $this->actionComponentTarget($arguments);
                    if ($target === $currentType || ! array_key_exists($target, self::COMPONENT_LABELS)) {
                        return;
                    }
                    $this->replaceMountedAction('changeComponentType', [
                        ...$arguments,
                        'targetType' => $target,
                    ]);
                },
                onContactChange: function (string $key, mixed $value) use ($arguments): void {
                    [$index, $type] = $this->actionComponentTarget($arguments);
                    if ($type === 'contact') {
                        $this->persistContactEditorField($index, $key, $value);
                    }
                },
                onImageChange: function (mixed $state) use ($arguments): void {
                    [$index, $type] = $this->actionComponentTarget($arguments);
                    if (! in_array($type, CustomPageSetting::MEDIA_COMPONENT_TYPES, true)) {
                        return;
                    }

                    try {
                        $id = filter_var($state, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                        if ($id === false) {
                            throw ValidationException::withMessages(['media_asset_id' => 'Choose a matching media file from Storage.']);
                        }
                        $existing = $this->componentAt($index, $type);
                        $changed = app(CustomPageEditorialService::class)->updateBlock(
                            $this->settings(),
                            $index,
                            $type,
                            [...$existing, 'media_asset_id' => $id],
                            $this->editingComponentOriginal,
                        );
                    } catch (ValidationException $exception) {
                        $this->throwComponentEditValidation($exception);
                    }
                    $this->editingComponentOriginal = $this->settings()->components()[$index];
                    if (! $changed) {
                        return;
                    }

                    $this->clearSelections();
                    $this->loadComponentProjection();
                    $this->forceRender();
                    app(AdminNotifier::class)->notification(
                        title: 'Component saved',
                        status: 'success',
                    );
                },
            ))
            ->modalHeading(__('Edit component'))
            ->extraModalFooterActions(fn (array $arguments): array => $this->componentEditHeaderActions($arguments))
            ->action(function (array $data, array $arguments): void {
                [$index, $type] = $this->actionComponentTarget($arguments);
                $existing = $this->actionComponent($arguments);
                if (($data['type'] ?? null) !== $type) {
                    return; // A type change is handled by changeComponentType.
                }

                try {
                    $payload = $this->componentPayload($data, $existing);
                    $changed = app(CustomPageEditorialService::class)->updateBlock(
                        $this->settings(), $index, $type, $payload, $this->editingComponentOriginal,
                        $this->componentPlacement($data),
                    );
                } catch (ValidationException $exception) {
                    $this->throwComponentEditValidation($exception);
                }
                $this->editingComponentOriginal = $this->settings()->components()[$index];

                $this->clearSelections();
                $this->reloadWorkspace(navigationChanged: $changed);
                if ($changed) {
                    $this->forceRender();
                    app(AdminNotifier::class)->notification(
                        title: 'Component saved',
                        status: 'success',
                    );
                }
            });

        return AdminDialog::edit($action, AdminDialogSize::Large);
    }

    /**
     * Autosave exactly one Contact field through the existing Custom Page
     * editorial mutation. Sibling settings are rebuilt from the current
     * persisted block, never overwritten by a stale modal snapshot.
     */
    private function persistContactEditorField(int $index, string $key, mixed $value): void
    {
        $existing = $this->componentAt($index, 'contact');
        $data = $this->componentEditorData($existing);
        if (str_starts_with($key, 'contact_social_selected.')) {
            $platform = substr($key, strlen('contact_social_selected.'));
            if (! array_key_exists($platform, $this->availableSocialPlatforms)) {
                return;
            }
            $data['contact_social_selected'][$platform] = (bool) $value;
        } elseif (in_array($key, [
            'heading_enabled', 'heading_alignment', 'heading_divider', 'contact_email_enabled',
            'contact_social_enabled', 'contact_form_enabled',
        ], true)) {
            $data[$key] = $value;
        } else {
            throw new \InvalidArgumentException('Unknown Contact field.');
        }

        try {
            $payload = $this->contactComponentPayload(
                $data, CustomPageSetting::componentPublished($existing), $existing,
            );
            $editor = app(CustomPageEditorialService::class);
            $changed = $editor->updateBlock(
                $this->settings(), $index, 'contact', $payload, $this->editingComponentOriginal,
            );
        } catch (ValidationException $exception) {
            $this->throwComponentEditValidation($exception);
        }
        $this->editingComponentOriginal = $this->componentAt($index, 'contact');
        if (! $changed) {
            return;
        }
        $this->loadComponentProjection();
        $this->forceRender();
        app(AdminNotifier::class)->notification(title: 'Component saved', status: 'success');
    }

    private function throwComponentEditValidation(ValidationException $exception): never
    {
        $path = $this->getMountedActionSchema()->getStatePath();
        $errors = [];
        foreach ($exception->errors() as $field => $messages) {
            $errors[$path.'.'.($field === 'component' ? 'type' : $field)] = $messages;
        }
        throw ValidationException::withMessages($errors);
    }

    /** @param array<string,mixed> $target */
    private function retargetComponentEditor(array $target): void
    {
        $this->cacheAction($this->editComponentAction());
        $this->replaceMountedAction('editComponent', $target);
    }

    /** @param array<string,mixed> $arguments
     * @return list<Action>
     */
    private function componentEditHeaderActions(array $arguments): array
    {
        [$index, $type] = $this->actionComponentTarget($arguments);
        $block = $this->componentAt($index, $type);
        $count = count($this->settings()->components());
        $target = ['componentIndex' => $index, 'componentType' => $type];
        $actions = [];

        foreach (['up' => AdminRowAction::MoveUp, 'down' => AdminRowAction::MoveDown] as $direction => $role) {
            $canMove = $this->componentReorderEnabled() && ($direction === 'up' ? $index > 0 : $index < $count - 1);
            $actions[] = AdminDialog::headerAction('dialogMove'.ucfirst($direction), $role, function () use ($index, $type, $direction): void {
                $this->moveComponent($index, $type, $direction);
                $nextIndex = $index + ($direction === 'up' ? -1 : 1);
                $this->retargetComponentEditor(['componentIndex' => $nextIndex, 'componentType' => $type]);
            })->disabled(! $canMove);
        }

        $published = CustomPageSetting::componentPublished($block);
        $actions[] = AdminDialog::headerAction(
            'dialogTogglePublication',
            $published ? AdminRowAction::Unpublish : AdminRowAction::Publish,
            function () use ($index, $type, $published, $target): void {
                $this->setComponentPublished($index, $type, ! $published);
                $this->retargetComponentEditor($target);
            },
        );
        $actions[] = AdminDialog::headerAction('dialogDeleteComponent', AdminRowAction::Delete, function () use ($target): void {
            $this->replaceMountedAction('deleteComponent', $target);
        })->disabled(! CustomPageSetting::canDeleteComponent($block, $this->settings()->components()));

        return $actions;
    }

    public function changeComponentTypeAction(): Action
    {
        $description = function (array $arguments): string {
            [, $oldType] = $this->actionComponentTarget($arguments);
            $targetType = $this->actionTargetComponentType($arguments);

            return 'Changing '.(self::COMPONENT_LABELS[$oldType] ?? $oldType)
                .' to '.(self::COMPONENT_LABELS[$targetType] ?? $targetType)
                .' can remove component-specific content that cannot be carried over.';
        };

        $action = Action::make('changeComponentType')
            ->label('Change component type')
            ->action(function (array $arguments): void {
                [$index, $oldType] = $this->actionComponentTarget($arguments);
                $targetType = $this->actionTargetComponentType($arguments);
                $changed = app(CustomPageEditorialService::class)->convertBlock($this->settings(), $index, $oldType, $targetType);
                $this->clearSelections();
                $this->reloadWorkspace(navigationChanged: $changed);

                if ($changed) {
                    app(AdminNotifier::class)->notification(
                        title: 'Component type updated',
                        status: 'success',
                    );
                }
            });

        return AdminDialog::confirm(
            $action,
            'Change type?',
            $description,
            'Change type',
            condition: fn (array $arguments): bool => $this->componentTypeChangeLosesContent($arguments),
        );
    }

    public function deleteComponentAction(): Action
    {
        $action = Action::make('deleteComponent')
            ->label('Delete')
            ->color('danger')
            ->action(function (array $arguments): void {
                [$index, $type] = $this->actionComponentTarget($arguments);
                app(CustomPageEditorialService::class)->deleteBlock($this->settings(), $index, $type);
                $this->clearSelections();
                $this->reloadWorkspace(navigationChanged: true);
                app(AdminNotifier::class)->notification(
                    title: 'Component deleted',
                    status: 'success',
                );
            });

        return AdminDialog::confirm(
            $action,
            'Delete component?',
            submitLabel: 'Delete',
            danger: true,
            condition: fn (): bool => ! $this->customPageDeleteWithoutConfirmation(),
        );
    }

    public function deleteSelectedAction(): Action
    {
        $action = Action::make('deleteSelected')
            ->label('Delete selected')
            ->color('danger')
            ->action(function (): void {
                $parents = $this->selectedComponentTargetData();
                if ($parents === []) {
                    return;
                }
                $changed = app(CustomPageEditorialService::class)->deleteBlocks($this->settings(), $parents);
                if (! $changed) {
                    return;
                }
                $count = count($parents);
                $this->clearSelections();
                $this->reloadWorkspace(navigationChanged: true);
                app(AdminNotifier::class)->notification(
                    title: 'Selection deleted',
                    body: $count.' selected '.($count === 1 ? 'item' : 'items').' processed.',
                    status: 'success',
                );
            });

        return AdminDialog::confirm(
            $action,
            'Delete items?',
            submitLabel: 'Delete',
            danger: true,
            condition: fn (): bool => ! $this->customPageDeleteWithoutConfirmation(),
        );
    }

    /** @return list<array{index:int,type:string}> */
    private function selectedComponentTargetData(): array
    {
        $targets = [];
        foreach (array_values(array_unique($this->selectedComponentTargets)) as $target) {
            if (! str_contains($target, ':')) {
                continue;
            }
            [$position, $type] = explode(':', $target, 2);
            if (! array_key_exists($type, self::COMPONENT_LABELS)) {
                continue;
            }
            if (ctype_digit($position)) {
                $targets[] = ['index' => (int) $position, 'type' => $type];
            }
        }

        return $targets;
    }

    /** @return array{0:int,1:string} */
    private function actionComponentTarget(array $arguments): array
    {
        $index = $arguments['componentIndex'] ?? null;
        $type = $arguments['componentType'] ?? null;
        if (! is_numeric($index) || ! is_string($type) || ! array_key_exists($type, self::COMPONENT_LABELS)) {
            throw ValidationException::withMessages(['component' => 'The selected component is invalid.']);
        }

        return [(int) $index, $type];
    }

    /**
     * Read the persisted component at its absolute sequence index. The type
     * is part of the action target: reject a row that was reordered or
     * converted since the action was rendered.
     *
     * @return array<string, mixed>
     */
    private function componentAt(int $index, string $expectedType): array
    {
        $block = $this->settings()->components()[$index] ?? null;
        if (! is_array($block) || ($block['type'] ?? null) !== $expectedType) {
            throw ValidationException::withMessages([
                'component' => 'This component changed. Reload the workspace and try again.',
            ]);
        }

        return $block;
    }

    private function actionTargetComponentType(array $arguments): string
    {
        $type = $arguments['targetType'] ?? null;
        if (! is_string($type) || ! array_key_exists($type, self::COMPONENT_LABELS)) {
            throw ValidationException::withMessages(['component' => 'Choose a supported component type.']);
        }

        return $type;
    }

    private function componentTypeChangeLosesContent(array $arguments): bool
    {
        return app(CustomPageEditorialService::class)->conversionLosesContent(
            $this->actionComponent($arguments),
            $this->actionTargetComponentType($arguments),
        );
    }

    /** @return array<string, mixed> */
    private function actionComponent(array $arguments): array
    {
        [$index, $type] = $this->actionComponentTarget($arguments);

        return $this->componentAt($index, $type);
    }
}
