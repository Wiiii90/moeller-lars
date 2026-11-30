<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\PageWorkspaceSettingsDialog;
use Filament\Actions\Action;
use Illuminate\Validation\ValidationException;

trait ManagesSitePageDialogs
{
    use ManagesSitePageCreateDialog;
    use ManagesSitePageEditDialog;

    private function throwPageDialogValidation(ValidationException $exception): never
    {
        $path = $this->getMountedActionSchema()->getStatePath();
        $errors = [];
        foreach ($exception->errors() as $field => $messages) {
            $errors[$path.'.'.$field] = $messages;
        }
        throw ValidationException::withMessages($errors);
    }

    public function pagesSettingsAction(): Action
    {
        $dialog = app(PageWorkspaceSettingsDialog::class);

        $persist = function (array $data) use ($dialog): void {
            try {
                $changed = $dialog->save($data);
            } catch (ValidationException $exception) {
                $this->throwPageDialogValidation($exception);
            }
            $this->loadSections(navigationChanged: $changed);
            if ($changed) {
                app(AdminNotifier::class)->notification(
                    title: 'Pages settings saved',
                    status: 'success',
                );
            }
        };

        return AdminDialog::edit(
            Action::make('pagesSettings')
                ->label('Settings')
                ->modalHeading(__('Pages settings'))
                ->fillForm(fn (): array => $dialog->fill())
                ->schema(fn (): array => $dialog->schema($persist))
                ->action($persist),
            AdminDialogSize::Default,
        );
    }
}
