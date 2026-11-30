<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\AdminAutoPublishPreferences;
use App\Domain\Content\CustomPageEditorialService;
use App\Filament\Support\Controls\AdminPanelControl;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Placeholder;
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

    /** The Stage and dialog share one component heading default owner. */
    private function customHeadingSettingsPanel(): Group
    {
        return AdminPanelControl::make('Show component headings by default', 'component_heading_enabled', [
            Placeholder::make('component_heading_scope')
                ->label('Scope')
                ->content('Applies to content components that use this Custom Page default.'),
        ], fn (mixed $state) => $this->updateCustomComponentHeadingDefault((bool) $state),
            bodyColumns: ['default' => 1], dense: true,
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

    private function refreshCustomStageSettings(): void
    {
        $dialog = new PageWorkspaceSettingsDialog(AdminAutoPublishPreferences::CUSTOM_PAGE);
        $this->customStageSettingsForm->fill([
            ...$dialog->fill(),
            'component_heading_enabled' => $this->settings()->componentHeadingDefault(),
        ]);
    }

    public function updateCustomComponentHeadingDefault(bool $enabled): void
    {
        try {
            $changed = app(CustomPageEditorialService::class)
                ->updateComponentHeadingDefault($this->settings(), $enabled);
            $this->refreshCustomStageSettings();
            if ($changed) {
                // Inherited toggles must reflect a changed default even when
                // New or a selected draft was mounted before Settings opened.
                if (($this->customStageNewData['heading_mode'] ?? null) === 'inherit') {
                    $this->customStageNewData['heading_enabled'] = $enabled;
                }
                if (($this->customStageSelectedData['heading_mode'] ?? null) === 'inherit') {
                    $this->customStageSelectedData['heading_enabled'] = $enabled;
                }
                foreach ($this->customStageSelectedDrafts as $target => $draft) {
                    if (($draft['form']['heading_mode'] ?? null) === 'inherit') {
                        $this->customStageSelectedDrafts[$target]['form']['heading_enabled'] = $enabled;
                    }
                }
                // Both Preview and Public must resolve the effective default.
                $this->syncCustomPreviewFocus(forceRefresh: true);
                app(AdminNotifier::class)->notification(
                    title: 'Component heading default updated', status: 'success',
                );
            }
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->refreshCustomStageSettings();
            $this->stageValidationFailure('Component heading default unchanged', $exception);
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
                    'component_heading_enabled' => $this->settings()->componentHeadingDefault(),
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
