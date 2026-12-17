// The single playback policy is shared by inline media and the full-size
// Viewer. Visibility is geometric, not download progress. play() itself
// waits for the browser to provide playable data; never poll or force a
// muted fallback when an audible start is rejected by browser policy.
export function shouldPlayPublicVideo(intersecting, pageVisible, slideVisible, reducedMotion = false, autoplay = true) {
    return autoplay && intersecting && pageVisible && slideVisible && !reducedMotion;
}

export function videoPlaybackPolicy(element) {
    const enabled = key => element?.closest('['+key+']')?.getAttribute(key) !== '0';
    return {
        autoplay: enabled('data-video-autoplay'),
        sound: enabled('data-video-sound') && !element?.closest('video[aria-hidden="true"]'),
    };
}

export function configureNativeVideoControls(container) {
    for (const video of container.querySelectorAll('video[controls]')) {
        video.controlsList?.add('nodownload');
    }
}

export function createPublicVideoPlayback(video) {
    const lifetime = new AbortController();
    const options = { signal: lifetime.signal };
    const authored = { controls: video.controls, autoplay: video.autoplay, loop: video.loop, playsInline: video.playsInline, muted: video.muted };
    let policy = { autoplay: true, sound: true };
    let active = false;
    let automaticAllowed = false;
    let manualPause = false;
    let controllerPause = false;
    let attempted = false;
    let automaticRequest = false;
    let automaticPlaying = false;
    let generation = 0;
    const fallback = () => {
        if (video.getAttribute('aria-hidden') === 'true') return;
        // An unavailable automatic start must never leave the media
        // inaccessible. Use the existing native player, not a second UI.
        video.controls = true;
        video.controlsList?.add('nodownload');
    };
    const pause = () => {
        if (video.paused) return;
        controllerPause = true;
        video.pause();
    };
    const reset = (nextPolicy = policy) => {
        generation++;
        active = false;
        automaticAllowed = false;
        manualPause = false;
        attempted = false;
        automaticRequest = false;
        automaticPlaying = false;
        pause();
        policy = nextPolicy;
        video.controls = authored.controls;
        video.autoplay = false;
        video.loop = true;
        video.playsInline = true;
        video.muted = !policy.sound;
        if (policy.sound || !policy.autoplay) fallback();
    };
    const synchronize = (visible, reducedMotion = false) => {
        const eligible = shouldPlayPublicVideo(visible, true, true, reducedMotion, policy.autoplay);
        if (!visible) {
            if (active) generation++;
            automaticRequest = false;
            automaticPlaying = false;
            active = false;
            automaticAllowed = false;
            attempted = false;
            pause();
            return;
        }
        active = true;
        if (!eligible) {
            if (automaticAllowed) generation++;
            automaticAllowed = false;
            attempted = false;
            // A changed system preference stops automatic motion, not an
            // explicit visitor request to play a visible video.
            if (automaticPlaying || automaticRequest) pause();
            automaticRequest = false;
            automaticPlaying = false;
            fallback();
            return;
        }
        if (!automaticAllowed) attempted = false;
        automaticAllowed = true;
        if (manualPause || attempted || !video.paused) return;
        attempted = true;
        automaticRequest = true;
        const request = generation;
        const failed = () => {
            if (lifetime.signal.aborted || request !== generation) return;
            automaticRequest = false;
            if (active) fallback();
        };
        try {
            video.play()?.catch(failed);
        } catch {
            failed();
        }
    };
    video.addEventListener('pause', () => {
        const forced = controllerPause;
        controllerPause = false;
        if (!video.paused) return;
        automaticPlaying = false;
        automaticRequest = false;
        if (!forced && active && !video.ended) manualPause = true;
    }, options);
    video.addEventListener('play', () => {
        if (video.paused) return;
        automaticPlaying = automaticRequest;
        automaticRequest = false;
        manualPause = false;
    }, options);

    return {
        reset,
        synchronize,
        dispose() {
            generation++;
            lifetime.abort();
            video.pause();
            Object.assign(video, authored);
        },
    };
}

export function initializePublicMediaPlayback(root = document) {
    configureNativeVideoControls(root);
    const entries = new Map();
    const lifetime = new AbortController();
    const options = { signal: lifetime.signal };
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const modal = root.querySelector('[data-artwork-viewer]');
    const visible = video => !video.closest('[hidden], [data-journal-slide][aria-hidden="true"], details:not([open])')
        && video.isConnected;
    const synchronize = video => {
        const entry = entries.get(video);
        if (!entry) return;
        const intersecting = observer ? entry.intersecting : true;
        entry.playback.synchronize(intersecting && visible(video)
            && document.visibilityState === 'visible' && !modal?.open, reducedMotion.matches);
    };
    const observer = typeof IntersectionObserver === 'function'
        ? new IntersectionObserver(records => {
            for (const record of records) {
                const entry = entries.get(record.target);
                if (!entry) continue;
                entry.intersecting = record.isIntersecting && record.intersectionRatio > 0;
                synchronize(record.target);
            }
        }, { threshold: [0, Number.EPSILON] })
        : null;

    const attachVideo = video => {
        if (entries.has(video)) return;
        const playback = createPublicVideoPlayback(video);
        const policy = videoPlaybackPolicy(video);
        playback.reset({ ...policy, autoplay: Boolean(observer) && policy.autoplay });
        entries.set(video, { playback, intersecting: false });
        observer?.observe(video);
        // Where visibility observation is not available, leave manual
        // playback available rather than starting an offscreen video.
        if (!observer && video.getAttribute('aria-hidden') !== 'true') {
            video.controls = true;
            video.controlsList?.add('nodownload');
        }
        const button = video.closest('.artwork-card, .artwork-detail')?.querySelector('[data-public-video-sound-toggle]');
        if (!button) return;
        const update = () => {
            button.setAttribute('aria-pressed', String(!video.muted));
            button.setAttribute('aria-label', video.muted ? 'Enable video sound' : 'Mute video');
            button.title = button.getAttribute('aria-label');
            button.querySelector('[data-public-video-icon-muted]').hidden = !video.muted;
            button.querySelector('[data-public-video-icon-playing]').hidden = video.muted;
        };
        button.addEventListener('click', () => { video.muted = !video.muted; }, options);
        video.addEventListener('volumechange', update, options);
        update();
    };
    root.querySelectorAll('video[data-public-loop-video]').forEach(attachVideo);
    root.addEventListener('gallery:items-appended', event => {
        event.detail.elements.forEach(element => {
            configureNativeVideoControls(element);
            element.querySelectorAll('video[data-public-loop-video]').forEach(attachVideo);
        });
    }, options);

    const syncAll = () => entries.forEach((_, video) => synchronize(video));
    document.addEventListener('visibilitychange', syncAll, options);
    document.addEventListener('journal:gallery-change', syncAll, options);
    document.addEventListener('public:video-context-change', syncAll, options);
    root.addEventListener('toggle', syncAll, { ...options, capture: true });
    reducedMotion.addEventListener?.('change', syncAll, options);

    return () => {
        lifetime.abort();
        observer?.disconnect();
        entries.forEach(({ playback }) => playback.dispose());
    };
}
