@props([
    'storageKey',
    'defaultPane',
    'panes',
    'ariaLabel' => 'Stage view',
    'externalState' => null,
    'rememberedState' => [],
    'paneHelp' => [],
    'wrapTabs' => false,
    'livewireActivePane' => null,
    'livewireAction' => null,
])

@php
    $normalizedPanes = collect($panes)
        ->mapWithKeys(static fn ($label, $value): array => [(string) $value => (string) $label])
        ->all();
    $paneKeys = array_keys($normalizedPanes);
@endphp

@if ($wrapTabs)
    <div class="admin-stage-tabs-frame">
@endif
<div
    class="admin-stage-tabs admin-stage-switcher @if ($externalState !== null || $livewireAction !== null) admin-stage-tabs--inline @endif @if ($paneHelp !== []) admin-stage-tabs--with-help @endif @if ($wrapTabs) admin-stage-tabs--wrap @endif @isset($tools) admin-stage-tabs--with-tools @endisset"
    role="group"
    aria-label="{{ $ariaLabel }}"
    {{ $attributes->style(['--admin-stage-tabs-columns: '.count($paneKeys)]) }}
    @if ($livewireAction === null)
    x-data="{
        activePane: @js($defaultPane),
        allowedPanes: @js($paneKeys),
        storageKey: @js($storageKey),
        rememberedState: @js($rememberedState),
        init() {
            window.adminRememberedPresentation.connectAlpine(this, {
                property: 'activePane',
                key: this.storageKey,
                allowed: this.allowedPanes,
            })

            @if ($externalState !== null)
                {{ $externalState }} = this.activePane
            @endif

            for (const [name, permitted] of Object.entries(this.rememberedState)) {
                if (!Array.isArray(permitted)) continue
                const current = this[name]
                if (typeof current !== 'string' && typeof current !== 'boolean') continue

                window.adminRememberedPresentation.connectAlpine(this, {
                    property: name,
                    key: this.storageKey + '.' + name,
                    allowed: permitted,
                })
            }
        },
        selectPane(pane) {
            if (!this.allowedPanes.includes(pane)) return
            this.activePane = pane

            @if ($externalState !== null)
                {{ $externalState }} = pane
            @endif
        },
    }"
    @endif
>
    @foreach ($normalizedPanes as $value => $label)
        @php($helpId = isset($paneHelp[$value]) ? 'admin-help-'.$storageKey.'-'.$value : null)
        <button
            @class(['admin-action', 'admin-stage-tab--help' => $helpId !== null])
            @if ($helpId !== null)
                aria-label="{{ $label }}"
                aria-describedby="{{ $helpId }}"
            @endif
            type="button"
            data-admin-stage-slot="{{ $loop->iteration }}"
            aria-pressed="{{ $value === ($livewireAction === null ? $defaultPane : $livewireActivePane) ? 'true' : 'false' }}"
            @if ($livewireAction !== null)
                wire:click="{{ $livewireAction }}(@js($value))"
            @else
                x-on:click="selectPane(@js($value))"
                @if ($externalState === null)
                    x-bind:class="{ 'is-primary': activePane === @js($value) }"
                    x-bind:aria-pressed="(activePane === @js($value)).toString()"
                @else
                    x-bind:class="{ 'is-primary': {{ $externalState }} === @js($value) }"
                    x-bind:aria-pressed="({{ $externalState }} === @js($value)).toString()"
                @endif
            @endif
        >
            <span class="admin-stage-tab__label">{{ $label }}</span>
            @if ($helpId !== null)
                <x-admin.help :label="$paneHelp[$value]['label']" :text="$paneHelp[$value]['text']" :passive="true" :tooltip-id="$helpId" />
            @endif
        </button>
    @endforeach
    @isset($tools)
        <span class="admin-control-separator admin-stage-tabs__separator" aria-hidden="true"></span>
        {{ $tools }}
    @endisset
</div>
@if ($wrapTabs)
    </div>
@endif
