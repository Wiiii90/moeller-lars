<div class="admin-directory" aria-label="{{ __('Permission Groups') }}">
    @if ($canEdit)
        <div class="admin-directory-row" x-data="{ name: '', manager: false, saving: false }">
            <input type="text" class="admin-inline-input" x-model="name" maxlength="80"
                autocomplete="off" placeholder="{{ __('Group name') }}" aria-label="{{ __('New group name') }}">
            <label>
                <input type="checkbox" x-model="manager">
                {{ __('Manage Users') }}
            </label>
            <button type="button" class="admin-icon-action" x-bind:disabled="!name.trim() || saving"
                x-on:click="saving = true; try { if (await $wire.savePermissionGroup(null, name, manager)) { name = ''; manager = false; } } finally { saving = false; }"
                aria-label="{{ __('Add permission group') }}" title="{{ __('Add permission group') }}">
                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Add->mini()" aria-hidden="true" />
            </button>
        </div>
    @endif

    <div role="list" aria-label="{{ __('Saved permission groups') }}">
        @foreach ($groups as $group)
            <div class="admin-directory-row" role="listitem" wire:key="admin-permission-group-{{ $group->getKey() }}">
                @if ($canEdit)
                    <input type="text" class="admin-inline-input" maxlength="80" autocomplete="off"
                        value="{{ $group->name }}" aria-label="{{ __('Rename permission group :name', ['name' => $group->name]) }}"
                        wire:change="savePermissionGroup({{ $group->getKey() }}, $event.target.value, @js($group->can_manage_users))"
                        x-on:keydown.enter.prevent="$el.blur()">
                    <label>
                        <input type="checkbox" @checked($group->can_manage_users)
                            aria-label="{{ __('Manage Users for :name', ['name' => $group->name]) }}"
                            wire:change="savePermissionGroup({{ $group->getKey() }}, @js($group->name), $event.target.checked)">
                        {{ __('Manage Users') }}
                    </label>
                    <x-admin.row-action :action="\App\Filament\Support\AdminRowAction::Delete" :icon-only="true"
                        :label="__('Delete permission group :name', ['name' => $group->name])"
                        wire:click="mountAction('deletePermissionGroup', { id: {{ $group->getKey() }} })" />
                @else
                    <span>{{ $group->name }}</span>
                    @if ($group->can_manage_users)
                        <span>{{ __('Manage Users') }}</span>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</div>
