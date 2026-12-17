<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\HierarchyParentField;
use App\Filament\Support\PageHeadingFields;
use App\Models\SiteSection;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

/** Draft-based Selected Stage; Pages table remains the authoritative selection. */
trait ManagesSitePagesSelectedStage
{
    /** @var array<int,array<string,mixed>> */
    public array $pagesStageSelectedDrafts = [];

    public array $pagesStageSelectedData = [];

    /** Optimistic Edit baselines are never read from mutable form snapshots. */
    #[Locked]
    public array $pagesStageSelectedOriginals = [];

    #[Locked]
    public array $pagesStageSelectedInitialForms = [];

    public function pagesStageSelectedForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1, 'md' => 2])->schema([
                    AdminControl::text('name', 'Name')
                        ->maxLength(160)->required(),
                    HierarchyParentField::make('parent_id', fn (): array => $this->parentOptions, 'Parent', 'No parent')
                        ->visible(fn (Get $get): bool => ! $this->pagesSelectedIsHome()
                            && $get('type') !== SiteSectionType::NavigationNode->value),
                    AdminControl::select('type', 'Type')
                        ->options(fn (): array => array_diff_key(
                            array_map('__', SiteSectionType::compactOptions()),
                            $this->pagesSelectedIsHome() ? [SiteSectionType::NavigationNode->value => true] : [],
                        ))
                        ->required()->native()->live()
                        ->afterStateUpdated(function (?string $state, Set $set): void {
                            $set('template', match ($state) {
                                SiteSectionType::Gallery->value => $this->pagesSelectedIsHome()
                                    ? GalleryTemplate::HeroArtworks->value : GalleryTemplate::Standard->value,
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
                        ->required(fn (Get $get): bool => in_array($get('type'), [
                            SiteSectionType::Gallery->value, SiteSectionType::Journal->value,
                        ], true))
                        ->visible(fn (Get $get): bool => in_array($get('type'), [
                            SiteSectionType::Gallery->value, SiteSectionType::Journal->value,
                        ], true)),
                ]),
                PageHeadingFields::schema()
                    ->visible(fn (Get $get): bool => $get('type') !== SiteSectionType::NavigationNode->value),
            ])
            ->statePath('pagesStageSelectedData');
    }

    private function pagesSelectedIsHome(): bool
    {
        $id = $this->pagesStageSelectedSectionId;

        return $id !== null && (bool) SiteSection::query()->whereKey($id)->value('is_home');
    }

    /** @return list<int> */
    public function pagesStageSelectedIds(): array
    {
        $selected = $this->selectedIds();

        return array_values(array_map(
            static fn (array $row): int => (int) $row['id'],
            array_filter($this->stageNavigationRows(),
                static fn (array $row): bool => in_array((int) $row['id'], $selected, true)),
        ));
    }

    public function pagesStageSelectedPosition(): int
    {
        $index = array_search($this->pagesStageSelectedSectionId, $this->pagesStageSelectedIds(), true);

        return $index === false ? 0 : $index + 1;
    }

    private function pagesSelectedFormState(SiteSection $section): array
    {
        $template = $section->nodeType() === SiteSectionType::Gallery
            ? $section->galleryTemplate() : $section->journalTemplate();

        return [
            'name' => (string) $section->getAttribute('title'),
            'type' => $section->nodeType()->value,
            'template' => $template?->value,
            'slug' => $section->isHome() ? '/' : $section->getAttribute('slug'),
            'parent_id' => $section->getAttribute('parent_id'),
            'position' => $section->isHome() ? 1 : $this->dialogDisplayPosition($section),
            'meta_description' => $section->getAttribute('meta_description'),
            ...SitePageHeading::formState($section),
        ];
    }

    private function loadPagesSelectedEntry(int $id): void
    {
        $section = SiteSection::query()->findOrFail($id);
        $this->pagesStageSelectedSectionId = $id;
        if (! isset($this->pagesStageSelectedDrafts[$id])
            || $this->pagesStageSelectedDrafts[$id] === ($this->pagesStageSelectedInitialForms[$id] ?? null)) {
            $initial = $this->pagesSelectedFormState($section);
            $this->pagesStageSelectedForm->fill($initial);
            $form = [...$initial, ...$this->pagesStageSelectedForm->getRawState()];
            $this->pagesStageSelectedDrafts[$id] = $form;
            $this->pagesStageSelectedInitialForms[$id] = $form;
            $this->pagesStageSelectedOriginals[$id] = $this->pageDialogPersistedState($section);

            return;
        }
        $this->pagesStageSelectedForm->fill($this->pagesStageSelectedDrafts[$id]);
    }

    private function refreshCleanPagesSelectedDraft(): void
    {
        $id = $this->pagesStageSelectedSectionId;
        if ($id === null || ! in_array($id, $this->pagesStageSelectedIds(), true)) {
            return;
        }
        $this->rememberPagesSelectedEdit();
        if (($this->pagesStageSelectedDrafts[$id] ?? null) === ($this->pagesStageSelectedInitialForms[$id] ?? null)) {
            $this->loadPagesSelectedEntry($id);
        }
    }

    public function rememberPagesSelectedEdit(): void
    {
        $id = $this->pagesStageSelectedSectionId;
        if ($id === null || ! isset($this->pagesStageSelectedDrafts[$id])) {
            return;
        }

        $state = $this->pagesStageSelectedForm->getRawState();
        if (is_array($state)) {
            $this->pagesStageSelectedDrafts[$id] = [
                ...$this->pagesStageSelectedDrafts[$id],
                ...$state,
            ];
        }
    }

    private function onPagesStageSelectionChanged(bool $activateSelected = true, bool $focusPreview = true): void
    {
        $ids = $this->pagesStageSelectedIds();
        $active = $this->pagesStageSelectedSectionId;
        $next = in_array($active, $ids, true) ? $active : ($ids[0] ?? null);
        $panel = $this->pagesStagePanel;
        $nextPanel = $next === null
            ? ($panel === 'selected' ? 'create' : $panel)
            : ($activateSelected ? 'selected' : $panel);
        if ($next === $active && $nextPanel === $panel) {
            return;
        }

        $this->rememberPagesSelectedEdit();
        if ($next !== $active) {
            if ($next === null) {
                $this->pagesStageSelectedSectionId = null;
            } else {
                $this->loadPagesSelectedEntry($next);
            }
        }
        $this->pagesStagePanel = $nextPanel;
        $this->syncPagesPreviewFocus(forceRefresh: $nextPanel !== $panel, focus: $focusPreview);
    }

    public function navigateSelectedPage(int $direction): void
    {
        $ids = $this->pagesStageSelectedIds();
        if (! in_array($direction, [-1, 1], true) || count($ids) < 2) {
            return;
        }
        $this->rememberPagesSelectedEdit();
        $index = array_search($this->pagesStageSelectedSectionId, $ids, true);
        $current = $index === false ? 0 : $index;
        $next = ($current + ($direction < 0 ? -1 : 1) + count($ids)) % count($ids);
        $this->loadPagesSelectedEntry($ids[$next]);
        $this->pagesStagePanel = 'selected';
        $this->syncPagesPreviewFocus();
    }

    public function discardPagesSelectedEdit(): void
    {
        $id = $this->pagesStageSelectedSectionId;
        if ($id === null) {
            return;
        }
        unset($this->pagesStageSelectedDrafts[$id], $this->pagesStageSelectedOriginals[$id], $this->pagesStageSelectedInitialForms[$id]);
        $this->loadPagesSelectedEntry($id);
        $this->syncPagesPreviewFocus(forceRefresh: true);
    }

    public function discardAllPagesSelectedEdits(): void
    {
        $id = $this->pagesStageSelectedSectionId;
        $this->pagesStageSelectedDrafts = [];
        $this->pagesStageSelectedOriginals = [];
        $this->pagesStageSelectedInitialForms = [];
        if ($id !== null) {
            $this->loadPagesSelectedEntry($id);
        }
        $this->syncPagesPreviewFocus(forceRefresh: true);
    }

    public function submitPagesSelectedEdit(): void
    {
        $this->submitPagesSelectedEdits(false);
    }

    public function submitAllPagesSelectedEdits(): void
    {
        $this->submitPagesSelectedEdits(true);
    }

    private function submitPagesSelectedEdits(bool $all): void
    {
        $active = $this->pagesStageSelectedSectionId;
        $this->rememberPagesSelectedEdit();
        $selected = $this->pagesStageSelectedIds();
        $ids = array_values(array_filter($all ? $selected : [$active], fn ($id): bool => $id !== null && in_array($id, $selected, true)
            && isset($this->pagesStageSelectedDrafts[$id], $this->pagesStageSelectedOriginals[$id])));
        if ($ids === []) {
            return;
        }

        $dialogOriginals = $this->pageDialogOriginals;
        $dialogCache = $this->dialogSectionCache;
        $failedId = $active;

        try {
            $changed = DB::transaction(function () use ($ids, &$failedId): int {
                // Check the locked draft baselines before our own placement
                // changes can legitimately renumber other selected pages.
                $sections = SiteSection::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $forms = [];
                foreach ($ids as $id) {
                    $failedId = $id;
                    $section = $sections->get($id);
                    if (! $section instanceof SiteSection
                        || $this->pageDialogPersistedState($section) !== $this->pagesStageSelectedOriginals[$id]) {
                        throw ValidationException::withMessages(['name' => 'This page changed since the editor was opened. Discard its edits to reload it.']);
                    }
                    $draft = $this->pagesStageSelectedDrafts[$id];
                    $this->pagesStageSelectedSectionId = $id;
                    $this->pagesStageSelectedForm->fill($draft);
                    $form = $this->pagesStageSelectedForm->getState();
                    $forms[$id] = [
                        ...$draft,
                        ...$form,
                        'template' => $form['template'] ?? null,
                        'slug' => $form['slug'] ?? null,
                        'parent_id' => $form['parent_id'] ?? null,
                    ];
                }

                $changed = 0;
                foreach ($forms as $id => $data) {
                    $failedId = $id;
                    $section = SiteSection::query()->findOrFail($id);
                    $data['position'] = $section->isHome() ? 1 : $this->dialogDisplayPosition($section);
                    $headingMode = $data['content_heading_mode'] ?? SitePageHeading::mode($section);
                    // The initial baselines were checked under lock. Read the
                    // fresh state after earlier mutations in this same batch.
                    $this->pageDialogOriginals[$id] = $this->pageDialogPersistedState($section);
                    $pageChanged = $this->savePageFromDialog($section, $data);
                    $updated = SiteSection::query()->findOrFail($id);
                    if ($updated->hasPublicPage()) {
                        $heading = SitePageHeading::validated([
                            ...SitePageHeading::formState($updated), ...$data,
                            'content_heading_mode' => $headingMode,
                        ]);
                        $updated = app(SiteSectionEditorialService::class)->updatePageHeading($updated, $heading);
                        $pageChanged = $updated->wasChanged() || $pageChanged;
                    }
                    $changed += (int) $pageChanged;
                }

                return $changed;
            });
        } catch (ValidationException $exception) {
            // No drafts or dialog baselines are consumed by a failed batch.
            $this->pageDialogOriginals = $dialogOriginals;
            $this->dialogSectionCache = $dialogCache;
            $this->pagesStageSelectedSectionId = $failedId;
            if ($failedId !== null) {
                $this->pagesStageSelectedForm->fill($this->pagesStageSelectedDrafts[$failedId]);
            }
            $this->validationNotification($all ? 'Selected pages unchanged' : 'Page unchanged', $exception);

            return;
        }

        foreach ($ids as $id) {
            unset(
                $this->pagesStageSelectedDrafts[$id],
                $this->pagesStageSelectedOriginals[$id],
                $this->pagesStageSelectedInitialForms[$id],
                $this->pageDialogOriginals[$id],
                $this->dialogSectionCache[$id],
            );
        }
        $this->pagesStageSelectedSectionId = $active;
        $this->loadSections(navigationChanged: $changed > 0);
        if ($active !== null && in_array($active, $this->pagesStageSelectedIds(), true)) {
            $this->loadPagesSelectedEntry($active);
        } else {
            $this->onPagesStageSelectionChanged(focusPreview: false);
        }
        if ($changed > 0) {
            app(AdminNotifier::class)->notification(
                title: $changed === 1 ? 'Page updated' : $changed.' pages updated',
                status: 'success',
            );
        }
    }
}
