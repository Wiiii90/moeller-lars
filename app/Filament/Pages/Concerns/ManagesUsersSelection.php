<?php

namespace App\Filament\Pages\Concerns;

use App\Domain\Accounts\AdminUserManagement;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Models\AdminInvitation;
use App\Models\User;
use Filament\Actions\Action;
use Illuminate\Validation\ValidationException;

trait ManagesUsersSelection
{
    /** @var list<string> */
    public array $selectedUserTargets = [];

    public function clearUserSelection(): void
    {
        $this->actor();
        $this->reset('selectedUserTargets');
    }

    /** @param list<mixed> $targets */
    public function toggleVisibleUserSelection(array $targets): void
    {
        $actor = $this->actor();
        $visible = array_intersect_key($this->userSelectionTargets($targets), array_flip($this->eligibleUserSelectionTargets($actor, $targets)));
        $selected = $this->userSelectionTargets($this->selectedUserTargets);
        $all = $visible !== [] && array_diff_key($visible, $selected) === [];
        $this->selectedUserTargets = array_keys($all ? array_diff_key($selected, $visible) : $selected + $visible);
    }

    public function revokeSelectedInvitationsAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('revokeSelectedInvitations')->action(fn () => $this->runUserSelectionAction('revoke')),
            __('Revoke selected invitations?'),
            __('The selected invitation links will no longer work. No accounts will be removed.'),
            __('Revoke'),
            danger: true,
        );
    }

    public function disableSelectedAdminAccessAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('disableSelectedAdminAccess')->action(fn () => $this->runUserSelectionAction('disable')),
            __('Disable Admin access for the selected users?'),
            __('The selected users lose Admin access and their existing sessions are invalidated. Their accounts and permission groups are kept.'),
            __('Disable access'),
            danger: true,
        );
    }

    public function enableSelectedAdminAccessAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('enableSelectedAdminAccess')->action(fn () => $this->runUserSelectionAction('enable')),
            __('Enable Admin access for the selected users?'),
            __('The selected users regain Admin access through their current permission groups.'),
            __('Enable access'),
        );
    }

    /** @param list<object> $visibleRows */
    private function userSelectionViewData(User $actor, array $visibleRows): array
    {
        $selected = $this->userSelectionTargets($this->selectedUserTargets);
        $visible = [];
        foreach ($visibleRows as $row) {
            if ((! $actor->isAdminOwner() && $row->manager)
                || ($row->kind === 'account' && ($row->status === 'owner' || (int) $row->id === (int) $actor->getKey()))
                || ($row->kind === 'invitation' && $row->status !== 'pending')) {
                continue;
            }

            $visible[] = $row->kind.':'.$row->id;
        }
        $checked = array_intersect($visible, array_keys($selected));

        return ['userSelection' => [
            'selected' => array_keys($selected),
            'visible' => $visible,
            'visibleAll' => $visible !== [] && count($checked) === count($visible),
            'visibleSome' => $checked !== [] && count($checked) < count($visible),
            'count' => count($selected),
            ...$this->userSelectionCapabilities($actor, $selected),
        ]];
    }

    /** @param array<string, array{kind: string, id: int}> $selected */
    private function userSelectionCapabilities(User $actor, array $selected): array
    {
        $off = ['canRevoke' => false, 'canDisable' => false, 'canEnable' => false];
        if ($selected === [] || count($selected) !== count($this->selectedUserTargets)) {
            return $off;
        }
        $kinds = array_unique(array_column($selected, 'kind'));
        if (count($kinds) !== 1) {
            return $off;
        }

        $ids = array_column($selected, 'id');
        if (reset($kinds) === 'invitation') {
            $invitations = AdminInvitation::query()->with('adminPermissionGroup')->whereKey($ids)->get();

            return [
                ...$off,
                'canRevoke' => $invitations->count() === count($ids)
                    && $invitations->every(fn (AdminInvitation $row): bool => AdminUserManagement::canRevokeInvitation($actor, $row)),
            ];
        }

        $users = User::query()->with('adminPermissionGroup')->whereKey($ids)->get();
        if ($users->count() !== count($ids) || ! $users->every(fn (User $row): bool => AdminUserManagement::canManageAccount($actor, $row))) {
            return $off;
        }

        return [
            ...$off,
            'canDisable' => $users->every(fn (User $row): bool => $row->is_admin),
            'canEnable' => $users->every(fn (User $row): bool => ! $row->is_admin),
        ];
    }

    /**
     * @param  list<mixed>  $targets
     * @return list<string>
     */
    private function eligibleUserSelectionTargets(User $actor, array $targets): array
    {
        $normalized = $this->userSelectionTargets($targets);
        $eligible = [];
        foreach (['account', 'invitation'] as $kind) {
            $ids = array_column(array_filter($normalized, fn (array $target): bool => $target['kind'] === $kind), 'id');
            if ($ids === []) {
                continue;
            }
            $rows = $kind === 'account'
                ? User::query()->with('adminPermissionGroup')->whereKey($ids)->get()
                : AdminInvitation::query()->with('adminPermissionGroup')->whereKey($ids)->get();
            foreach ($rows as $row) {
                $allowed = $row instanceof User
                    ? AdminUserManagement::canManageAccount($actor, $row)
                    : AdminUserManagement::canRevokeInvitation($actor, $row);
                if ($allowed) {
                    $eligible[] = $kind.':'.$row->getKey();
                }
            }
        }

        return $eligible;
    }

    /**
     * @param  list<mixed>  $targets
     * @return array<string, array{kind: string, id: int}>
     */
    private function userSelectionTargets(array $targets): array
    {
        $unique = [];
        foreach (array_slice($targets, 0, 1000) as $target) {
            if (is_string($target) && preg_match('/^(account|invitation):([1-9][0-9]{0,18})$/D', $target, $matches)
                && (string) (int) $matches[2] === $matches[2]) {
                $unique[$target] = ['kind' => $matches[1], 'id' => (int) $matches[2]];
            }
        }

        return $unique;
    }

    private function runUserSelectionAction(string $operation): void
    {
        $actor = $this->actor();
        $selected = $this->userSelectionTargets($this->selectedUserTargets);
        $kind = $operation === 'revoke' ? 'invitation' : 'account';
        if ($selected === [] || count($selected) !== count($this->selectedUserTargets)
            || array_unique(array_column($selected, 'kind')) !== [$kind]) {
            $this->notify('Selection not changed', __('Choose only users or invitations eligible for this action.'), 'warning');

            return;
        }
        $ids = array_column($selected, 'id');
        $service = app(AdminUserManagement::class);
        try {
            if ($operation === 'revoke') {
                $service->revokeMany($actor, $ids);
            } else {
                $service->setAccessForMany($actor, $ids, $operation === 'enable');
            }
        } catch (ValidationException $exception) {
            $this->notify('Selection not changed', $exception->validator->errors()->first(), 'warning');

            return;
        }

        $this->clearUserSelection();
        if ($this->selectedUserId !== null && in_array($this->selectedUserId, $ids, true) && $kind === 'account') {
            $this->membership['enabled'] = $operation === 'enable';
        }

        $this->notify(match ($operation) {
            'revoke' => 'Invitations revoked',
            'disable' => 'Admin access disabled',
            'enable' => 'Admin access enabled',
        });
    }
}
