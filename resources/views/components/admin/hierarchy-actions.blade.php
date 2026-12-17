@props(['label', 'commands'])

@php
    $edit = $commands['edit'];
    $overflow = array_filter(array_diff_key($commands, ['edit' => true]));
@endphp
<div {{ $attributes->class('admin-hierarchy__action-cell') }}>
    <div class="admin-row-actions admin-row-actions--canonical admin-row-actions--stable admin-row-actions--move-state-delete admin-toolbar admin-hierarchy__inline-actions">
        @foreach ($commands as $command)
            @if ($command === null)
                <span class="admin-hierarchy__action-placeholder" aria-hidden="true"></span>
            @else
                <x-admin.row-action :action="$command['action']" :disabled="$command['disabled'] ?? false"
                    wire:click="{{ $command['attributes']['wire:click'] }}"
                    aria-label="{{ $command['attributes']['aria-label'] ?? __($command['action']->label()) }}"
                    title="{{ $command['attributes']['title'] ?? __($command['action']->label()) }}" />
            @endif
        @endforeach
    </div>

    <div class="admin-hierarchy__compact-actions">
        <x-admin.row-action :action="$edit['action']" :disabled="$edit['disabled'] ?? false" icon-only
            wire:click="{{ $edit['attributes']['wire:click'] }}"
            aria-label="{{ $edit['attributes']['aria-label'] ?? __($edit['action']->label()) }}"
            title="{{ $edit['attributes']['title'] ?? __($edit['action']->label()) }}" />
        @if ($overflow !== [])
            <x-filament::dropdown placement="bottom-end" :shift="true" :teleport="true">
                <x-slot name="trigger">
                    <button class="admin-action admin-action--icon-only" type="button" aria-label="{{ $label }}" title="{{ $label }}">
                        <x-filament::icon :icon="\App\Filament\Support\AdminIcon::MoreActions->mini()" class="admin-action__icon" />
                    </button>
                </x-slot>
                <x-filament::dropdown.list class="admin-hierarchy__overflow-actions">
                    @foreach ($overflow as $command)
                        <x-filament::dropdown.list.item
                            :icon="$command['action']->icon()->mini()"
                            :color="$command['action']->isDangerAction() ? 'danger' : 'gray'"
                            :disabled="$command['disabled'] ?? false"
                            :tooltip="($command['disabled'] ?? false) ? ($command['attributes']['title'] ?? __('Unavailable')) : null"
                            wire:click="{{ $command['attributes']['wire:click'] }}"
                            aria-label="{{ $command['attributes']['aria-label'] ?? __($command['action']->label()) }}"
                            title="{{ $command['attributes']['title'] ?? __($command['action']->label()) }}">
                            {{ __($command['action']->label()) }}
                        </x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        @endif
    </div>
</div>
