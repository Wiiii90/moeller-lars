@props([
    'viewMode' => 'list',
    'label' => 'View options',
])

@php
    $modes = [
        ['value' => 'list', 'label' => 'List', 'icon' => \App\Filament\Support\AdminIcon::ViewList],
        ['value' => 'grid', 'label' => 'Grid', 'icon' => \App\Filament\Support\AdminIcon::ViewGrid],
        ['value' => 'dense', 'label' => 'Dense', 'icon' => \App\Filament\Support\AdminIcon::ViewDense],
    ];
@endphp

<div {{ $attributes->class(['admin-toolbar', 'media-workspace__view-options', 'admin-editorial-actions']) }}
    role="group" aria-label="{{ __($label) }}">

    @foreach ($modes as $mode)
        <button
            class="admin-action media-workspace__view-option"
            type="button"
            x-on:click="viewMode = @js($mode['value'])"
            x-bind:class="{ 'is-active': viewMode === @js($mode['value']) }"
            x-bind:aria-pressed="(viewMode === @js($mode['value'])).toString()"
            aria-label="{{ __($mode['label']) }}"
            title="{{ __($mode['label']) }}"
            aria-pressed="{{ $viewMode === $mode['value'] ? 'true' : 'false' }}"
        >
            <x-filament::icon :icon="$mode['icon']->mini()" class="media-workspace__view-icon" />
            <span class="admin-action__label">{{ __($mode['label']) }}</span>
        </button>
    @endforeach
    {{-- The compact trigger is the native Admin Select, not a second menu.
         Both presentations read and write the same entangled viewMode. --}}
    <div class="media-workspace__view-picker">
        <select class="media-workspace__view-select" x-model="viewMode" aria-label="{{ __($label) }}">
            @foreach ($modes as $mode)
                <option value="{{ $mode['value'] }}" @selected($viewMode === $mode['value'])>{{ __($mode['label']) }}</option>
            @endforeach
        </select>
        <span class="media-workspace__view-glyph" aria-hidden="true">
            @foreach ($modes as $mode)
                <span data-view-icon="{{ $mode['value'] }}">
                    <x-filament::icon :icon="$mode['icon']->mini()" />
                </span>
            @endforeach
        </span>
    </div>
</div>
