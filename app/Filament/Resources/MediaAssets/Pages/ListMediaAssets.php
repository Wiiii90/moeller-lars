<?php

namespace App\Filament\Resources\MediaAssets\Pages;

use App\Domain\Admin\AdminMediaUploadFeedback;
use App\Domain\Admin\AdminNotificationActivity;
use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\RegionalFormats;
use App\Domain\Media\MediaAssetEditorialService;
use App\Domain\Media\MediaCapacityService;
use App\Domain\Media\MediaDeletionOptions;
use App\Domain\Media\MediaPreviewVariant;
use App\Domain\Media\MediaTypePolicy;
use App\Domain\Publication\MediaRightsPublicationSelections;
use App\Filament\Resources\MediaAssets\MediaAssetResource;
use App\Filament\Support\AdminForm;
use App\Filament\Support\AdminHelp;
use App\Filament\Support\AdminIcon;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\MediaReferenceCatalog;
use App\Filament\Support\StorageWorkspaceOverview;
use App\Models\MediaAsset;
use App\Models\MediaVariant;
use App\Models\User;
use DateTimeInterface;
use Filament\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\On;
use Livewire\Attributes\Session;
use Throwable;

final class ListMediaAssets extends Page
{
    /** @var list<int> */
    private const PAGE_SIZES = [25, 50, 100];

    /** @var list<string> */
    private const VIEW_MODES = ['list', 'grid', 'dense'];

    private const DEFAULT_PAGE_SIZE = 50;

    protected static string $resource = MediaAssetResource::class;

    protected static ?string $title = 'Storage';

    protected string $view = 'filament.resources.media-assets.pages.list-media-assets';

    /** @var array<int, MediaAsset> */
    private array $actionAssetCache = [];

    /** @var list<array<string, mixed>> */
    public array $assets = [];

    /** @var list<array{label:string,options:list<array{value:string,label:string}>}> */
    public array $usageGroups = [];

    /** @var list<int> */
    public array $selectedAssets = [];

    /** @var array<string, mixed> */
    public array $capacity = [];

    /** @var list<array<string, mixed>> */
    public array $storageBreakdown = [];

    /** @var array<string, mixed> */
    public array $storageAttention = [];

    public string $type = 'all';

    #[Session]
    public string $size = 'all';

    public string $usage = 'all';

    #[Session]
    public string $state = 'available';

    #[Session]
    public string $viewMode = 'list';

    public string $search = '';

    public int $page = 1;

    #[Session]
    public int $pageSize = self::DEFAULT_PAGE_SIZE;

    public int $total = 0;

    public int $pages = 1;

    public int $libraryFiles = 0;

    public int $libraryImages = 0;

    public int $libraryUnreferenced = 0;

    public function mount(): void
    {
        $this->pageSize = $this->normalizePageSize($this->pageSize);
        $this->size = in_array($this->size, ['all', 'under-1-mb', '1-5-mb', '5-20-mb', '20-mb-plus'], true) ? $this->size : 'all';
        $this->state = in_array($this->state, ['available', 'all', 'quarantined', 'deleted'], true) ? $this->state : 'available';
        $this->viewMode = in_array($this->viewMode, self::VIEW_MODES, true)
            ? $this->viewMode
            : 'list';
        $this->loadStorageOverview();
        $this->loadLibrary();
    }

    public function updatedSearch(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedType(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedSize(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedUsage(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedState(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedPageSize(mixed $value): void
    {
        $this->pageSize = $this->normalizePageSize($value);
        $this->page = 1;
        $this->loadLibrary();
    }

    public function setPageSize(int $value): void
    {
        $this->pageSize = $this->normalizePageSize($value);
        $this->page = 1;
        $this->loadLibrary();
    }

    public function refreshStorageMeasurement(): void
    {
        app(MediaCapacityService::class)->forgetCachedSnapshot();
        $this->loadStorageOverview(measure: true);

        app(AdminNotifier::class)->notification(
            title: 'Storage measurement refreshed',
            status: 'success',
        );
    }

    #[On('storage-reclaimed')]
    public function refreshAfterStorageReclaim(): void
    {
        $this->loadStorageOverview();
    }

    /** One canonical Storage upload result, both for the header/mailbox and inline status. */
    public function notifyDirectMediaBatch(int $added, int $duplicates, int $failed, string $details = ''): string
    {
        $errors = trim($details) !== '' ? preg_split('/\\r?\\n/', trim($details)) : [];

        return app(AdminMediaUploadFeedback::class)->batch(
            $added, $duplicates, $failed, is_array($errors) ? $errors : [], 'storage',
        );
    }

    /** Refresh the existing Storage library after canonical resumable ingest. */
    public function refreshAfterResumableMediaUpload(): void
    {
        $this->page = 1;
        $this->loadLibrary();
        $this->refreshStorageOverviewAfterMutation();
    }

    public function toggleAssetSelection(int $assetId): void
    {
        $this->normalizeSelection();

        $selectable = false;
        foreach ($this->assets as $asset) {
            if (($asset['id'] ?? null) === $assetId && ($asset['selectable'] ?? false) === true) {
                $selectable = true;
                break;
            }
        }

        if (! $selectable) {
            return;
        }

        if (in_array($assetId, $this->selectedAssets, true)) {
            $this->selectedAssets = $this->normalizeSelectedAssets(array_filter(
                $this->selectedAssets,
                static fn (int $selectedId): bool => $selectedId !== $assetId,
            ));

            return;
        }

        $this->selectedAssets = $this->normalizeSelectedAssets([...$this->selectedAssets, $assetId]);
    }

    public function toggleVisibleSelection(): void
    {
        $this->normalizeSelection();

        $visibleIds = collect($this->assets)
            ->filter(static fn (array $asset): bool => ($asset['selectable'] ?? false) === true)
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        if ($visibleIds === []) {
            return;
        }

        $allVisibleSelected = count(array_intersect($visibleIds, $this->selectedAssets)) === count($visibleIds);

        $this->selectedAssets = $allVisibleSelected
            ? $this->normalizeSelectedAssets(array_diff($this->selectedAssets, $visibleIds))
            : $this->normalizeSelectedAssets(array_merge($this->selectedAssets, $visibleIds));
    }

    public function resetFilters(): void
    {
        $this->type = 'all';
        $this->size = 'all';
        $this->usage = 'all';
        $this->state = 'available';
        $this->search = '';
        $this->refreshFromFirstPage();
    }

    public function previousPage(): void
    {
        if ($this->page > 1) {
            $this->page--;
            $this->loadLibrary();
        }
    }

    public function nextPage(): void
    {
        if ($this->page < $this->pages) {
            $this->page++;
            $this->loadLibrary();
        }
    }

    public function previewAction(): Action
    {
        $action = Action::make('preview')
            ->label('Preview')
            ->modalHeading(fn (array $arguments): string => (string) $this->actionAsset($arguments)->getAttribute('original_filename'))
            ->modalContent(fn (array $arguments): View => view(
                'filament.resources.media-assets.partials.preview-dialog',
                $this->previewDialogData($arguments),
            ))
            ->extraModalFooterActions(fn (array $arguments): array => $this->previewHeaderActions($arguments));

        return AdminDialog::viewer($action, AdminDialogSize::Large);
    }

    public function editAction(): Action
    {
        $action = Action::make('edit')
            ->label('Edit')
            ->modalHeading('Edit file')
            ->fillForm(fn (array $arguments): array => $this->editFormData($this->actionAsset($arguments)))
            ->schema($this->mediaEditSchema())
            ->action(function (array $data, array $arguments): void {
                $this->saveMetadata($this->actionAsset($arguments), $data);
            });

        return AdminDialog::edit($action, AdminDialogSize::Default);
    }

    public function deleteAction(): Action
    {
        $action = Action::make('delete')
            ->label('Delete')
            ->color('danger')
            ->fillForm(fn (array $arguments): array => $this->deleteAssetFormData($this->assetReferences($this->actionAsset($arguments))))
            ->schema(fn (array $arguments): array => $this->deleteAssetSchema($this->actionAsset($arguments)))
            ->action(function (Action $action, array $data, array $arguments): void {
                if (! $this->deleteAsset($this->actionAsset($arguments), $data)) {
                    $action->halt();
                }
            });

        return AdminDialog::confirm(
            $action,
            'Delete file?',
            description: null, // The schema always describes the affected file and references.
            submitLabel: 'Delete',
            danger: true,
        );
    }

    public function deleteSelectedAction(): Action
    {
        $action = Action::make('deleteSelected')
            ->label('Delete selected')
            ->color('danger')
            ->fillForm(fn (): array => $this->deleteSelectedFormData())
            ->schema(fn (): array => $this->deleteSelectedSchema())
            ->action(function (array $data): void {
                $this->normalizeSelection();
                $ids = $this->selectedAssets;
                if (! hash_equals(
                    $this->selectedFilesSnapshot($ids),
                    (string) ($data['selection_snapshot'] ?? ''),
                )) {
                    throw ValidationException::withMessages([
                        'media' => 'The selected Storage files changed. Reopen Delete to review them.',
                    ]);
                }
                if ($ids === []) {
                    app(AdminNotifier::class)->notification(
                        title: 'No files selected',
                        status: 'warning',
                    );

                    return;
                }

                $catalog = app(MediaReferenceCatalog::class);
                $recordsById = $this->selectedReferenceRecords($ids, $catalog);

                // Review every file BEFORE starting the batch. Deleting one
                // selected Artwork can legitimately remove an additional
                // reference from a later file in the same batch.
                $optionsById = [];
                foreach ($ids as $id) {
                    $asset = $recordsById->get($id);
                    if (! $asset instanceof MediaAsset) {
                        continue;
                    }
                    $optionsById[$id] = $this->deletionOptionsFromConfirmedForm($catalog->references($asset, $ids), [
                        'reference_snapshot' => $data['reference_snapshots'][$id] ?? null,
                        'delete_artworks' => $data['delete_artworks'][$id] ?? [],
                    ]);
                }

                $service = app(MediaAssetEditorialService::class);
                $deleted = 0;
                $failed = [];
                $remaining = [];
                $confirmedChoices = [];

                foreach ($ids as $id) {
                    $asset = $recordsById->get($id);
                    if (! $asset instanceof MediaAsset) {
                        $failed[$id] = 'The file could not be found.';
                        $remaining[] = $id;

                        continue;
                    }

                    try {
                        $options = $optionsById[$id];
                        if ($service->delete($asset, $options)) {
                            $deleted++;
                            if ($options->reviewedPrimaryArtworkIds !== []) {
                                $confirmedChoices[] = $options;
                            }
                        }
                    } catch (Throwable $exception) {
                        if (! $exception instanceof ValidationException) {
                            report($exception);
                        }

                        $fresh = $asset->fresh();
                        if ($fresh instanceof MediaAsset && $fresh->getAttribute('state') === 'deleted') {
                            $deleted++;
                            $failed[$id] = 'Stored file cleanup could not be completed.';

                            continue;
                        }

                        $failed[$id] = $exception instanceof ValidationException
                            ? $this->validationMessage($exception)
                            : 'The file could not be deleted.';
                        $remaining[] = $id;
                    }
                }

                $preferenceSaved = true;
                if ($confirmedChoices !== []) {
                    $preferenceSaved = $this->rememberArtworkDeletionChoice(new MediaDeletionOptions(
                        deleteArtworkIds: array_merge(...array_map(
                            static fn (MediaDeletionOptions $choice): array => $choice->deleteArtworkIds,
                            $confirmedChoices,
                        )),
                        reviewedPrimaryArtworkIds: array_merge(...array_map(
                            static fn (MediaDeletionOptions $choice): array => $choice->reviewedPrimaryArtworkIds ?? [],
                            $confirmedChoices,
                        )),
                    ));
                }

                $this->selectedAssets = $this->normalizeSelectedAssets($remaining);
                $this->loadLibrary();
                if ($deleted > 0) {
                    $this->refreshStorageOverviewAfterMutation();
                }

                if ($failed !== [] || ! $preferenceSaved) {
                    $details = array_slice(array_values(array_unique($failed)), 0, 4);
                    if (count($failed) > 4) {
                        $details[] = '+'.(count($failed) - 4).' more';
                    }
                    if (! $preferenceSaved) {
                        $details[] = 'The deletion preference could not be saved.';
                    }

                    app(AdminNotifier::class)->notification(
                        title: 'Some selected files need attention',
                        body: $deleted.' deleted. '.implode(' ', $details),
                        status: 'warning',
                        activity: $deleted > 0
                            ? AdminNotificationActivity::ActionSummary
                            : AdminNotificationActivity::Canonical,
                    );

                    return;
                }

                if ($deleted > 0) {
                    app(AdminNotifier::class)->notification(
                        title: 'Selected files deleted',
                        status: 'success',
                    );
                }
            });

        return AdminDialog::confirm(
            $action,
            'Delete files?',
            description: null, // The schema always describes the selection and affected references.
            submitLabel: 'Delete',
            danger: true,
        );
    }

    private function refreshFromFirstPage(): void
    {
        $this->page = 1;
        $this->loadLibrary();
    }

    private function loadStorageOverview(bool $measure = false): void
    {
        $overview = app(StorageWorkspaceOverview::class)->snapshot($measure);
        $this->capacity = $overview['capacity'];
        $this->storageBreakdown = $overview['breakdown'];
        $this->storageAttention = $overview['attention'];

        if ($measure) {
            $this->notifyMeasuredStorageCondition();
        }
    }

    private function notifyMeasuredStorageCondition(): void
    {
        $status = (string) ($this->capacity['status'] ?? '');
        if (! in_array($status, ['near_capacity', 'full', 'unavailable'], true)) {
            return;
        }

        $actor = auth()->user();
        if (! $actor instanceof User) {
            return;
        }

        $percent = $this->capacity['percent'] ?? null;
        $body = match ($status) {
            'near_capacity' => is_numeric($percent)
                ? 'Site storage is at '.rtrim(rtrim(number_format((float) $percent, 1), '0'), '.').'% of the configured allowance.'
                : 'Site storage is nearing the configured allowance.',
            'full' => 'The site storage allowance is full. New uploads can be blocked until storage is reclaimed or the allowance is increased.',
            default => 'The site storage allowance or current usage could not be measured reliably.',
        };

        try {
            app(AdminNotifier::class)->notification(
                user: $actor,
                sourceId: 'storage-capacity:'.$status,
                title: match ($status) {
                    'near_capacity' => 'Storage nearing capacity',
                    'full' => 'Storage allowance full',
                    default => 'Storage measurement unavailable',
                },
                body: $body,
                status: $status === 'near_capacity' ? 'warning' : 'danger',
                context: [
                    'type' => 'storage.capacity_'.$status,
                    'action_url' => MediaAssetResource::getUrl('index'),
                    'action_label' => 'Open Storage',
                ],
                activity: AdminNotificationActivity::Independent,
            );
        } catch (Throwable $notificationException) {
            report($notificationException);
        }
    }

    private function refreshStorageOverviewAfterMutation(): void
    {
        app(MediaCapacityService::class)->forgetCachedSnapshot();
        $this->loadStorageOverview(measure: true);
    }

    private function loadLibrary(): void
    {
        $this->normalizeSelection();
        $this->pageSize = $this->normalizePageSize($this->pageSize);

        $catalog = app(MediaReferenceCatalog::class);
        $this->usageGroups = $catalog->destinationGroups();
        $this->loadLibraryMetrics($catalog);

        $query = $this->filteredQuery($catalog);
        $this->total = (clone $query)->count();

        $this->pages = max(1, (int) ceil($this->total / $this->pageSize));
        $this->page = min($this->page, $this->pages);

        $catalog->eagerLoad($query);
        $query->with('variants');

        /** @var EloquentCollection<int, MediaAsset> $records */
        $records = $this->orderResults($query)
            ->forPage($this->page, $this->pageSize)
            ->get();

        $this->assets = $records->map(function (MediaAsset $asset) use ($catalog): array {
            /** @var MediaVariant|null $thumbnail */
            $thumbnail = MediaPreviewVariant::preview($asset);
            $references = $catalog->references($asset);
            $referenceLines = array_map(
                static fn (array $reference): string => $reference['type'].' ('.$reference['label'].')',
                $references,
            );
            $mime = (string) $asset->getAttribute('mime_type');
            $createdAt = $asset->getAttribute('created_at');
            $state = (string) $asset->getAttribute('state');
            $available = $state !== 'deleted';

            return [
                'id' => (int) $asset->getKey(),
                'filename' => (string) $asset->getAttribute('original_filename'),
                'state' => $state,
                'alt_missing' => MediaTypePolicy::isImage($mime) && blank($asset->getAttribute('alt_text')),
                'credit' => (string) ($asset->getAttribute('credit') ?? ''),
                'size' => self::formatBytes((int) $asset->getAttribute('byte_size')),
                'dimensions' => $asset->getAttribute('width') && $asset->getAttribute('height')
                    ? $asset->getAttribute('width').'×'.$asset->getAttribute('height')
                    : null,
                'usage' => count($references),
                'shared' => count($references) > 1,
                'references' => array_slice($references, 0, 2),
                'first_reference_label' => $referenceLines[0] ?? null,
                'reference_title' => implode("\n", $referenceLines),
                'reference_overflow' => max(0, count($references) - 2),
                'mime' => $mime,
                'type_label' => MediaTypePolicy::label($mime),
                'kind' => MediaTypePolicy::kind($mime),
                'thumbnail_url' => $thumbnail === null ? null : route('admin.media.variant', $thumbnail),
                'thumbnail_width' => $thumbnail?->getAttribute('width'),
                'thumbnail_height' => $thumbnail?->getAttribute('height'),
                'created' => $createdAt instanceof DateTimeInterface ? $createdAt->format('Y-m-d') : '—',
                'editable' => $available,
                'selectable' => $available,
                'deletable' => $available,
            ];
        })->all();
    }

    private function loadLibraryMetrics(MediaReferenceCatalog $catalog): void
    {
        $metrics = $catalog->libraryMetrics();

        $this->libraryFiles = $metrics['files'];
        $this->libraryImages = $metrics['images'];
        $this->libraryUnreferenced = $metrics['unreferenced'];
    }

    /** @return Builder<MediaAsset> */
    private function filteredQuery(MediaReferenceCatalog $catalog): Builder
    {
        /** @var Builder<MediaAsset> $query */
        $query = MediaAsset::query()
            ->whereIn('mime_type', MediaTypePolicy::acceptedMimeTypes());

        $term = trim($this->search);
        if ($term !== '') {
            $query->where(function (Builder $search) use ($term): void {
                $search->where('original_filename', 'ilike', '%'.$term.'%')
                    ->orWhere('alt_text', 'ilike', '%'.$term.'%')
                    ->orWhere('credit', 'ilike', '%'.$term.'%')
                    ->orWhere('copyright_notice', 'ilike', '%'.$term.'%')
                    ->orWhere('file_creator', 'ilike', '%'.$term.'%')
                    ->orWhere('file_rights_holder', 'ilike', '%'.$term.'%')
                    ->orWhere('rights_usage_terms', 'ilike', '%'.$term.'%')
                    ->orWhere('license_inquiry_url', 'ilike', '%'.$term.'%')
                    ->orWhere('mime_type', 'ilike', '%'.$term.'%');
            });
        }

        if ($this->state !== 'all' && in_array($this->state, ['available', 'quarantined', 'deleted'], true)) {
            $query->where('state', $this->state);
        }

        $this->applyTypeFilter($query);
        $this->applySizeFilter($query);
        $catalog->applyUsageFilter($query, $this->usage);

        return $query;
    }

    /** @param Builder<MediaAsset> $query */
    private function applyTypeFilter(Builder $query): void
    {
        if ($this->type === 'image') {
            $query->whereIn('mime_type', MediaTypePolicy::IMAGE_MIME_TYPES);

            return;
        }
        if ($this->type === 'video') {
            $query->whereIn('mime_type', MediaTypePolicy::VIDEO_MIME_TYPES);

            return;
        }
        if ($this->type === 'audio') {
            $query->whereIn('mime_type', MediaTypePolicy::AUDIO_MIME_TYPES);

            return;
        }
        if (in_array($this->type, MediaTypePolicy::acceptedMimeTypes(), true)) {
            $query->where('mime_type', $this->type);
        }
    }

    /** @param Builder<MediaAsset> $query */
    private function applySizeFilter(Builder $query): void
    {
        $megabyte = 1024 * 1024;

        if ($this->size === 'under-1-mb') {
            $query->where('byte_size', '<', $megabyte);

            return;
        }
        if ($this->size === '1-5-mb') {
            $query->where('byte_size', '>=', $megabyte)
                ->where('byte_size', '<', 5 * $megabyte);

            return;
        }
        if ($this->size === '5-20-mb') {
            $query->where('byte_size', '>=', 5 * $megabyte)
                ->where('byte_size', '<', 20 * $megabyte);

            return;
        }
        if ($this->size === '20-mb-plus') {
            $query->where('byte_size', '>=', 20 * $megabyte);
        }
    }

    /**
     * @param  Builder<MediaAsset>  $query
     * @return Builder<MediaAsset>
     */
    private function orderResults(Builder $query): Builder
    {
        $query->orderByDesc('created_at');
        $query->orderByDesc('id');

        return $query;
    }

    /** @param array<string, mixed> $arguments */
    private function actionAsset(array $arguments): MediaAsset
    {
        $id = $arguments['asset'] ?? null;
        abort_unless(is_numeric($id), 404);

        return $this->assetById((int) $id);
    }

    private function assetById(int $assetId): MediaAsset
    {
        if (isset($this->actionAssetCache[$assetId])) {
            return $this->actionAssetCache[$assetId];
        }

        /** @var MediaAsset|null $asset */
        $asset = MediaAsset::query()->find($assetId);
        abort_unless($asset instanceof MediaAsset, 404);

        return $this->actionAssetCache[$assetId] = $asset;
    }

    private function removeSelection(int $assetId): void
    {
        $this->normalizeSelection();
        $this->selectedAssets = $this->normalizeSelectedAssets(array_filter(
            $this->selectedAssets,
            static fn (int $selectedId): bool => $selectedId !== $assetId,
        ));
    }

    private function normalizeSelection(): void
    {
        $this->selectedAssets = $this->normalizeSelectedAssets($this->selectedAssets);
    }

    /**
     * @param  array<array-key, mixed>  $assetIds
     * @return list<int>
     */
    private function normalizeSelectedAssets(array $assetIds): array
    {
        $normalized = [];

        foreach ($assetIds as $assetId) {
            if (! is_numeric($assetId)) {
                continue;
            }

            $id = (int) $assetId;
            if ($id <= 0) {
                continue;
            }

            $normalized[$id] = $id;
        }

        return array_values($normalized);
    }

    private function normalizePageSize(mixed $value): int
    {
        $pageSize = is_numeric($value) ? (int) $value : self::DEFAULT_PAGE_SIZE;

        return in_array($pageSize, self::PAGE_SIZES, true) ? $pageSize : self::DEFAULT_PAGE_SIZE;
    }

    private function validationMessage(ValidationException $exception): string
    {
        $message = collect($exception->errors())->flatten()->first();

        return is_string($message) ? $message : 'The file could not be deleted.';
    }

    /** @return array<int, mixed> */
    private function mediaEditSchema(): array
    {
        return [
            AdminForm::section('Accessibility and credit')
                ->schema([
                    TextInput::make('alt_text')
                        ->label('Default ALT text')
                        ->hint(AdminHelp::make('ALT text help', 'A description for screen readers. It describes the actual photograph or video, not copyright.'))
                        ->maxLength(500)
                        ->nullable(),
                    TextInput::make('credit')
                        ->hint(AdminHelp::make('Credit help', 'Visible attribution to the photographer or another contributor, for example: Photo: Jane Example. This is not the legal copyright notice.'))
                        ->maxLength(240)
                        ->nullable(),
                ])
                ->columns(2),
            AdminForm::section('Copyright')
                ->schema([
                    Select::make('copyright_notice_mode')
                        ->label('Copyright notice')
                        ->hint(AdminHelp::make('Copyright help', 'Legal notice about rights in this media file. Inherit the General default, enter an asset-specific notice, or intentionally display none.'))
                        ->options([
                            MediaAsset::COPYRIGHT_INHERIT => 'Inherit General default',
                            MediaAsset::COPYRIGHT_OVERRIDE => 'Use asset override',
                            MediaAsset::COPYRIGHT_NONE => 'No notice',
                        ])
                        ->required(),
                    Textarea::make('copyright_notice')
                        ->label('Asset copyright override')
                        ->maxLength(500)
                        ->nullable()
                        ->columnSpanFull(),
                ]),
            AdminForm::section('Image rights and licensing')
                ->schema([
                    TextInput::make('file_creator')
                        ->label('Photographer / file creator')
                        ->hint(AdminHelp::make('File creator help', 'Who made this particular photograph or video? They may be different from the artist who made the depicted artwork.'))
                        ->maxLength(240)
                        ->nullable(),
                    TextInput::make('file_rights_holder')
                        ->label('Photo rights holder')
                        ->hint(AdminHelp::make('Photo rights holder help', 'The person or organization entitled to license the photograph. This is not necessarily the photographer or artist.'))
                        ->maxLength(240)
                        ->nullable(),
                    Textarea::make('rights_usage_terms')
                        ->label('Specific usage terms')
                        ->hint(AdminHelp::make('Usage terms help', 'Record permission details or restrictions agreed for this media file. Leave empty if none are specified.'))
                        ->rows(3)
                        ->nullable(),
                    TextInput::make('license_inquiry_url')
                        ->label('License / rights inquiry URL')
                        ->hint(AdminHelp::make('License URL help', 'An optional HTTPS address where visitors can request rights information. It does not grant a license automatically.'))
                        ->url()
                        ->maxLength(2048)
                        ->nullable(),
                ])
                ->columns(2),
        ];
    }

    /** @return array<string, mixed> */
    private function editFormData(MediaAsset $asset): array
    {
        return [
            'alt_text' => $asset->getAttribute('alt_text'),
            'credit' => $asset->getAttribute('credit'),
            'copyright_notice_mode' => $asset->getAttribute('copyright_notice_mode') ?: MediaAsset::COPYRIGHT_INHERIT,
            'copyright_notice' => $asset->getAttribute('copyright_notice'),
            'file_creator' => $asset->getAttribute('file_creator'),
            'file_rights_holder' => $asset->getAttribute('file_rights_holder'),
            'rights_usage_terms' => $asset->getAttribute('rights_usage_terms'),
            'license_inquiry_url' => $asset->getAttribute('license_inquiry_url'),
        ];
    }

    /** @param array<string, mixed> $data */
    private function saveMetadata(MediaAsset $asset, array $data): void
    {
        $updated = app(MediaAssetEditorialService::class)->updateMetadata($asset, [
            'alt_text' => $data['alt_text'] ?? null,
            'credit' => $data['credit'] ?? null,
            'copyright_notice_mode' => $data['copyright_notice_mode'] ?? MediaAsset::COPYRIGHT_INHERIT,
            'copyright_notice' => $data['copyright_notice'] ?? null,
            'file_creator' => $data['file_creator'] ?? null,
            'file_rights_holder' => $data['file_rights_holder'] ?? null,
            'rights_usage_terms' => $data['rights_usage_terms'] ?? null,
            'license_inquiry_url' => $data['license_inquiry_url'] ?? null,
        ]);

        $this->loadLibrary();
        if ($updated->wasChanged()) {
            app(AdminNotifier::class)->notification(
                title: 'File metadata saved',
                status: 'success',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<Action>
     */
    private function previewHeaderActions(array $arguments): array
    {
        $asset = $this->actionAsset($arguments);
        $assetId = (int) $asset->getKey();
        $state = (string) $asset->getAttribute('state');
        $actions = [];

        if ($state === 'available') {
            $actions[] = Action::make('previewDownload')
                ->label('Download')
                ->icon(AdminIcon::Download->value)
                ->iconButton()
                ->color('gray')
                ->url(route('admin.media.download', ['mediaAsset' => $assetId]))
                ->extraAttributes(['class' => 'admin-dialog__header-action']);
        }

        if ($state !== 'deleted') {
            $actions[] = $this->previewEditAction($assetId);
            $actions[] = $this->previewDeleteAction($assetId);
        }

        return $actions;
    }

    private function previewEditAction(int $assetId): Action
    {
        $action = Action::make('previewEdit')
            ->label('Edit')
            ->icon(AdminIcon::Edit->value)
            ->iconButton()
            ->color('gray')
            ->extraAttributes(['class' => 'admin-dialog__header-action'])
            ->modalHeading('Edit file')
            ->fillForm(fn (): array => $this->editFormData($this->assetById($assetId)))
            ->schema($this->mediaEditSchema())
            ->action(function (array $data) use ($assetId): void {
                $this->saveMetadata($this->assetById($assetId), $data);
            })
            ->extraModalFooterActions([
                Action::make('backToPreview')
                    ->label('Back to preview')
                    ->icon(AdminIcon::Back->value)
                    ->iconButton()
                    ->color('gray')
                    ->extraAttributes(['class' => 'admin-dialog__header-action'])
                    ->action(function (): void {})
                    ->cancelParentActions('previewEdit'),
            ]);

        return AdminDialog::edit($action, AdminDialogSize::Default);
    }

    private function previewDeleteAction(int $assetId): Action
    {
        $action = Action::make('previewDelete')
            ->label('Delete')
            ->icon(AdminIcon::Delete->value)
            ->iconButton()
            ->color('danger')
            ->extraAttributes(['class' => 'admin-dialog__header-action is-danger'])
            ->fillForm(fn (): array => $this->deleteAssetFormData($this->assetReferences($this->assetById($assetId))))
            ->schema(fn (): array => $this->deleteAssetSchema($this->assetById($assetId)))
            ->action(function (Action $action, array $data) use ($assetId): void {
                if (! $this->deleteAsset($this->assetById($assetId), $data)) {
                    $action->halt();
                }
            })
            ->cancelParentActions();

        return AdminDialog::confirm(
            $action,
            'Delete file?',
            description: null, // The schema always describes the affected file and references.
            submitLabel: 'Delete',
            danger: true,
        );
    }

    /** @param array<string, mixed> $data */
    private function deleteAsset(MediaAsset $asset, array $data): bool
    {
        $assetId = (int) $asset->getKey();
        $preferenceSaved = true;

        try {
            $options = $this->deletionOptionsFromConfirmedForm($this->assetReferences($asset), $data);
            $changed = app(MediaAssetEditorialService::class)->delete($asset, $options);
            if ($changed && $options->reviewedPrimaryArtworkIds !== []) {
                $preferenceSaved = $this->rememberArtworkDeletionChoice($options);
            }
        } catch (Throwable $exception) {
            if (! $exception instanceof ValidationException) {
                report($exception);
            }

            $fresh = $asset->fresh();
            if ($fresh instanceof MediaAsset && $fresh->getAttribute('state') === 'deleted') {
                $this->removeSelection($assetId);
                $this->loadLibrary();
                $this->refreshStorageOverviewAfterMutation();
                $actor = auth()->user();
                if ($actor instanceof User) {
                    try {
                        app(AdminNotifier::class)->notification(
                            user: $actor,
                            sourceId: 'media-cleanup:asset-'.$assetId,
                            title: 'File cleanup failed',
                            body: 'The file was removed from Storage, but stored file cleanup could not be completed.',
                            status: 'danger',
                            context: [
                                'type' => 'media.cleanup_failure',
                                'action_url' => MediaAssetResource::getUrl('index'),
                                'action_label' => 'Open Storage',
                                'entity_type' => 'media_asset',
                                'entity_id' => $assetId,
                            ],
                            activity: AdminNotificationActivity::ActionSummary,
                        );
                    } catch (Throwable $notificationException) {
                        report($notificationException);
                    }
                }

                return true;
            }

            app(AdminNotifier::class)->notification(
                title: 'File not deleted',
                body: $exception instanceof ValidationException
                    ? $this->validationMessage($exception)
                    : 'The file could not be deleted.',
                status: 'danger',
            );

            return false;
        }

        $this->removeSelection($assetId);
        $this->loadLibrary();
        $this->refreshStorageOverviewAfterMutation();
        if ($changed) {
            app(AdminNotifier::class)->notification(
                title: $preferenceSaved ? 'File deleted' : 'File deleted; preference not saved',
                body: $preferenceSaved ? null : 'The deletion preference could not be saved.',
                status: $preferenceSaved ? 'success' : 'warning',
                activity: $preferenceSaved
                    ? AdminNotificationActivity::Canonical
                    : AdminNotificationActivity::ActionSummary,
            );
        }

        return true;
    }

    /**
     * Referenced Artworks are listed using their existing catalog labels.
     * Only a primary Artwork reference receives a nested deletion checkbox.
     * Other references, including Journal/Custom Page/Hero, are always
     * removed as references rather than deleting their owning content.
     *
     * @return list<mixed>
     */
    private function deleteAssetSchema(MediaAsset $asset): array
    {
        $references = $this->assetReferences($asset);
        $schema = [
            Text::make($references === []
                ? 'The file and generated variants will be removed.'
                : 'Deleting this file will also remove the following media references.'),
        ];

        array_push($schema, ...$this->deletionReferenceFields($references, 'delete_artworks'));

        $schema[] = Hidden::make('reference_snapshot');

        return $schema;
    }

    /**
     * One reference/checkbox layout for single and bulk Storage deletion.
     *
     * @param  list<array<string,mixed>>  $references
     * @return list<mixed>
     */
    private function deletionReferenceFields(array $references, string $checkboxPath): array
    {
        $fields = [];
        $artworkIds = array_unique(array_filter(
            array_column($references, 'primary_artwork_id'),
            static fn (mixed $id): bool => is_int($id) && $id > 0,
        ));
        $artworkCheckboxLabel = count($artworkIds) > 1
            ? 'Also delete Artwork(s)'
            : 'Also delete Artwork';

        foreach ($references as $reference) {
            $row = [
                Text::make(new HtmlString(
                    '<strong>'.e($reference['type']).'</strong> <span>'.e($reference['label']).'</span>',
                )),
            ];

            if (is_string($reference['impact'] ?? null) && $reference['impact'] !== '') {
                $row[] = Text::make('Effect: '.$reference['impact']);
            }

            $artworkId = $reference['primary_artwork_id'] ?? null;
            if (is_int($artworkId) && $artworkId > 0) {
                $row[] = Checkbox::make($checkboxPath.'.'.$artworkId)
                    ->label($artworkCheckboxLabel);
            }
            $fields[] = Group::make($row);
        }

        return $fields;
    }

    /** @return list<mixed> */
    private function deleteSelectedSchema(): array
    {
        $ids = $this->normalizeSelectedAssets($this->selectedAssets);
        $catalog = app(MediaReferenceCatalog::class);
        $records = $this->selectedReferenceRecords($ids, $catalog);
        $schema = [Text::make(count($ids).' selected files. Changes to referenced content are listed below.')];

        foreach ($ids as $id) {
            $asset = $records->get($id);
            if (! $asset instanceof MediaAsset) {
                continue;
            }
            $references = $catalog->references($asset, $ids);
            $row = [
                Text::make(new HtmlString('<strong>'.e((string) $asset->getAttribute('original_filename')).'</strong>')),
            ];
            if ($references === []) {
                $row[] = Text::make('No content references.');
            } else {
                array_push($row, ...$this->deletionReferenceFields($references, 'delete_artworks.'.$id));
            }
            $row[] = Hidden::make('reference_snapshots.'.$id);
            $schema[] = Group::make($row);
        }
        $schema[] = Hidden::make('selection_snapshot');

        return $schema;
    }

    /** @return array<string,mixed> */
    private function deleteSelectedFormData(): array
    {
        $ids = $this->normalizeSelectedAssets($this->selectedAssets);
        $catalog = app(MediaReferenceCatalog::class);
        $records = $this->selectedReferenceRecords($ids, $catalog);
        $choices = [];
        $snapshots = [];
        foreach ($ids as $id) {
            $asset = $records->get($id);
            if (! $asset instanceof MediaAsset) {
                continue;
            }
            $form = $this->deleteAssetFormData($catalog->references($asset, $ids));
            $choices[$id] = $form['delete_artworks'];
            $snapshots[$id] = $form['reference_snapshot'];
        }

        return [
            'delete_artworks' => $choices,
            'reference_snapshots' => $snapshots,
            'selection_snapshot' => $this->selectedFilesSnapshot($ids),
        ];
    }

    /** @param list<int> $ids */
    private function selectedFilesSnapshot(array $ids): string
    {
        sort($ids);

        return hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
    }

    /**
     * @param  list<array<string,mixed>>  $references
     * @return array<string,mixed>
     */
    private function deleteAssetFormData(array $references): array
    {
        $default = (bool) auth()->user()?->getAttribute('storage_delete_related_artworks');
        $checked = [];
        foreach ($references as $reference) {
            $id = $reference['primary_artwork_id'] ?? null;
            if (is_int($id) && $id > 0) {
                $checked[$id] = $default;
            }
        }

        return [
            'delete_artworks' => $checked,
            'reference_snapshot' => $this->referenceSnapshot($references),
        ];
    }

    /**
     * Validate the exact references the artist reviewed, not merely a posted
     * checkbox name. The media owner then rechecks primary Artwork IDs again
     * inside its locked deletion transaction.
     *
     * @param  list<array<string,mixed>>  $references
     * @param  array<string,mixed>  $data
     */
    private function deletionOptionsFromConfirmedForm(array $references, array $data): MediaDeletionOptions
    {
        $snapshot = $data['reference_snapshot'] ?? null;
        if (! is_string($snapshot)
            || ! hash_equals($this->referenceSnapshot($references), $snapshot)) {
            throw ValidationException::withMessages([
                'media' => 'The media references changed. Reopen Delete to review the affected content.',
            ]);
        }

        $primaryIds = [];
        foreach ($references as $reference) {
            $id = $reference['primary_artwork_id'] ?? null;
            if (is_int($id) && $id > 0) {
                $primaryIds[] = $id;
            }
        }
        $primaryIds = array_values(array_unique($primaryIds));
        sort($primaryIds);

        $selected = $data['delete_artworks'] ?? [];
        if (! is_array($selected)) {
            throw ValidationException::withMessages(['media' => 'Invalid Artwork deletion choices.']);
        }
        $deleteIds = [];
        foreach ($selected as $id => $checked) {
            if (! is_numeric($id) || ! in_array((int) $id, $primaryIds, true)
                || ! is_bool($checked)) {
                throw ValidationException::withMessages(['media' => 'Invalid Artwork deletion choices.']);
            }
            if ($checked) {
                $deleteIds[] = (int) $id;
            }
        }
        sort($deleteIds);

        return new MediaDeletionOptions(
            deleteArtworkIds: $deleteIds,
            reviewedPrimaryArtworkIds: $primaryIds,
        );
    }

    /** @param list<array<string, mixed>> $references */
    private function referenceSnapshot(array $references): string
    {
        $identities = array_map(
            static fn (array $reference): string => json_encode($reference, JSON_THROW_ON_ERROR),
            $references,
        );
        sort($identities, SORT_STRING);

        return hash('sha256', json_encode($identities, JSON_THROW_ON_ERROR));
    }

    private function rememberArtworkDeletionChoice(MediaDeletionOptions $options): bool
    {
        // A mixed selection has a conservative unchecked default next time.
        $remember = $options->deleteArtworkIds !== []
            && count($options->deleteArtworkIds) === count($options->reviewedPrimaryArtworkIds ?? []);

        $user = auth()->user();
        if (! $user instanceof User
            || (bool) $user->getAttribute('storage_delete_related_artworks') === $remember) {
            return true;
        }

        try {
            User::query()->whereKey($user->getKey())->update([
                'storage_delete_related_artworks' => $remember,
            ]);
            $user->setAttribute('storage_delete_related_artworks', $remember);

            return true;
        } catch (Throwable $exception) {
            // The caller reports the preference failure in the single result
            // of the already committed deletion, without losing its Activity.
            report($exception);

            return false;
        }
    }

    /**
     * Each dialog phase uses a fresh Catalog and one batch of reference
     * relations. Never reuse the preview snapshot during confirmation.
     *
     * @param  list<int>  $ids
     * @return EloquentCollection<int, MediaAsset>
     */
    private function selectedReferenceRecords(array $ids, MediaReferenceCatalog $catalog): EloquentCollection
    {
        $query = MediaAsset::query()->whereIn('id', $ids);
        $catalog->eagerLoad($query);

        return $query->get()->keyBy('id');
    }

    /** @return list<array<string,mixed>> */
    private function assetReferences(MediaAsset $asset): array
    {
        $catalog = app(MediaReferenceCatalog::class);
        $catalog->loadAssetReferences($asset);

        return $catalog->references($asset, [(int) $asset->getKey()]);
    }

    private function previewDialogData(array $arguments): array
    {
        $asset = $this->actionAsset($arguments);
        $catalog = app(MediaReferenceCatalog::class);
        $catalog->loadAssetReferences($asset);
        $mime = (string) $asset->getAttribute('mime_type');
        $state = (string) $asset->getAttribute('state');
        $createdAt = $asset->getAttribute('created_at');
        $ids = $this->orderResults($this->filteredQuery($catalog))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();
        $index = array_search((int) $asset->getKey(), $ids, true);
        $position = $index === false ? null : $index + 1;

        return [
            'asset' => [
                'id' => (int) $asset->getKey(),
                'filename' => (string) $asset->getAttribute('original_filename'),
                'kind' => MediaTypePolicy::kind($mime),
                'type_label' => MediaTypePolicy::label($mime),
                'mime' => $mime,
                'state' => $state,
                'preview_url' => $state === 'available' ? route('admin.media.original', $asset) : null,
                'alt_text' => (string) ($asset->getAttribute('alt_text') ?? ''),
                'credit' => (string) ($asset->getAttribute('credit') ?? ''),
                'copyright_notice' => (string) ($asset->effectiveCopyrightNotice() ?? ''),
                'copyright_source' => $asset->copyrightNoticeSourceLabel(),
                'file_creator' => (string) ($asset->getAttribute('file_creator') ?? ''),
                'file_rights_holder' => (string) ($asset->getAttribute('file_rights_holder') ?? ''),
                'rights_usage_terms' => (string) ($asset->getAttribute('rights_usage_terms') ?? ''),
                'license_inquiry_url' => (string) ($asset->getAttribute('license_inquiry_url') ?? ''),
                'rights_file_status' => MediaTypePolicy::isImage($mime)
                    ? app(MediaRightsPublicationSelections::class)
                        ->workingAssetReadiness($asset)['label']
                    : null,
                'dimensions' => $asset->getAttribute('width') && $asset->getAttribute('height')
                    ? $asset->getAttribute('width').'×'.$asset->getAttribute('height')
                    : '—',
                'size' => self::formatBytes((int) $asset->getAttribute('byte_size')),
                'checksum' => (string) $asset->getAttribute('sha256'),
                'created' => $createdAt instanceof DateTimeInterface ? $createdAt->format('Y-m-d H:i') : '—',
                'references' => $catalog->references($asset),
            ],
            'previousId' => $index !== false && $index > 0 ? $ids[$index - 1] : null,
            'nextId' => $index !== false && $index < count($ids) - 1 ? $ids[$index + 1] : null,
            'resultPosition' => $position,
            'resultTotal' => count($ids),
        ];
    }

    private static function formatBytes(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return RegionalFormats::adminNumber($bytes / 1024, 1).' KB';
        }
        if ($bytes < 1024 * 1024 * 1024) {
            return RegionalFormats::adminNumber($bytes / (1024 * 1024), 1).' MB';
        }
        if ($bytes < 1024 * 1024 * 1024 * 1024) {
            return RegionalFormats::adminNumber($bytes / (1024 * 1024 * 1024), 2).' GB';
        }

        return RegionalFormats::adminNumber($bytes / (1024 * 1024 * 1024 * 1024), 2).' TB';
    }
}
