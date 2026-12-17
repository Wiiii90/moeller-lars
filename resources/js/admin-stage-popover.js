// Place a top-layer panel beside the complete reference, never over it.
export function positionStagePopover(panel, reference, { align = 'start', inset = 8, gap = 8 } = {}) {
    const belowTop = Math.max(inset, reference.bottom + gap);
    const aboveBottom = Math.min(window.innerHeight - inset, reference.top - gap);
    const below = Math.max(0, window.innerHeight - inset - belowTop);
    const above = Math.max(0, aboveBottom - inset);
    const naturalHeight = Math.max(panel.offsetHeight,
        panel.scrollHeight + panel.offsetHeight - panel.clientHeight);
    const placeBelow = below >= naturalHeight || (above < naturalHeight && below >= above);
    const available = Math.floor(placeBelow ? below : above);
    if (available <= 0) return false;

    panel.style.maxHeight = available + 'px';
    const { width, height } = panel.getBoundingClientRect();
    if (height <= 0 || height > available) return false;
    const left = align === 'end' ? reference.right - width : reference.left;
    panel.style.left = Math.max(inset, Math.min(left, window.innerWidth - width - inset)) + 'px';
    panel.style.top = (placeBelow ? belowTop : aboveBottom - height) + 'px';
    panel.setAttribute('data-positioned', '');
    return true;
}

function visibleColorReference(anchor) {
    if (!anchor?.isConnected || !anchor.getClientRects().length) return null;
    const reference = anchor.getBoundingClientRect();
    const scrollport = anchor.closest('.admin-visual-stage__field-scroll, .fi-modal-content');
    const bounds = scrollport?.getBoundingClientRect();
    if (reference.bottom <= Math.max(bounds?.top ?? 0, 0)
        || reference.top >= Math.min(bounds?.bottom ?? window.innerHeight, window.innerHeight)) return null;
    return reference;
}

// Filament's existing color component controls open/close, outside focus,
// escape restoration and commits by observing the panel's display state.
export function installColorPanel(panel) {
    let active = null;
    let input = null;
    let observer = null;

    const close = () => {
        if (!active) return;
        active.abort();
        active = null;
        observer?.disconnect();
        observer = null;
        input?.setAttribute('aria-expanded', 'false');
        input = null;
        panel.removeAttribute('data-positioned');
        panel.style.display = 'none';
        if (panel.matches(':popover-open')) panel.hidePopover();
        panel.style.removeProperty('max-height');
    };

    const reposition = () => {
        const reference = visibleColorReference(input);
        if (!reference || !positionStagePopover(panel, reference)) close();
    };

    panel.close = close;
    panel.open = anchor => {
        if (active || !visibleColorReference(anchor)) return;
        input = anchor;
        active = new AbortController();
        const options = { signal: active.signal };
        const field = anchor.closest('.admin-color-control');
        window.dispatchEvent(new CustomEvent('admin-stage-color-opened', { detail: { panel } }));
        panel.showPopover();
        panel.style.display = 'block';
        input.setAttribute('aria-expanded', 'true');
        reposition();
        if (!active) return;

        window.addEventListener('admin-stage-color-opened', event => {
            if (event.detail.panel !== panel) close();
        }, options);
        window.addEventListener('scroll', reposition, { ...options, capture: true });
        window.addEventListener('resize', reposition, options);
        window.addEventListener('pointerdown', event => {
            if (!event.composedPath().includes(field)) close();
        }, { ...options, capture: true });
        window.addEventListener('keydown', event => {
            if (event.key !== 'Escape') return;
            event.preventDefault();
            event.stopImmediatePropagation();
            panel.dispatchEvent(new CustomEvent('dropdown-escape', { bubbles: true, cancelable: true }));
            close();
        }, { ...options, capture: true });

        if (typeof ResizeObserver === 'function') {
            observer = new ResizeObserver(reposition);
            observer.observe(anchor);
        }
    };
    panel.toggle = anchor => active ? close() : panel.open(anchor);
}

window.adminStagePopover = { position: positionStagePopover, installColorPanel };
