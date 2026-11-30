@props([
    'label',
    'panelId',
])

<div {{ $attributes->class(['admin-disclosure-row']) }} x-data="{ expanded: false }">
    <div class="admin-disclosure-row__header">
        <button
            type="button"
            class="admin-disclosure-row__trigger"
            x-on:click="expanded = !expanded"
            x-bind:aria-expanded="expanded.toString()"
            aria-controls="{{ $panelId }}"
        >
            <span class="admin-disclosure-row__title">{{ $label }}</span>
            <x-filament::icon
                icon="heroicon-m-chevron-down"
                class="admin-disclosure-row__chevron"
                x-bind:class="{ 'is-expanded': expanded }"
                aria-hidden="true"
            />
        </button>
        @isset($actions)
            <div class="admin-disclosure-row__actions">
                {{ $actions }}
            </div>
        @endisset
    </div>
    <div id="{{ $panelId }}" class="admin-disclosure-row__body" x-show="expanded" x-cloak>
        {{ $slot }}
    </div>
</div>
