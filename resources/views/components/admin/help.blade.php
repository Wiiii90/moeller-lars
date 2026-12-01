@props([
    'label' => 'Help',
    'text' => '',
    'toolbar' => false,
])

@php
    // Repeated help text on the same page must still have unique ARIA targets.
    $tooltipId = 'admin-help-'.\Illuminate\Support\Str::uuid();
@endphp

<span
    @class(['admin-help', 'admin-help--toolbar' => $toolbar])
    x-data="{
        open: false,
        pinned: false,
        closeTimer: null,
        cancelClose() {
            if (this.closeTimer !== null) clearTimeout(this.closeTimer);
            this.closeTimer = null;
        },
        scheduleClose() {
            this.cancelClose();
            if (this.pinned || this.$el.contains(document.activeElement)) return;
            this.closeTimer = setTimeout(() => {
                if (! this.$refs.trigger?.matches(':hover') && ! this.$refs.panel?.matches(':hover')
                    && ! this.$el.contains(document.activeElement)) this.hide();
            }, 200);
        },
        show() {
            this.cancelClose();
            // A date picker has foreground focus. This Alpine expression is
            // inside a double-quoted HTML attribute, so its selector must not
            // contain unescaped double quotes (which corrupt the whole Admin DOM).
            if (document.querySelector('.admin-partial-date__popover[data-open]')) return;
            const panel = this.$refs.panel;
            if (! panel || panel.matches(':popover-open')) return;
            this.$dispatch('admin-help-opened', { id: panel.id });

            // Measure the native top-layer popover while invisible. Position
            // it synchronously before its first visible frame; a nextTick
            // placement flashes the initially unpositioned panel at 0,0.
            panel.style.visibility = 'hidden';
            panel.showPopover();
            this.open = true;
            this.place();
            panel.style.visibility = '';
        },
        hide() {
            this.cancelClose();
            this.pinned = false;
            this.open = false;
            const panel = this.$refs.panel;
            if (panel?.matches(':popover-open')) panel.hidePopover();
        },
        place() {
            if (! this.open || ! this.$refs.trigger || ! this.$refs.panel) return;
            const trigger = this.$refs.trigger.getBoundingClientRect();
            if (! trigger.width || ! trigger.height || trigger.bottom <= 0 || trigger.right <= 0
                || trigger.top >= window.innerHeight || trigger.left >= window.innerWidth) {
                this.hide();
                return;
            }
            // Native top-layer content is not clipped by the Stage. Close it
            // when the trigger has scrolled entirely out of any clipping ancestor.
            for (let ancestor = this.$el.parentElement; ancestor; ancestor = ancestor.parentElement) {
                const style = getComputedStyle(ancestor);
                const bounds = ancestor.getBoundingClientRect();
                const clipped = value => ['auto', 'scroll', 'hidden', 'clip'].includes(value);
                if ((clipped(style.overflowY) && (trigger.bottom <= bounds.top || trigger.top >= bounds.bottom))
                    || (clipped(style.overflowX) && (trigger.right <= bounds.left || trigger.left >= bounds.right))) {
                    this.hide();
                    return;
                }
            }
            const panel = this.$refs.panel;
            const width = panel.offsetWidth;
            const height = panel.offsetHeight;
            const margin = 12;
            const gap = 8;
            const below = window.innerHeight - trigger.bottom - margin;
            const above = trigger.top - margin;
            const upward = below < height + gap && above > below;
            const requestedTop = upward ? trigger.top - height - gap : trigger.bottom + gap;
            panel.style.top = Math.max(margin, Math.min(requestedTop, window.innerHeight - height - margin)) + 'px';
            panel.style.left = Math.max(margin, Math.min(trigger.right - width, window.innerWidth - width - margin)) + 'px';
        },
        destroy() {
            this.hide();
        }
    }"
    x-on:mouseenter="show()"
    x-on:mouseleave="scheduleClose()"
    x-on:focusin="show()"
    x-on:admin-help-opened.window="if ($event.detail.id !== $refs.panel.id) hide()"
    x-on:click.outside="hide()"
    x-on:focusout="if (! $el.contains($event.relatedTarget)) hide()"
    x-on:keydown.escape.window="hide()"
    x-on:admin-date-picker-opened.window="hide()"
    x-on:scroll.window.capture="if (open) place()"
    x-on:resize.window="if (open) place()"
>
    <button
        x-ref="trigger"
        type="button"
        class="admin-help__trigger"
        aria-label="{{ $label }}"
        aria-describedby="{{ $tooltipId }}"
        aria-controls="{{ $tooltipId }}"
        x-bind:aria-expanded="open.toString()"
        x-on:click.stop.prevent="show(); pinned = open"
    >
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M9 18h6M10 22h4M8.4 14.4A6 6 0 1 1 15.6 14.4C14.6 15.2 14 16 14 17h-4c0-1-.6-1.8-1.6-2.6Z" />
        </svg>
    </button>
    <span
        id="{{ $tooltipId }}"
        x-ref="panel"
        class="admin-help__popover"
        role="tooltip"
        tabindex="0"
        popover="manual"
        x-on:mouseenter="cancelClose()"
        x-on:mouseleave="scheduleClose()"
        x-on:click.stop.prevent
    >{{ $text }}</span>
</span>
