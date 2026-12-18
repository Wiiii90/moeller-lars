@props(['ariaLabel' => null])

@php
    $hasInlineReset = isset($reset) && ! isset($filters);
    $hasUtility = $hasInlineReset || isset($actions) || isset($selection);
@endphp

<div
    {{ $attributes->class([
        'admin-data-controls',
        'admin-data-controls--has-search' => isset($search),
    ]) }}
    @if ($ariaLabel) aria-label="{{ __($ariaLabel) }}" @endif
>
    @isset($search)
        {{ $search }}
    @endisset

    @isset($filters)
        <div
            class="admin-filter-overflow"
            x-data="{
                open: false,
                panelStyle: '',
                openPanel() {
                    // Keep the fixed panel invisible until its measured
                    // position has been applied. Never paint an unpositioned
                    // full-width popover for one frame.
                    this.panelStyle = ''
                    this.open = true
                    this.$nextTick(() => {
                        if (this.open) this.positionPanel()
                    })
                },
                closePanel() {
                    this.open = false
                    this.panelStyle = ''
                },
                togglePanel() {
                    if (this.open) this.closePanel()
                    else this.openPanel()
                },
                positionPanel() {
                    if (! this.open) return
                    const trigger = this.$refs.trigger
                    if (! trigger) return

                    const panel = this.$refs.panel
                    if (! panel) return

                    const viewportMargin = 8
                    const panelGap = 6
                    const viewportWidth = document.documentElement.clientWidth
                    const viewportHeight = window.innerHeight
                    const panelWidth = Math.max(0, Math.min(320, viewportWidth - 2 * viewportMargin))
                    const rect = trigger.getBoundingClientRect()
                    const left = Math.min(
                        Math.max(rect.left, viewportMargin),
                        Math.max(viewportMargin, viewportWidth - panelWidth - viewportMargin),
                    )

                    // Read the actual content height after the shared popover
                    // layout becomes visible. A fixed 180px threshold cannot
                    // distinguish a short two-filter menu from a four-filter
                    // menu, and a forced 120px minimum can escape the viewport.
                    const contentHeight = panel.scrollHeight + (panel.offsetHeight - panel.clientHeight)
                    const below = Math.max(0, viewportHeight - rect.bottom - panelGap - viewportMargin)
                    const above = Math.max(0, rect.top - panelGap - viewportMargin)
                    const fitsBelow = contentHeight <= below
                    const fitsAbove = contentHeight <= above
                    const openBelow = fitsBelow || (! fitsAbove && below >= above)
                    const availableHeight = openBelow ? below : above

                    if (openBelow) {
                        this.panelStyle = `left:${left}px;top:${rect.bottom + panelGap}px;bottom:auto;width:${panelWidth}px;max-height:${availableHeight}px;visibility:visible;`
                    } else {
                        this.panelStyle = `left:${left}px;top:auto;bottom:${viewportHeight - rect.top + panelGap}px;width:${panelWidth}px;max-height:${availableHeight}px;visibility:visible;`
                    }
                },
                dismissWithEscape() {
                    if (! this.open) return
                    this.closePanel()
                    this.$refs.trigger.focus({ preventScroll: true })
                },
            }"
            x-bind:data-open="open ? 'true' : 'false'"
            x-on:keydown.escape.window="dismissWithEscape()"
            x-on:resize.window="positionPanel()"
            x-on:scroll.window="closePanel()"
            x-on:click.outside="closePanel()"
        >
            <button
                class="admin-action admin-action--with-icon admin-filter-overflow__trigger"
                type="button"
                x-ref="trigger"
                x-on:click="togglePanel()"
                x-bind:aria-expanded="open.toString()"
                aria-haspopup="true"
                aria-label="{{ __('Filters') }}"
            >
                <x-filament::icon :icon="\App\Filament\Support\AdminIcon::Filter->mini()" class="admin-action__icon" />
            </button>

            <div
                class="admin-data-controls__filters"
                role="group"
                aria-label="{{ __('Filters') }}"
                x-ref="panel"
                x-bind:style="open && !panelStyle ? 'visibility:hidden;' : panelStyle"
            >
                {{ $filters }}

                @isset($reset)
                    <div class="admin-filter-overflow__reset">
                        {{ $reset }}
                    </div>
                @endisset
            </div>
        </div>
    @endisset

    @if ($hasUtility)
        <div @class([
            'admin-data-controls__utility',
            'admin-data-controls__utility--has-reset' => $hasInlineReset,
            'admin-data-controls__utility--has-actions' => isset($actions),
            'admin-data-controls__utility--has-selection' => isset($selection),
        ])>
            @if ($hasInlineReset)
                {{ $reset }}
            @endif

            @isset($actions)
                {{ $actions }}
            @endisset

            @isset($selection)
                {{ $selection }}
            @endisset
        </div>
    @endif
</div>
