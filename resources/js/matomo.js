// One app-owned tracking path. Only an eligible public document has the
// server-owned body marker; old SPA head nodes cannot enable tracking.
function trackingConfiguration() {
    return document.querySelector?.('body[data-matomo-tracking]') ?? null;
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
    const onClick = (event) => {
        trackPublicLink(event);
        const target = event.target.closest?.('[data-matomo-event-action]');
        if (!target) return;

        trackMatomoEvent(
            target.dataset.matomoEventCategory || 'Interaction',
            target.dataset.matomoEventAction,
            target.dataset.matomoEventName || null,
            null,
        );
    };
    root.addEventListener?.('click', onClick);

    root.querySelectorAll?.('[data-matomo-event-on-load]').forEach((target) => {
        trackMatomoEvent(
            target.dataset.matomoEventCategory || 'Interaction',
            target.dataset.matomoEventOnLoad,
            target.dataset.matomoEventName || null,
            null,
        );
    });

    const viewTargets = Array.from(root.querySelectorAll?.('[data-matomo-event-view]') ?? []);
    if (viewTargets.length === 0 || typeof IntersectionObserver !== 'function') {
        return () => root.removeEventListener?.('click', onClick);
    }

    const observer = new IntersectionObserver((entries) => {
        for (const entry of entries) {
            if (!entry.isIntersecting || entry.intersectionRatio < 0.25) continue;
            const target = entry.target;
            trackMatomoEvent(
                target.dataset.matomoEventCategory || 'Interaction',
                target.dataset.matomoEventView,
                target.dataset.matomoEventName || null,
                null,
            );
            observer.unobserve(target);
        }
    }, { threshold: [0.25] });

    viewTargets.forEach((target) => observer.observe(target));
    return () => {
        root.removeEventListener?.('click', onClick);
        observer.disconnect();
    };
}

function stopTracking() {
    disposeEvents?.();
    disposeEvents = null;
    if (active) push(window._paq, ['disableHeartBeatTimer']);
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
        queue.push(['trackPageView']);
        queue.push(['enableHeartBeatTimer', 15]);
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
