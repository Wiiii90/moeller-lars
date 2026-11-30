<?php

namespace App\Filament\Pages;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\AdminSettingsService;
use App\Domain\Artwork\GalleryEditorialService;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionCreationDefaults;
use App\Domain\Content\SiteSectionOrderService;
use App\Domain\Content\SiteSectionType;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\SitePreviewContext;
use App\Filament\Pages\Concerns\ManagesSitePageDialogs;
use App\Filament\Pages\Concerns\ManagesSitePagesSelectedStage;
use App\Filament\Support\AdminIcon;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\HierarchyParentField;
use App\Filament\Support\SiteNodePresentation;
use App\Models\Artwork;
use App\Models\ArtworkCategory;
use App\Models\BlogPost;
use App\Models\Exhibition;
use App\Models\SiteSection;
use App\Models\PublicContentSetting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Session;
use UnitEnum;

final class SitePages extends Page
{
    use ManagesSitePageDialogs;
    use ManagesSitePagesSelectedStage;

    protected static string|BackedEnum|null $navigationIcon = AdminIcon::Pages;

    protected static string|UnitEnum|null $navigationGroup = 'Website';

    protected static ?string $navigationLabel = 'Pages';

    protected static ?string $title = 'Pages';

    public function getTitle(): string
    {
        return __('Pages');
    }

    protected static ?string $slug = 'pages';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.site-pages';

    /** @var list<array<string, mixed>> */
    public array $sections = [];

    /** @var list<array<string, mixed>> */
    public array $filteredRows = [];

    /** Full canonical menu projection, unaffected by table search and pagination. */
    public array $stageNavigationSections = [];

    /** @var array{total:int,published:int,unpublished:int,top_level:int,children:int,navigation:int,galleries:int} */
    public array $metrics = [
        'total' => 0,
        'published' => 0,
        'unpublished' => 0,
        'top_level' => 0,
        'children' => 0,
        'navigation' => 0,
        'galleries' => 0,
    ];

    /** @var list<int|string> */
    public array $selectedSectionIds = [];

    /** Pages reuses the Journal/Gallery Preview without storing a second page projection. */
    public bool $pagesPreviewAutoFocus = true;

    public string $pagesStagePanel = 'create';

    public ?int $pagesStageSelectedSectionId = null;

    /** Unsaved New Page Stage form; Add Page dialog remains the detailed editor. */
    public array $pagesStageNewData = [];

    /** Site-wide defaults for every public Page, including Home. */
    public array $pagesStageSettingsData = [];

    public ?int $pagesPreviewFocusedSectionId = null;

    /** @var array<int, string> */
    public array $parentOptions = [];

    public string $search = '';

    #[Session]
    public string $typeFilter = '';

    #[Session]
    public string $statusFilter = '';

    public bool $filtersActive = false;

    public bool $reorderEnabled = true;

    public bool $addingPage = false;

    public string $newPageType = 'custom';

    public string $newPageTitle = '';

    public string $newPageSlug = '';

    public string $newJournalTemplate = 'blog';

    public string $newPageParent = '';

    #[Session]
    public int $perPage = 25;

    public int $pageNumber = 1;

    public int $totalGroups = 0;

    public int $lastPage = 1;

    public int $rangeStart = 0;

    public int $rangeEnd = 0;

    private ?SiteSectionOrderService $orderService = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->canAccessPanel(Filament::getCurrentPanel());
    }

    public function mount(): void
    {
        $this->loadSections();
        $this->pagesStageNewForm->fill($this->defaultPagesStageNew());
        $this->refreshPagesStageSettings();
    }

    public function updatedSearch(): void
    {
        $this->pageNumber = 1;
        $this->loadSections();
    }

    public function updatedTypeFilter(): void
    {
        $this->pageNumber = 1;
        $this->loadSections();
    }

    public function updatedStatusFilter(): void
    {
        $this->pageNumber = 1;
        $this->loadSections();
    }

    public function updatedPerPage(): void
    {
        if (! in_array($this->perPage, [25, 50, 100], true)) {
            $this->perPage = 25;
        }

        $this->pageNumber = 1;
        $this->loadSections();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->typeFilter = '';
        $this->statusFilter = '';
        $this->pageNumber = 1;
        $this->loadSections();
    }

    public function previousPage(): void
    {
        if ($this->pageNumber <= 1) {
            return;
        }

        $this->pageNumber--;
        $this->loadSections();
    }

    public function nextPage(): void
    {
        if ($this->pageNumber >= $this->lastPage) {
            return;
        }

        $this->pageNumber++;
        $this->loadSections();
    }

    public function updatedSelectedSectionIds(): void
    {
        $this->onPagesStageSelectionChanged();
    }

    public function togglePagesPreviewAutoFocus(): void
    {
        $this->pagesPreviewAutoFocus = ! $this->pagesPreviewAutoFocus;
        if ($this->pagesPreviewAutoFocus) {
            $this->syncPagesPreviewFocus(forceRefresh: true);
        }
    }

    public function pagesStagePreviewUrl(): string
    {
        if ($this->pagesStagePanel === 'settings') {
            return route('preview.home');
        }

        if ($this->pagesPreviewAutoFocus && $this->pagesPreviewFocusedSectionId !== null) {
            foreach ($this->stageNavigationRows() as $row) {
                if ((int) $row['id'] === $this->pagesPreviewFocusedSectionId
                    && is_string($row['preview_url'])) {
                    return $row['preview_url'];
                }
            }
        }

        return route('preview.home');
    }

    public function pagesStagePreviewTitle(): string
    {
        if ($this->pagesStagePanel === 'settings') {
            return 'Interactive Pages heading preview';
        }

        return $this->pagesPreviewAutoFocus && $this->pagesPreviewFocusedSectionId !== null
            ? 'Interactive selected Page preview'
            : 'Interactive Pages preview';
    }

    private function syncPagesPreviewFocus(bool $forceRefresh = false): void
    {
        $selectedIds = $this->pagesStageSelectedSectionId === null
            ? $this->selectedIds() : [$this->pagesStageSelectedSectionId];
        $previewableIds = array_values(array_map(
            static fn (array $row): int => (int) $row['id'],
            array_filter($this->stageNavigationRows(), static fn (array $row): bool =>
                is_string($row['preview_url']) && in_array((int) $row['id'], $selectedIds, true)
            ),
        ));

        // Pages has no public multi-page index. As with Gallery and
        // Journal, multiple selections reset to its normal base preview.
        $nextId = count($selectedIds) === 1 ? ($previewableIds[0] ?? null) : null;
        $changed = $nextId !== $this->pagesPreviewFocusedSectionId;
        $this->pagesPreviewFocusedSectionId = $nextId;

        if (($this->pagesPreviewAutoFocus && $changed) || $forceRefresh) {
            if ($this->pagesPreviewAutoFocus) {
                $this->dispatch('admin-live-preview-updated',
                    url: $this->pagesStagePreviewUrl(), title: $this->pagesStagePreviewTitle());
            } else {
                // Preserve a manually navigated Public page while Auto-focus is off.
                $this->dispatch('admin-live-preview-updated');
            }
        }
    }

    /** The canonical full page projection supports Preview and selected-page editing. */
    public function stageNavigationRows(): array
    {
        return $this->flattenGroups($this->stageNavigationSections);
    }

    public function stageSelectedPage(): ?array
    {
        $selected = $this->pagesStageSelectedSectionId === null
            ? $this->selectedIds() : [$this->pagesStageSelectedSectionId];
        if (count($selected) !== 1) {
            return null;
        }
        foreach ($this->stageNavigationRows() as $row) {
            if ((int) $row['id'] === $selected[0]) {
                return $row;
            }
        }

        return null;
    }

    public function showPagesStagePanel(string $panel): void
    {
        if (! in_array($panel, ['create', 'selected', 'settings'], true)
            || $this->pagesStagePanel === $panel
            || ($panel === 'selected' && $this->pagesStageSelectedIds() === [])) {
            return;
        }

        if ($this->pagesStagePanel === 'selected') {
            $this->rememberPagesSelectedEdit();
        }
        $this->pagesStagePanel = $panel;
        if ($panel === 'settings') {
            $this->refreshPagesStageSettings();
        } elseif ($panel === 'selected') {
            $ids = $this->pagesStageSelectedIds();
            if ($ids === []) {
                $this->pagesStagePanel = 'create';

                return;
            }
            if (! in_array($this->pagesStageSelectedSectionId, $ids, true)) {
                $this->loadPagesSelectedEntry($ids[0]);
            }
        }

        // Settings previews site-wide heading defaults on Home; other modes
        // preserve the existing selection-based preview focus.
        if ($panel === 'settings' || $this->pagesPreviewAutoFocus) {
            $this->dispatch('admin-live-preview-updated',
                url: $this->pagesStagePreviewUrl(), title: $this->pagesStagePreviewTitle());
        }
    }

    /** The global heading defaults are saved through the existing General audit owner. */
    public function pagesStageSettingsForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                AdminPanelControl::make('Activate Page Heading', 'page_heading_enabled', [
                    AdminControl::select('page_heading_alignment', 'Alignment')
                        ->options(SitePageHeading::ALIGNMENTS)
                        ->default('left')
                        ->live()
                        ->afterStateUpdated(fn (mixed $state) =>
                            $this->updatePagesStageHeadingDefault('page_heading_alignment', $state)),
                    AdminControl::select('page_heading_divider', 'Divider')
                        ->options(SitePageHeading::DIVIDERS)
                        ->default('none')
                        ->live()
                        ->afterStateUpdated(fn (mixed $state) =>
                            $this->updatePagesStageHeadingDefault('page_heading_divider', $state)),
                ], fn (mixed $state) =>
                    $this->updatePagesStageHeadingDefault('page_heading_enabled', (bool) $state),
                    collapsible: true,
                    bodyColumns: ['default' => 1, 'md' => 2],
                    dense: true,
                ),
            ])
            ->statePath('pagesStageSettingsData');
    }

    private function refreshPagesStageSettings(): void
    {
        $setting = PublicContentSetting::general();
        $this->pagesStageSettingsForm->fill([
            'page_heading_enabled' => (bool) $setting->getAttribute('page_heading_enabled'),
            'page_heading_alignment' => $setting->getAttribute('page_heading_alignment') ?: 'left',
            'page_heading_divider' => $setting->getAttribute('page_heading_divider') ?: 'none',
        ]);
    }

    public function updatePagesStageHeadingDefault(string $field, mixed $value): void
    {
        if (! in_array($field, [
            'page_heading_enabled', 'page_heading_alignment', 'page_heading_divider',
        ], true)) {
            return;
        }

        try {
            $setting = PublicContentSetting::general();
            $updated = app(AdminSettingsService::class)->updatePublicContent($setting, [$field => $value]);
            $this->refreshPagesStageSettings();
            if ($updated->wasChanged($field)) {
                $this->dispatch('admin-live-preview-updated',
                    url: $this->pagesStagePreviewUrl(), title: $this->pagesStagePreviewTitle());
                app(AdminNotifier::class)->notification(
                    title: 'Pages heading defaults updated', status: 'success',
                );
            }
        } catch (ValidationException $exception) {
            $this->refreshPagesStageSettings();
            $this->validationNotification('Pages heading defaults unchanged', $exception);
        }
    }

    /** Stage inputs use canonical controls and the existing Page creation owner. */
    public function pagesStageNewForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1])->schema([
                    AdminControl::text('name', 'Name')->maxLength(160),
                    AdminControl::select('type', 'Page type')
                        ->options(array_map('__', SiteSectionType::compactOptions()))
                        ->native()
                        ->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $set('template', match ($state) {
                                SiteSectionType::Gallery->value => GalleryTemplate::Standard->value,
                                SiteSectionType::Journal->value => JournalTemplate::Blog->value,
                                default => null,
                            });
                        }),
                    AdminControl::select('template', 'Template')
                        ->options(fn (Get $get): array => match ($get('type')) {
                            SiteSectionType::Gallery->value => array_map('__', GalleryTemplate::options()),
                            SiteSectionType::Journal->value => array_map('__', JournalTemplate::options()),
                            default => [],
                        })
                        ->native()
                        ->visible(fn (Get $get): bool => in_array($get('type'), [
                            SiteSectionType::Gallery->value, SiteSectionType::Journal->value,
                        ], true)),
                    AdminControl::select('parent_id', 'Navigation parent')
                        ->options(fn (): array => $this->parentOptions)
                        ->placeholder(__('Top level'))
                        ->native()
                        ->nullable(),
                ])->extraAttributes(['class' => 'pages-stage-new-fields']),
            ])
            ->statePath('pagesStageNewData');
    }

    /** @return array<string,mixed> */
    private function defaultPagesStageNew(): array
    {
        return [
            'type' => SiteSectionType::CustomPage->value,
            'template' => null,
            'name' => '',
            'parent_id' => null,
        ];
    }

    public function discardStagePage(): void
    {
        $this->pagesStageNewForm->fill($this->defaultPagesStageNew());
    }

    public function createStagePage(): void
    {
        try {
            $data = [
                ...$this->pagesStageNewForm->getState(),
                'slug' => '',
                'position' => null,
            ];
            $section = DB::transaction(fn (): SiteSection => $this->createPageFromDialog($data));
            $this->discardStagePage();
            $this->pageNumber = 1;
            $this->loadSections(navigationChanged: true);
            $id = (int) $section->getKey();
            // Creating a page does not implicitly check it in the table.
            $this->pagesStageSelectedSectionId = null;
            $this->selectedSectionIds = [];
            $this->syncPagesPreviewFocus();
            $this->pagesStagePanel = 'create';
            app(AdminNotifier::class)->notification(title: $section->nodeType()->label().' added', status: 'success');
        } catch (ValidationException $exception) {
            $this->validationNotification('Page was not added', $exception);
        }
    }

    public function toggleSelectAll(): void
    {
        $visibleIds = array_map(static fn (array $row): int => (int) $row['id'], $this->filteredRows);
        $selected = $this->selectedIds();
        $allVisibleSelected = $visibleIds !== [] && array_diff($visibleIds, $selected) === [];

        if ($allVisibleSelected) {
            $selected = array_values(array_diff($selected, $visibleIds));
        } else {
            $selected = array_values(array_unique([...$selected, ...$visibleIds]));
        }

        $this->selectedSectionIds = $selected;
        $this->onPagesStageSelectionChanged();
    }

    public function sortSection(int $sectionId, int $position, int|string|null $groupId = null): void
    {
        $this->placeSortedSection($sectionId, $position, $groupId, false);
    }

    private function placeSortedSection(int $sectionId, int $position, int|string|null $groupId, bool $fromStage): void
    {
        if (! $fromStage && ! $this->reorderEnabled) {
            app(AdminNotifier::class)->notification(
                title: 'Reordering is unavailable for this view',
                body: $this->filtersActive
                    ? 'Reset Search, Type and Status before changing page order.'
                    : 'Show the complete canonical root-page set before changing page order.',
                status: 'warning',
            );
            $this->loadSections();

            return;
        }

        $parentId = null;
        if ($groupId !== null && $groupId !== '' && $groupId !== 'root') {
            if (! ctype_digit((string) $groupId)) {
                app(AdminNotifier::class)->notification(
                    title: 'Page order unchanged',
                    status: 'danger',
                );
                $this->loadSections();

                return;
            }
            $parentId = (int) $groupId;
        }

        $navigationChanged = false;
        try {
            /** @var SiteSection $section */
            $section = SiteSection::query()->findOrFail($sectionId);
            $navigationChanged = $this->orderService()->moveTo($section, $parentId, $position);
            if ($navigationChanged) {
                app(AdminNotifier::class)->notification(
                    title: 'Page order updated',
                    status: 'success',
                );
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Page order unchanged', $exception);
        }

        $this->loadSections(navigationChanged: $navigationChanged);
    }

    public function moveSection(int $sectionId, string $direction): void
    {
        if (! $this->reorderEnabled) {
            app(AdminNotifier::class)->notification(
                title: 'Show the complete unfiltered page order before reordering',
                status: 'warning',
            );

            return;
        }

        try {
            /** @var SiteSection $section */
            $section = SiteSection::query()->findOrFail($sectionId);
            if ($this->orderService()->move($section, $direction)) {
                app(AdminNotifier::class)->notification(
                    title: 'Page order updated',
                    status: 'success',
                );
                $this->loadSections(navigationChanged: true);
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Page order unchanged', $exception);
            $this->loadSections();
        }
    }

    public function editPlacementAction(): Action
    {
        return AdminDialog::edit(
            Action::make('editPlacement')
                ->label('Edit')
                ->modalHeading(__('Page placement'))
                ->fillForm(function (array $arguments): array {
                    /** @var SiteSection $section */
                    $section = SiteSection::query()->findOrFail((int) ($arguments['section'] ?? 0));

                    return [
                        'parent_id' => $section->getAttribute('parent_id'),
                    ];
                })
                ->schema([
                    HierarchyParentField::make(
                        'parent_id', fn (): array => $this->parentOptions, 'Parent page',
                    ),
                ])
                ->action(function (array $data, array $arguments): void {
                    /** @var SiteSection $section */
                    $section = SiteSection::query()->findOrFail((int) ($arguments['section'] ?? 0));
                    if ($section->isHome()) {
                        return;
                    }

                    $parentId = isset($data['parent_id']) && $data['parent_id'] !== ''
                        ? (int) $data['parent_id']
                        : null;

                    $navigationChanged = false;
                    try {
                        $updated = app(SiteSectionEditorialService::class)->updatePlacement(
                            $section,
                            (string) $section->getAttribute('state'),
                            $parentId,
                        );
                        $navigationChanged = $updated->wasChanged();
                        if ($navigationChanged) {
                            app(AdminNotifier::class)->notification(
                                title: 'Page placement updated',
                                status: 'success',
                            );
                        }
                    } catch (ValidationException $exception) {
                        $this->validationNotification('Page placement unchanged', $exception);
                    }

                    $this->loadSections(navigationChanged: $navigationChanged);
                }),
            AdminDialogSize::Small,
        );
    }

    public function toggleSectionState(int $sectionId): void
    {
        /** @var SiteSection $section */
        $section = SiteSection::query()->findOrFail($sectionId);
        if ($section->isHome() || ! $section->nodeType()->canChangePublication()) {
            return;
        }

        $state = (string) $section->getAttribute('state') === 'published' ? 'hidden' : 'published';
        $this->updatePlacement($section, $state);
    }

    public function deletePageAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('deletePage')
                ->label('Delete')
                ->modalContent(fn (array $arguments): ?View => $this->deleteImpactView([(int) ($arguments['section'] ?? 0)]))
                ->action(function (array $arguments): void {
                    $this->deleteSection((int) ($arguments['section'] ?? 0));
                }),
            heading: 'Delete page?',
            submitLabel: 'Delete',
            danger: true,
            condition: fn (array $arguments): bool => ! $this->deleteWithoutConfirmation()
                || SiteSection::query()->where('parent_id', (int) ($arguments['section'] ?? 0))->exists(),
        );
    }

    public function deleteSelectedPagesAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('deleteSelectedPages')
                ->label('Delete selected')
                ->modalContent(fn (): ?View => $this->deleteImpactView($this->selectedIds()))
                ->action(function (): void {
                    $this->bulkDelete();
                }),
            heading: 'Delete pages?',
            submitLabel: 'Delete',
            danger: true,
            condition: fn (): bool => ! $this->deleteWithoutConfirmation()
                || SiteSection::query()->whereIn('parent_id', $this->selectedIds())->exists(),
        );
    }

    private function deleteSection(int $sectionId): void
    {
        if ($sectionId <= 0) {
            return;
        }

        /** @var SiteSection $section */
        $section = SiteSection::query()->findOrFail($sectionId);
        if ($section->isHome() || ! $section->nodeType()->canDelete()) {
            return;
        }

        $navigationChanged = false;
        try {
            $this->deleteSectionTree($section);
            $navigationChanged = true;
            app(AdminNotifier::class)->notification(
                title: 'Page removed',
                status: 'success',
            );
        } catch (ValidationException $exception) {
            $this->validationNotification('Page was not removed', $exception);
        }

        $this->loadSections(navigationChanged: $navigationChanged);
    }

    public function bulkPublish(): void
    {
        $this->bulkChangeState('published');
    }

    public function bulkUnpublish(): void
    {
        $this->bulkChangeState('hidden');
    }

    private function bulkDelete(): void
    {
        $sections = $this->selectedSections();
        $eligibleIds = $sections
            ->filter(static fn (SiteSection $section): bool => ! $section->isHome() && $section->nodeType()->canDelete())
            ->modelKeys();

        // A selected parent owns the entire deletion transaction for its
        // children, even when those children were also selected explicitly.
        $roots = $sections->filter(static function (SiteSection $section) use ($eligibleIds): bool {
            $parentId = $section->getAttribute('parent_id');

            return $parentId === null || ! in_array((int) $parentId, $eligibleIds, true);
        });

        $deleted = 0;
        $blocked = 0;
        foreach ($roots as $section) {
            if ($section->isHome() || ! $section->nodeType()->canDelete()) {
                $blocked++;

                continue;
            }

            try {
                $deleted += $this->deleteSectionTree($section);
            } catch (ValidationException) {
                $blocked++;
            }
        }

        $this->loadSections(navigationChanged: $deleted > 0);
        $this->bulkNotification('Delete', $deleted, $blocked);
    }

    public function convertSectionType(int $sectionId, string $targetType): string
    {
        $navigationChanged = false;
        try {
            /** @var SiteSection $section */
            $section = SiteSection::query()->findOrFail($sectionId);
            if ($section->nodeType()->value !== $targetType) {
                app(SiteSectionEditorialService::class)->convertType($section, $targetType);
                $navigationChanged = true;
                app(AdminNotifier::class)->notification(
                    title: 'Page type updated',
                    status: 'success',
                );
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Page type unchanged', $exception);
        }

        $this->loadSections(navigationChanged: $navigationChanged);

        // Return the persisted selection. The browser select is changed before
        // this action runs, including when domain validation rejects the change.
        return SiteSection::query()->findOrFail($sectionId)->nodeType()->value;
    }

    public function changeGalleryTemplate(int $sectionId, string $template): string
    {
        $navigationChanged = false;
        try {
            /** @var SiteSection $section */
            $section = SiteSection::query()->findOrFail($sectionId);
            if ($section->galleryTemplate()?->value !== $template) {
                app(SiteSectionEditorialService::class)->updateGalleryTemplate($section, $template);
                $navigationChanged = true;
                app(AdminNotifier::class)->notification(title: 'Gallery template updated', status: 'success');
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Gallery template unchanged', $exception);
        }

        $this->loadSections(navigationChanged: $navigationChanged);

        return SiteSection::query()->findOrFail($sectionId)->galleryTemplate()?->value ?? '';
    }

    public function changeJournalTemplate(int $sectionId, string $template): string
    {
        $navigationChanged = false;
        try {
            /** @var SiteSection $section */
            $section = SiteSection::query()->findOrFail($sectionId);
            if ($section->journalTemplate()?->value !== $template) {
                app(SiteSectionEditorialService::class)->updateJournalTemplate($section, $template);
                $navigationChanged = true;
                app(AdminNotifier::class)->notification(
                    title: 'Journal template updated',
                    status: 'success',
                );
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Journal template unchanged', $exception);
        }

        $this->loadSections(navigationChanged: $navigationChanged);

        return SiteSection::query()->findOrFail($sectionId)->journalTemplate()?->value ?? '';
    }

    public function startAddingPage(): void
    {
        $this->addingPage = true;
        $this->newPageType = SiteSectionType::CustomPage->value;
        $this->newJournalTemplate = JournalTemplate::Blog->value;
        $this->newPageParent = '';
    }

    public function cancelAddingPage(): void
    {
        $this->addingPage = false;
        $this->newPageTitle = '';
        $this->newPageSlug = '';
        $this->newPageParent = '';
    }

    public function createPage(): void
    {
        $type = SiteSectionType::tryFrom($this->newPageType);

        try {
            $parentId = $this->newParentId();
            $message = DB::transaction(function () use ($type, $parentId): string {
                if (! $type instanceof SiteSectionType) {
                    throw ValidationException::withMessages(['type' => 'Choose Gallery, Journal, Custom Page or Group Node.']);
                }
                $identity = app(SiteSectionCreationDefaults::class)->resolve(
                    $type, $this->newPageTitle, $this->newPageSlug,
                );

                return match ($type) {
                    SiteSectionType::NavigationNode => $this->createNavigationGroup($parentId, $identity['name']),
                    SiteSectionType::CustomPage => $this->createCustomPage($parentId, $identity['name'], $identity['slug']),
                    SiteSectionType::Journal => $this->createJournal($parentId, $identity['name'], $identity['slug']),
                    SiteSectionType::Gallery => $this->createGallery($parentId, $identity['name'], $identity['slug']),
                };
            });

            $this->addingPage = false;
            $this->newPageTitle = '';
            $this->newPageSlug = '';
            $this->newPageType = SiteSectionType::CustomPage->value;
            $this->newJournalTemplate = JournalTemplate::Blog->value;
            $this->newPageParent = '';
            $this->pageNumber = 1;
            $this->loadSections(navigationChanged: true);
            app(AdminNotifier::class)->notification(
                title: $message,
                status: 'success',
            );
        } catch (ValidationException $exception) {
            $this->validationNotification('Page was not added', $exception);
        }
    }

    private function createNavigationGroup(?int $parentId, string $name): string
    {
        $section = app(SiteSectionEditorialService::class)->createNavigationGroup($name);
        $this->placeCreatedSection($section, $parentId);
        $section = $this->publishNewPageIfConfigured(SiteSection::query()->findOrFail($section->getKey()));

        return $section->getAttribute('state') === 'published' ? 'Group Node added as published' : 'Group Node added';
    }

    private function createCustomPage(?int $parentId, string $name, string $slug): string
    {
        $section = app(SiteSectionEditorialService::class)->createCustomPage($name, $slug);
        $this->placeCreatedSection($section, $parentId);
        $section = $this->publishNewPageIfConfigured(SiteSection::query()->findOrFail($section->getKey()));

        return $section->getAttribute('state') === 'published' ? 'Custom Page added as published' : 'Custom Page added as unpublished';
    }

    private function createJournal(?int $parentId, string $name, string $slug): string
    {
        $section = app(SiteSectionEditorialService::class)->createJournal(
            $name,
            $slug,
            $this->newJournalTemplate,
        );
        $this->placeCreatedSection($section, $parentId);
        $section = $this->publishNewPageIfConfigured(SiteSection::query()->findOrFail($section->getKey()));

        return $section->getAttribute('state') === 'published' ? 'Journal added as published' : 'Journal added as unpublished';
    }

    private function createGallery(?int $parentId, string $name, string $slug): string
    {
        $gallery = app(GalleryEditorialService::class)->create([
            'name' => $name,
            'slug' => $slug,
            'parent_section_id' => $parentId,
        ]);
        $section = SiteSection::query()
            ->where('type', SiteSectionType::Gallery->value)
            ->where('artwork_category_id', $gallery->getKey())
            ->firstOrFail();
        $section = $this->publishNewPageIfConfigured($section);

        return $section->getAttribute('state') === 'published' ? 'Gallery added as published' : 'Gallery added as unpublished';
    }

    private function placeCreatedSection(SiteSection $section, ?int $parentId): void
    {
        if ($parentId !== null) {
            $this->orderService()->moveTo($section, $parentId, PHP_INT_MAX);
        }
    }

    private function newParentId(): ?int
    {
        if ($this->newPageParent === '') {
            return null;
        }
        if (! ctype_digit($this->newPageParent)) {
            throw ValidationException::withMessages(['parent_id' => 'Choose a valid top-level parent page.']);
        }

        $parentId = (int) $this->newPageParent;
        $parent = SiteSection::query()->find($parentId);
        if (! $parent instanceof SiteSection || ! $parent->canContainSitePages()) {
            throw ValidationException::withMessages(['parent_id' => 'The parent must be a top-level page.']);
        }

        return $parentId;
    }

    private function loadSections(bool $navigationChanged = false): void
    {
        $this->orderService = app(SiteSectionOrderService::class);

        /** @var EloquentCollection<int, SiteSection> $topLevel */
        $topLevel = SiteSection::query()
            ->whereNull('parent_id')
            ->with(['children' => static function (Relation $relation): void {
                $query = $relation->getQuery();
                $query->orderBy('position');
                $query->orderBy('id');
            }])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $allGroups = [];
        $allRows = [];
        $topCount = $topLevel->count();
        foreach ($topLevel->values() as $topIndex => $section) {
            /** @var EloquentCollection<int, SiteSection> $children */
            $children = $section->getRelation('children');
            $label = $this->sectionLabel($section);
            $isHome = $section->isHome();
            $previous = $topIndex > 0 ? $topLevel->values()->get($topIndex - 1) : null;
            $previousIsHome = $previous instanceof SiteSection && $previous->isHome();
            $row = $this->row(
                $section,
                0,
                (string) ($topIndex + 1),
                null,
                ! $isHome && $topIndex > 0 && ! $previousIsHome,
                ! $isHome && $topIndex < $topCount - 1,
                $children->isNotEmpty(),
            );

            $childRows = [];
            $childCount = $children->count();
            foreach ($children->values() as $childIndex => $child) {
                $childRows[] = $this->row(
                    $child,
                    1,
                    ($topIndex + 1).'.'.($childIndex + 1),
                    $label,
                    $childIndex > 0,
                    $childIndex < $childCount - 1,
                    false,
                );
            }

            $row['children'] = $childRows;
            $allGroups[] = $row;
            $allRows[] = $row;
            foreach ($childRows as $childRow) {
                $allRows[] = $childRow;
            }
        }

        $this->parentOptions = [];
        foreach ($topLevel as $parent) {
            if ($parent->canContainSitePages()) {
                $this->parentOptions[(int) $parent->getKey()] = $this->sectionLabel($parent);
            }
        }

        // Match public navigation eligibility while retaining hidden editorial rows.
        $this->metrics = [
            'total' => count($allRows),
            'published' => count(array_filter($allRows, static fn (array $row): bool => $row['state'] === 'published')),
            'unpublished' => count(array_filter($allRows, static fn (array $row): bool => $row['state'] !== 'published')),
            'top_level' => count($allGroups),
            'children' => count(array_filter($allRows, static fn (array $row): bool => $row['parent_id'] !== null)),
            'navigation' => count(array_filter($allRows, static fn (array $row): bool => $row['state'] === 'published' && (
                ! $row['is_home'] || $row['show_in_navigation']
            )
            )),
            'galleries' => count(array_filter($allRows, static fn (array $row): bool => $row['type'] === SiteSectionType::Gallery->value)),
        ];

        $this->stageNavigationSections = $allGroups;
        $this->filtersActive = trim($this->search) !== '' || $this->typeFilter !== '' || $this->statusFilter !== '';
        $groups = $this->filtersActive ? $this->filteredGroups($allGroups) : $allGroups;

        $this->totalGroups = count($groups);
        $this->lastPage = max(1, (int) ceil($this->totalGroups / $this->perPage));
        $this->pageNumber = min(max(1, $this->pageNumber), $this->lastPage);

        $offset = ($this->pageNumber - 1) * $this->perPage;
        $this->sections = array_slice($groups, $offset, $this->perPage);
        $this->rangeStart = $this->totalGroups === 0 ? 0 : $offset + 1;
        $this->rangeEnd = $this->totalGroups === 0 ? 0 : min($offset + count($this->sections), $this->totalGroups);
        $this->filteredRows = $this->flattenGroups($this->sections);

        $visibleIds = array_map(static fn (array $row): int => (int) $row['id'], $this->filteredRows);
        $this->selectedSectionIds = array_values(array_intersect($this->selectedIds(), $visibleIds));
        // Current selection is always a checked, still-visible table row.
        // Page creation must not implicitly tick a row just to populate Stage.
        if ($this->pagesStagePanel === 'selected'
            && ! in_array($this->pagesStageSelectedSectionId, $this->pagesStageSelectedIds(), true)) {
            $this->onPagesStageSelectionChanged();
        }
        $this->syncPagesPreviewFocus(forceRefresh: $navigationChanged);
        $this->reorderEnabled = ! $this->filtersActive && $this->totalGroups <= $this->perPage;

        if ($navigationChanged) {
            // Native Filament Livewire Sidebar listens to this event.
            $this->dispatch('refresh-sidebar');
        }
    }

    /** @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private function filteredGroups(array $groups): array
    {
        $filtered = [];

        foreach ($groups as $group) {
            $children = $group['children'];
            $rootMatches = $this->matchesFilters($group);
            $matchingChildren = array_values(array_filter(
                $children,
                fn (array $child): bool => $this->matchesFilters($child),
            ));

            if (! $rootMatches && $matchingChildren === []) {
                continue;
            }

            $group['children'] = $matchingChildren;
            $group['filter_context'] = ! $rootMatches;
            $filtered[] = $group;
        }

        return $filtered;
    }

    /** @param list<array<string, mixed>> $groups
     * @return list<array<string, mixed>>
     */
    private function flattenGroups(array $groups): array
    {
        $rows = [];
        foreach ($groups as $group) {
            $children = $group['children'];
            $root = $group;
            unset($root['children']);
            $rows[] = $root;
            foreach ($children as $child) {
                $rows[] = $child;
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function row(
        SiteSection $section,
        int $depth,
        string $positionLabel,
        ?string $parentLabel,
        bool $canMoveUp,
        bool $canMoveDown,
        bool $hasChildren,
    ): array {
        $type = $section->nodeType();
        $journalTemplate = $section->journalTemplate();
        $galleryTemplate = $section->galleryTemplate();
        $navigationLabel = $section->getAttribute('navigation_label');
        $sectionId = (int) $section->getKey();

        // Project the same deletion prerequisites enforced by the domain
        // services. Actual deletion must still revalidate locked records.
        $deleteHelp = match (true) {
            $section->isHome() || ! $type->canDelete() => null,
            $type !== SiteSectionType::Journal && (string) $section->getAttribute('state') !== 'hidden' => 'Unpublish the page before deleting',
            $type === SiteSectionType::Gallery && $section->getAttribute('artwork_category_id') !== null && Artwork::query()
                ->where('artwork_category_id', (int) $section->getAttribute('artwork_category_id'))->exists() => 'Remove the Gallery artworks before deleting',
            $type === SiteSectionType::Journal && (
                BlogPost::query()->where('site_section_id', $sectionId)->exists()
                || Exhibition::query()->where('site_section_id', $sectionId)->exists()
            ) => 'Remove the Journal entries before deleting',
            default => null,
        };

        return [
            'id' => (int) $section->getKey(),
            'type' => $type->value,
            'is_home' => $section->isHome(),
            'template' => $journalTemplate?->value ?? $galleryTemplate?->value,
            'type_label' => $type->label(),
            'title' => (string) $section->getAttribute('title'),
            'navigation_label' => $navigationLabel,
            'show_in_navigation' => $section->isHome()
                ? (bool) $section->getAttribute('show_in_navigation')
                : true,
            'slug' => $section->getAttribute('slug'),
            'state' => (string) $section->getAttribute('state'),
            'position' => (int) $section->getAttribute('position'),
            'position_label' => $positionLabel,
            'parent_id' => $section->getAttribute('parent_id'),
            'parent_label' => $parentLabel,
            'has_children' => $hasChildren,
            'depth' => $depth,
            'can_reorder' => ! $section->isHome(),
            'can_move_up' => $canMoveUp,
            'can_move_down' => $canMoveDown,
            'can_delete' => ! $section->isHome() && $type->canDelete(),
            'delete_available' => ! $section->isHome() && $type->canDelete() && $deleteHelp === null,
            'delete_help' => $deleteHelp,
            'can_change_publication' => ! $section->isHome() && $type->canChangePublication(),
            'can_convert' => $type->canConvert(),
            'filter_context' => false,
            'heading' => SitePageHeading::formState($section),
            'workspace_url' => app(SiteNodePresentation::class)->workspaceUrl($section),
            'preview_url' => $section->hasPublicPage()
                ? app(SitePreviewContext::class)->previewUrlFor($section) : null,
        ];
    }

    private function matchesFilters(array $row): bool
    {
        if ($this->typeFilter !== '' && $row['type'] !== $this->typeFilter) {
            return false;
        }
        if ($this->statusFilter !== '' && $row['state'] !== $this->statusFilter) {
            return false;
        }

        $needle = mb_strtolower(trim($this->search));
        if ($needle === '') {
            return true;
        }

        $templateLabel = JournalTemplate::tryFrom((string) ($row['template'] ?? ''))?->label()
            ?? GalleryTemplate::tryFrom((string) ($row['template'] ?? ''))?->label() ?? '';
        $haystack = mb_strtolower(implode(' ', array_filter([
            $row['title'],
            $row['navigation_label'],
            $row['slug'],
            $row['type_label'],
            $templateLabel,
            $row['parent_label'],
        ], static fn (mixed $value): bool => is_string($value) && $value !== '')));

        return str_contains($haystack, $needle);
    }

    private function sectionLabel(SiteSection $section): string
    {
        $navigationLabel = $section->getAttribute('navigation_label');

        return is_string($navigationLabel) && trim($navigationLabel) !== ''
            ? trim($navigationLabel)
            : (string) $section->getAttribute('title');
    }

    private function orderService(): SiteSectionOrderService
    {
        return $this->orderService ??= app(SiteSectionOrderService::class);
    }

    private function updatePlacement(SiteSection $section, string $state): void
    {
        $navigationChanged = false;
        try {
            $updated = app(SiteSectionEditorialService::class)->updatePlacement(
                $section,
                $state,
                $section->getAttribute('parent_id') === null ? null : (int) $section->getAttribute('parent_id'),
            );
            $navigationChanged = $updated->wasChanged();
            if ($navigationChanged) {
                unset($this->dialogSectionCache[(int) $section->getKey()]);
                app(AdminNotifier::class)->notification(
                    title: 'Page settings updated',
                    status: 'success',
                );
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Page settings unchanged', $exception);
        }

        $this->loadSections(navigationChanged: $navigationChanged);
    }

    private function bulkChangeState(string $state): void
    {
        $sections = $this->selectedSections();
        $sections = $state === 'published'
            ? $sections->sortBy(static fn (SiteSection $section): int => $section->getAttribute('parent_id') === null ? 0 : 1)->values()
            : $sections->sortByDesc(static fn (SiteSection $section): int => $section->getAttribute('parent_id') === null ? 0 : 1)->values();

        $changed = 0;
        $blocked = 0;
        foreach ($sections as $section) {
            if ($state === 'hidden' && ($section->isHome() || ! $section->nodeType()->canChangePublication())) {
                $blocked++;

                continue;
            }
            if ((string) $section->getAttribute('state') === $state) {
                continue;
            }

            try {
                app(SiteSectionEditorialService::class)->updatePlacement(
                    $section,
                    $state,
                    $section->getAttribute('parent_id') === null ? null : (int) $section->getAttribute('parent_id'),
                );
                $changed++;
            } catch (ValidationException) {
                $blocked++;
            }
        }

        $this->loadSections(navigationChanged: $changed > 0);
        $this->bulkNotification($state === 'published' ? 'Publish' : 'Unpublish', $changed, $blocked);
    }

    private function deleteWithoutConfirmation(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && (bool) $user->getAttribute('pages_delete_without_confirmation');
    }

    /** @param list<int> $parentIds */
    private function deleteImpactView(array $parentIds): ?View
    {
        if ($parentIds === []) {
            return null;
        }

        $parents = SiteSection::query()->whereKey($parentIds)->get()->keyBy('id');
        $children = SiteSection::query()
            ->whereIn('parent_id', $parentIds)
            ->orderBy('parent_id')
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $groups = [];
        foreach ($children as $child) {
            $parentId = (int) $child->getAttribute('parent_id');
            $parent = $parents->get($parentId);
            if (! $parent instanceof SiteSection || $parent->isHome() || ! $parent->nodeType()->canDelete()) {
                continue;
            }

            if (! isset($groups[$parentId])) {
                $groups[$parentId] = [
                    'parent' => $this->sectionLabel($parent),
                    'children' => [],
                ];
            }
            $groups[$parentId]['children'][] = [
                'label' => $this->sectionLabel($child),
                'type' => $child->nodeType()->label($child->journalTemplate()),
            ];
        }

        return $groups === [] ? null : view('filament.pages.partials.delete-children-dialog', [
            'groups' => array_values($groups),
        ]);
    }

    /**
     * Delete each child through its original domain owner, then its parent.
     * Any invalid child or parent rolls the entire cascade and its audit back.
     */
    private function deleteSectionTree(SiteSection $section): int
    {
        return DB::transaction(function () use ($section): int {
            /** @var SiteSection $parent */
            $parent = SiteSection::query()->whereKey($section->getKey())->lockForUpdate()->firstOrFail();
            /** @var EloquentCollection<int, SiteSection> $children */
            $children = SiteSection::query()
                ->where('parent_id', $parent->getKey())
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($children as $child) {
                $this->deleteSectionRecord($child);
            }

            $this->deleteSectionRecord($parent);

            return 1 + $children->count();
        });
    }

    private function deleteSectionRecord(SiteSection $section): void
    {
        if ($section->nodeType() === SiteSectionType::Gallery
            && $section->getAttribute('artwork_category_id') !== null) {
            /** @var ArtworkCategory $gallery */
            $gallery = ArtworkCategory::query()->findOrFail((int) $section->getAttribute('artwork_category_id'));
            app(GalleryEditorialService::class)->delete($gallery);

            return;
        }

        app(SiteSectionEditorialService::class)->deleteConfigurableSection($section);
    }

    /** @return EloquentCollection<int, SiteSection> */
    private function selectedSections(): EloquentCollection
    {
        $ids = $this->selectedIds();
        if ($ids === []) {
            return new EloquentCollection;
        }

        /** @var EloquentCollection<int, SiteSection> $sections */
        $sections = SiteSection::query()->whereKey($ids)->get();

        return $sections;
    }

    /** @return list<int> */
    private function selectedIds(): array
    {
        return array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $this->selectedSectionIds),
            static fn (int $id): bool => $id > 0,
        )));
    }

    private function validationNotification(string $title, ValidationException $exception): void
    {
        $message = collect($exception->errors())->flatten()->first();
        app(AdminNotifier::class)->notification(
            title: $title,
            body: is_string($message) ? $message : 'The requested change is not safe.',
            status: 'danger',
        );
    }

    private function bulkNotification(string $action, int $changed, int $blocked): void
    {
        if ($changed === 0 && $blocked === 0) {
            return;
        }

        app(AdminNotifier::class)->notification(
            title: $action.' selection complete',
            body: $blocked > 0
                ? $changed.' changed, '.$blocked.' blocked by page safety rules'
                : $changed.' changed',
            status: $blocked > 0 ? 'warning' : 'success',
        );
    }
}
