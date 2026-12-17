// Public navigation remains real server-rendered Blade routes. Delegate
// links that lack an initial wire:navigate attribute to Livewire's own API,
// rather than adding Alpine directives after Alpine has initialized them.
const OUTSIDE_PUBLIC_SITE = /^\/(?:admin|api|pulse|livewire|logout|media|storage|vendor|site-assets)(?:\/|$)/;
const OUTSIDE_PUBLIC_PREVIEW = /^\/preview\/(?:media|admin|logout)(?:\/|$)/;

const PREVIEW_DOCUMENT = /^\/preview(?:\/|$)/;

function publicDocumentDestination(href, currentHref, target = '', isDownload = false) {
    if (isDownload || (target !== '' && target !== '_self')) return null;

    let destination;
    let current;
    try {
        current = new URL(currentHref);
        destination = new URL(href, current);
    } catch {
        return null;
    }

    if (!['http:', 'https:'].includes(destination.protocol)
        || destination.origin !== current.origin
        || OUTSIDE_PUBLIC_SITE.test(destination.pathname)
        || OUTSIDE_PUBLIC_PREVIEW.test(destination.pathname)
        || /\.(?:pdf|xml|txt|jpe?g|png|webp|mp4|webm|svg|zip)$/i.test(destination.pathname)) return null;

    return { destination, current };
}

// A fragment is a valid Preview destination even though it needs no SPA swap.
export function isProtectedPreviewDestination(href, currentHref, target = '', isDownload = false) {
    const resolved = publicDocumentDestination(href, currentHref, target, isDownload);
    return resolved !== null && PREVIEW_DOCUMENT.test(resolved.destination.pathname);
}

export function isPublicSpaDestination(href, currentHref, target = '', isDownload = false) {
    const resolved = publicDocumentDestination(href, currentHref, target, isDownload);
    if (!resolved) return false;
    const { destination, current } = resolved;

    // Preserve native intra-page anchor scrolling.
    return !(destination.pathname === current.pathname
        && destination.search === current.search && destination.hash);
}

export function initializePublicSpaLinks(root = document) {
    const embeddedPreview = Boolean(window.parent && window.parent !== window
        && PREVIEW_DOCUMENT.test(new URL(window.location.href).pathname));
    const allowedPreviewLink = link => isProtectedPreviewDestination(
        link.getAttribute('href'), window.location.href, link.getAttribute('target') || '',
        link.hasAttribute('download'),
    );

    if (embeddedPreview) {
        // Guard native links before wire:navigate or the browser can consume them.
        // A primary Viewer activation is an interaction, not a document link;
        // its existing body-level owner must be allowed to consume the click.
        const guardLink = (event) => {
            const link = event.target.closest?.('a[href], area[href]');
            if (!link) return;
            const primary = event.type === 'click' && event.button === 0
                && !event.ctrlKey && !event.metaKey && !event.altKey && !event.shiftKey;
            if (primary && (allowedPreviewLink(link)
                || (link instanceof HTMLAnchorElement && link.matches('[data-artwork-viewer-trigger]')
                    && !link.hasAttribute('wire:navigate')))) return;
            event.preventDefault();
            event.stopImmediatePropagation();
        };
        root.addEventListener('click', guardLink, true);
        root.addEventListener('auxclick', guardLink, true);
        root.addEventListener('livewire:navigate', (event) => {
            if (!isProtectedPreviewDestination(event.detail.url, window.location.href)) event.preventDefault();
        }, true);
    }

    root.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.ctrlKey
            || event.metaKey || event.altKey || event.shiftKey) return;

        const link = event.target.closest?.('a[href]');
        // If a Viewer activation was not consumed, do not follow its media URL.
        if (embeddedPreview && link && !allowedPreviewLink(link)) {
            event.preventDefault();
            return;
        }
        if (!(link instanceof HTMLAnchorElement)
            || link.hasAttribute('wire:navigate')
            || link.hasAttribute('data-public-full-load')
            || link.hasAttribute('download')
            || link.relList.contains('external')
            || !isPublicSpaDestination(link.getAttribute('href'), window.location.href, link.target)) return;

        const navigate = window.Livewire?.navigate;
        if (typeof navigate !== 'function') return; // Native link fallback
        event.preventDefault();
        navigate(link.href);
    });
}

export function applyPublicLayoutFromMeta() {
    const config = document.querySelector('meta[data-public-layout]');
    if (!config) return;
    // Exactly one current frame variant after Livewire navigation. The
    // rendering owner remains server-side; this merely replays meta state.
    const frameStyles = ['plain', 'backing'];
    const frameStyle = frameStyles.includes(config.dataset.publicLayoutFrameStyle)
        ? config.dataset.publicLayoutFrameStyle : 'plain';
    for (const candidate of frameStyles) {
        document.body.classList.toggle('public-site--frame-' + candidate, candidate === frameStyle);
    }
    const scrollbarVariants = ['native', 'extra-thin', 'thin', 'normal', 'medium-wide', 'wide'];
    const scrollbarVariant = scrollbarVariants.includes(config.dataset.publicLayoutScrollbarVariant)
        ? config.dataset.publicLayoutScrollbarVariant : 'native';
    for (const candidate of scrollbarVariants) {
        document.body.classList.toggle('public-site--scrollbar-' + candidate, candidate === scrollbarVariant);
    }
    document.body.classList.toggle('public-site--scrollbar-arrows', scrollbarVariant !== 'native' && config.dataset.publicLayoutScrollbarArrows === '1');
    // Livewire history can restore a cached header with the preceding page's
    // sheet edge. Reconcile it with the destination's server-owned mode.
    const dividerModes = ['fine', 'menu', 'full', 'separate', 'full_gap'];
    const header = document.querySelector('.site-header');
    header?.classList.toggle('site-header--artwork-wide-menu', config.dataset.publicLayoutArtworkWideMenu === '1');
    const dividerMode = config.dataset.publicLayoutDividerMode;
    if (header && dividerModes.includes(dividerMode)) {
        const edge = header.querySelector?.('.public-sheet-edge');
        if (edge) edge.dataset.sheetEdge = dividerMode;
    }
    // Update the nonce-authorized rule itself. Element.style becomes a style
    // attribute in Livewire's HTML snapshots and CSP rejects it on restore.
    const sheet = [...document.querySelectorAll('style[data-public-layout-style]')].at(-1)?.sheet;
    const rule = [...(sheet?.cssRules ?? [])].find((entry) => entry.selectorText === ':root');
    if (!rule) return;

    const declarations = {
        '--public-page': config.dataset.publicLayoutBackground || '#777',
        '--public-menu-background': config.dataset.publicLayoutMenuBackground,
        '--public-content-background': config.dataset.publicLayoutContentBackground,
        '--public-title-paint': config.dataset.publicLayoutTitleGradient,
        '--public-scrollbar-width': config.dataset.publicLayoutScrollbarWidth,
        '--public-scrollbar-color': config.dataset.publicLayoutScrollbarColor,
        '--public-scrollbar-thumb': config.dataset.publicLayoutScrollbarThumb,
        '--public-scrollbar-track': config.dataset.publicLayoutScrollbarTrack,
        '--public-shell-max': config.dataset.publicLayoutShell,
        '--public-art-max': config.dataset.publicLayoutArt,
        '--public-content-padding': config.dataset.publicLayoutPadding,
        '--public-content-padding-ratio': config.dataset.publicLayoutPaddingRatio,
        '--public-title-size': config.dataset.publicLayoutTitleSize,
        '--public-title-min-size': config.dataset.publicLayoutTitleMinSize,
    };
    for (const [name, value] of Object.entries(declarations)) {
        if (value) rule.style.setProperty(name, value);
        else rule.style.removeProperty(name);
    }
    if (config.dataset.publicLayoutDividerColor) {
        rule.style.setProperty('--public-separator-color', config.dataset.publicLayoutDividerColor);
    } else {
        rule.style.removeProperty('--public-separator-color');
    }
    // SPA document swaps must replay the currently rendered divider paint.
    if (config.dataset.publicLayoutDividerGradient) {
        rule.style.setProperty('--public-separator-gradient', config.dataset.publicLayoutDividerGradient);
        rule.style.setProperty('--public-separator-paint', config.dataset.publicLayoutDividerGradient);
    } else {
        rule.style.removeProperty('--public-separator-gradient');
        rule.style.removeProperty('--public-separator-paint');
    }
    if (config.dataset.publicLayoutTitleColor) {
        rule.style.setProperty('--public-title-color', config.dataset.publicLayoutTitleColor);
    } else {
        rule.style.removeProperty('--public-title-color');
    }
}
