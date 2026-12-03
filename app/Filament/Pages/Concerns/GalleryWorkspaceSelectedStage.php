<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Filament\Support\ArtworkEditDialog;
use App\Models\Artwork;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Gallery Editor's Selected pane edits existing Artwork identities only.
 * New uploaded media remain exclusively in GalleryWorkspaceDirectUpload.
 */
trait GalleryWorkspaceSelectedStage
{
    /** @return list<int> */
    public function selectedGalleryArtworkIds(): array
    {
        return array_values(array_intersect(
            array_map('intval', array_column($this->artworks, 'id')),
            array_keys($this->selectedArtworkIdSet()),
        ));
    }

    public function selectedGalleryArtworkPosition(): int
    {
        $index = array_search($this->selectedStageArtworkId, $this->selectedGalleryArtworkIds(), true);

        return $index === false ? 0 : $index + 1;
    }

    public function selectedGalleryArtworkForm(Schema $schema): Schema
    {
        return $schema
            ->components(app(ArtworkEditDialog::class)->schema(
                compact: true,
                primaryReadOnly: true,
                positionCount: count($this->artworkDataset),
            ))
            ->statePath('selectedStageArtworkData');
    }

    private function galleryStageArtwork(int $id): Artwork
    {
        return Artwork::query()
            ->where('artwork_category_id', (int) $this->galleryContext['id'])
            ->findOrFail($id);
    }

    private function loadSelectedGalleryArtwork(int $id): void
    {
        $artwork = $this->galleryStageArtwork($id);
        $this->selectedStageArtworkId = $id;
        if (! isset($this->selectedGalleryArtworkEdits[$id])
            || ! $this->selectedGalleryArtworkEdits[$id]['dirty']) {
            // The canonical unfiltered Gallery order was already projected
            // when the workspace loaded. Do not query the entire ordered
            // Artwork list again for each quick-editor navigation.
            $index = array_search($id, array_column($this->artworkDataset, 'id'), true);
            $this->selectedGalleryArtworkEdits[$id] = [
                'form' => [
                    ...app(ArtworkEditDialog::class)->fill($artwork),
                    'position' => $index === false ? null : $index + 1,
                ],
                'original' => $artwork->getAttributes(),
                'dirty' => false,
            ];
        }
        $this->selectedGalleryArtworkForm->fill($this->selectedGalleryArtworkEdits[$id]['form']);
        if (! $this->selectedGalleryArtworkEdits[$id]['dirty']) {
            $this->selectedGalleryArtworkEdits[$id]['form'] = $this->selectedGalleryArtworkForm->getRawState();
        }
    }

    /** Explicit selection enters Selected, preserving the upload batch as-is. */
    private function onGalleryStageSelectionChanged(bool $activateSelected = true): void
    {
        $ids = $this->selectedGalleryArtworkIds();
        $active = $this->selectedStageArtworkId;
        $next = in_array($active, $ids, true) ? $active : ($ids[0] ?? null);
        $panel = $this->galleryStagePanel;
        $nextPanel = $next === null
            ? ($panel === 'selected' ? 'upload' : $panel)
            : ($activateSelected ? 'selected' : $panel);
        if ($next === $active && $nextPanel === $panel) {
            return;
        }
        $this->rememberStagedArtworkChanges();
        $this->rememberSelectedGalleryArtworkChanges(false);
        if ($next !== $active) {
            if ($next === null) {
                $this->selectedStageArtworkId = null;
            } else {
                $this->loadSelectedGalleryArtwork($next);
            }
        }
        $this->galleryStagePanel = $nextPanel;
        $this->syncGalleryPreviewFocus();
    }

    public function showGalleryStagePanel(string $panel): void
    {
        if (! in_array($panel, ['upload', 'selected', 'settings'], true)
            || ($panel === 'selected' && $this->selectedGalleryArtworkIds() === [])) {
            return;
        }
        $this->rememberStagedArtworkChanges();
        $this->rememberSelectedGalleryArtworkChanges(false);
        $requiresEditorMount = $panel === 'selected'
            && ! in_array($this->selectedStageArtworkId, $this->selectedGalleryArtworkIds(), true);
        if ($requiresEditorMount) {
            $this->loadSelectedGalleryArtwork($this->selectedGalleryArtworkIds()[0]);
        }
        $this->galleryStagePanel = $panel;
        if ($panel !== 'settings') {
            $this->syncGalleryPreviewFocus();
        }
        // Upload, Selected and Settings panes are already present in the
        // browser. A pure tab change only needs its preview/session effects,
        // not another full Filament form + Gallery table render.
        if (! $requiresEditorMount) {
            $this->skipRender();
        }
    }

    public function navigateSelectedGalleryArtwork(int $direction): void
    {
        $ids = $this->selectedGalleryArtworkIds();
        if (! in_array($direction, [-1, 1], true) || count($ids) < 2) {
            return;
        }
        $this->rememberSelectedGalleryArtworkChanges(false);
        $index = array_search($this->selectedStageArtworkId, $ids, true);
        $current = $index === false ? 0 : $index;
        $next = ($current + $direction + count($ids)) % count($ids);
        $this->loadSelectedGalleryArtwork($ids[$next]);
        $this->galleryStagePanel = 'selected';
        $this->syncGalleryPreviewFocus();
    }

    public function rememberSelectedGalleryArtworkChanges(bool $refreshPreview = true): void
    {
        $id = $this->selectedStageArtworkId;
        if ($id === null || ! isset($this->selectedGalleryArtworkEdits[$id])) {
            return;
        }
        // This is the canonical Livewire statePath for the Selected form.
        // Reading its raw state directly mirrors the Upload queue and avoids
        // rebuilding Filament's schema merely to remember already-bound edits.
        $state = $this->selectedStageArtworkData;
        if ($state !== $this->selectedGalleryArtworkEdits[$id]['form']) {
            $this->selectedGalleryArtworkEdits[$id]['form'] = $state;
            $this->selectedGalleryArtworkEdits[$id]['dirty'] = true;
        }
        if ($refreshPreview && $this->galleryStagePanel === 'selected') {
            $this->syncGalleryPreviewFocus();
        }
    }

    public function revertSelectedGalleryArtworkChanges(bool $all = false): void
    {
        $ids = $all ? $this->selectedGalleryArtworkIds() : [$this->selectedStageArtworkId];
        foreach ($ids as $id) {
            if ($id !== null) {
                unset($this->selectedGalleryArtworkEdits[$id]);
            }
        }
        if ($this->selectedStageArtworkId !== null) {
            $this->loadSelectedGalleryArtwork($this->selectedStageArtworkId);
            $this->syncGalleryPreviewFocus(forceRefresh: true);
        }
    }

    public function submitSelectedGalleryArtworkChanges(bool $all = false): void
    {
        if ($this->selectedStageArtworkId === null) {
            return;
        }
        $this->rememberSelectedGalleryArtworkChanges(false);
        $id = $this->selectedStageArtworkId;
        $ids = $all ? $this->selectedGalleryArtworkIds() : [$id];
        $edits = [];
        foreach ($ids as $selectedId) {
            if ($this->selectedGalleryArtworkEdits[$selectedId]['dirty'] ?? false) {
                $edits[$selectedId] = $this->selectedGalleryArtworkEdits[$selectedId];
            }
        }
        if ($edits === []) {
            return;
        }

        $failedId = $id;
        try {
            foreach ($edits as $selectedId => &$edit) {
                $failedId = $selectedId;
                $this->selectedStageArtworkId = $selectedId;
                $this->selectedGalleryArtworkForm->fill($edit['form']);
                $edit['form'] = [...$edit['form'], ...$this->selectedGalleryArtworkForm->getState()];
            }
            unset($edit);
            DB::transaction(function () use ($edits, &$failedId): void {
                $dialog = app(ArtworkEditDialog::class);
                foreach ($edits as $selectedId => $edit) {
                    $failedId = $selectedId;
                    $artwork = Artwork::query()
                        ->whereKey($selectedId)
                        ->where('artwork_category_id', (int) $this->galleryContext['id'])
                        ->lockForUpdate()
                        ->firstOrFail();
                    if ($artwork->getAttributes() !== $edit['original']) {
                        throw ValidationException::withMessages([
                            'title' => 'This Artwork changed elsewhere. Revert your unsaved edits to reload it.',
                        ]);
                    }
                    // Restore fields intentionally absent from the compact
                    // editor (slug, description, media), never overwrite them.
                    $data = [...$dialog->fill($artwork), ...$edit['form']];
                    // Position is owned by Gallery ordering, not by the
                    // metadata editor or its general Artwork update command.
                    unset($data['position']);
                    $dialog->save($artwork, $data, savePrimaryMedia: false);
                }
                // Validate and save all metadata before reordering any row;
                // otherwise Save All would change another row's original
                // position before its concurrency check.
                foreach ($edits as $selectedId => $edit) {
                    $failedId = $selectedId;
                    if (filled($edit['form']['position'] ?? null)) {
                        $this->moveArtworkToPosition((int) $selectedId, $edit['form']['position']);
                    }
                }
            });
        } catch (ValidationException $exception) {
            $this->selectedStageArtworkId = $failedId;
            $this->selectedGalleryArtworkForm->fill($this->selectedGalleryArtworkEdits[$failedId]['form']);
            $this->syncGalleryPreviewFocus(forceRefresh: true);
            $this->notifyValidationFailure('Selected Artwork changes were not saved', $exception);

            return;
        }

        foreach (array_keys($edits) as $savedId) {
            unset($this->selectedGalleryArtworkEdits[$savedId]);
        }
        $this->selectedStageArtworkId = $id;
        $this->refreshWorkspaceAfterMutation();
        if (in_array($id, $this->selectedGalleryArtworkIds(), true)) {
            $this->loadSelectedGalleryArtwork($id);
            $this->syncGalleryPreviewFocus(forceRefresh: true);
        }
        app(AdminNotifier::class)->notification(
            title: count($edits) === 1 ? 'Artwork changes saved' : count($edits).' Artwork edits saved',
            status: 'success',
        );
    }
}
