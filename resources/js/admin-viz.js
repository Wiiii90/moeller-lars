import { queueTableSelection } from './admin-constant-selection.js';
window.queueTableSelection = queueTableSelection;
import './admin-notifications.js';
import { installBootPresentation } from './admin-auth-boot.js';
import { adminMediaUploader, adminMediaUploadField } from './admin-media-upload.js';
window.adminMediaUploader = adminMediaUploader;
window.adminMediaUploadField = adminMediaUploadField;
import { adminRememberedPresentation } from './admin-remembered-presentation.js';
window.adminRememberedPresentation = adminRememberedPresentation;
import './admin-action-titles.js';
import { adminScrollToTop } from './admin-scroll-to-top.js';
import { adminSidebarRecovery } from './admin-sidebar-recovery.js';
window.adminScrollToTop = adminScrollToTop;
window.adminSidebarRecovery = adminSidebarRecovery;
import './admin-dialog-geometry.js';
import { adminDialogDraft } from './admin-dialog-draft.js';
window.adminDialogDraft = adminDialogDraft;
import './admin-partial-date.js';
import './admin-stage-popover.js';
import { adminLivePreview } from './admin-live-preview.js';
window.adminLivePreview = adminLivePreview;
import { adminGalleryHeroStage } from './gallery-hero-stage.js';
window.adminGalleryHeroStage = adminGalleryHeroStage;

let storageRuntimePromise = null;
let storageRuntime = null;
let refreshFrame = null;
let refreshInFlight = null;
let preparingArrival = false;
let livewireHookRegistered = false;


function hasStorageVisualization() {
    return document.querySelector('[data-admin-viz="storage-capacity"]') !== null;
}

function ensureStorageRuntime() {
    storageRuntimePromise ??= import('./admin-storage-viz.js').then(runtime => {
        storageRuntime = runtime;
        return runtime;
    }).catch(error => {
        storageRuntimePromise = null;
        throw error;
    });

    return storageRuntimePromise;
}

// One owner for the initial chart and subsequent content changes. The login
// handoff can await this same work instead of racing a separately queued mount.
function refreshVisualizations() {
    if (refreshFrame !== null) {
        window.cancelAnimationFrame(refreshFrame);
        refreshFrame = null;
    }
    if (refreshInFlight) return refreshInFlight;
    if (! hasStorageVisualization()) {
        storageRuntime?.disposeStorageVisualizations();
        return Promise.resolve();
    }
    refreshInFlight = (async () => {
        const runtime = storageRuntime ?? await ensureStorageRuntime();
        runtime.refreshStorageVisualizations();
    })().finally(() => { refreshInFlight = null; });
    return refreshInFlight;
}

function scheduleStorageRefresh() {
    if (preparingArrival || refreshFrame !== null || (! hasStorageVisualization() && storageRuntime === null)) return;
    refreshFrame = window.requestAnimationFrame(() => {
        refreshFrame = null;
        refreshVisualizations().catch(error => console.error('Storage visualization unavailable.', error));
    });
}

async function prepareArrival() {
    // All dashboard data already comes in the document. Only the local
    // visual runtime and the fonts actually used by it need to settle.
    preparingArrival = true;
    if (refreshFrame !== null) {
        window.cancelAnimationFrame(refreshFrame);
        refreshFrame = null;
    }
    try {
        // Fonts can affect the final chart dimensions. Let them settle first;
        // the chart module has already been requested in parallel.
        await document.fonts?.ready;
        if (refreshInFlight) await refreshInFlight;
        await refreshVisualizations();
    } finally {
        preparingArrival = false;
    }
}

function destinationNeedsStorageRuntime(value) {
    if (! value) return false;

    try {
        const url = value instanceof URL ? value : new URL(String(value), window.location.href);
        const path = url.pathname.replace(/\/+$/, '') || '/';

        return path === '/admin' || path === '/admin/storage' || path.startsWith('/admin/storage/');
    } catch {
        return false;
    }
}

function prewarmStorageRuntime(event) {
    if (destinationNeedsStorageRuntime(event.detail?.url)) {
        ensureStorageRuntime().catch(error => console.error('Storage visualization unavailable.', error));
    }
}

function registerLivewireHook() {
    if (livewireHookRegistered || ! window.Livewire?.hook) return;

    livewireHookRegistered = true;
    window.Livewire.hook('morphed', scheduleStorageRefresh);
    window.Livewire.hook('island.morphed', scheduleStorageRefresh);
}

if (hasStorageVisualization()) {
    ensureStorageRuntime().catch(error => console.error('Storage visualization unavailable.', error));
}

installBootPresentation({ prepareArrival });
scheduleStorageRefresh();
registerLivewireHook();
document.addEventListener('livewire:init', registerLivewireHook, { once: true });
document.addEventListener('livewire:navigate', prewarmStorageRuntime);
document.addEventListener('livewire:navigated', scheduleStorageRefresh);

// Filament remains the sole owner of the theme preference and root dark
// class. React in the mutation microtask, before the next browser paint,
// not a later animation frame or a new request.
const themeRoot = document.documentElement;
let themeIsDark = themeRoot.classList.contains('dark');
let themeRevision = 0;
let requestedTheme = null;
window.addEventListener('theme-changed', event => {
    const mode = event.detail;
    if (! ['light', 'dark', 'system'].includes(mode)) return;
    const dark = mode === 'dark' || (mode === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
    if (dark === themeIsDark) {
        requestedTheme = null;
        return;
    }
    requestedTheme = { dark, at: performance.now() };
}, { capture: true });
new MutationObserver(() => {
    const isDark = themeRoot.classList.contains('dark');
    if (isDark === themeIsDark) return;
    themeIsDark = isDark;
    const revision = ++themeRevision;
    themeRoot.setAttribute('data-admin-theme-switching', '');
    const requestedAt = requestedTheme?.dark === isDark ? requestedTheme.at : performance.now();
    requestedTheme = null;
    performance.mark('admin:theme:start', { startTime: requestedAt });

    try {
        // Only mounted canvas charts need imperative recoloring. Ordinary
        // controls and SVGs already follow CSS custom properties.
        storageRuntime?.refreshStorageTheme();
    } catch (error) {
        console.error('Storage theme update failed.', error);
    } finally {
        // Retain transition suppression through the first new-theme paint.
        // No animation or hover effect is disabled during normal use.
        requestAnimationFrame(() => {
            if (revision !== themeRevision) return;
            requestAnimationFrame(() => {
                if (revision !== themeRevision) return;
                themeRoot.removeAttribute('data-admin-theme-switching');
                performance.mark('admin:theme:settled');
                performance.measure('admin:theme:switch', 'admin:theme:start', 'admin:theme:settled');
            });
        });
    }
}).observe(themeRoot, {
    attributes: true,
    attributeFilter: ['class'],
});
