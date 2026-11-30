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
     * A hydrated Livewire table snapshot may predate the current component
     * projection. Check the actual row contract shared by the table and the
     * Layout hierarchy; rebuild only a genuinely obsolete snapshot.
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
        $requiredKeys = [
            'workspace_url', 'component_id', 'index', 'position', 'type',
            'layout_area_id', 'layout_id', 'type_label', 'name', 'content',
            'status', 'published', 'target', 'editable', 'can_delete',
            'can_move_up', 'can_move_down',
        ];

        foreach ($components as $component) {
            if (! is_array($component)) {
                return false;
            }
            foreach ($requiredKeys as $key) {
                if (! array_key_exists($key, $component)) {
                    return false;
                }
            }
            if (! is_array($component['content'])
                || ! isset($component['content']['primary'], $component['content']['secondary'], $component['content']['meta'])) {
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

    /** Stage Settings mirror Pages: heading presentation only.
     * Convenience preferences belong exclusively to the real Settings dialog.
     */
    public function customStageSettingsForm(Schema $schema): Schema
    {
        return $schema
            ->components([$this->customHeadingSettingsPanel()])
            ->statePath('customStageSettingsData');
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
        $this->customStageSettingsForm->fill($this->customHeadingSettingsState());
    }

    public function updateCustomComponentHeadingSetting(string $field, mixed $value): void
    {
        try {
            $changed = app(CustomPageEditorialService::class)
                ->updateComponentHeadingSetting($this->settings(), $field, $value);
            $this->refreshCustomStageSettings();
            if ($changed) {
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
