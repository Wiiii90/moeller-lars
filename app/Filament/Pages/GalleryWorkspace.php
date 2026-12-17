<?php

namespace App\Filament\Pages;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Artwork\ArtworkDraftService;
use App\Filament\Pages\Concerns\GalleryWorkspaceArtworkActions;
use App\Filament\Pages\Concerns\GalleryWorkspaceArtworkDialogs;
use App\Filament\Pages\Concerns\GalleryWorkspaceBatchActions;
use App\Filament\Pages\Concerns\GalleryWorkspaceDataProjection;
use App\Filament\Pages\Concerns\GalleryWorkspaceDirectUpload;
use App\Filament\Pages\Concerns\GalleryWorkspaceMoveActions;
use App\Filament\Pages\Concerns\GalleryWorkspaceSelectedStage;
use App\Filament\Pages\Concerns\GalleryWorkspaceSelectionSupport;
use App\Filament\Pages\Concerns\GalleryWorkspaceUploadSettings;
use App\Models\Artwork;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Session;
use Livewire\WithFileUploads;

/**
 * @property-read Schema $galleryStageSettingsForm
 * @property-read Schema $selectedGalleryArtworkForm
 * @property-read Schema $stagedArtworkForm
 */
final class GalleryWorkspace extends Page
{
    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    use GalleryWorkspaceArtworkActions;
    use GalleryWorkspaceArtworkDialogs;
    use GalleryWorkspaceBatchActions;
    use GalleryWorkspaceDataProjection;
    use GalleryWorkspaceDirectUpload;
    use GalleryWorkspaceMoveActions;
    use GalleryWorkspaceSelectedStage;
    use GalleryWorkspaceSelectionSupport;
    use GalleryWorkspaceUploadSettings;
    use WithFileUploads;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'pages/gallery/{gallery}';

    protected static ?string $title = 'Gallery artworks';

    protected string $view = 'filament.resources.artworks.pages.manage-gallery-artworks';

    /** @var array<string, mixed> */
    public array $galleryContext = [];

    /** @var list<array<string, mixed>> */
    public array $artworkDataset = [];

    /** @var list<array{id:int,name:string,state:string}> */
    public array $moveTargets = [];

    /** @var list<int|string> */
    public array $selectedArtworkIds = [];

    public int $publishedCount = 0;

    /** @var array<string, mixed>|null */
    public ?array $analytics = null;

    /** @var list<array{label:string,value:string,description:string}> */
    public array $metrics = [];

    /** @var array<string, mixed> Canonical Gallery Settings form state. */
    public array $galleryStageSettingsData = [];

    /** @var array<string, mixed>|null Unsaved fields for the selected media file. */
    public ?array $stagedArtworkData = [];

    public ?int $selectedStagedMediaAssetId = null;

    /** Canonical existing Artwork selected for the separate quick editor. */
    public ?int $selectedStageArtworkId = null;

    /** @var array<string, mixed> */
    public array $selectedStageArtworkData = [];

    /** @var array<int, array{form:array<string,mixed>,original:array<string,mixed>,initial:array<string,mixed>,dirty:bool}> */
    #[Locked]
    public array $selectedGalleryArtworkEdits = [];

    public string $galleryStagePanel = 'upload';

    public string $galleryStagePreview = 'gallery';

    #[Session]
    public bool $galleryPreviewAutoFocus = true;

    public ?int $galleryStagePreviewArtworkId = null;

    /** Successfully staged new assets in the active upload batch. */
    public int $directPrimaryBatchAddedCount = 0;

    /** @var list<array{media_asset_id:int,title:string,filename:string,reused?:mixed,form?:mixed}> */
    public array $pendingBatchArtworkMedia = [];

    public string $search = '';

    #[Session]
    public string $viewMode = 'list';

    #[Session]
    public string $statusFilter = 'any';

    #[Session]
    public string $readinessFilter = 'any';

    public function mount(int|string $gallery): void
    {
        $this->viewMode = in_array($this->viewMode, ['list', 'grid', 'dense'], true) ? $this->viewMode : 'list';
        $this->statusFilter = in_array($this->statusFilter, ['any', 'published', 'draft'], true) ? $this->statusFilter : 'any';
        $this->readinessFilter = in_array($this->readinessFilter, ['any', 'ready', 'needs-attention'], true)
            ? $this->readinessFilter
            : 'any';
        $this->loadGallery((int) $gallery);
        $this->loadMoveTargets();
        $this->loadGalleryDataset();
        $this->loadGalleryAnalytics();
        $this->projectArtworks();
        $this->refreshGalleryMetrics();
        $this->refreshGalleryStageSettings();
        $this->restoreStagedArtworkQueue();
    }

    /**
     * Preserve the existing Gallery Stage queue and edited fields for this
     * browser session after every Livewire action or form change.
     */
    public function dehydrate(): void
    {
        $this->rememberStagedArtworkChanges();
        $this->rememberSelectedGalleryArtworkChanges(false);
        $this->persistStagedArtworkQueue();
    }

    public function stagedArtworkForm(Schema $schema): Schema
    {
        return $schema
            ->components($this->artworkCreateFormSchema(staged: true))
            ->statePath('stagedArtworkData');
    }

    /**
     * The selected public Artwork (or Gallery) is the non-Staged preview target.
     * Expose the same canonical result to the local Stage tabs and Livewire.
     *
     * @return array{kind:string,artwork_id:?int,url:?string}
     */
    public function galleryBackgroundPreviewTarget(): array
    {
        $ids = array_keys($this->selectedArtworkIdSet());
        $single = count($ids) === 1 ? (int) $ids[0] : null;
        foreach ($this->artworkDataset as $artwork) {
            if ($single !== null && (int) $artwork['id'] === $single
                && ($artwork['can_preview'] ?? false) === true) {
                return [
                    'kind' => 'artwork',
                    'artwork_id' => $single,
                    'url' => route('preview.artworks.show', ['slug' => $artwork['slug']]),
                ];
            }
        }

        return [
            'kind' => 'gallery',
            'artwork_id' => null,
            'url' => $this->publishedGalleryPreviewUrl(),
        ];
    }

    /** Stage form changes refresh only a private session-backed Public preview. */
    public function syncStagedArtworkPreview(): void
    {
        if ($this->selectedStagedMediaAssetId === null) {
            return;
        }
        $raw = $this->stagedArtworkForm->getRawState();
        if (is_array($raw)) {
            $this->stagedArtworkData = $raw;
        }
        $this->rememberStagedArtworkChanges();
        $this->syncGalleryPreviewFocus();
    }

    private function publishStagedArtworkPreview(bool $forceRefresh = false, bool $focus = true, bool $dispatchRefresh = true): void
    {
        if ($this->selectedStagedMediaAssetId === null || $this->galleryStagePanel !== 'upload') {
            return;
        }

        $this->publishGalleryEditorPreview([
            'gallery_id' => (int) $this->galleryContext['id'],
            'media_asset_id' => $this->selectedStagedMediaAssetId,
            'form' => $this->stagedArtworkData,
        ], $forceRefresh, $focus, $dispatchRefresh);
    }

    private function forgetStagedArtworkPreview(): void
    {
        session()->forget('gallery.stage.preview.'.$this->getId());
    }

    /** Existing and uploaded Artwork drafts share one protected Preview snapshot. */
    private function publishSelectedGalleryArtworkPreview(bool $forceRefresh = false, bool $focus = true, bool $dispatchRefresh = true): void
    {
        $id = $this->selectedStageArtworkId;
        if ($id === null || $this->galleryStagePanel !== 'selected') {
            return;
        }

        $edit = $this->selectedGalleryArtworkEdits[$id] ?? null;
        $form = $edit['form'] ?? $this->selectedStageArtworkData;
        $form['position_explicit'] = filled($form['position'] ?? null)
            && (int) $form['position'] !== (int) ($edit['initial']['position'] ?? 0);
        $this->publishGalleryEditorPreview([
            'gallery_id' => (int) $this->galleryContext['id'],
            'artwork_id' => $id,
            'form' => $form,
        ], $forceRefresh, $focus, $dispatchRefresh);
    }

    private function galleryEditorPreviewUrl(): string
    {
        return route('preview.gallery.staged-artwork', [
            'gallery' => (int) $this->galleryContext['id'],
            'token' => $this->getId(),
        ]);
    }

    private function galleryEditorFocusUrl(): string
    {
        return $this->galleryEditorPreviewUrl()
            .(($this->galleryContext['artwork_pages_enabled'] ?? true) ? '' : '#gallery-editor-artwork');
    }

    /** @param array<string,mixed> $next */
    private function publishGalleryEditorPreview(array $next, bool $forceRefresh, bool $focus, bool $dispatchRefresh): void
    {
        $key = 'gallery.stage.preview.'.$this->getId();
        $changed = session()->get($key) !== $next;
        if ($changed) {
            session()->put($key, $next);
        }
        if (! $dispatchRefresh || (! $changed && ! $forceRefresh)) {
            return;
        }

        if ($focus && $this->galleryPreviewAutoFocus) {
            $this->dispatch('admin-live-preview-updated',
                url: $this->galleryEditorFocusUrl(), title: $this->galleryStagePreviewTitle());
        } elseif ($forceRefresh) {
            // An actual saved content mutation can affect the viewed Public
            // page even when it is not the active draft route.
            $this->dispatch('admin-live-preview-updated');
        } else {
            $this->dispatch('admin-live-preview-updated', onlyIfViewing: $this->galleryEditorPreviewUrl());
        }
    }

    public function toggleGalleryPreviewAutoFocus(): void
    {
        $this->galleryPreviewAutoFocus = ! $this->galleryPreviewAutoFocus;

        if ($this->galleryPreviewAutoFocus) {
            // Re-enabling auto-focus explicitly refreshes a previously pinned
            // preview, even when its type has not changed.
            $this->syncGalleryPreviewFocus(forceRefresh: true);
        }
    }

    /** The editor selection and the staged queue own the focused preview. */
    private function syncGalleryPreviewFocus(bool $forceRefresh = false, bool $focus = true, bool $dispatchRefresh = true): void
    {
        $upload = $this->galleryStagePanel === 'upload' && $this->selectedStagedMediaAssetId !== null;
        $selectedId = $this->selectedStageArtworkId;
        $selected = $this->galleryStagePanel === 'selected' && $selectedId !== null
            && collect($this->artworkDataset)->contains(
                fn (array $row): bool => (int) $row['id'] === $selectedId
                    && ($row['can_editor_preview'] ?? false) === true,
            );

        if (! $focus || ! $this->galleryPreviewAutoFocus) {
            // A disabled or non-requested focus pins the current document,
            // including the identity behind its private draft address.
            $snapshot = session()->get('gallery.stage.preview.'.$this->getId());
            $snapshotArtwork = is_array($snapshot) ? ($snapshot['artwork_id'] ?? null) : null;
            $snapshotMedia = is_array($snapshot) ? ($snapshot['media_asset_id'] ?? null) : null;
            $invalidEditor = ($snapshotMedia !== null && ! collect($this->pendingBatchArtworkMedia)->contains(
                fn (array $row): bool => (int) $row['media_asset_id'] === (int) $snapshotMedia,
            )) || ($snapshotArtwork !== null && ! collect($this->artworkDataset)->contains(
                fn (array $row): bool => (int) $row['id'] === (int) $snapshotArtwork
                    && ($row['can_editor_preview'] ?? false) === true,
            ));
            if ($invalidEditor) {
                $this->forgetStagedArtworkPreview();
                $this->galleryStagePreview = 'gallery';
                $this->galleryStagePreviewArtworkId = null;
                if ($dispatchRefresh) {
                    $this->dispatch('admin-live-preview-updated',
                        onlyIfViewing: $this->galleryEditorPreviewUrl(), url: $this->publishedGalleryPreviewUrl());
                }

                return;
            }

            if ($upload && $snapshotMedia === $this->selectedStagedMediaAssetId) {
                $this->publishStagedArtworkPreview($forceRefresh, focus: false, dispatchRefresh: $dispatchRefresh);

                return;
            }
            if ($selected && $snapshotArtwork === $selectedId) {
                $this->publishSelectedGalleryArtworkPreview($forceRefresh, focus: false, dispatchRefresh: $dispatchRefresh);

                return;
            }
            if ($dispatchRefresh && $forceRefresh) {
                $this->dispatch('admin-live-preview-updated');
            }

            return;
        }

        if ($upload) {
            $changed = $this->galleryStagePreview !== 'staged';
            $this->galleryStagePreview = 'staged';
            $this->galleryStagePreviewArtworkId = null;
            $this->publishStagedArtworkPreview($changed || $forceRefresh, dispatchRefresh: $dispatchRefresh);

            return;
        }

        if ($selected) {
            $changed = $this->galleryStagePreview !== 'selected'
                || $this->galleryStagePreviewArtworkId !== $selectedId;
            $this->galleryStagePreview = 'selected';
            $this->galleryStagePreviewArtworkId = $selectedId;
            $this->publishSelectedGalleryArtworkPreview($changed || $forceRefresh, dispatchRefresh: $dispatchRefresh);

            return;
        }

        $background = $this->galleryBackgroundPreviewTarget();
        $this->forgetStagedArtworkPreview();
        $changed = $this->galleryStagePreview !== $background['kind']
            || $this->galleryStagePreviewArtworkId !== $background['artwork_id'];
        $this->galleryStagePreview = $background['kind'];
        $this->galleryStagePreviewArtworkId = $background['artwork_id'];
        if ($dispatchRefresh && ($changed || $forceRefresh)) {
            $this->dispatch('admin-live-preview-updated',
                url: $this->galleryStagePreviewUrl(), title: $this->galleryStagePreviewTitle(),
                focusOnly: ! $forceRefresh);
        }
    }

    public function updatedSelectedArtworkIds(): void
    {
        $this->onGalleryStageSelectionChanged();
    }

    public function galleryStagePreviewTitle(): string
    {
        return match ($this->galleryStagePreview) {
            'staged' => 'Interactive uploaded Artwork preview',
            'selected' => 'Interactive selected Artwork preview',
            'artwork' => 'Interactive Artwork preview',
            default => 'Interactive Gallery preview',
        };
    }

    public function galleryStagePreviewUrl(): string
    {
        if (in_array($this->galleryStagePreview, ['staged', 'selected'], true)
            && session()->has('gallery.stage.preview.'.$this->getId())) {
            return $this->galleryPreviewAutoFocus ? $this->galleryEditorFocusUrl() : $this->galleryEditorPreviewUrl();
        }
        if ($this->galleryStagePreview !== 'artwork' || $this->galleryStagePreviewArtworkId === null) {
            return $this->publishedGalleryPreviewUrl();
        }
        foreach ($this->artworkDataset as $artwork) {
            if ((int) $artwork['id'] === $this->galleryStagePreviewArtworkId
                && ($artwork['can_preview'] ?? false) === true) {
                return route('preview.artworks.show', ['slug' => $artwork['slug']]);
            }
        }

        return $this->publishedGalleryPreviewUrl();
    }

    /** Unpublished Galleries have no public Preview route. */
    private function publishedGalleryPreviewUrl(): string
    {
        return ($this->galleryContext['state'] ?? null) === 'published'
            ? ($this->galleryContext['preview_url'] ?? route('preview.home'))
            : route('preview.home');
    }

    public function getTitle(): string
    {
        $name = $this->galleryContext['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : __('Gallery artworks');
    }

    /** Toggle one visible Artwork using the same explicit row-selection action as Journals. */
    public function toggleArtworkSelection(int $artworkId): void
    {
        if (! in_array($artworkId, array_column($this->visibleArtworks(), 'id'), true)) {
            return;
        }

        $selected = array_map('intval', $this->selectedArtworkIds);
        $this->selectedArtworkIds = in_array($artworkId, $selected, true)
            ? array_values(array_diff($selected, [$artworkId]))
            : array_values(array_unique([...$selected, $artworkId]));
        $this->onGalleryStageSelectionChanged();
    }

    public function toggleVisibleArtworkSelection(): void
    {
        $visibleIds = array_map(static fn (array $row): int => (int) $row['id'], $this->visibleArtworks());
        if ($visibleIds === []) {
            return;
        }
        $selected = array_map('intval', $this->selectedArtworkIds);
        $allSelected = count(array_intersect($visibleIds, $selected)) === count($visibleIds);
        $this->selectedArtworkIds = $allSelected
            ? array_values(array_diff($selected, $visibleIds))
            : array_values(array_unique([...$selected, ...$visibleIds]));
        $this->onGalleryStageSelectionChanged();
    }

    public function updatedSearch(): void
    {
        $this->projectArtworks();
        $this->onGalleryStageSelectionChanged(activateSelected: false, focusPreview: false);
    }

    public function updatedStatusFilter(): void
    {
        if (! in_array($this->statusFilter, ['any', 'published', 'draft'], true)) {
            $this->statusFilter = 'any';
        }

        $this->projectArtworks();
        $this->onGalleryStageSelectionChanged(activateSelected: false, focusPreview: false);
    }

    public function updatedReadinessFilter(): void
    {
        if (! in_array($this->readinessFilter, ['any', 'ready', 'needs-attention'], true)) {
            $this->readinessFilter = 'any';
        }

        $this->projectArtworks();
        $this->onGalleryStageSelectionChanged(activateSelected: false, focusPreview: false);
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'any';
        $this->readinessFilter = 'any';
        $this->projectArtworks();
        $this->onGalleryStageSelectionChanged(activateSelected: false, focusPreview: false);
    }

    public function renameArtwork(int $artworkId, string $title): ?string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($title));
        $normalized = is_string($normalized) ? $normalized : trim($title);

        /** @var Artwork|null $artwork */
        $artwork = Artwork::query()
            ->whereKey($artworkId)
            ->where('artwork_category_id', (int) $this->galleryContext['id'])
            ->first();
        if (! $artwork instanceof Artwork) {
            return null;
        }

        $current = preg_replace('/\s+/u', ' ', trim((string) $artwork->getAttribute('title')));
        $current = is_string($current) ? $current : trim((string) $artwork->getAttribute('title'));
        if ($normalized === $current) {
            return $current;
        }

        try {
            app(ArtworkDraftService::class)->update($artwork, [
                'artwork_category_id' => (int) $artwork->getAttribute('artwork_category_id'),
                'slug' => (string) $artwork->getAttribute('slug'),
                'title' => $normalized,
            ]);
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure('Artwork title was not saved', $exception);

            return null;
        }

        $this->refreshWorkspaceAfterMutation();
        app(AdminNotifier::class)->notification(
            title: 'Artwork title saved',
            status: 'success',
        );

        return $normalized;
    }

    private function notifyValidationFailure(string $title, ValidationException $exception): void
    {
        $message = collect($exception->errors())->flatten()->first();

        app(AdminNotifier::class)->notification(
            title: $title,
            body: is_string($message) ? $message : 'The requested Gallery change is not valid.',
            status: 'danger',
        );
    }
}
