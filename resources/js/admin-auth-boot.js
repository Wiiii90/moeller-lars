// Present the native request immediately and retain real lifecycle markers.
// Never delay navigation, fetch additional data, store credentials or estimate
// percentages of unknown server work. The native redirect remains authoritative.
export const BOOT_PHASES = Object.freeze({ authenticated: 1, received: 2, initialized: 3, ready: 4 });

export function isAdminDestination(value, currentUrl) {
    if (typeof value !== 'string' || value.trim() === '') return false;
    try {
        const base = new URL(currentUrl);
        const url = new URL(value, base);
        const path = url.pathname.replace(/\/+$/, '');
        return url.origin === base.origin
            && (path === '/admin' || path.startsWith('/admin/'))
            && path !== '/admin/login'
            && !path.startsWith('/admin/password-reset');
    } catch {
        return false;
    }
}

export function isLoginRequest(request) {
    return Array.from(request?.messages ?? []).some(message =>
        message.component?.el?.closest?.('.fi-simple-layout')
        && Array.from(message.actions ?? []).some(action => action.name === 'authenticate')
    );
}

// Livewire invokes request finish before asynchronous message effects. The
// response must preserve the overlay if a real protected redirect is pending.
export function hasAdminRedirect(json, currentUrl) {
    return Array.isArray(json?.components) && json.components.some(component =>
        isAdminDestination(component?.effects?.redirect, currentUrl)
    );
}

export function installBootPresentation({ prepareArrival = async () => {} } = {}) {
    let active = null;
    let watchdog = null;
    let blocked = [];
    let registered = false;

    function reset() {
        clearTimeout(watchdog);
        watchdog = null;
        if (active) {
            active.hidden = true;
            active.dataset.phase = '0';
            active.removeAttribute('data-arrival');
            active.removeAttribute('data-boot-owned');
        }
        active = null;
        for (const element of blocked) {
            element.inert = false;
            element.removeAttribute('data-admin-boot-blocked');
        }
        blocked = [];
    }

    function show(phase) {
        const overlay = document.querySelector('[data-admin-auth-boot]');
        if (!overlay) return false;

        if (active !== overlay) {
            reset();
            active = overlay;
            overlay.setAttribute('data-boot-owned', '');
            overlay.hidden = false;
            for (const element of document.querySelectorAll('.fi-simple-layout, .fi-layout')) {
                if (!element.inert && !element.contains(overlay)) {
                    element.inert = true;
                    element.setAttribute('data-admin-boot-blocked', '');
                    blocked.push(element);
                }
            }
            // Failure escape only, not a minimum display time or simulated progress.
            watchdog = setTimeout(reset, 20000);
        }

        if (phase === 'pending' ? overlay.dataset.phase !== '0' : Number(overlay.dataset.phase) >= phase) return true;
        const labels = overlay.querySelector('[data-boot-labels]')?.content.querySelectorAll('span');
        overlay.dataset.phase = String(phase);
        overlay.querySelector('[data-boot-status]').textContent = labels?.[phase === 'pending' ? 0 : phase]?.textContent ?? '';
        const progress = overlay.querySelector('[data-boot-progress]');
        // Time spent authenticating, rendering and initializing is unknown.
        // Show activity, not a fictional percentage or an equal-length step.
        if (phase === BOOT_PHASES.ready) progress.setAttribute('aria-valuenow', '100');
        else progress.removeAttribute('aria-valuenow');
        performance.mark('admin:boot:' + phase);
        return true;
    }

    // Filament's native main container starts transparent and is made visible
    // by Alpine. InitialRenderIsFinished alone is not a paint-ready contract.
    function waitForMainSurface(overlay) {
        return new Promise(resolve => {
            const check = () => {
                if (active !== overlay || !overlay.isConnected) return resolve(false);
                const main = document.querySelector('.fi-layout .fi-main-ctn');
                if (main) {
                    const style = getComputedStyle(main);
                    if (style.display !== 'none' && style.visibility === 'visible'
                        && Number(style.opacity) >= 1 && main.getClientRects().length > 0) {
                        return resolve(true);
                    }
                }
                requestAnimationFrame(check);
            };
            requestAnimationFrame(check);
        });
    }

    async function finishArrival() {
        const overlay = document.querySelector('[data-admin-auth-boot][data-arrival]');
        if (!overlay || active !== overlay || Number(overlay.dataset.phase) >= BOOT_PHASES.initialized) return;
        show(BOOT_PHASES.initialized);
        if (!await waitForMainSurface(overlay)) return;
        performance.mark('admin:boot:surface-ready');
        // Wait for the actual initial visual runtime, not an arbitrary number
        // of milliseconds or future background reporting requests.
        try {
            await prepareArrival();
            if (active !== overlay) return;
            performance.mark('admin:boot:visuals-ready');
        } catch (error) {
            // The server-rendered fallback remains usable if a local asset fails.
            console.error('Administration visual preparation failed.', error);
            performance.mark('admin:boot:degraded');
        }
        if (active !== overlay) return;
        requestAnimationFrame(() => {
            if (active !== overlay || !overlay.isConnected) return;
            show(BOOT_PHASES.ready);
            // Reveal the prepared interface in one rendering turn.
            reset();
        });
    }

    function arrival() {
        const overlay = document.querySelector('[data-admin-auth-boot][data-arrival]');
        if (!overlay) {
            reset();
            const staleOverlay = document.querySelector('[data-admin-auth-boot]');
            if (staleOverlay) {
                staleOverlay.hidden = true;
                staleOverlay.dataset.phase = '0';
            }
            return;
        }
        show(BOOT_PHASES.received);
        if (window.Livewire?.initialRenderIsFinished) {
            finishArrival();
        } else {
            // The deferred module may execute between the initialized event
            // and Livewire setting its initial-render flag. Observe the flag
            // only while this arrival is still active; the watchdog is bounded.
            const observeInitialized = () => {
                if (active !== overlay || Number(overlay.dataset.phase) >= BOOT_PHASES.initialized) return;
                if (window.Livewire?.initialRenderIsFinished) {
                    finishArrival();
                } else {
                    requestAnimationFrame(observeInitialized);
                }
            };
            requestAnimationFrame(observeInitialized);
        }
    }

    function register() {
        if (registered || !window.Livewire?.interceptRequest) return;
        registered = true;
        window.Livewire.interceptRequest(({ request, onSend, onCancel, onSuccess, onFinish, onRedirect }) => {
            if (!isLoginRequest(request)) return;
            let attemptOverlay = null;
            let redirectExpected = false;
            const releaseAttempt = () => {
                if (attemptOverlay && active === attemptOverlay) reset();
            };
            onSend(() => {
                if (show('pending')) attemptOverlay = active;
            });
            onSuccess(({ json }) => {
                redirectExpected = hasAdminRedirect(json, window.location.href);
                if (redirectExpected) show(BOOT_PHASES.authenticated);
            });
            onCancel(releaseAttempt);
            onFinish(() => {
                // Invalid credentials, validation, MFA challenges and network
                // failures restore the native form and its feedback.
                if (!redirectExpected) releaseAttempt();
            });
            onRedirect(({ url }) => {
                if (isAdminDestination(url, window.location.href)) {
                    redirectExpected = true;
                    show(BOOT_PHASES.authenticated);
                    // The native redirect is now beginning; this is a distinct
                    // status, not a fictional document-received milestone.
                    if (active) {
                        const path = new URL(url, window.location.href).pathname.replace(/\/+$/, '');
                        active.querySelector('[data-boot-status]').textContent =
                            path === '/admin' || path === '/admin/dashboard'
                                ? active.dataset.bootDashboardLabel
                                : active.dataset.bootAdministrationLabel;
                    }
                } else {
                    releaseAttempt();
                }
            });
        });
    }

    register();
    document.addEventListener('livewire:init', register, { once: true });
    document.addEventListener('livewire:initialized', finishArrival);
    document.addEventListener('livewire:navigated', () => {
        if (document.querySelector('[data-admin-auth-boot][data-arrival]')) {
            arrival();
            finishArrival();
        } else {
            arrival();
        }
    });
    window.addEventListener('pageshow', event => {
        if (event.persisted) reset();
    });
    // Browser history can restore a snapshot captured during the handoff.
    // Restore only the inert state and overlay owned by this presentation.
    for (const element of document.querySelectorAll('[data-admin-boot-blocked]')) {
        element.inert = false;
        element.removeAttribute('data-admin-boot-blocked');
    }
    arrival();
}
