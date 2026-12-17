@php
    use App\Filament\Support\AdminIcon;
    use App\Filament\Support\AdminRowAction;

    $statuses = [
        'owner' => __('Owner'),
        'active' => __('Active'),
        'disabled' => __('Disabled'),
        'pending' => __('Invited'),
        'expired' => __('Expired'),
        'revoked' => __('Revoked'),
    ];
@endphp

<x-filament-panels::page>
    <x-admin.workspace title="Users">
        <x-admin.metrics :columns="3">
            <x-admin.metric label="Active administrators" :value="$metrics['active']">{{ __('Includes installation owners') }}</x-admin.metric>
            <x-admin.metric label="Pending invitations" :value="$metrics['pending']">{{ __('Awaiting acceptance') }}</x-admin.metric>
            <x-admin.metric label="Permission Groups" :value="$metrics['groups']">{{ __('Available Admin groups') }}</x-admin.metric>
        </x-admin.metrics>

        <section class="admin-visual-stage admin-visual-stage--single-minimal"
            aria-label="{{ __('User editor') }}" x-data="{ panel: 'editor' }"
            x-on:users-selected.window="panel = 'selected'">
            <div class="gallery-stage__workspace admin-visual-stage__pane admin-visual-stage__editor-pane">
                <header class="gallery-stage__workspace-header">
                    <h2 class="admin-section__kicker admin-visual-stage__heading">{{ __('Editor') }}</h2>
                    <div class="admin-stage-tabs gallery-stage__workspace-tabs" role="group" aria-label="{{ __('User editor mode') }}">
                        @foreach (['editor' => __('New'), 'selected' => __('Selected'), 'settings' => __('Settings')] as $value => $label)
                            <button class="admin-action" type="button" x-on:click="panel = @js($value)"
                                x-bind:class="{ 'is-primary': panel === @js($value) }"
                                x-bind:aria-pressed="(panel === @js($value)).toString()">{{ $label }}</button>
                        @endforeach
                    </div>
                </header>

                <div class="gallery-stage__form-scroll admin-visual-stage__field-scroll" x-show.important="panel === 'editor'">
                    {{ $this->inviteForm }}
                    <p>{{ __('New Admin users set their password through the invitation email.') }}</p>
                </div>
                <x-admin.stage-editor-actions discard="discardInvitation" submit="sendInvitation"
                    :submit-title="__('Send invitation')" :submit-aria-label="__('Send invitation')"
                    x-show.important="panel === 'editor'" />

                <div class="gallery-stage__form-scroll admin-visual-stage__field-scroll"
                    x-show.important="panel === 'selected'" x-cloak wire:key="users-membership-{{ $selectedUser?->getKey() }}">
                    @if ($selectedUser === null)
                        <p>{{ __('Select an account from the Users table.') }}</p>
                    @else
                        <p><strong>{{ $selectedUser->name }}</strong><br>{{ $selectedUser->email }}</p>
                        @if ($canEditMembership)
                            {{ $this->membershipForm }}
                        @elseif ($selectedUser->isAdminOwner())
                            <p>{{ __('Owner access is managed through installation provisioning.') }}</p>
                        @else
                            <p>{{ $selectedUser->adminPermissionGroup?->name }}</p>
                        @endif
                    @endif
                </div>
                @if ($canEditMembership)
                    <x-admin.stage-editor-actions discard="discardMembership" submit="saveMembership"
                        x-show.important="panel === 'selected'" x-cloak />
                @endif

                <div class="gallery-stage__settings admin-visual-stage__field-scroll" x-show.important="panel === 'settings'" x-cloak>
                    <p>{{ __('Admin onboarding is invitation-only. Invitations expire after 48 hours.') }}</p>
                    <p>{{ __('Permission groups share standard Admin access. Owners can delegate management of ordinary accounts.') }}</p>
                    <x-admin.toolbar>
                        <button class="admin-action" type="button" wire:click="mountAction('permissionGroups')">
                            {{ __('Permission Groups') }}
                        </button>
                    </x-admin.toolbar>
                </div>
            </div>
        </section>

        <section class="admin-visual-stage-followup" aria-label="{{ __('Users directory') }}">
            <x-admin.controls class="admin-task-controls admin-data-controls--dashboard-responsive"
                aria-label="{{ __('User controls') }}" :filter-count="1" :search-span="2">
                <x-slot:search>
                    <label class="admin-task-field">
                        <span>{{ __('SEARCH') }}</span>
                        <x-admin.search-input model="search" placeholder="Search users" />
                    </label>
                </x-slot:search>
                <x-slot:filters>
                    <label class="admin-task-field">
                        <span>{{ __('STATUS') }}</span>
                        <select wire:model.live="statusFilter" aria-label="{{ __('Filter by status') }}">
                            <option value="">{{ __('Any') }}</option>
                            @foreach ($statuses as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                </x-slot:filters>
                <x-slot:reset>
                    <x-admin.clear-filters wire:click="resetFilters" :disabled="$search === '' && $statusFilter === ''" />
                </x-slot:reset>
                <x-slot:actions>
                    <div class="admin-task-control-group">
                        <span class="admin-task-control-label">{{ __('USERS') }}</span>
                        <div class="admin-task-control-actions">
                            <button class="admin-action admin-action--with-icon" type="button"
                                wire:click="mountAction('permissionGroups')" aria-label="{{ __('Permission Groups') }}">
                                <x-filament::icon :icon="AdminIcon::Settings->mini()" class="admin-action__icon" />
                                <span class="admin-action__label">{{ __('Permission Groups') }}</span>
                            </button>
                            <button class="admin-action admin-action--with-icon" type="button"
                                wire:click="mountAction('addUser')" aria-label="{{ __('Add User') }}">
                                <x-filament::icon :icon="AdminIcon::Add->mini()" class="admin-action__icon" />
                                <span class="admin-action__label">{{ __('Add User') }}</span>
                            </button>
                        </div>
                    </div>
                </x-slot:actions>
            </x-admin.controls>

            <x-admin.table class="admin-table--data admin-table--compact-rows">
                <table class="admin-table--six-grid" aria-label="{{ __('Users') }}">
                    <colgroup>
                        <col>
                        <col class="admin-table__yield--narrow">
                        <col>
                        <col class="admin-table__col-actions-two-static">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Name / Email') }}</th>
                            <th scope="col" class="admin-table__yield--narrow">{{ __('Permission Group') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col" class="admin-table__actions"><span class="admin-row-actions-heading">{{ __('Actions') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($directory as $row)
                            <tr wire:key="users-{{ $row->kind }}-{{ $row->id }}">
                                <td>
                                    @if ($row->name !== null)
                                        <strong>{{ $row->name }}</strong><br>
                                    @endif
                                    {{ $row->email }}
                                </td>
                                <td class="admin-table__yield--narrow">{{ $row->group_name ?? __('Owner') }}</td>
                                <td>{{ $statuses[$row->status] }}</td>
                                <td class="admin-table__actions">
                                    <div class="admin-row-actions">
                                        @if ($row->kind === 'account')
                                            <x-admin.row-action :action="AdminRowAction::Details" :label="__('Select account')"
                                                wire:click="selectUser({{ $row->id }})" />
                                        @elseif ($owner || ! $row->manager)
                                            <x-admin.row-action :action="AdminRowAction::Restore" :label="__('Reissue invitation')"
                                                wire:click="mountAction('reissueInvitation', { id: {{ $row->id }} })" />
                                            @if ($row->status === 'pending')
                                                <x-admin.row-action :action="AdminRowAction::Delete" :label="__('Revoke invitation')"
                                                    wire:click="mountAction('revokeInvitation', { id: {{ $row->id }} })" />
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-admin.empty-state :title="__('Empty')" minimal /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </x-admin.table>
            <x-admin.pager :start="$directory->firstItem()" :end="$directory->lastItem()" :total="$directory->total()"
                :page="$directory->currentPage()" :pages="$directory->lastPage()" :page-size="$directory->perPage()"
                page-size-wire-model="pageSize" previous-wire-action="previousUsersPage" next-wire-action="nextUsersPage" />
        </section>
    </x-admin.workspace>
</x-filament-panels::page>
