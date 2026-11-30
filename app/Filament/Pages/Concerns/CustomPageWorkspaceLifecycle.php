<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Content\CustomPageEditorialService;
use App\Filament\Support\Controls\AdminPanelControl;
use App\Filament\Support\Controls\AdminControl;
use App\Domain\Content\SitePageHeading;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Schema;
use App\Filament\Support\PageWorkspaceSettingsDialog;
use App\Models\User;
use Filament\Facades\Filament;
use App\Domain\Content\SiteSectionType;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\CustomPageSetting;
use App\Models\SiteSection;
use Filament\Actions\Action;

trait CustomPageWorkspaceLifecycle
{
    public function mount(int|string $section): void
    {
        /** @var SiteSection $siteSection */
        $siteSection = SiteSection::query()
            ->whereKey((int) $section)
            ->where('type', SiteSectionType::CustomPage->value)
            ->firstOrFail();

        /** @var CustomPageSetting $settings */
        $settings = CustomPageSetting::query()
            ->where('site_section_id', $siteSection->getKey())
            ->firstOrFail();

        $this->sectionId = (int) $siteSection->getKey();
        $this->settingsId = (int) $settings->getKey();
        $this->loadAvailableSocialPlatforms();
        $this->loadAnalyticsSnapshot($siteSection);
        $this->reloadWorkspace();
        $this->customStageNewForm->fill($this->defaultCustomStageNew());
        $this->refreshCustomStageSettings();
        $this->syncCustomPreviewFocus(forceRefresh: true);
    }

    /**
     * Livewire public properties are restored from the browser snapshot on
     * each update. A tab opened before the independent Image-child row
     * refactor can therefore still carry the old four-field child summary.
     * The Blade table now requires full component projections. Rebuild only
     * when a hydrated snapshot has the obsolete shape, before any Action
     * or Sortable callback operates on its positional targets.
     */
    public function hydrate(): void
    {
        if (! $this->hasCurrentComponentProjection($this->components)) {
            $this->loadComponentProjection();
        }
    }

    /** @param array<mixed> $components Hydrated browser snapshot. */
    private function hasCurrentComponentProjection(array $components): bool
    {
        foreach ($components as $component) {
            if (! is_array($component)
                || ! isset($component['target'], $component['content'], $component['index'], $component['type'])
                || ! array_key_exists('can_move_up', $component)
                || ! array_key_exists('can_move_down', $component)
                || ! array_key_exists('can_delete', $component)
                || ! array_key_exists('layout_area_id', $component)
                || ! array_key_exists('embedded_children', $component)
                || ! array_key_exists('name', $component)) {
                return false;
            }
        }

        return true;
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function getHeading(): string
    {
        return $this->pageTitle;
    }

    public function updatedComponentSearch(): void
    {
        $this->refreshFromFirstPage();
    }

    public function updatedComponentType(): void
    {
        if ($this->componentType !== 'any' && ! array_key_exists($this->componentType, self::COMPONENT_LABELS)) {
            $this->componentType = 'any';
        }

        $this->refreshFromFirstPage();
    }

    public function updatedPageSize(mixed $value): void
    {
        $this->pageSize = $this->normalizePageSize($value);
        $this->refreshFromFirstPage();
    }

    public function resetComponentFilters(): void
    {
        $this->componentSearch = '';
        $this->componentType = 'any';
        $this->refreshFromFirstPage();
    }

    public function previousPage(): void
    {
        if ($this->page <= 1) {
            return;
        }

        $this->page--;
        $this->clearSelections();
        $this->loadComponentProjection();
    }

    public function nextPage(): void
    {
        if ($this->page >= $this->pages) {
            return;
        }

        $this->page++;
        $this->clearSelections();
        $this->loadComponentProjection();
    }

    public function updatedSelectedComponentTargets(): void
    {
        $this->onCustomStageSelectionChanged();
    }

    public function selectAllVisible(bool $selected): void
    {
        if (! $selected) {
            $this->clearSelections();
            $this->onCustomStageSelectionChanged();

            return;
        }

        $this->selectedComponentTargets = collect($this->components)->pluck('target')
            ->filter(static fn (mixed $target): bool => is_string($target))
            ->values()
            ->all();
        $this->onCustomStageSelectionChanged();
    }

    /** Page-specific user preference; this never controls Pages or General. */
    private function customPageDeleteWithoutConfirmation(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && (bool) $user->getAttribute('custom_page_delete_without_confirmation');
    }

    /** Settings owns component headings; the Pages heading remains separate. */
    private function customHeadingSettingsPanel(): Group
    {
        return AdminPanelControl::make('Show component headings', 'component_heading_enabled', [
            AdminPanelControl::inlineFields([
                AdminControl::select('component_heading_alignment', 'Alignment')
                ->options(SitePageHeading::ALIGNMENTS)
                ->default('left')->native()->live()
                ->afterStateUpdated(fn (mixed $state) =>
                    $this->updateCustomComponentHeadingSetting('component_heading_alignment', $state)),
            AdminControl::select('component_heading_divider', 'Divider')
                ->options(SitePageHeading::DIVIDERS)
                ->default('none')->native()->live()
                ->afterStateUpdated(fn (mixed $state) =>
                    $this->updateCustomComponentHeadingSetting('component_heading_divider', $state)),
            ]),
        ], fn (mixed $state) =>
            $this->updateCustomComponentHeadingSetting('component_heading_enabled', (bool) $state),
            collapsible: true,
            bodyColumns: ['default' => 1],
            dense: true,
            defaultEnabled: $this->settings()->componentHeadingDefault(),
        );
    }

    public function customStageSettingsForm(Schema $schema): Schema
    {
        $dialog = new PageWorkspaceSettingsDialog(AdminAutoPublishPreferences::CUSTOM_PAGE);
        $persist = function (array $data) use ($dialog): void {
            if ($dialog->save($data)) {
                app(AdminNotifier::class)->notification(title: 'Custom Page Settings saved', status: 'success');
            }
        };

        return $schema->components([
            $this->customHeadingSettingsPanel(),
            ...$dialog->schema($persist),
        ])->statePath('customStageSettingsData');
    }

    private function customHeadingSettingsState(): array
    {
        $settings = $this->settings();

        return [
            'component_heading_enabled' => $settings->componentHeadingDefault(),
            'component_heading_alignment' => $settings->componentHeadingAlignment(),
            'component_heading_divider' => $settings->componentHeadingDivider(),
        ];
    }

    private function refreshCustomStageSettings(): void
    {
        $dialog = new PageWorkspaceSettingsDialog(AdminAutoPublishPreferences::CUSTOM_PAGE);
        $this->customStageSettingsForm->fill([
            ...$dialog->fill(),
            ...$this->customHeadingSettingsState(),
        ]);
    }

    public function updateCustomComponentHeadingSetting(string $field, mixed $value): void
    {
        try {
            $changed = app(CustomPageEditorialService::class)
                ->updateComponentHeadingSetting($this->settings(), $field, $value);
            $this->refreshCustomStageSettings();
            if ($changed) {
                if ($field === 'component_heading_enabled') {
                    // A selected draft with no individual override still uses
                    // the current global value when the setting changes.
                    $target = $this->selectedCustomComponentTarget;
                    if ($target !== null && isset($this->customStageSelectedOriginals[$target])
                        && $this->settings()->componentHeadingOverride($this->customStageSelectedOriginals[$target]) === null) {
                        $this->customStageSelectedData['heading_enabled'] = (bool) $value;
                    }
                    foreach ($this->customStageSelectedDrafts as $key => $draft) {
                        if (isset($this->customStageSelectedOriginals[$key])
                            && $this->settings()->componentHeadingOverride($this->customStageSelectedOriginals[$key]) === null) {
                            $this->customStageSelectedDrafts[$key]['form']['heading_enabled'] = (bool) $value;
                        }
                    }
                }
                $this->syncCustomPreviewFocus(forceRefresh: true);
                app(AdminNotifier::class)->notification(
                    title: 'Component heading settings updated', status: 'success',
                );
            }
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->refreshCustomStageSettings();
            $this->stageValidationFailure('Component heading settings unchanged', $exception);
        }
    }

    public function pageSettingsAction(): Action
    {
        $dialog = new PageWorkspaceSettingsDialog(AdminAutoPublishPreferences::CUSTOM_PAGE);
        $persist = function (array $data) use ($dialog): void {
            if ($dialog->save($data)) {
                app(AdminNotifier::class)->notification(
                    title: 'Custom Page Settings saved',
                    status: 'success',
                );
            }
        };

        return AdminDialog::edit(
            Action::make('pageSettings')
                ->label('Custom Page Settings')
                ->modalHeading(__('Custom Page Settings'))
                ->fillForm(fn (): array => [
                    ...$dialog->fill(),
                    ...$this->customHeadingSettingsState(),
                ])
                ->schema(fn (): array => [
                    $this->customHeadingSettingsPanel(),
                    ...$dialog->schema($persist),
                ])
                ->action($persist),
            AdminDialogSize::Default,
        );
    }

}
