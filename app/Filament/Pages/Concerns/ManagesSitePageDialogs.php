<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Admin\AdminNotifier;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Filament\Support\PageWorkspaceSettingsDialog;
use App\Models\PublicContentSetting;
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
                ->fillForm(fn (): array => [
                    ...$dialog->fill(),
                    'page_heading_enabled' => (bool) PublicContentSetting::general()->getAttribute('page_heading_enabled'),
                    'page_heading_alignment' => PublicContentSetting::general()->getAttribute('page_heading_alignment') ?: 'left',
                    'page_heading_divider' => PublicContentSetting::general()->getAttribute('page_heading_divider') ?: 'none',
                ])
                ->schema(fn (): array => [
                    $this->pagesHeadingSettingsPanel(),
                    ...$dialog->schema($persist),
                ])
                ->action($persist),
            AdminDialogSize::Default,
        );
    }
}
