// One app-owned tracking path. Only an eligible public document has the
// server-owned body marker; old SPA head nodes cannot enable tracking.
function trackingConfiguration() {
    const allowed = String(document.cookie ?? '').split(';').some(
        value => value.trim() === 'ml_analytics_consent=v1-allow',
    );
    return allowed ? document.querySelector?.('body[data-matomo-tracking]') ?? null : null;
}

let trackingIdentity = null;
let active = false;
let previousPageUrl = null;
let disposeEvents = null;

function trackingQueue() {
    if (!active || !trackingConfiguration()) return null;
    return window._paq = window._paq || [];
}

function push(queue, payload) {
    try {
        queue?.push(payload);
        return Boolean(queue);
    } catch {
        // Optional analytics must not break navigation or other page actions.
        return false;
    }
}

export function publicTrackingUrl(value, currentOrigin, originOnly = false) {
    try {
        const url = new URL(value);
        if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password) return null;
        return originOnly || url.origin !== currentOrigin ? url.origin : url.origin + url.pathname;
    } catch {
        return null;
    }
}

// Matomo's custom request processor is the final collection boundary, not
// merely a display-label sanitizer. Do not send query/fragment values or
// campaign/search terms from a visitor's current URL or referrer.
export function minimizeTrackingRequest(request, origin) {
    const params = new URLSearchParams(request);
    for (const key of ['url', 'urlref', 'link', 'download']) {
        if (!params.has(key)) continue;
        const safe = publicTrackingUrl(params.get(key), origin, key === 'urlref');
        if (safe) params.set(key, safe);
        else params.delete(key);
    }
    for (const key of [...params.keys()]) {
        if (/^(?:utm_|mtm_|pk_|piwik_|matomo_|campaign|search(?:_|$)|_rcn$|_rck$)/i.test(key)) {
            params.delete(key);
        }
    }
    return params.toString();
}

function trackPublicLink(event) {
    const link = event.target.closest?.('a[href]');
    if (!link) return;
    let destination;
    try {
        destination = new URL(link.href, window.location.href);
    } catch {
        return;
    }
    const origin = window.location.origin;
    const external = destination.origin !== origin;
    if (!external && /^\/(?:admin|preview|api|pulse|livewire|storage)(?:\/|$)/.test(destination.pathname)) return;
    const download = link.hasAttribute('download')
        || /\.(?:pdf|zip|jpe?g|png|webp|svg|mp4|webm|txt|docx?|xlsx?)$/i.test(destination.pathname);
    if (!external && !download) return;
    const safe = publicTrackingUrl(destination.href, origin);
    if (safe) push(trackingQueue(), ['trackLink', safe, download ? 'download' : 'link']);
}

export function trackMatomoEvent(category, action, name = null, value = null) {
    const queue = trackingQueue();
    if (!queue || !category || !action) return false;

    const payload = ['trackEvent', category, action];
    if (name !== null && name !== '') payload.push(name);
    if (value !== null && Number.isFinite(Number(value))) {
        if (payload.length === 3) payload.push('');
        payload.push(Number(value));
    }
    return push(queue, payload);
}

function initializeDeclarativeEvents(root = document) {
    const send = (target, action) => trackMatomoEvent(
        target.dataset.matomoEventCategory || 'Interaction',
        action,
        target.dataset.matomoEventName || null,
    );
    const onClick = (event) => {
        trackPublicLink(event);
        const target = event.target.closest?.('[data-matomo-event-action]');
        if (target) send(target, target.dataset.matomoEventAction);
    };
    const onToggle = (event) => {
        const target = event.target;
        if (target.open && target.dataset?.matomoEventOpen) send(target, target.dataset.matomoEventOpen);
    };
    root.addEventListener?.('click', onClick);
    root.addEventListener?.('toggle', onToggle, true);
    root.querySelectorAll?.('[data-matomo-event-on-load]').forEach((target) => send(target, target.dataset.matomoEventOnLoad));

    // One observer for all public content. Artwork exposure is time in the
    // visible viewport after media readiness, not proof of human attention.
    const media = new Map();
    const seen = new WeakSet();
    const now = () => window.performance?.now?.() ?? Date.now();
    const viewer = root.querySelector?.('[data-artwork-viewer]');
    const eligible = () => Boolean(trackingConfiguration()) && document.visibilityState !== 'hidden' && !viewer?.open;
    const ready = (target) => target.tagName === 'IMG' ? target.complete && target.naturalWidth > 0
        : target.tagName === 'VIDEO' && target.readyState >= 2;
    const sync = (target, entry, time = now()) => {
        if (entry.visible && eligible() && ready(target)) {
            if (!seen.has(target)) {
                if (trackMatomoEvent('Artwork', 'artwork_impression', target.dataset.matomoArtworkVisibility)) seen.add(target);
            }
            if (entry.started === null) entry.started = time;
        } else if (entry.started !== null) {
            entry.elapsed += Math.max(0, time - entry.started);
            entry.started = null;
        }
    };
    const flush = (target, entry) => {
        if (entry.started !== null) {
            entry.elapsed += Math.max(0, now() - entry.started);
            entry.started = null;
        }
        if (entry.elapsed >= 3000) {
            trackMatomoEvent('Artwork', 'artwork_visible_time', target.dataset.matomoArtworkVisibility, Math.round(entry.elapsed / 1000));
            entry.elapsed = 0;
        }
    };
    const syncAll = () => {
        const time = now();
        for (const [target, entry] of media) sync(target, entry, time);
    };
    const flushAll = () => { for (const [target, entry] of media) flush(target, entry); };
    const observer = typeof IntersectionObserver === 'function' ? new IntersectionObserver((entries) => {
        for (const entry of entries) {
            const target = entry.target;
            const visible = entry.isIntersecting && entry.intersectionRatio >= 0.25;
            if (target.dataset.matomoArtworkVisibility) {
                const state = media.get(target) ?? { visible: false, started: null, elapsed: 0 };
                state.visible = visible;
                sync(target, state);
                if (visible) media.set(target, state);
                else {
                    flush(target, state);
                    media.delete(target);
                }
            } else if (visible && document.visibilityState !== 'hidden' && send(target, target.dataset.matomoEventView)) {
                observer.unobserve(target);
            }
        }
    }, { threshold: [0.25] }) : null;
    const selector = '[data-matomo-event-view], [data-matomo-artwork-visibility]';
    const observe = (target) => observer?.observe(target);
    root.querySelectorAll?.(selector).forEach(observe);
    const onAppended = (event) => {
        for (const target of event.detail?.elements ?? []) {
            if (target.matches?.(selector)) observe(target);
            target.querySelectorAll?.(selector).forEach(observe);
        }
    };
    const onMediaReady = (event) => {
        const entry = media.get(event.target);
        if (entry) sync(event.target, entry);
    };
    root.addEventListener?.('gallery:items-appended', onAppended);
    root.addEventListener?.('load', onMediaReady, true);
    root.addEventListener?.('loadeddata', onMediaReady, true);
    document.addEventListener?.('visibilitychange', syncAll);
    viewer?.addEventListener('toggle', syncAll);
    viewer?.addEventListener('close', syncAll);
    window.addEventListener?.('pagehide', flushAll);
    window.addEventListener?.('pageshow', syncAll);

    return () => {
        flushAll();
        observer?.disconnect();
        media.clear();
        root.removeEventListener?.('click', onClick);
        root.removeEventListener?.('toggle', onToggle, true);
        root.removeEventListener?.('gallery:items-appended', onAppended);
        root.removeEventListener?.('load', onMediaReady, true);
        root.removeEventListener?.('loadeddata', onMediaReady, true);
        document.removeEventListener?.('visibilitychange', syncAll);
        viewer?.removeEventListener('toggle', syncAll);
        viewer?.removeEventListener('close', syncAll);
        window.removeEventListener?.('pagehide', flushAll);
        window.removeEventListener?.('pageshow', syncAll);
    };
}

function stopTracking() {
    disposeEvents?.();
    disposeEvents = null;
    active = false;
}

export function initializeMatomoTracking(root = document) {
    stopTracking();
    const configuration = trackingConfiguration();
    if (!configuration) {
        previousPageUrl = null;
        return;
    }

    try {
        const baseUrl = new URL(configuration.dataset.matomoBaseUrl);
        const siteId = configuration.dataset.matomoSiteId;
        if (baseUrl.protocol !== 'https:' || baseUrl.username || baseUrl.password
            || baseUrl.search || baseUrl.hash || !/^[1-9]\d*$/.test(siteId ?? '')) return;
        const normalizedBaseUrl = baseUrl.href.replace(/\/$/, '') + '/';
        const identity = normalizedBaseUrl + ':' + siteId;
        const pageUrl = publicTrackingUrl(window.location.href, window.location.origin);
        if (!pageUrl) return;

        // A changed endpoint/site must acquire its own full document/CSP.
        // Never start a second tracker inside a retained SPA document.
        if (trackingIdentity !== null && trackingIdentity !== identity) return;
        const queue = window._paq = window._paq || [];
        const first = trackingIdentity === null;
        if (first) {
            queue.push(['setTrackerUrl', normalizedBaseUrl + 'matomo.php']);
            queue.push(['setSiteId', siteId]);
            queue.push(['disableCookies']);
            queue.push(['disableBrowserFeatureDetection']);
            queue.push(['setDoNotTrack', true]);
            queue.push(['disableCampaignParameters']);
            queue.push(['setCustomRequestProcessing', request => minimizeTrackingRequest(request, window.location.origin)]);
            trackingIdentity = identity;
        }

        queue.push(['setCustomUrl', pageUrl]);
        queue.push(['setReferrerUrl', previousPageUrl ?? publicTrackingUrl(document.referrer, window.location.origin, true) ?? '']);
        queue.push(['setDocumentTitle', document.title]);
        // Page traffic is imported from access logs into another site.
        // This tracker submits semantic events and explicit link actions only.
        active = true;
        previousPageUrl = pageUrl;
        if (first) {
            const script = document.createElement('script');
            script.async = true;
            script.referrerPolicy = 'no-referrer';
            script.src = normalizedBaseUrl + 'matomo.js';
            script.addEventListener('error', stopTracking, { once: true });
            document.head.appendChild(script);
        }
        // Do not install Matomo's automatic raw-URL link tracking in
        // parallel. The existing delegation records only minimized links.
        disposeEvents = initializeDeclarativeEvents(root);
        return stopTracking;
    } catch {
        stopTracking();
    }
}
