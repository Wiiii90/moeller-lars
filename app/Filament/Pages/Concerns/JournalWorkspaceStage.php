<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\BlogEditorialService;
use App\Domain\Content\ExhibitionEditorialService;
use App\Domain\Content\JournalSettingsService;
use App\Domain\Content\JournalTemplate;
use App\Filament\Support\JournalEntryEditorSchema;
use App\Filament\Support\JournalEntryEditorState;
use App\Models\BlogPost;
use App\Models\Exhibition;
use Filament\Facades\Filament;
use Filament\Forms\Components\RichEditor;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

trait JournalWorkspaceStage
{
    /** The only unsaved creation form; it submits directly to the Journal table. */
    public array $newJournalFormData = [];

    /** @var array<int,array{form:array<string,mixed>,original:array<string,mixed>,dirty:bool}> */
    #[Locked]
    public array $selectedJournalEdits = [];

    public ?int $selectedJournalEntryId = null;

    public array $selectedJournalFormData = [];

    public string $journalStagePanel = 'new';

    public function journalNewForm(Schema $schema): Schema
    {
        return JournalEntryEditorSchema::stageEditor($schema, $this->journalTemplate(), creating: true)
            ->statePath('newJournalFormData');
    }

    public function journalSelectedForm(Schema $schema): Schema
    {
        return JournalEntryEditorSchema::stageEditor($schema, $this->journalTemplate(), creating: false)
            ->statePath('selectedJournalFormData');
    }

    private function defaultNewJournalEntry(): array
    {
        return [
            ...app(JournalSettingsService::class)->editorDefaults($this->section()),
            'title' => '',
            // Only New Blog owns these transient presentation toggles.
            ...($this->journalTemplate() === JournalTemplate::Blog ? [
                'stage_excerpt_enabled' => false,
                'stage_text_enabled' => true,
                'stage_gallery_enabled' => false,
            ] : []),
        ];
    }

    private function journalStageSessionKey(): string
    {
        return 'journal.stage.editor.'.(int) Filament::auth()->id().'.'.$this->sectionId;
    }

    private function restoreJournalStageEditor(): void
    {
        // Old session-only staged forms are left intact for manual recovery.
        // The editor no longer consumes or mutates that rejected queue.
        $saved = session()->get($this->journalStageSessionKey(), []);
        $saved = is_array($saved) && ($saved['template'] ?? null) === $this->template ? $saved : [];
        $legacy = session()->get('journal.stage.drafts.'.(int) Filament::auth()->id().'.'.$this->sectionId, []);
        $legacyNew = is_array($legacy) && ($legacy['template'] ?? null) === $this->template
            ? ($legacy['new'] ?? []) : [];
        $new = $saved['new'] ?? $legacyNew;
        $this->journalNewForm->fill(is_array($new) && $new !== [] ? $new : $this->defaultNewJournalEntry());

        $this->selectedJournalEntryId = null;
        $this->selectedJournalEdits = [];
        $this->journalStagePanel = ($saved['panel'] ?? 'new') === 'settings' ? 'settings' : 'new';
        $this->publishJournalEditorPreview();
    }

    private function persistJournalStage(): void
    {
        session()->put($this->journalStageSessionKey(), [
            'template' => $this->template,
            'panel' => $this->journalStagePanel,
            'new' => $this->newJournalFormData,
        ]);
    }

    public function updatedNewJournalFormData(): void
    {
        if ($this->journalStagePanel === 'new') {
            $this->rememberNewJournalEntry();
        }
    }

    public function updatedSelectedJournalFormData(): void
    {
        if ($this->journalStagePanel === 'selected') {
            $this->rememberSelectedJournalEdit();
        }
    }

    public function rememberNewJournalEntry(bool $refreshPreview = true): void
    {
        $form = $this->journalNewForm->getRawState();
        if (! is_array($form)) {
            return;
        }
        // Livewire has already written a live-bound field into the public
        // property before invoking this callback. Equality to the property
        // therefore cannot tell us whether the private preview is stale.
        $this->newJournalFormData = $form;
        $this->persistJournalStage();
        if ($refreshPreview) {
            $this->publishJournalEditorPreview();
        }
    }

    /** @return list<int> */
    public function journalStageSelectedIds(): array
    {
        $raw = $this->journalTemplate() === JournalTemplate::Blog
            ? $this->selectedPostIds : $this->selectedExhibitionIds;

        $rows = $this->journalTemplate() === JournalTemplate::Blog ? $this->posts : $this->exhibitions;

        return array_values(array_intersect(
            array_map('intval', array_column($rows, 'id')),
            array_map('intval', $raw),
        ));
    }

    public function journalStageSelectedPosition(): int
    {
        $index = array_search($this->selectedJournalEntryId, $this->journalStageSelectedIds(), true);

        return $index === false ? 0 : $index + 1;
    }

    private function stageEntry(int $id): BlogPost|Exhibition
    {
        return $this->journalTemplate() === JournalTemplate::Blog
            ? $this->post($id) : $this->exhibition($id);
    }

    private function stageEntryForm(BlogPost|Exhibition $entry): array
    {
        $form = [
            ...$entry->attributesToArray(),
            ...app(JournalEntryEditorState::class)->for($entry),
        ];

        if ($entry instanceof Exhibition) {
            $form = [...$form, ...JournalEntryEditorSchema::visibilityFormState($entry)];
        }

        if ($entry instanceof BlogPost) {
            $form['stage_excerpt_enabled'] = filled($form['excerpt'] ?? null);
            $form['stage_text_enabled'] = filled($form['body'] ?? null);
            $form['stage_gallery_enabled'] = count($form['gallery_images'] ?? []) > 0;
        }

        return $form;
    }

    private function loadSelectedJournalEntry(int $id): void
    {
        $entry = $this->stageEntry($id);
        $this->selectedJournalEntryId = $id;
        if (! isset($this->selectedJournalEdits[$id]) || ! $this->selectedJournalEdits[$id]['dirty']) {
            $this->selectedJournalEdits[$id] = [
                'form' => $this->stageEntryForm($entry),
                'original' => JournalEntryEditorState::mutationSnapshot($entry),
                'dirty' => false,
            ];
        }
        $this->journalSelectedForm->fill($this->selectedJournalEdits[$id]['form']);
        if (! $this->selectedJournalEdits[$id]['dirty']) {
            // Compare against the actual quick-editor fields, not unseen
            // full-record attributes discarded during form hydration.
            $this->selectedJournalEdits[$id]['form'] = $this->journalSelectedForm->getRawState();
        }
    }

    /** Selecting more rows never reloads the editor or iframe for the first row. */
    private function onJournalStageSelectionChanged(bool $activateSelected = true): void
    {
        $ids = $this->journalStageSelectedIds();
        $active = $this->selectedJournalEntryId;
        $next = in_array($active, $ids, true) ? $active : ($ids[0] ?? null);
        $panel = $this->journalStagePanel;
        $nextPanel = $next === null
            ? ($panel === 'selected' ? 'new' : $panel)
            : ($activateSelected ? 'selected' : $panel);
        if ($next === $active && $nextPanel === $panel) {
            return;
        }
        $this->rememberNewJournalEntry(false);
        $this->rememberSelectedJournalEdit(false);
        if ($next !== $active) {
            if ($next === null) {
                $this->selectedJournalEntryId = null;
            } else {
                $this->loadSelectedJournalEntry($next);
            }
        }
        $this->journalStagePanel = $nextPanel;
        $this->persistJournalStage();
        if ($nextPanel !== 'settings') {
            $this->publishJournalEditorPreview();
        }
    }

    public function showJournalStagePanel(string $panel): void
    {
        if (! in_array($panel, ['new', 'selected', 'settings'], true)
            || ($panel === 'selected' && $this->journalStageSelectedIds() === [])) {
            return;
        }

        // Immediate Alpine pane selection uses deferred Livewire state.
        // Persist both bound forms before the panel action, since the incoming
        // request can already carry the new panel value.
        $this->rememberNewJournalEntry(false);
        if ($this->selectedJournalEntryId !== null) {
            $this->rememberSelectedJournalEdit(false);
        }
        $this->journalStagePanel = $panel;
        $needsSelectedMount = $panel === 'selected'
            && ! in_array($this->selectedJournalEntryId, $this->journalStageSelectedIds(), true);
        if ($needsSelectedMount) {
            $this->loadSelectedJournalEntry($this->journalStageSelectedIds()[0]);
        }
        $this->persistJournalStage();
        // Settings does not alter the edited entry and therefore must not
        // reload or resize the Public iframe.
        if ($panel !== 'settings') {
            $this->publishJournalEditorPreview();
        }

        // All Stage panes are retained; only a newly mounted Selected form
        // needs DOM morphing. Normal tab clicks do not render the Journal.
        if (! $needsSelectedMount) {
            $this->skipRender();
        }
    }

    public function navigateSelectedJournalEntry(int $direction): void
    {
        $ids = $this->journalStageSelectedIds();
        if (! in_array($direction, [-1, 1], true) || count($ids) < 2) {
            return;
        }
        $this->rememberSelectedJournalEdit(false);
        $index = array_search($this->selectedJournalEntryId, $ids, true);
        $current = $index === false ? 0 : $index;
        $next = ($current + ($direction < 0 ? -1 : 1) + count($ids)) % count($ids);
        $this->loadSelectedJournalEntry($ids[$next]);
        $this->journalStagePanel = 'selected';
        $this->persistJournalStage();
        $this->publishJournalEditorPreview();
    }

    public function rememberSelectedJournalEdit(bool $refreshPreview = true): void
    {
        $id = $this->selectedJournalEntryId;
        if ($id === null || ! isset($this->selectedJournalEdits[$id])) {
            return;
        }
        $form = $this->journalSelectedForm->getRawState();
        if (! is_array($form) || $form === $this->selectedJournalEdits[$id]['form']) {
            return;
        }
        $this->selectedJournalEdits[$id]['form'] = $form;
        $this->selectedJournalEdits[$id]['dirty'] = true;
        if ($refreshPreview) {
            $this->publishJournalEditorPreview();
        }
    }

    /**
     * The New Blog's optional panel switches affect the submitted content,
     * not the persisted BlogPost schema. Use the same projection for Public
     * Preview and Submit without discarding still-authored Stage draft values.
     *
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    private function blogStagePayload(array $form): array
    {
        foreach ([
            'stage_excerpt_enabled' => 'excerpt',
            'stage_text_enabled' => 'body',
            'stage_gallery_enabled' => 'gallery_images',
        ] as $switch => $field) {
            if (! (bool) ($form[$switch] ?? false)) {
                $form[$field] = $field === 'gallery_images' ? [] : null;
            }
            unset($form[$switch]);
        }

        return $form;
    }

    /** Project the mounted editor's HTML without replacing its raw draft document. */
    private function journalStagePayload(Schema $schema, bool $validate = false): array
    {
        $form = $schema->getRawState();
        if ($validate) {
            $form = [...$form, ...$schema->getState()];
        }
        if ($this->journalTemplate() === JournalTemplate::Exhibitions) {
            // The UI's Hide values have distinct field names, so draft restore
            // and repeated Stage projection never invert a saved Show twice.
            $form = JournalEntryEditorSchema::visibilityPayload($form);
        }
        if ($this->journalTemplate() === JournalTemplate::Exhibitions
            && ! (bool) ($form['override_details_enabled'] ?? false)) {
            // Disabling the panel reverts visibility to the Venue defaults.
            // Match the domain write even before the user submits the Stage.
            foreach (Exhibition::PUBLIC_VISIBILITY_FIELDS as $field) {
                $form['show_'.$field] = true;
            }
        }
        foreach (['body', 'excerpt', 'description'] as $field) {
            $editor = $schema->getComponentByStatePath($field);
            if ($editor instanceof RichEditor) {
                $form[$field] = $editor->getState();
            }
        }

        return $this->journalTemplate() === JournalTemplate::Blog
            ? $this->blogStagePayload($form) : $form;
    }

    /** Reuse the protected Public renderer for both new and selected edits. */
    private function publishJournalEditorPreview(): void
    {
        $form = null;
        $id = null;
        if ($this->journalStagePanel === 'new') {
            $form = $this->journalStagePayload($this->journalNewForm);
        } elseif ($this->journalStagePanel === 'selected' && $this->selectedJournalEntryId !== null) {
            $id = $this->selectedJournalEntryId;
            $form = $this->journalStagePayload($this->journalSelectedForm);
        }
        $key = 'journal.stage.preview.'.$this->getId();
        $next = is_array($form) ? [
            'section_id' => $this->sectionId,
            'template' => $this->template,
            'entry_id' => $id,
            'form' => $form,
        ] : null;
        if (session()->get($key) === $next) {
            return;
        }
        if ($next === null) {
            session()->forget($key);
        } else {
            session()->put($key, $next);
        }
        if ($this->journalPreviewAutoFocus) {
            $this->refreshJournalPreview();
        } else {
            $url = route('preview.journal.staged-entry', ['section' => $this->sectionId, 'token' => $this->getId()]);
            if ($next !== null) {
                $this->dispatch('admin-live-preview-updated', onlyIfViewing: $url);
            } else {
                $this->dispatch('admin-live-preview-updated',
                    onlyIfViewing: $url, url: $this->journalPreviewUrl ?? route('preview.home'));
            }
        }
    }

    public function discardNewJournalEntry(): void
    {
        $this->journalNewForm->fill($this->defaultNewJournalEntry());
        $this->rememberNewJournalEntry(false);
        $this->publishJournalEditorPreview();
    }

    public function submitNewJournalEntry(): void
    {
        $this->rememberNewJournalEntry(false);
        try {
            $data = [...$this->journalStagePayload($this->journalNewForm, validate: true), 'site_section_id' => $this->sectionId];
            DB::transaction(function () use ($data): void {
                if ($this->journalTemplate() === JournalTemplate::Blog) {
                    $service = app(BlogEditorialService::class);
                    $entry = $service->createDraft($data);
                    $service->publish($entry);
                } else {
                    $service = app(ExhibitionEditorialService::class);
                    $entry = $service->createDraft($data);
                    $service->publish($entry);
                }
            });
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure('Journal entry was not submitted', $exception);

            return;
        }

        $this->journalNewForm->fill($this->defaultNewJournalEntry());
        $this->rememberNewJournalEntry(false);
        $this->persistJournalStage();
        $this->reloadEntries();
        $this->publishJournalEditorPreview();
        app(AdminNotifier::class)->notification(title: 'Journal entry submitted', status: 'success');
    }

    public function discardSelectedJournalEdit(): void
    {
        $id = $this->selectedJournalEntryId;
        if ($id === null) {
            return;
        }
        unset($this->selectedJournalEdits[$id]);
        $this->loadSelectedJournalEntry($id);
        $this->publishJournalEditorPreview();
    }

    public function discardAllSelectedJournalEdits(): void
    {
        $id = $this->selectedJournalEntryId;
        foreach ($this->journalStageSelectedIds() as $selectedId) {
            unset($this->selectedJournalEdits[$selectedId]);
        }
        if ($id !== null) {
            $this->loadSelectedJournalEntry($id);
        }
        $this->publishJournalEditorPreview();
    }

    public function submitSelectedJournalEdit(): void
    {
        $this->submitSelectedJournalEdits(false);
    }

    public function submitAllSelectedJournalEdits(): void
    {
        $this->submitSelectedJournalEdits(true);
    }

    private function submitSelectedJournalEdits(bool $all): void
    {
        $this->rememberSelectedJournalEdit(false);
        $ids = $all ? $this->journalStageSelectedIds() : [$this->selectedJournalEntryId];
        $edits = [];
        foreach ($ids as $id) {
            if ($id !== null && ($this->selectedJournalEdits[$id]['dirty'] ?? false)) {
                $edits[$id] = $this->selectedJournalEdits[$id];
            }
        }
        if ($edits === []) {
            return;
        }

        $active = $this->selectedJournalEntryId;
        $failedId = $active;
        try {
            $payloads = [];
            foreach ($edits as $id => $edit) {
                $failedId = $id;
                $this->selectedJournalEntryId = $id;
                $this->journalSelectedForm->fill($edit['form']);
                $payloads[$id] = $this->journalStagePayload($this->journalSelectedForm, validate: true);
            }
            DB::transaction(function () use ($edits, $payloads, &$failedId): void {
                foreach ($edits as $id => $edit) {
                    $failedId = $id;
                    $entry = $this->stageEntry((int) $id);
                    $entry = $entry->newQuery()->where('site_section_id', $this->sectionId)
                        ->whereKey($id)->lockForUpdate()->firstOrFail();
                    if (JournalEntryEditorState::mutationSnapshot($entry) !== $edit['original']) {
                        throw ValidationException::withMessages([
                            'title' => 'This entry was changed elsewhere. Discard these edits to reload it.',
                        ]);
                    }
                    $data = [...$payloads[$id], 'site_section_id' => $this->sectionId];
                    if ($entry instanceof BlogPost) {
                        $data = [
                            ...$data,
                            'state' => $entry->getAttribute('state'),
                            'position' => $entry->getAttribute('position'),
                            'published_at' => $entry->getAttribute('published_at'),
                            'scheduled_at' => $entry->getAttribute('scheduled_at'),
                        ];
                        app(BlogEditorialService::class)->update($entry, $data);
                    } else {
                        app(ExhibitionEditorialService::class)->update($entry, $data);
                    }
                }
            });
        } catch (ValidationException $exception) {
            if ($failedId !== null) {
                $this->selectedJournalEntryId = $failedId;
                $this->journalSelectedForm->fill($this->selectedJournalEdits[$failedId]['form']);
                $this->publishJournalEditorPreview();
            }
            $this->notifyValidationFailure('Selected Journal changes were not submitted', $exception);

            return;
        }

        foreach (array_keys($edits) as $id) {
            unset($this->selectedJournalEdits[$id]);
        }
        if ($active !== null) {
            $this->loadSelectedJournalEntry($active);
        }
        $this->reloadEntries();
        $this->publishJournalEditorPreview();
        app(AdminNotifier::class)->notification(
            title: count($edits) === 1 ? 'Journal entry saved' : count($edits).' Journal entries saved',
            status: 'success',
        );
    }
}
