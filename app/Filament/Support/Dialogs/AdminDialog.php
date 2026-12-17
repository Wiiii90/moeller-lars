<?php

namespace App\Filament\Support\Dialogs;

use App\Filament\Support\AdminIcon;
use App\Filament\Support\AdminRowAction;
use Closure;
use Filament\Actions\Action;
use Filament\Schemas\Components\Wizard;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\IconPosition;
use Filament\Support\Enums\Width;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

final class AdminDialog
{
    public static function create(
        Action $action,
        string $submitLabel,
        AdminDialogSize $size = AdminDialogSize::Small,
        ?Closure $onClear = null,
        array $readinessFields = [],
        ?Closure $clearState = null,
    ): Action {
        // Every new-object editor uses one visual contract: a Plus opener
        // and a plain Check inside the shared circular header button.
        // No field is persisted when Filament's native X closes this modal.
        return self::committedTask(
            $action->icon(AdminIcon::Add->value)->iconPosition(IconPosition::Before),
            AdminDialogType::Create,
            $submitLabel,
            $size,
            AdminIcon::DialogSubmit,
            $onClear,
            $readinessFields,
            clearState: $clearState,
        );
    }

    /**
     * Edit dialogs autosave on native change events: text controls commit on
     * blur, while select/toggle controls commit immediately. No timers or
     * hidden submit buttons participate in persistence.
     *
     * Editorial edits use the large workspace width by default. Consumers may
     * deliberately choose Default for medium forms or Small for compact utility
     * editors; explicit canonical size choices are never silently promoted.
     *
     * @param  array<mixed>|Closure  $windowAttributes
     */
    public static function edit(
        Action $action,
        AdminDialogSize $size = AdminDialogSize::Large,
        array|Closure $windowAttributes = [],
    ): Action {
        $action = self::base($action, AdminDialogType::Edit, $size)
            ->modalSubmitAction(false)
            // Domain actions own change notifications; Filament owns validation and
            // transactions. Halt only to keep the autosaving Edit modal mounted.
            ->after(static function (Action $action): void {
                $action->halt();
            })
            ->extraModalWindowAttributes([
                'wire:change' => 'callMountedAction',
                'x-on:admin-edit-list-updated.window' => '$el.closest(\'.fi-modal.fi-modal-open\') && $wire.call(\'callMountedAction\')',
            ], merge: true);

        if ($windowAttributes instanceof Closure || $windowAttributes !== []) {
            $action->extraModalWindowAttributes($windowAttributes, merge: true);
        }

        return $action;
    }

    /**
     * Use the same semantic icon, label and danger treatment in row actions
     * and in the Edit/Viewer header. Callers own their domain mutation and
     * whether a destructive action needs a confirmation.
     */
    public static function headerAction(string $name, AdminRowAction $role, Closure $handler): Action
    {
        return Action::make($name)
            ->label($role->label())
            ->icon($role->icon()->value)
            ->iconButton()
            ->color($role->isDangerAction() ? 'danger' : 'gray')
            ->extraAttributes(['class' => 'admin-dialog__header-action'.($role->isDangerAction() ? ' is-danger' : '')])
            ->action($handler)
            // Filament auto-unmounts completed nested actions. A regular
            // move/publication control must retain its parent editor. Halt
            // only the child action after its domain mutation; a Delete
            // action still transfers to the confirmation/completion flow.
            ->after(static function (Action $action) use ($role): void {
                // Nested modal actions normally partially render the action
                // itself. The workspace behind it must reflect moves and
                // publication changes in the same Livewire response.
                $action->getLivewire()->forceRender();
                if (! $role->isDangerAction()) {
                    $action->halt();
                }
            });
    }

    public static function command(
        Action $action,
        string|Closure $submitLabel,
        AdminDialogSize $size = AdminDialogSize::Small,
        bool $danger = false,
        bool $trackDraft = true,
    ): Action {
        return self::committedTask(
            $action, AdminDialogType::Command, $submitLabel, $size,
            danger: $danger, trackDraft: $trackDraft,
        );
    }

    /**
     * Native Wizard keeps its step validation and navigation. Only its
     * existing action rail is presented in the common dialog header.
     */
    public static function wizard(
        Action $action,
        string|Closure $submitLabel,
        AdminDialogSize $size = AdminDialogSize::Default,
        ?Closure $configure = null,
    ): Action {
        return self::command($action, $submitLabel, $size, trackDraft: false)
            ->extraModalWindowAttributes(['class' => 'admin-dialog--wizard'], merge: true)
            ->modifyWizardUsing(function (Wizard $wizard) use ($configure): Wizard {
                $configure?->__invoke($wizard);

                return $wizard
                    ->hiddenHeader()
                    // Filament injects the existing navigation Action by name.
                    ->nextAction(fn (Action $action): Action => self::submitControl($action, $action->getLabel()))
                    ->previousAction(fn (Action $action): Action => $action
                        ->icon(AdminIcon::Back->value)
                        ->iconButton()
                        ->color('gray')
                        ->extraAttributes(['class' => 'admin-dialog__header-action']));
            });
    }

    public static function viewer(
        Action $action,
        AdminDialogSize $size = AdminDialogSize::Default,
    ): Action {
        return self::base($action, AdminDialogType::Viewer, $size)
            ->modalSubmitAction(false);
    }

    /**
     * Keep the header to heading and actions. Render consequences and review
     * content together in the native modal body. A null description is only
     * for an always-visible explanatory body or schema.
     */
    public static function confirm(
        Action $action,
        string|Closure $heading,
        string|Closure|null $description,
        string $submitLabel = 'Confirm',
        bool $danger = false,
        bool|Closure $condition = true,
        View|Htmlable|Closure|null $content = null,
    ): Action {
        $submitClass = 'admin-dialog__header-action '.($danger ? 'is-danger' : 'is-success');

        $dialog = self::base($action, AdminDialogType::Confirm, AdminDialogSize::Small)
            // Confirm is an application semantic, not Filament's confirmation mode.
            // A false condition deliberately makes the Action execute directly.
            ->modal($condition)
            ->modalHeading($heading)
            ->modalDescription(null)
            ->modalSubmitAction(fn (Action $action): Action => $action
                ->label($submitLabel)
                ->icon(AdminIcon::DialogSubmit->value)
                ->iconButton()
                ->color($danger ? 'danger' : 'success')
                ->extraAttributes(['class' => $submitClass]));

        if ($description !== null || $content !== null) {
            $dialog->modalContent(function (Action $action) use ($description, $content): View {
                $body = $action->evaluate($content);

                return view('filament.partials.admin-confirmation-content', [
                    'description' => $action->evaluate($description),
                    // Laravel renders nested View data to strings before Blade evaluates it.
                    'content' => $body instanceof View ? new HtmlString($body->render()) : $body,
                ]);
            });
        }

        return $dialog;
    }

    private static function committedTask(
        Action $action,
        AdminDialogType $type,
        string|Closure $submitLabel,
        AdminDialogSize $size,
        ?AdminIcon $submitIcon = null,
        ?Closure $onClear = null,
        array $readinessFields = [],
        bool $danger = false,
        bool $trackDraft = true,
        ?Closure $clearState = null,
    ): Action {
        $dialog = self::base($action, $type, $size, $readinessFields, $trackDraft)
            ->modalSubmitAction(fn (Action $action): Action => self::submitControl(
                $action, $submitLabel, $submitIcon ?? AdminIcon::DialogSubmit, $danger,
            ));

        if ($type === AdminDialogType::Create) {
            $dialog->extraModalFooterActions([
                Action::make('clearCreateForm')
                    ->label('Clear form')
                    ->icon(AdminIcon::Clear->value)
                    ->iconButton()
                    ->color('gray')
                    ->extraAttributes(['class' => 'admin-dialog__header-action'])
                    ->action(function (Action $parentAction, $livewire) use ($onClear, $clearState): void {
                        // The nested Clear action cannot call Filament's protected
                        // getMountedActionSchema(); resolve its parent's public schema.
                        $schema = $livewire->getSchema('mountedActionSchema'.$parentAction->getNestingIndex());
                        if ($schema !== null) {
                            $schema->fill($clearState === null ? [] : $clearState($schema->getRawState()));
                        }
                        $onClear?->__invoke($livewire);
                        $livewire->forceRender();
                    })
                    // Clear is a nested, modal-less Action. Let Filament finish
                    // and unmount this child normally while retaining Create.
                    // Halting here leaves the child mounted, so a second Clear
                    // nests another Action and corrupts the dialog stack.
                    ->cancelParentActions(false),
            ]);
        }

        return $dialog;
    }

    /** Only actual, dismissible child dialogs offer navigation to a parent. */
    private static function hasParentDialog(Action $dialog): bool
    {
        return ($dialog->getNestingIndex() ?? 0) > 0
            && $dialog->hasModalCloseButton()
            && ! $dialog->isModalClickThrough();
    }

    private static function backControl(Action $action): Action
    {
        return $action
            ->label(__('Back'))
            ->icon(AdminIcon::Back->value)
            ->iconButton()
            ->color('gray')
            ->extraAttributes(['class' => 'admin-dialog__header-action', 'data-admin-dialog-back' => ''])
            ->close(false)
            ->livewireClickHandlerEnabled(false)
            ->alpineClickHandler('$wire.unmountAction(false)');
    }

    private static function submitControl(
        Action $action,
        string|Htmlable|Closure $label,
        AdminIcon $icon = AdminIcon::DialogSubmit,
        bool $danger = false,
    ): Action {
        return $action
            ->label($label)
            ->icon($icon->value)
            ->iconButton()
            ->color($danger ? 'danger' : 'success')
            ->extraAttributes(['class' => 'admin-dialog__header-action '.($danger ? 'is-danger' : 'is-success')]);
    }

    /** @param list<string> $readinessFields */
    private static function base(Action $action, AdminDialogType $type, AdminDialogSize $size, array $readinessFields = [], bool $trackDraft = true): Action
    {
        $classes = [
            'admin-task-dialog',
            $size->value,
            'admin-dialog--header-actions',
            'admin-dialog--'.$type->value,
        ];

        if (in_array($type, [AdminDialogType::Create, AdminDialogType::Command, AdminDialogType::Confirm], true)) {
            $classes[] = 'admin-dialog--submit';
        }

        if ($type === AdminDialogType::Confirm) {
            $classes[] = 'admin-dialog--confirmation';
        }

        $windowAttributes = ['class' => implode(' ', $classes)];

        // Readiness is advisory only: Create remains submittable when the
        // domain can generate a draft's missing fields.
        if ($type === AdminDialogType::Create && $readinessFields !== []) {
            $windowAttributes['data-admin-dialog-readiness-fields'] = implode(',', $readinessFields);
        }

        if ($trackDraft && in_array($type, [AdminDialogType::Create, AdminDialogType::Command], true)) {
            // Only an unsaved change to this mounted task can make the native
            // close action destructive. Initial form defaults do not count.
            $windowAttributes += [
                'x-data' => 'adminDialogDraft()',
                'x-on:x-modal-opened.window' => 'if ($event.detail?.id === $el.closest(\'.fi-modal\')?.id) captureDraft($wire.mountedActions)',
                'x-on:modal-closed.window' => 'if ($event.detail?.id === $el.closest(\'.fi-modal\')?.id) clearDraft()',
                // On-blur Filament inputs still need immediate visual feedback
                // while typing; each event is reconciled with the real mounted
                // Action state, not with a second persistence mechanism.
                'x-on:input.capture' => 'observeInput($event, $wire.mountedActions)',
                'x-on:change.capture' => 'observeInput($event, $wire.mountedActions)',
                'x-effect' => 'refreshDraft($wire.mountedActions)',
                'x-bind:data-admin-dialog-dirty' => "draftDirty ? 'true' : null",
                'x-bind:data-admin-dialog-readiness' => "readinessFields.length ? (draftReady ? 'ready' : 'incomplete') : null",
            ];
        }

        return $action
            // Filament still owns modal state, focus, Escape and the native X.
            // The shared CSS width modifier is the actual visual authority.
            ->modalWidth(Width::Large)
            ->modalAlignment(Alignment::Start)
            ->modalFooterActionsAlignment(Alignment::Start)
            // The close event and explicit Back have different meanings.
            // Native close cancels the stack; Back unmounts only the child.
            // Filament injects the cancel control by name and the owning
            // dialog by type. Root/mandatory acknowledgment dialogs have no Back.
            ->cancelParentActionsOnClose(fn (Action $dialog): bool => self::hasParentDialog($dialog))
            ->modalCancelAction(fn (Action $action, Action $dialog): Action|false => self::hasParentDialog($dialog)
                ? self::backControl($action)
                : false)
            ->extraModalWindowAttributes($windowAttributes);
    }
}
