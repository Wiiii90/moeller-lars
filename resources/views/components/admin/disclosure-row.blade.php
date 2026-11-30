@props([
    'label',
    'panelId',
])

<div {{ $attributes->class(['admin-disclosure-row']) }}
    x-data="{ expanded: false }"
    x-bind:class="{ 'is-expanded': expanded }"
>
    <div class="admin-disclosure-row__header">
        <div class="admin-disclosure-row__identity"
            @isset($title)
                x-on:click="expanded = true"
                x-on:focusin="expanded = true"
            @endisset
        >
            @isset($title)
                {{ $title }}
            @else
                <span class="admin-disclosure-row__title">{{ $label }}</span>
            @endisset
        </div>
        <div class="admin-disclosure-row__actions">
            <button
                type="button"
                class="admin-icon-action admin-disclosure-row__toggle"
                x-on:click="expanded = !expanded"
                x-bind:aria-expanded="expanded.toString()"
                aria-label="Expand or collapse details for {{ $label }}"
                aria-controls="{{ $panelId }}"
                title="Expand or collapse details"
            >
                <x-filament::icon
                    icon="heroicon-m-chevron-down"
                    class="admin-disclosure-row__chevron"
                    x-bind:class="{ 'is-expanded': expanded }"
                    aria-hidden="true"
                />
            </button>
            @isset($actions)
                {{ $actions }}
            @endisset
        </div>
    </div>
    <div id="{{ $panelId }}" class="admin-disclosure-row__body" x-show="expanded" x-cloak>
        {{ $slot }}
    </div>
</div>
