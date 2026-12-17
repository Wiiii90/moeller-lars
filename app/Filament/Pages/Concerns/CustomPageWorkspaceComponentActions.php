<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\CustomPageComponentPageService;
use App\Domain\Content\CustomPageEditorialService;
use App\Filament\Support\AdminRowAction;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\Dialogs\PageDeletionImpact;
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
    private function placeSortedComponent(string $componentId, int $position, int|string|null $groupId): void
    {
        if (! $this->componentReorderEnabled()) {
            return;
        }
        try {
            $changed = app(CustomPageEditorialService::class)->placeLayoutComponent(
                $this->settings(), $componentId, $position, (string) ($groupId ?? 'root'),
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

    public function sortComponent(string $componentId, int $position, int|string|null $groupId = null): void
    {
        $this->placeSortedComponent($componentId, $position, $groupId ?? 'root');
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
        try {
            $block = $this->componentAt($index, $type);
            $block['published'] = $published;
            $changed = app(CustomPageEditorialService::class)->updateBlock($this->settings(), $index, $type, $block);
        } catch (ValidationException $exception) {
            $this->notifyComponentValidationFailure('Component publication unchanged', $exception);

            return;
        }
        $this->reloadWorkspace(navigationChanged: $changed && in_array($type, CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true));
        if ($changed) {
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
        try {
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
                    ) || $changed;
                }

                return $changed;
            });
        } catch (ValidationException $exception) {
            $this->notifyComponentValidationFailure('Selection publication unchanged', $exception);

            return;
        }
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
            ->disabled(fn (): bool => ! $this->hasLayoutComponents())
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
        if ($panel !== 'settings') {
            $this->syncCustomPreviewFocus(forceRefresh: true);
        }

        // Only a missing Selected editor or freshly reloaded Settings data
        // needs a full Filament/Workspace morph. The pane already switched.
        if (! $needsSelectedMount && $panel !== 'settings') {
            $this->skipRender();
        }
    }

    /** Canvas drag changes the canonical layout-area relationship, not table markup. */
    public function sortStageComponent(string $componentId, int $position, int|string|null $groupId = null): void
    {
        try {
            $changed = app(CustomPageEditorialService::class)->placeLayoutComponent(
                $this->settings(), $componentId, $position, (string) ($groupId ?? 'root'),
            );
            if (! $changed) {
                return;
            }

            $this->clearSelections();
            $this->reloadWorkspace();
            app(AdminNotifier::class)->notification(title: 'Layout placement updated', status: 'success');
        } catch (ValidationException $exception) {
            $this->reloadWorkspace();
            $this->stageValidationFailure('Layout placement unchanged', $exception);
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
                $data['copy_from_page_id'] ?? null,
            );
            if (! $changed) {
                return;
            }

            $this->discardStageComponent();
            $this->reloadWorkspace(navigationChanged: true);
            app(AdminNotifier::class)->notification(title: 'Component created', status: 'success');
        } catch (ValidationException $exception) {
            $this->stageValidationFailure('Component was not created', $exception, $this->customStageNewForm->getStatePath());
        }
    }

    public function setTableComponentLayout(int $index, string $type, string $destination): void
    {
        try {
            $component = $this->componentAt($index, $type);
            if ($type === 'layout') {
                throw ValidationException::withMessages([
                    'component' => 'Layouts must remain at the top level.',
                ]);
            }
            $destination = $destination === '' ? 'root' : $destination;
            if (! array_key_exists($destination, $this->componentPlacementOptions())) {
                throw ValidationException::withMessages([
                    'component' => 'Choose a valid Layout and Area.',
                ]);
            }
            // The same domain service owns table drag, visual Layout drag,
            // and explicit parent/Area choices. Drop-down placement appends
            // to the chosen Area; the root value restores Full width.
            $changed = app(CustomPageEditorialService::class)->placeLayoutComponent(
                $this->settings(), (string) $component['id'], PHP_INT_MAX,
                $destination,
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

    private function stageValidationFailure(string $title, ValidationException $exception, ?string $statePath = null): void
    {
        if ($statePath !== null) {
            foreach ($this->componentValidationErrors($exception, $statePath) as $field => $errors) {
                foreach ($errors as $error) {
                    if (! in_array($error, $this->getErrorBag()->get($field), true)) {
                        $this->addError($field, $error);
                    }
                }
            }
        }
        $this->notifyComponentValidationFailure($title, $exception);
    }

    private function notifyComponentValidationFailure(string $title, ValidationException $exception): void
    {
        $messages = array_merge(...array_values($exception->errors()));
        app(AdminNotifier::class)->notification(
            title: $title,
            body: $messages[0] ?? 'The change could not be saved.',
            status: 'danger',
        );
    }

    /** Filament's native form rules can fail before the action callback runs. */
    protected function onValidationError(ValidationException $exception): void
    {
        parent::onValidationError($exception);

        $title = match ($this->getMountedAction()?->getName()) {
            'addComponent' => 'Component was not created',
            'editComponent' => 'Component unchanged',
            default => null,
        };
        if ($title !== null) {
            $this->notifyComponentValidationFailure($title, $exception);
        }
    }

    public function addComponentAction(): Action
    {
        $action = Action::make('addComponent')
            ->label('Add component')
            ->fillForm(fn (array $arguments): array => [
                'type' => ($arguments['initialType'] ?? null) === 'layout' ? 'layout' : 'text',
                'layout_area_id' => is_string($arguments['layoutAreaId'] ?? null) && $arguments['layoutAreaId'] !== ''
                    ? $arguments['layoutAreaId'] : 'root',
                'layout_divider_before' => 'none',
                'publication_state' => app(AdminAutoPublishPreferences::class)->enabled(AdminAutoPublishPreferences::CUSTOM_PAGE)
                    ? 'published' : 'unpublished',
                'media_asset_id' => null,
                ...CustomPageSetting::emptySpaceDimensions([]),
            ])
            ->schema($this->componentEditorSchema())
            ->modalHeading(__('Add component'))
            ->action(function (array $data): void {
                try {
                    app(CustomPageEditorialService::class)->addBlock(
                        $this->settings(), $this->componentPayload($data), $this->componentPlacement($data),
                        $data['copy_from_page_id'] ?? null,
                    );
                } catch (ValidationException $exception) {
                    $this->throwComponentDialogValidation('Component was not created', $exception);
                }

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
                if (! CustomPageSetting::isEditorComponentType($block['type'] ?? null)) {
                    throw ValidationException::withMessages(['component' => 'This legacy component can only be deleted.']);
                }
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
                        $this->throwComponentDialogValidation('Component unchanged', $exception);
                    }
                    $this->editingComponentOriginal = $this->settings()->components()[$index];
                    if (! $changed) {
                        return;
                    }

                    $this->loadComponentProjection(contentChanged: true);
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
                    $this->throwComponentDialogValidation('Component unchanged', $exception);
                }
                $this->editingComponentOriginal = $this->settings()->components()[$index];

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
        if (in_array($key, [
            'heading_enabled', 'heading_alignment', 'heading_divider', 'contact_form_enabled',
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
            $this->throwComponentDialogValidation('Component unchanged', $exception);
        }
        $this->editingComponentOriginal = $this->componentAt($index, 'contact');
        if (! $changed) {
            return;
        }
        $this->loadComponentProjection();
        $this->forceRender();
        app(AdminNotifier::class)->notification(title: 'Component saved', status: 'success');
    }

    private function throwComponentDialogValidation(string $title, ValidationException $exception): never
    {
        $this->notifyComponentValidationFailure($title, $exception);

        throw ValidationException::withMessages(
            $this->componentValidationErrors($exception, $this->getMountedActionSchema()->getStatePath()),
        );
    }

    /** @return array<string, list<string>> */
    private function componentValidationErrors(ValidationException $exception, string $statePath): array
    {
        $errors = [];
        foreach ($exception->errors() as $field => $messages) {
            $path = str_starts_with($field, $statePath.'.')
                ? $field : $statePath.'.'.($field === 'component' ? 'type' : $field);
            $errors[$path] = $messages;
        }

        return $errors;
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

            return PageDeletionImpact::describe(
                'Changing '.(self::COMPONENT_LABELS[$oldType] ?? $oldType)
                    .' to '.(self::COMPONENT_LABELS[$targetType] ?? $targetType)
                    .' can remove component-specific content that cannot be carried over.',
                $oldType === $targetType ? [] : $this->componentDeleteImpactGroups([$this->componentDeleteTarget($arguments)]),
            );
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
            condition: fn (array $arguments): bool => $this->componentTypeChangeLosesContent($arguments)
                || ($this->actionComponentTarget($arguments)[1] !== $this->actionTargetComponentType($arguments)
                    && $this->componentDeleteImpactGroups([$this->componentDeleteTarget($arguments)]) !== []),
        );
    }

    public function deleteComponentAction(): Action
    {
        $action = Action::make('deleteComponent')
            ->label('Delete')
            ->color('danger')
            ->action(function (array $arguments): void {
                [$index, $type] = $this->actionComponentTarget($arguments);
                try {
                    $changed = app(CustomPageEditorialService::class)->deleteBlock($this->settings(), $index, $type);
                } catch (ValidationException $exception) {
                    $this->notifyComponentValidationFailure('Component not deleted', $exception);

                    return;
                }
                if (! $changed) {
                    return;
                }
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
            fn (array $arguments): string => PageDeletionImpact::describe(
                ($arguments['componentType'] ?? null) === CustomPageSetting::RETIRED_LEGAL_COMPONENT
                    ? 'This legacy Legal Disclaimer will be removed from Working. If it is on the published site, it remains there until you commit the change.'
                    : 'The component will be removed from Working.',
                $this->componentDeleteImpactGroups([$this->componentDeleteTarget($arguments)]),
            ),
            submitLabel: 'Delete',
            danger: true,
            condition: fn (array $arguments): bool => ($arguments['componentType'] ?? null) === CustomPageSetting::RETIRED_LEGAL_COMPONENT
                || ! $this->customPageDeleteWithoutConfirmation()
                || $this->componentDeleteImpactGroups([$this->componentDeleteTarget($arguments)]) !== [],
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
                try {
                    $changed = app(CustomPageEditorialService::class)->deleteBlocks($this->settings(), $parents);
                } catch (ValidationException $exception) {
                    $this->notifyComponentValidationFailure('Selection not deleted', $exception);

                    return;
                }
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
            fn (): string => PageDeletionImpact::describe(
                'The selected components will be removed from Working.',
                $this->componentDeleteImpactGroups($this->selectedComponentTargetData()),
            ),
            submitLabel: 'Delete',
            danger: true,
            condition: fn (): bool => ! $this->customPageDeleteWithoutConfirmation()
                || $this->componentDeleteImpactGroups($this->selectedComponentTargetData()) !== [],
        );
    }

    /** @return array{index:int,type:string} */
    private function componentDeleteTarget(array $arguments): array
    {
        [$index, $type] = $this->actionComponentTarget($arguments);

        return ['index' => $index, 'type' => $type];
    }

    /** @param list<array{index:int,type:string}> $targets
     * @return list<array{parent:string,children:list<array{label:string,type:string}>}>
     */
    private function componentDeleteImpactGroups(array $targets): array
    {
        $settings = $this->settings();
        $service = app(CustomPageComponentPageService::class);
        $children = [];

        foreach ($targets as $target) {
            if (! in_array($target['type'], CustomPageSetting::EMBEDDED_COMPONENT_TYPES, true)) {
                continue;
            }

            $block = $this->componentAt($target['index'], $target['type'], $settings);
            if (CustomPageComponentPageService::isReference($block)) {
                continue;
            }
            $page = $service->resolve($settings, $block, required: false);
            if ($page === null) {
                continue;
            }

            $children[(int) $page->getKey()] = [
                'label' => trim((string) ($page->getAttribute('navigation_label') ?: $page->getAttribute('title'))),
                'type' => self::COMPONENT_LABELS[$target['type']],
            ];
        }

        if ($children === []) {
            return [];
        }

        $parent = $settings->siteSection;

        return [[
            'parent' => trim((string) ($parent->getAttribute('navigation_label') ?: $parent->getAttribute('title'))),
            'children' => array_values($children),
        ]];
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
        if (! is_numeric($index) || ! is_string($type) || ! in_array($type, CustomPageSetting::COMPONENT_TYPES, true)) {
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
    private function componentAt(int $index, string $expectedType, ?CustomPageSetting $settings = null): array
    {
        $block = ($settings ?? $this->settings())->components()[$index] ?? null;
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
