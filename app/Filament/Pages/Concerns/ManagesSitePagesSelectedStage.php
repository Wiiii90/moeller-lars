<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\GalleryTemplate;
use App\Domain\Content\JournalTemplate;
use App\Domain\Content\SitePageHeading;
use App\Domain\Content\SiteSectionEditorialService;
use App\Domain\Content\SiteSectionType;
use App\Filament\Support\Controls\AdminControl;
use App\Filament\Support\PageHeadingFields;
use App\Filament\Support\PageMetaDescriptionField;
use App\Models\SiteSection;
use Filament\Forms\Components\Select;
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

    public function pagesStageSelectedForm(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(['default' => 1])->schema([
                    AdminControl::text('name', 'Name')
                        ->maxLength(160)->required(),
                    AdminControl::select('type', 'Page type')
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
                    AdminControl::text('slug', 'Public slug')
                        ->maxLength(80)->regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/')
                        ->required(fn (Get $get): bool => ! $this->pagesSelectedIsHome()
                            && (SiteSectionType::tryFrom((string) $get('type'))?->requiresSlug() ?? false))
                        ->disabled(fn (): bool => $this->pagesSelectedIsHome())
                        ->visible(fn (Get $get): bool => $this->pagesSelectedIsHome()
                            || (SiteSectionType::tryFrom((string) $get('type'))?->requiresSlug() ?? false)),
                    AdminControl::select('parent_id', 'Parent page')
                        ->options(fn (): array => $this->parentOptions)
                        ->nullable()->native()->placeholder(__('Top level'))
                        ->visible(fn (Get $get): bool => ! $this->pagesSelectedIsHome()
                            && $get('type') !== SiteSectionType::NavigationNode->value),
                    PageMetaDescriptionField::make()
                        ->visible(fn (Get $get): bool => $get('type') !== SiteSectionType::NavigationNode->value),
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
        if (! isset($this->pagesStageSelectedDrafts[$id])) {
            $this->pagesStageSelectedDrafts[$id] = $this->pagesSelectedFormState($section);
            $this->pagesStageSelectedOriginals[$id] = $this->pageDialogPersistedState($section);
        }
        $this->pagesStageSelectedForm->fill($this->pagesStageSelectedDrafts[$id]);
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

    private function onPagesStageSelectionChanged(): void
    {
        $ids = $this->pagesStageSelectedIds();
        if ($ids === []) {
            $this->pagesStageSelectedSectionId = null;
            if ($this->pagesStagePanel === 'selected') {
                $this->pagesStagePanel = 'create';
            }
            $this->syncPagesPreviewFocus();

            return;
        }
        if (! in_array($this->pagesStageSelectedSectionId, $ids, true)) {
            if ($this->pagesStagePanel === 'selected') {
                $this->rememberPagesSelectedEdit();
            }
            $this->loadPagesSelectedEntry($ids[0]);
        }
        $this->pagesStagePanel = 'selected';
        $this->syncPagesPreviewFocus(forceRefresh: true);
    }

    public function navigateSelectedPage(int $direction): void
    {
        $ids = $this->pagesStageSelectedIds();
        if ($ids === []) {
            return;
        }
        $this->rememberPagesSelectedEdit();
        $index = array_search($this->pagesStageSelectedSectionId, $ids, true);
        $current = $index === false ? 0 : $index;
        $next = ($current + ($direction < 0 ? -1 : 1) + count($ids)) % count($ids);
        $this->loadPagesSelectedEntry($ids[$next]);
        $this->pagesStagePanel = 'selected';
        $this->syncPagesPreviewFocus(forceRefresh: true);
    }

    public function discardPagesSelectedEdit(): void
    {
        $id = $this->pagesStageSelectedSectionId;
        if ($id === null) {
            return;
        }
        unset($this->pagesStageSelectedDrafts[$id], $this->pagesStageSelectedOriginals[$id]);
        $this->loadPagesSelectedEntry($id);
        $this->syncPagesPreviewFocus(forceRefresh: true);
    }

    public function submitPagesSelectedEdit(): void
    {
        $id = $this->pagesStageSelectedSectionId;
        if ($id === null || ! in_array($id, $this->pagesStageSelectedIds(), true)) {
            return;
        }

        $draft = $this->pagesStageSelectedDrafts[$id] ?? null;
        if (! is_array($draft) || ! isset($this->pagesStageSelectedOriginals[$id])) {
            return;
        }

        try {
            $form = $this->pagesStageSelectedForm->getState();
            $section = SiteSection::query()->findOrFail($id);
            $data = [
                ...$draft,
                ...$form,
                // Hidden conditional fields must not carry a previous type's
                // template or slug into a different page type.
                'template' => $form['template'] ?? null,
                'slug' => $form['slug'] ?? null,
                'parent_id' => $form['parent_id'] ?? null,
                // Position is not an editable Selected field. Read its real
                // current value and let the existing optimistic guard detect
                // any concurrent movement.
                'position' => $section->isHome() ? 1 : $this->dialogDisplayPosition($section),
            ];
            $headingMode = ! (bool) ($data['heading_override_enabled'] ?? false)
                ? 'inherit'
                : ((bool) ($data['content_heading_enabled'] ?? false) ? 'show' : 'hide');
            $changed = DB::transaction(function () use ($id, $data, $headingMode): bool {
                $section = SiteSection::query()->findOrFail($id);
                // Reuse the canonical Pages Edit saving path, but bind it to
                // this Stage draft's locked baseline, not a possibly newer
                // baseline from a separately opened Edit dialog.
                $this->pageDialogOriginals[$id] = $this->pagesStageSelectedOriginals[$id];
                $changed = $this->savePageFromDialog($section, $data);
                $updated = SiteSection::query()->findOrFail($id);
                if ($updated->hasPublicPage()) {
                    $heading = SitePageHeading::validated([
                        ...SitePageHeading::formState($updated), ...$data,
                        'content_heading_mode' => $headingMode,
                    ]);
                    $updated = app(SiteSectionEditorialService::class)->updatePageHeading($updated, $heading);
                    $changed = $updated->wasChanged() || $changed;
                }

                return $changed;
            });

            unset(
                $this->pagesStageSelectedDrafts[$id],
                $this->pagesStageSelectedOriginals[$id],
                $this->pageDialogOriginals[$id],
            );
            $this->loadSections(navigationChanged: $changed);
            if (in_array($id, $this->pagesStageSelectedIds(), true)) {
                $this->loadPagesSelectedEntry($id);
            } else {
                $this->onPagesStageSelectionChanged();
            }
            $this->syncPagesPreviewFocus(forceRefresh: true);
            if ($changed) {
                app(AdminNotifier::class)->notification(title: 'Page updated', status: 'success');
            }
        } catch (ValidationException $exception) {
            $this->validationNotification('Page unchanged', $exception);
        }
    }
}
