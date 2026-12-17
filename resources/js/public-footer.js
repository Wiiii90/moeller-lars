function positionContactPopover(panel, trigger) {
    const viewport = window.visualViewport;
    const left = viewport?.offsetLeft ?? 0;
    const width = viewport?.width ?? document.documentElement.clientWidth;
    const height = viewport?.height ?? document.documentElement.clientHeight;
    const anchor = trigger.getBoundingClientRect();
    const contentRail = trigger.closest('.site-footer__colophon').getBoundingClientRect();
    const x = window.scrollX;
    const anchorTop = window.scrollY + anchor.top;

    // The top-layer box is positioned in document coordinates, not fixed to
    // the visual viewport. The trigger and its panel scroll together natively.
    panel.style.setProperty('--contact-popup-screen-start', (x + left) + 'px');
    panel.style.setProperty('--contact-popup-screen-end', (x + left + width) + 'px');
    panel.style.setProperty('--contact-popup-screen-height', height + 'px');
    panel.style.setProperty('--contact-popup-rail-start', (x + contentRail.left) + 'px');
    panel.style.setProperty('--contact-popup-rail-end', (x + contentRail.right) + 'px');
    panel.style.setProperty('--contact-popup-pointer', (x + anchor.left + anchor.width / 2) + 'px');
    panel.style.setProperty('--contact-popup-anchor-top', anchorTop + 'px');
    panel.style.setProperty('--contact-popup-after-anchor', (document.documentElement.scrollHeight - anchorTop) + 'px');
}

function installContactPopover(panel, trigger) {
    const close = panel.querySelector('[data-footer-contact-close]');
    if (!close || typeof panel.showPopover !== 'function' || !('popoverTargetElement' in trigger)) return null;

    const initiallyOpen = !panel.hasAttribute('data-footer-contact-closed');
    const lifetime = new AbortController();
    const options = { signal: lifetime.signal };
    let tracking;

    function startTracking() {
        tracking = new AbortController();
        const listen = { passive: true, signal: tracking.signal };
        let frame = 0;
        const position = () => {
            if (frame) return;
            frame = requestAnimationFrame(() => {
                frame = 0;
                positionContactPopover(panel, trigger);
            });
        };
        window.addEventListener('resize', position, listen);
        window.visualViewport?.addEventListener('resize', position, listen);

        const observer = new ResizeObserver(position);
        observer.observe(trigger.parentElement);
        tracking.signal.addEventListener('abort', () => {
            cancelAnimationFrame(frame);
            observer.disconnect();
        }, { once: true });
    }

    panel.setAttribute('popover', 'auto');
    panel.setAttribute('role', 'dialog');
    panel.removeAttribute('data-footer-contact-closed');
    trigger.popoverTargetElement = panel;
    trigger.setAttribute('aria-haspopup', 'dialog');

    panel.addEventListener('beforetoggle', event => {
        if (event.newState === 'open') positionContactPopover(panel, trigger);
        trigger.setAttribute('aria-expanded', String(event.newState === 'open'));
    }, options);

    panel.addEventListener('toggle', event => {
        tracking?.abort();
        if (event.newState === 'open') {
            positionContactPopover(panel, trigger);
            startTracking();
        }
    }, options);

    close.addEventListener('click', () => {
        panel.hidePopover();
        trigger.focus({ preventScroll: true });
    }, options);

    if (initiallyOpen) {
        trigger.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        panel.showPopover({ source: trigger });
    }

    return () => {
        tracking?.abort();
        lifetime.abort();
    };
}

export function initializeFooterContact(root) {
    const trigger = root.querySelector('[data-footer-contact-toggle]');
    if (!trigger) return;

    const panel = root.querySelector('#footer-contact-form');
    if (!panel) return;

    trigger.hidden = false;
    if (panel.hasAttribute('data-footer-contact-popover')) {
        const dispose = installContactPopover(panel, trigger);
        if (dispose) return dispose;
    }

    const toggle = () => {
        const open = panel.hasAttribute('data-footer-contact-closed');
        panel.toggleAttribute('data-footer-contact-closed', !open);
        trigger.setAttribute('aria-expanded', String(open));

        if (open) panel.scrollIntoView({ block: 'nearest', inline: 'nearest' });
    };

    trigger.addEventListener('click', toggle);

    return () => trigger.removeEventListener('click', toggle);
}
