<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Domain\Content\ExhibitionDirectoryService;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\JournalEntryEditorSchema;
use Filament\Actions\Action;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;

trait JournalWorkspaceDirectories
{
    public function exhibitionOrganizersAction(): Action
    {
        $action = Action::make('exhibitionOrganizers')
            ->mountUsing(fn () => $this->resetExhibitionDirectoryDraft('organizer'))
            ->label('Organizers')
            ->modalHeading('Exhibition organizers')
            ->modalContent(fn (): View => view(
                'filament.resources.exhibitions.partials.directory-manager',
                ['directoryKind' => 'Organizer', 'records' => app(ExhibitionDirectoryService::class)->organizers()],
            ));

        return AdminDialog::viewer($action, AdminDialogSize::Large);
    }

    public function exhibitionVenuesAction(): Action
    {
        $action = Action::make('exhibitionVenues')
            ->mountUsing(fn () => $this->resetExhibitionDirectoryDraft('venue'))
            ->label('Venues')
            ->modalHeading('Exhibition venues')
            ->modalContent(fn (): View => view(
                'filament.resources.exhibitions.partials.directory-manager',
                ['directoryKind' => 'Venue', 'records' => app(ExhibitionDirectoryService::class)->venues()],
            ));

        return AdminDialog::viewer($action, AdminDialogSize::Large);
    }

    public function addExhibitionOrganizerAction(): Action
    {
        $action = Action::make('addExhibitionOrganizer')
            ->label('Add organizer')
            ->modalHeading('Add organizer')
            ->schema(JournalEntryEditorSchema::directoryFields('Organizer'))
            ->action(function (Action $action, array $data): void {
                if (! $this->changeExhibitionDirectory(
                    fn (): bool => app(ExhibitionDirectoryService::class)->addOrganizer($data),
                    'Organizer added',
                )) {
                    $action->halt();
                }
            });

        return AdminDialog::create($action, 'Add organizer', AdminDialogSize::Default);
    }

    public function addExhibitionVenueAction(): Action
    {
        $action = Action::make('addExhibitionVenue')
            ->label('Add venue')
            ->modalHeading('Add venue')
            ->schema(JournalEntryEditorSchema::directoryFields('Venue'))
            ->action(function (Action $action, array $data): void {
                if (! $this->changeExhibitionDirectory(
                    fn (): bool => app(ExhibitionDirectoryService::class)->addVenue($data),
                    'Venue added',
                )) {
                    $action->halt();
                }
            });

        return AdminDialog::create($action, 'Add venue', AdminDialogSize::Default);
    }

    /**
     * A manager's top form uses the same catalog mutation, validation and
     * audit owner as the separate Stage quick-create dialog. Never persist an
     * incomplete entry when someone merely closes the manager.
     */
    public function createExhibitionDirectory(string $kind): void
    {
        abort_unless(in_array($kind, ['organizer', 'venue'], true), 404);

        $data = $this->directoryDrafts[$kind] ?? [];
        if (! $this->changeExhibitionDirectory(
            fn (): bool => $kind === 'organizer'
                ? app(ExhibitionDirectoryService::class)->addOrganizer($data)
                : app(ExhibitionDirectoryService::class)->addVenue($data),
            $kind === 'organizer' ? 'Organizer added' : 'Venue added',
        )) {
            return;
        }

        $this->resetExhibitionDirectoryDraft($kind);
    }

    private function resetExhibitionDirectoryDraft(string $kind): void
    {
        $this->directoryDrafts[$kind] = [
            'name' => '',
            'website' => '',
            'street' => '',
            'postal_code' => '',
            'city' => '',
            'country' => '',
        ];
    }

    /** Existing catalog rows save their changed fields directly. */
    public function saveExhibitionOrganizerField(int $id, string $field, ?string $value): void
    {
        abort_unless(in_array($field, ['name', 'street', 'postal_code', 'city', 'country', 'website'], true), 404);
        $this->changeExhibitionDirectory(
            fn (): bool => app(ExhibitionDirectoryService::class)->updateOrganizer($id, [$field => $value]),
            'Organizer updated',
        );
    }

    public function saveExhibitionVenueField(int $id, string $field, ?string $value): void
    {
        abort_unless(in_array($field, ['name', 'street', 'postal_code', 'city', 'country', 'website'], true), 404);
        $this->changeExhibitionDirectory(
            fn (): bool => app(ExhibitionDirectoryService::class)->updateVenue($id, [$field => $value]),
            'Venue updated',
        );
    }

    public function deleteExhibitionOrganizerPreset(int $id): void
    {
        $this->changeExhibitionDirectory(
            fn (): bool => app(ExhibitionDirectoryService::class)->deleteOrganizer($id),
            'Organizer removed',
        );
    }

    public function deleteExhibitionVenuePreset(int $id): void
    {
        $this->changeExhibitionDirectory(
            fn (): bool => app(ExhibitionDirectoryService::class)->deleteVenue($id),
            'Venue removed',
        );
    }

    private function changeExhibitionDirectory(\Closure $mutation, string $title): bool
    {
        try {
            $changed = $mutation();
        } catch (ValidationException $exception) {
            $this->notifyValidationFailure('Exhibition directory entry not saved', $exception);

            return false;
        }

        if ($changed) {
            $this->forceRender();
            app(AdminNotifier::class)->notification(title: $title, status: 'success');
        }

        return $changed;
    }
}
