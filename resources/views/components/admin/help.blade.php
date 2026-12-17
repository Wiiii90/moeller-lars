@props([
    'label' => 'Help',
    'text' => '',
    'toolbar' => false,
    'passive' => false,
    'tooltipId' => null,
])

<span
    @class(['admin-help', 'admin-help--toolbar' => $toolbar, 'admin-help--passive' => $passive])
    x-id="['admin-help']"
    x-data="{
        open: false,
        timer: null,
        cancelTimer() {
            if (this.timer !== null) clearTimeout(this.timer);
            this.timer = null;
        },
        scheduleOpen() {
            this.cancelTimer();
            if (this.open) return;
            this.timer = setTimeout(() => {
                if (this.$refs.anchor?.matches(':hover')) this.show();
            }, 240);
        },
        scheduleClose() {
            this.cancelTimer();
            if (! this.open) return;
            this.timer = setTimeout(() => {
                if (! this.$refs.anchor?.matches(':hover') && ! this.$refs.panel?.matches(':hover')) this.hide();
            }, 120);
        },
        visibleAnchor() {
            const anchor = this.$refs.anchor;
            if (! anchor?.isConnected) return null;
            const bounds = anchor.getBoundingClientRect();
            const x = bounds.left + bounds.width / 2;
            const y = bounds.top + bounds.height / 2;
            if (! bounds.width || ! bounds.height || x < 0 || y < 0
                || x >= window.innerWidth || y >= window.innerHeight) return null;

            // Do not surface Help from a covered dialog, a clipped tab strip,
            // or any other trigger that is not actually reachable at its anchor.
            const hit = document.elementFromPoint(x, y);
            return anchor.contains(hit) ? bounds : null;
        },
        show() {
            this.cancelTimer();
            if (document.querySelector('.admin-partial-date__popover[data-open]') || ! this.visibleAnchor()) return;
            const panel = this.$refs.panel;
            if (! panel?.isConnected || panel.matches(':popover-open')) return;
            this.$dispatch('admin-help-opened', { id: panel.id });

            // Position the native top-layer panel before allowing it to paint.
            // Livewire must not overwrite this client-owned geometry.
            panel.removeAttribute('data-positioned');
            panel.showPopover();
            this.open = true;
            this.place();
        },
        hide() {
            this.cancelTimer();
            this.open = false;
            const panel = this.$refs.panel;
            if (! panel) return;
            panel.removeAttribute('data-positioned');
            if (panel.matches(':popover-open')) panel.hidePopover();
        },
        place() {
            const panel = this.$refs.panel;
            const trigger = this.visibleAnchor();
            if (! this.open || ! panel?.matches(':popover-open') || ! trigger) {
                this.hide();
                return;
            }
            if (! window.adminStagePopover.position(panel, trigger, { align: 'end', inset: 12 })) {
                this.hide();
            }
        },
        destroy() {
            this.hide();
        }
    }"
    x-bind:data-open="open ? 'true' : null"
    x-on:admin-help-opened.window="if ($event.detail.id !== $refs.panel.id) hide()"
    x-on:click.outside="hide()"
    x-on:keydown.escape.window="hide()"
    x-on:admin-date-picker-opened.window="hide()"
    x-on:admin-stage-color-opened.window="hide()"
    x-on:open-modal.window="hide()"
    x-on:blur.window="hide()"
    x-on:scroll.window.capture="if (open) place()"
    x-on:resize.window="if (open) place()"
    @if ($passive)
        x-on:focusin.window="if ($event.target === $el.closest('button') && $event.target.matches(':focus-visible')) show()"
        x-on:focusout.window="if ($event.target === $el.closest('button')) hide()"
    @else
        x-on:focusin="if ($event.target.matches(':focus-visible')) show()"
        x-on:focusout="hide()"
    @endif
>
    @if ($passive)
        <span
            class="admin-help__trigger"
            x-ref="trigger"
            aria-hidden="true"
            x-on:pointerdown="hide()"
        >
    @else
        <button
            x-ref="trigger"
            type="button"
            class="admin-help__trigger"
            aria-label="{{ $label }}"
            x-bind:aria-describedby="$id('admin-help')"
            x-on:pointerdown="hide()"
            x-on:click.stop.prevent
        >
    @endif
        <span
            class="admin-help__anchor"
            x-ref="anchor"
            aria-hidden="true"
            x-on:pointerenter="if ($event.pointerType !== 'touch') scheduleOpen()"
            x-on:pointerleave="scheduleClose()"
        >
            <svg viewBox="0 0 20 20" aria-hidden="true">
                <path d="M7.5 16h5M8.5 18.5h3M7 12.5a6 6 0 1 1 6 0c-.7.4-1 1-1 1.5H8c0-.5-.3-1.1-1-1.5Z" />
            </svg>
        </span>
    @if ($passive)
        </span>
    @else
        </button>
    @endif
    <span
        @if ($tooltipId !== null)
            id="{{ $tooltipId }}"
        @else
            x-bind:id="$id('admin-help')"
        @endif
        x-ref="panel"
        class="admin-help__popover"
        role="tooltip"
        popover="manual"
        wire:ignore.self
        x-on:pointerenter="cancelTimer()"
        x-on:pointerleave="scheduleClose()"
        x-on:click.stop.prevent
    >{{ $text }}</span>
</span>
