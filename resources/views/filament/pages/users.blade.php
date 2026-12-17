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
    $newUserSubmit = ($newUser['method'] ?? 'create') === 'invite' ? __('Send invitation') : __('Create account');
@endphp

<x-filament-panels::page>
    <x-admin.workspace title="Users">
        <x-admin.metrics :columns="3">
            <x-admin.metric label="Active administrators" :value="$metrics['active']">{{ __('Includes installation owners') }}</x-admin.metric>
            <x-admin.metric label="Pending invitations" :value="$metrics['pending']">{{ __('Awaiting acceptance') }}</x-admin.metric>
            <x-admin.metric label="Permission Groups" :value="$metrics['groups']">{{ __('Available Admin groups') }}</x-admin.metric>
        </x-admin.metrics>

        <section class="admin-users-stage admin-visual-stage admin-visual-stage--split admin-visual-stage--editor-visual admin-focus-stage"
            aria-label="{{ __('Users Stage') }}" x-data="{ panel: 'editor', stagePane: 'editor' }"
            x-on:users-selected.window="panel = 'selected'; stagePane = 'editor'">
            <x-admin.stage-switcher
                storage-key="admin-stage.users"
                default-pane="editor"
                :panes="['editor' => __('Editor'), 'invitations' => __('Invitations')]"
                external-state="stagePane"
                aria-label="{{ __('Users Stage view') }}"
                class="admin-users-stage__switcher"
            />

            <div class="gallery-stage__workspace admin-visual-stage__pane admin-visual-stage__editor-pane"
                data-admin-stage-pane="editor" data-admin-stage-slot="1">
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
                    {{ $this->newUserForm }}
                </div>
                <x-admin.stage-editor-actions discard="discardNewUser" submit="saveNewUser"
                    :submit-title="$newUserSubmit" :submit-aria-label="$newUserSubmit"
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
                    <p>{{ __('Create an account directly or give the new administrator 48 hours to accept an email invitation.') }}</p>
                    <p>{{ __('Permission groups share standard Admin access. Owners can delegate management of ordinary accounts.') }}</p>
                    <x-admin.toolbar>
                        <button class="admin-action admin-action--with-icon" type="button" wire:click="mountAction('permissionGroups')">
                            <x-filament::icon :icon="AdminIcon::Settings->mini()" class="admin-action__icon" />
                            <span class="admin-action__label">{{ __('Permission Groups') }}</span>
                        </button>
                    </x-admin.toolbar>
                </div>
            </div>

            <div class="admin-visual-stage__pane admin-visual-stage__visual-pane"
                data-admin-stage-pane="invitations" data-admin-stage-slot="2">
                <h2 class="admin-section__kicker admin-visual-stage__heading">{{ __('Invitation outcomes') }}</h2>
                <x-admin.invitation-outcomes :outcomes="$invitationOutcomes" />
            </div>
        </section>

        <section class="admin-visual-stage-followup" aria-label="{{ __('Users directory') }}">
            <x-admin.controls class="admin-task-controls admin-data-controls--dashboard-responsive admin-data-controls--filters-compact"
                aria-label="{{ __('User controls') }}" metric-grid :filter-count="1" :search-span="2">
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
                    <div class="admin-task-control-group">
                        <div class="admin-task-control-actions">
                            <x-admin.clear-filters wire:click="resetFilters" :disabled="$search === '' && $statusFilter === ''" />
                        </div>
                    </div>
                </x-slot:reset>
                <x-slot:actions>
                    <div class="admin-task-control-group">
                        <span class="admin-task-control-label">{{ __('USERS') }}</span>
                        <div class="admin-task-control-actions admin-editorial-actions">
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
                <x-slot:selection>
                    <div class="admin-task-control-group admin-selection" x-data="{ open: false }"
                        x-on:click.outside="open = false" x-on:keydown.escape.window="open = false">
                        <span class="admin-task-control-label">{{ __('Selection') }}</span>
                        <div class="admin-selection__anchor">
                            <button class="admin-action admin-selection__trigger" type="button" x-on:click="open = ! open"
                                x-bind:aria-expanded="open.toString()" aria-haspopup="menu" aria-label="{{ __('User selection actions') }}"
                                @disabled($userSelection['count'] === 0)>
                                <x-admin.selection-trigger-label>{{ __('Selected') }}</x-admin.selection-trigger-label>
                            </button>
                            <div class="admin-selection__menu" role="menu" x-show="open" x-cloak>
                                <button class="admin-action admin-action--with-icon admin-action--state" type="button" role="menuitem"
                                    wire:click="mountAction('enableSelectedAdminAccess')" x-on:click="open = false" @disabled(! $userSelection['canEnable'])>
                                    <x-filament::icon :icon="AdminIcon::Publish->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Enable access') }}</span>
                                </button>
                                <button class="admin-action admin-action--with-icon admin-action--state" type="button" role="menuitem"
                                    wire:click="mountAction('disableSelectedAdminAccess')" x-on:click="open = false" @disabled(! $userSelection['canDisable'])>
                                    <x-filament::icon :icon="AdminIcon::Unpublish->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Disable access') }}</span>
                                </button>
                                <button class="admin-action admin-action--with-icon is-danger" type="button" role="menuitem"
                                    wire:click="mountAction('revokeSelectedInvitations')" x-on:click="open = false" @disabled(! $userSelection['canRevoke'])>
                                    <x-filament::icon :icon="AdminIcon::Delete->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Revoke invitations') }}</span>
                                </button>
                                <button class="admin-action admin-action--with-icon" type="button" role="menuitem"
                                    wire:click="clearUserSelection" x-on:click="open = false">
                                    <x-filament::icon :icon="AdminIcon::Clear->mini()" class="admin-action__icon" />
                                    <span class="admin-action__label">{{ __('Clear selection') }}</span>
                                </button>
                            </div>
                        </div>
                        <span class="admin-selection__count"
                            aria-label="{{ __(':count selected', ['count' => $userSelection['count']]) }}">{{ $userSelection['count'] }}</span>
                    </div>
                </x-slot:selection>
            </x-admin.controls>

            <x-admin.table class="admin-table--data admin-table--compact-rows">
                <table class="admin-table--six-grid" aria-label="{{ __('Users') }}">
                    <colgroup>
                        <col>
                        <col class="admin-table__yield--narrow">
                        <col>
                        <col class="admin-table__col-actions-two-static">
                        <col class="admin-table__selection-col">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Name / Email') }}</th>
                            <th scope="col" class="admin-table__yield--narrow">{{ __('Permission Group') }}</th>
                            <th scope="col">{{ __('Status') }}</th>
                            <th scope="col" class="admin-table__actions"><span class="admin-row-actions-heading">{{ __('Actions') }}</span></th>
                            <th scope="col" class="admin-table__selection admin-table__selection--trailing">
                                <input
                                    type="checkbox"
                                    aria-label="{{ __('Select all eligible users and invitations on this page') }}"
                                    wire:click.prevent="toggleVisibleUserSelection(@js($userSelection['visible']))"
                                    wire:key="users-select-visible-{{ md5(implode('|', $userSelection['visible'])) }}"
                                    @checked($userSelection['visibleAll'])
                                    @disabled($userSelection['visible'] === [])
                                    x-data="{}"
                                    x-effect="
                                        const keys = @js($userSelection['visible']);
                                        const count = keys.filter(key => ($wire.selectedUserTargets || []).includes(key)).length;
                                        $el.checked = keys.length > 0 && count === keys.length;
                                        $el.indeterminate = count > 0 && count < keys.length;
                                        $el.setAttribute('aria-checked', $el.indeterminate ? 'mixed' : ($el.checked ? 'true' : 'false'));
                                    "
                                >
                            </th>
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
                                    <div class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--two-static">
                                        @if ($row->kind === 'account')
                                            <x-admin.row-action :action="AdminRowAction::Details" :label="__('Details')" aria-label="{{ __('Select account') }}"
                                                wire:click="selectUser({{ $row->id }})" />
                                        @elseif ($owner || ! $row->manager)
                                            <x-admin.row-action :action="AdminRowAction::Restore" :label="__('Reissue')" aria-label="{{ __('Reissue invitation') }}"
                                                wire:click="mountAction('reissueInvitation', { id: {{ $row->id }} })" />
                                            @if ($row->status === 'pending')
                                                <x-admin.row-action :action="AdminRowAction::Delete" :label="__('Revoke')" aria-label="{{ __('Revoke invitation') }}"
                                                    wire:click="mountAction('revokeInvitation', { id: {{ $row->id }} })" />
                                            @endif
                                        @endif
                                    </div>
                                </td>
                                <td class="admin-table__selection admin-table__selection--trailing">
                                    @php($target = $row->kind.':'.$row->id)
                                    <input type="checkbox" value="{{ $target }}" wire:model.live="selectedUserTargets"
                                        aria-label="{{ __('Select :email', ['email' => $row->email]) }}"
                                        @disabled(! in_array($target, $userSelection['visible'], true))>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-admin.empty-state :title="__('Empty')" minimal /></td></tr>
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
