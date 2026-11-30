<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Admin\AdminAutoPublishPreferences;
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
                || ! array_key_exists('embedded_children', $component)) {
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
        $this->refreshFromFirstPage(refreshCvCount: false);
    }

    public function updatedComponentType(): void
    {
        if ($this->componentType !== 'any' && ! array_key_exists($this->componentType, self::COMPONENT_LABELS)) {
            $this->componentType = 'any';
        }

        $this->refreshFromFirstPage(refreshCvCount: false);
    }

    public function updatedPageSize(mixed $value): void
    {
        $this->pageSize = $this->normalizePageSize($value);
        $this->refreshFromFirstPage(refreshCvCount: false);
    }

    public function resetComponentFilters(): void
    {
        $this->componentSearch = '';
        $this->componentType = 'any';
        $this->refreshFromFirstPage(refreshCvCount: false);
    }

    public function previousPage(): void
    {
        if ($this->page <= 1) {
            return;
        }

        $this->page--;
        $this->clearSelections();
        $this->loadComponentProjection(refreshCvCount: false);
    }

    public function nextPage(): void
    {
        if ($this->page >= $this->pages) {
            return;
        }

        $this->page++;
        $this->clearSelections();
        $this->loadComponentProjection(refreshCvCount: false);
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
                ->fillForm(fn (): array => $dialog->fill())
                ->schema(fn (): array => $dialog->schema($persist))
                ->action($persist),
            AdminDialogSize::Default,
        );
    }

}
