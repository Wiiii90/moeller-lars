<?php

namespace App\Filament\Pages;

use App\Domain\Accounts\AdminUserManagement;
use App\Domain\Admin\AdminNotificationActivity;
use App\Domain\Admin\AdminNotifier;
use App\Filament\Support\Dialogs\AdminDialog;
use App\Filament\Support\Dialogs\AdminDialogSize;
use App\Models\AdminInvitation;
use App\Models\AdminPermissionGroup;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

final class Users extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected string $view = 'filament.pages.users';

    public string $search = '';

    public string $statusFilter = '';

    public int $page = 1;

    public int $pageSize = 25;

    public array $invite = ['email' => '', 'group' => null];

    #[Locked]
    public ?int $selectedUserId = null;

    public array $membership = [];

    public static function canAccess(): bool
    {
        $actor = Filament::auth()->user();

        return $actor instanceof User && $actor->canManageAdminUsers();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'statusFilter', 'pageSize'], true)) {
            $this->page = 1;
        }
    }

    public function resetFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'page']);
    }

    public function previousUsersPage(): void
    {
        $this->page = max(1, $this->page - 1);
    }

    public function nextUsersPage(): void
    {
        $this->page++;
    }

    public function selectUser(int $id): void
    {
        $this->actor();
        $user = User::query()->with('adminPermissionGroup')->findOrFail($id);
        abort_unless($user->is_admin || $user->admin_permission_group_id !== null, 404);
        $this->selectedUserId = $id;
        $this->membership = [
            'group' => $user->admin_permission_group_id,
            'enabled' => $user->is_admin,
        ];
        $this->resetErrorBag('membership.group');
        $this->dispatch('users-selected');
    }

    public function discardMembership(): void
    {
        if ($this->selectedUserId !== null) {
            $this->selectUser($this->selectedUserId);
        }
    }

    public function saveMembership(): void
    {
        $actor = $this->actor();
        abort_if($this->selectedUserId === null, 404);
        $data = $this->validate(['membership.group' => ['required', 'integer'], 'membership.enabled' => ['required', 'boolean']]);
        app(AdminUserManagement::class)->updateMembership(
            $actor, $this->selectedUserId, (int) $data['membership']['group'], (bool) $data['membership']['enabled'],
        );
        $this->notify('Admin access updated');
    }

    public function discardInvitation(): void
    {
        $this->reset('invite');
        $this->resetErrorBag(['invite.email', 'invite.group']);
    }

    public function sendInvitation(): void
    {
        $actor = $this->actor();
        $data = $this->validate([
            'invite.email' => ['required', 'email', 'max:255'],
            'invite.group' => ['required', 'integer'],
        ]);
        try {
            $this->send($actor, $data['invite']);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['invite.email' => $exception->validator->errors()->first()]);
        }
        $this->discardInvitation();
    }

    public function inviteForm(Schema $schema): Schema
    {
        return $schema->statePath('invite')->components($this->inviteFields());
    }

    public function membershipForm(Schema $schema): Schema
    {
        return $schema->statePath('membership')->components([
            $this->groupField(),
            Toggle::make('enabled')->label(__('Admin access enabled')),
        ]);
    }

    private function inviteFields(): array
    {
        return [
            TextInput::make('email')->email()->maxLength(255)->required(),
            $this->groupField(),
        ];
    }

    private function groupField(): Select
    {
        return Select::make('group')->label(__('Permission Group'))->native()
            ->options(fn (): array => $this->groupOptions($this->actor()))->required();
    }

    public function addUserAction(): Action
    {
        $action = Action::make('addUser')
            ->label(__('Add User'))
            ->modalHeading(__('Add User'))
            ->schema($this->inviteFields())
            ->action(function (array $data, Action $action): void {
                try {
                    $this->send($this->actor(), $data);
                } catch (ValidationException $exception) {
                    $this->notify('Invitation not created', $exception->validator->errors()->first(), 'warning');
                    $action->halt();
                }
            });

        return AdminDialog::create($action, __('Send invitation'), readinessFields: ['email', 'group']);
    }

    public function permissionGroupsAction(): Action
    {
        $action = Action::make('permissionGroups')
            ->label(__('Permission Groups'))
            ->modalHeading(__('Permission Groups'))
            ->modalContent(fn (): View => view('filament.pages.partials.admin-permission-groups', [
                'groups' => AdminPermissionGroup::query()->orderBy('name')->get(),
                'canEdit' => $this->actor()->isAdminOwner(),
            ]));

        return AdminDialog::viewer($action, AdminDialogSize::Default);
    }

    public function savePermissionGroup(?int $id, string $name, bool $canManageUsers): bool
    {
        try {
            app(AdminUserManagement::class)->saveGroup($this->actor(), $id, $name, $canManageUsers);
        } catch (ValidationException $exception) {
            $this->notify('Permission group not saved', $exception->validator->errors()->first(), 'warning');

            return false;
        }
        $this->notify('Permission group saved');

        return true;
    }

    public function deletePermissionGroupAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('deletePermissionGroup')->action(function (array $arguments): void {
                try {
                    app(AdminUserManagement::class)->deleteGroup($this->actor(), (int) $arguments['id']);
                    $this->notify('Permission group deleted');
                } catch (ValidationException $exception) {
                    $this->notify('Permission group not deleted', $exception->validator->errors()->first(), 'warning');
                }
            }),
            __('Delete permission group'),
            __('Only groups without accounts or invitation history can be deleted.'),
            __('Delete'),
            danger: true,
        );
    }

    public function revokeInvitationAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('revokeInvitation')->action(function (array $arguments): void {
                app(AdminUserManagement::class)->revoke($this->actor(), (int) $arguments['id']);
                $this->notify('Invitation revoked');
            }),
            __('Revoke invitation'),
            __('The current invitation link will no longer work.'),
            __('Revoke'),
            danger: true,
        );
    }

    public function reissueInvitationAction(): Action
    {
        return AdminDialog::confirm(
            Action::make('reissueInvitation')->action(function (array $arguments): void {
                try {
                    $result = app(AdminUserManagement::class)->reissue($this->actor(), (int) $arguments['id']);
                    $this->notifyMailer($result['submitted_to_mailer']);
                } catch (ValidationException $exception) {
                    $this->notify('Invitation not reissued', $exception->validator->errors()->first(), 'warning');
                }
            }),
            __('Reissue invitation'),
            __('This sends a new email and invalidates earlier links for this address.'),
            __('Send invitation'),
        );
    }

    protected function getViewData(): array
    {
        $actor = $this->actor();
        $accounts = DB::table('users as u')->leftJoin('admin_permission_groups as g', 'g.id', '=', 'u.admin_permission_group_id')
            ->where(fn ($query) => $query->where('u.is_admin', true)->orWhereNotNull('u.admin_permission_group_id'))
            ->selectRaw("u.id, u.name, u.email, g.name as group_name, coalesce(g.can_manage_users, false) as manager, 'account' as kind,
                case when u.admin_permission_group_id is null then 'owner' when u.is_admin then 'active' else 'disabled' end as status");
        $invitations = DB::table('admin_invitations as i')->join('admin_permission_groups as g', 'g.id', '=', 'i.admin_permission_group_id')
            ->whereNull('i.accepted_at')
            ->selectRaw("i.id, cast(null as varchar) as name, i.email, g.name as group_name, g.can_manage_users as manager, 'invitation' as kind,
                case when i.revoked_at is not null then 'revoked' when i.expires_at <= ? then 'expired' else 'pending' end as status", [now()]);
        $rows = DB::query()->fromSub($accounts->unionAll($invitations), 'directory');
        $term = trim(mb_substr($this->search, 0, 100));
        if ($term !== '') {
            $pattern = '%'.addcslashes($term, '\\%_').'%';
            $rows->where(fn ($query) => $query->where('name', 'ilike', $pattern)
                ->orWhere('email', 'ilike', $pattern)->orWhere('group_name', 'ilike', $pattern));
        }
        if (in_array($this->statusFilter, ['owner', 'active', 'disabled', 'pending', 'expired', 'revoked'], true)) {
            $rows->where('status', $this->statusFilter);
        }
        $pageSize = in_array($this->pageSize, [25, 50, 100], true) ? $this->pageSize : 25;
        $page = $rows->orderBy('email')->orderBy('kind')->orderByDesc('id')->paginate($pageSize, page: max(1, $this->page));
        if ($page->currentPage() > $page->lastPage()) {
            $this->page = $page->lastPage();
            $page = $rows->paginate($pageSize, page: $this->page);
        }
        $selected = $this->selectedUserId === null ? null : User::query()->with('adminPermissionGroup')->find($this->selectedUserId);

        return [
            'directory' => $page,
            'selectedUser' => $selected,
            'canEditMembership' => $selected !== null && ! $selected->is($actor)
                && $selected->admin_permission_group_id !== null
                && ($actor->isAdminOwner() || $selected->adminPermissionGroup?->can_manage_users !== true),
            'owner' => $actor->isAdminOwner(),
            'metrics' => [
                'active' => User::query()->where('is_admin', true)->count(),
                'pending' => AdminInvitation::query()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count(),
                'groups' => AdminPermissionGroup::query()->count(),
            ],
        ];
    }

    private function actor(): User
    {
        $actor = Filament::auth()->user();
        abort_unless($actor instanceof User && $actor->canManageAdminUsers(), 403);

        return $actor;
    }

    private function groupOptions(User $actor): array
    {
        return AdminPermissionGroup::query()->when(! $actor->isAdminOwner(), fn ($query) => $query->where('can_manage_users', false))
            ->orderBy('name')->pluck('name', 'id')->all();
    }

    private function send(User $actor, array $data): void
    {
        $result = app(AdminUserManagement::class)->invite($actor, $data['email'], (int) $data['group']);
        $this->notifyMailer($result['submitted_to_mailer']);
    }

    private function notifyMailer(bool $submitted): void
    {
        app(AdminNotifier::class)->notification(
            $submitted ? __('Invitation submitted to the mail service') : __('Invitation email could not be sent'),
            $submitted ? null : __('The invitation was recorded. You can reissue it from the Users table.'),
            $submitted ? 'success' : 'warning',
            activity: AdminNotificationActivity::Independent,
        );
    }

    private function notify(string $title, ?string $body = null, string $status = 'success'): void
    {
        app(AdminNotifier::class)->notification(__($title), $body, $status);
    }
}
