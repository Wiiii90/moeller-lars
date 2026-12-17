import { trackMatomoEvent } from './matomo.js';
import { createPublicVideoPlayback, videoPlaybackPolicy } from './public-media-playback.js';

export const MIN_SCALE = 1;
export const MAX_SCALE = 8;
export const PAN_OVERSCROLL = 0;
export const MIN_ATTENTION_MS = 3000;

export function clamp(value, min, max) {
    return Math.min(max, Math.max(min, value));
}

/** Translate the native 0–100 range into HTMLMediaElement's 0–1 volume. */
export function volumeFromPercent(value) {
    const numeric = Number(value);
    return Number.isFinite(numeric) ? clamp(numeric, 0, 100) / 100 : 1;
}

export function meaningfulAttentionSeconds(milliseconds, minimum = MIN_ATTENTION_MS) {
    const duration = Number(milliseconds);
    if (!Number.isFinite(duration) || duration < minimum) return null;

    return Math.max(1, Math.round(duration / 1000));
}

export function calculatePanBounds(imageWidth, imageHeight, stageWidth, stageHeight, scale, overscroll = 0) {
    const allowance = scale > MIN_SCALE ? Math.max(0, overscroll) : 0;

    return {
        maxX: Math.max(0, (imageWidth * scale - stageWidth) / 2 + allowance),
        maxY: Math.max(0, (imageHeight * scale - stageHeight) / 2 + allowance),
    };
}

export function calculateFittedSize(naturalWidth, naturalHeight, stageWidth, stageHeight) {
    const values = [naturalWidth, naturalHeight, stageWidth, stageHeight].map(Number);
    if (values.some((value) => !Number.isFinite(value) || value <= 0)) {
        return { width: 0, height: 0, scale: 0 };
    }

    const [sourceWidth, sourceHeight, availableWidth, availableHeight] = values;
    const scale = Math.min(1, availableWidth / sourceWidth, availableHeight / sourceHeight);

    return {
        width: sourceWidth * scale,
        height: sourceHeight * scale,
        scale,
    };
}

export function clampPan(x, y, bounds) {
    return {
        x: clamp(x, -bounds.maxX, bounds.maxX),
        y: clamp(y, -bounds.maxY, bounds.maxY),
    };
}

export function zoomAroundPoint(state, nextScale, pointX, pointY) {
    const scale = clamp(nextScale, MIN_SCALE, MAX_SCALE);
    const localX = (pointX - state.x) / state.scale;
    const localY = (pointY - state.y) / state.scale;

    return {
        scale,
        x: pointX - localX * scale,
        y: pointY - localY * scale,
    };
}

export function pinchFromGestureStart(state, nextScale, startPointX, startPointY, currentPointX, currentPointY) {
    const scale = clamp(nextScale, MIN_SCALE, MAX_SCALE);
    const localX = (startPointX - state.x) / state.scale;
    const localY = (startPointY - state.y) / state.scale;

    return {
        scale,
        x: currentPointX - localX * scale,
        y: currentPointY - localY * scale,
    };
}

export function adjacentIndex(index, direction, length, cyclic = false) {
    if (direction !== -1 && direction !== 1) {
        throw new RangeError('direction must be -1 or 1');
    }

    if (cyclic && length > 1) {
        return (index + direction + length) % length;
    }
    const destination = index + direction;
    return destination < 0 || destination >= length ? null : destination;
}

export function normalizeViewerKind(value) {
    const kind = value || 'image';
    if (kind !== 'image' && kind !== 'video') {
        throw new Error('Artwork viewer supports image and video media only.');
    }

    return kind;
}

function normalizeItem(element) {
    const key = element.dataset.viewerKey;
    const analyticsKey = element.dataset.viewerAnalyticsKey;
    const kind = normalizeViewerKind(element.dataset.viewerKind);
    const mime = element.dataset.viewerMime || '';
    const src = element.dataset.viewerSrc;
    const alt = element.dataset.viewerAlt;
    const title = element.dataset.viewerTitle;
    const page = element.dataset.viewerPage || null;
    const navigation = element.dataset.viewerNavigation !== '0';
    const cyclic = element.dataset.viewerCyclic === '1';

    const content = ['journal', 'content'].includes(element.dataset.viewerScope);
    if (!key || !src || alt === undefined || !title || (!content && !analyticsKey)) {
        throw new Error('Artwork viewer item is missing required canonical data.');
    }

    return { key, analyticsKey, kind, mime, src, alt, title, page, navigation, cyclic, ...videoPlaybackPolicy(element) };
}

export function initializeArtworkViewer(root = document) {
    const dialog = root.querySelector?.('[data-artwork-viewer]');
    if (!dialog || typeof dialog.showModal !== 'function' || dialog.dataset.viewerInitialized) {
        return;
    }
    dialog.dataset.viewerInitialized = 'true';

    const stage = dialog.querySelector('[data-viewer-stage]');
    let image = dialog.querySelector('[data-viewer-image]');
    const video = dialog.querySelector('[data-viewer-video]');
    const loading = dialog.querySelector('[data-viewer-loading]');
    const missing = dialog.querySelector('[data-viewer-missing]');
    const close = dialog.querySelector('[data-viewer-close]');
    const previous = dialog.querySelector('[data-viewer-previous]');
    const next = dialog.querySelector('[data-viewer-next]');
    const zoomOut = dialog.querySelector('[data-viewer-zoom-out]');
    const reset = dialog.querySelector('[data-viewer-reset]');
    const zoomIn = dialog.querySelector('[data-viewer-zoom-in]');
    const videoControls = dialog.querySelector('[data-viewer-video-controls]');
    const playPause = dialog.querySelector('[data-viewer-play-pause]');
    const playIcon = dialog.querySelector('[data-viewer-play-icon]');
    const pauseIcon = dialog.querySelector('[data-viewer-pause-icon]');
    const muteButton = dialog.querySelector('[data-viewer-mute]');
    const volumeOnIcon = dialog.querySelector('[data-viewer-volume-on-icon]');
    const volumeMutedIcon = dialog.querySelector('[data-viewer-volume-muted-icon]');
    const volumeRange = dialog.querySelector('[data-viewer-volume]');
    const pageLink = dialog.querySelector('[data-viewer-page-link]');
    const title = dialog.querySelector('[data-viewer-title]');

    if (!stage || !image || !video || !loading || !missing || !close || !previous || !next || !zoomOut || !reset || !zoomIn
        || !videoControls || !playPause || !playIcon || !pauseIcon || !muteButton || !volumeOnIcon || !volumeMutedIcon || !volumeRange || !pageLink || !title) {
        throw new Error('Artwork viewer is missing required controls.');
    }

    let items = [];
    let index = 0;
    let manifestPending = false;
    let manifestVersion = 0;
    const manifestCache = new Map();
    let state = { scale: 1, x: 0, y: 0 };
    let trigger = null;
    let sourceSequence = null;
    let imageLoad = null;
    const pointers = new Map();
    const zoomTracked = new Set();
    const lifetime = new AbortController();
    let dragStart = null;
    let pinchStart = null;
    let resizeFrame = null;
    let attentionKey = null;
    let attentionStartedAt = null;
    let attentionAccumulatedMs = 0;
    const playback = createPublicVideoPlayback(video);
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const syncPlayback = () => playback.synchronize(dialog.open && currentItem()?.kind === 'video'
        && document.visibilityState === 'visible', reducedMotion.matches);
    let preferredVolume = 1;
    let lastAudibleVolume = 1;

    const currentItem = () => items[index] ?? null;
    const currentIsImage = () => currentItem()?.kind === 'image';
    const navigationAllowed = () => currentItem()?.navigation !== false;
    const originalVisible = () => !image.hidden && image === imageLoad?.original;
    const mediaVisible = () => currentIsImage() ? originalVisible() : !video.hidden;
    const now = () => window.performance?.now?.() ?? Date.now();

    const resetAttention = () => {
        attentionKey = null;
        attentionStartedAt = null;
        attentionAccumulatedMs = 0;
    };

    const pauseAttention = () => {
        if (attentionStartedAt === null) return;
        attentionAccumulatedMs += Math.max(0, now() - attentionStartedAt);
        attentionStartedAt = null;
    };

    const resumeAttention = () => {
        const item = currentItem();
        if (!item?.analyticsKey || !mediaVisible() || !dialog.open || document.visibilityState === 'hidden') return;
        if (attentionKey !== item.analyticsKey) {
            resetAttention();
            attentionKey = item.analyticsKey;
        }
        if (attentionStartedAt === null) attentionStartedAt = now();
    };

    const flushAttention = () => {
        pauseAttention();
        const seconds = meaningfulAttentionSeconds(attentionAccumulatedMs);
        if (attentionKey && seconds !== null) {
            trackMatomoEvent('Artwork', 'artwork_attention', attentionKey, seconds, root);
        }
        resetAttention();
    };

    const fitImageToStage = () => {
        const previewSize = image === imageLoad?.preview ? imageLoad.previewSize : null;
        const fitted = calculateFittedSize(
            previewSize?.width ?? image.naturalWidth,
            previewSize?.height ?? image.naturalHeight,
            stage.clientWidth,
            stage.clientHeight,
        );
        if (fitted.width <= 0 || fitted.height <= 0) return false;

        image.style.width = `${fitted.width}px`;
        image.style.height = `${fitted.height}px`;
        image.style.maxWidth = 'none';
        image.style.maxHeight = 'none';
        return true;
    };

    const fitVideoToStage = () => {
        const fitted = calculateFittedSize(
            video.videoWidth,
            video.videoHeight,
            stage.clientWidth,
            stage.clientHeight,
        );
        if (fitted.width <= 0 || fitted.height <= 0) return false;

        // Fit the decoded frame instead of stretching a viewport-sized box.
        video.style.width = `${fitted.width}px`;
        video.style.height = `${fitted.height}px`;
        video.style.maxWidth = 'none';
        video.style.maxHeight = 'none';
        return true;
    };

    const panBounds = () => calculatePanBounds(
        image.clientWidth,
        image.clientHeight,
        stage.clientWidth,
        stage.clientHeight,
        state.scale,
        PAN_OVERSCROLL,
    );

    const preserveControlFocus = () => {
        // Controls can disable themselves at zoom and sequence boundaries.
        // Keep keyboard input in the native dialog on an enabled control.
        const focused = document.activeElement;
        if (([previous, next, zoomOut, zoomIn, reset].includes(focused) && focused.disabled)
            || (videoControls.contains(focused) && (videoControls.hidden || focused.disabled))) close.focus({ preventScroll: true });
    };

    // Native playback UI retains seeking/fullscreen. Both surfaces observe
    // the same video element, including changes made via native controls.
    const synchronizeVideoControls = () => {
        const active = currentItem()?.kind === 'video';
        videoControls.hidden = !active;
        const usable = active && !video.hidden && !video.error;
        playPause.disabled = !usable;
        muteButton.disabled = !usable;
        volumeRange.disabled = !usable;

        const playing = usable && !video.paused && !video.ended;
        playIcon.hidden = playing;
        pauseIcon.hidden = !playing;
        const playLabel = playing ? 'Pause video' : 'Play video';
        playPause.setAttribute('aria-label', playLabel);
        playPause.title = playLabel;

        const muted = video.muted || video.volume === 0;
        volumeOnIcon.hidden = muted;
        volumeMutedIcon.hidden = !muted;
        muteButton.setAttribute('aria-pressed', String(muted));
        const muteLabel = muted ? 'Unmute video' : 'Mute video';
        // A toggle keeps its stable accessible name; aria-pressed exposes
        // the change while the tooltip describes the next action.
        muteButton.title = muteLabel;
        volumeRange.value = String(Math.round(video.volume * 100));
        volumeRange.setAttribute('aria-valuetext', muted ? 'Muted' : `${Math.round(video.volume * 100)} percent`);
        preserveControlFocus();
    };

    const updateTransform = () => {
        if (!currentIsImage() || !originalVisible()) return;

        const bounds = panBounds();
        const pannable = bounds.maxX > 0 || bounds.maxY > 0;
        if (!pannable) state = { ...state, x: 0, y: 0 };

        const pan = clampPan(state.x, state.y, bounds);
        state = { ...state, ...pan };
        image.style.transform = `translate3d(${state.x}px, ${state.y}px, 0) scale(${state.scale})`;
        stage.dataset.viewerZoomed = state.scale > MIN_SCALE ? 'true' : 'false';
        stage.dataset.viewerPannable = pannable ? 'true' : 'false';
        zoomOut.disabled = state.scale <= MIN_SCALE;
        zoomIn.disabled = state.scale >= MAX_SCALE;
        reset.disabled = state.scale === MIN_SCALE && state.x === 0 && state.y === 0;
        preserveControlFocus();
        reset.textContent = state.scale === 1 ? '100%' : `${Math.round(state.scale * 100)}%`;
    };

    const setZoomControls = (visible) => {
        zoomOut.hidden = !visible;
        reset.hidden = !visible;
        zoomIn.hidden = !visible;
        if (!visible) {
            zoomOut.disabled = true;
            zoomIn.disabled = true;
            reset.disabled = true;
        }
    };

    const resetState = () => {
        state = { scale: 1, x: 0, y: 0 };
        image.style.transform = 'translate3d(0px, 0px, 0) scale(1)';
        stage.dataset.viewerZoomed = 'false';
        stage.dataset.viewerPannable = 'false';
        if (currentIsImage()) updateTransform();
    };

    const clearMedia = () => {
        const previousLoad = imageLoad;
        imageLoad = null;
        previousLoad?.original.removeAttribute('src');
        previousLoad?.preview?.removeAttribute('src');
        image.removeAttribute('src');
        image.hidden = true;
        // The viewer owns all image styles. Do not leave even an empty style
        // attribute or the last transform in a subsequent HTML snapshot.
        image.removeAttribute('style');

        playback.reset();
        video.removeAttribute('src');
        video.removeAttribute('aria-label');
        video.hidden = true;
        video.removeAttribute('style');
        video.load();
        synchronizeVideoControls();
    };

    const updateSequenceControls = () => {
        const item = currentItem();
        if (!item) return;
        previous.hidden = !item.navigation;
        next.hidden = !item.navigation;
        previous.disabled = manifestPending || !item.navigation
            || adjacentIndex(index, -1, items.length, item.cyclic) === null;
        next.disabled = manifestPending || !item.navigation
            || adjacentIndex(index, 1, items.length, item.cyclic) === null;
        preserveControlFocus();
    };

    const loadImage = (item) => {
        // Only reuse an already loaded thumbnail for this exact item. A
        // manifest-only item must not fetch a thumbnail just for the Viewer.
        const card = Array.from(sourceSequence.querySelectorAll('[data-artwork-viewer-item]'))
            .find(element => element.dataset.viewerKey === item.key && element.dataset.viewerSrc === item.src);
        const thumbnail = card?.querySelector('[data-viewer-preview]');
        let width = Number(thumbnail?.dataset.viewerPreviewWidth);
        let height = Number(thumbnail?.dataset.viewerPreviewHeight);
        const previewSrc = thumbnail?.complete && thumbnail.naturalWidth > 0
            && width > 0 && height > 0 ? thumbnail.currentSrc : '';
        // Stored dimensions describe the encoded original; the thumbnail
        // already reflects camera orientation, as the decoded original will.
        if (previewSrc && (width - height) * (thumbnail.naturalWidth - thumbnail.naturalHeight) < 0) {
            [width, height] = [height, width];
        }

        const candidate = (src) => {
            const element = image.cloneNode(false);
            element.alt = item.alt;
            element.src = src;
            return element;
        };
        const original = candidate(item.src);
        const preview = previewSrc && previewSrc !== original.src ? candidate(previewSrc) : null;
        const request = { original, preview, previewSize: { width, height } };
        imageLoad = request;
        const isCurrent = () => imageLoad === request && dialog.open;
        const display = (element) => {
            image.replaceWith(element);
            image = element;
            fitImageToStage();
            image.hidden = false;
            loading.hidden = true;
        };
        const previewReady = preview?.decode().then(() => {
            if (isCurrent() && !originalVisible()) display(preview);
        }, () => {});

        void original.decode().then(() => {
            if (!isCurrent()) return;
            display(original);
            preview?.removeAttribute('src');
            setZoomControls(true);
            resetState();
            resumeAttention();
        }, async () => {
            await previewReady;
            if (!isCurrent()) return;
            // Keep a usable preview if the original fails. Without one,
            // retain the established unavailable state.
            loading.hidden = true;
            missing.hidden = image === preview;
            setZoomControls(false);
        });
    };

    const showItem = (nextIndex) => {
        const item = items[nextIndex];
        if (!item) {
            throw new RangeError('Artwork viewer index is outside the canonical sequence.');
        }

        index = nextIndex;
        state = { scale: 1, x: 0, y: 0 };
        pointers.clear();
        dragStart = null;
        pinchStart = null;
        title.textContent = item.title;
        updateSequenceControls();
        pageLink.hidden = !item.page;
        if (item.page) pageLink.href = item.page;
        else pageLink.removeAttribute('href');
        // The existing public SPA delegation handles this on-demand href.
        // Adding wire:navigate after Alpine initialization would not bind it.
        clearMedia();
        missing.hidden = true;
        loading.hidden = false;
        loading.textContent = item.kind === 'video' ? 'Loading video…' : 'Loading image…';
        stage.dataset.viewerKind = item.kind;
        stage.dataset.viewerZoomed = 'false';
        stage.dataset.viewerPannable = 'false';
        setZoomControls(false);

        if (item.kind === 'video') {
            video.setAttribute('aria-label', item.alt);
            video.volume = preferredVolume;
            playback.reset({ autoplay: item.autoplay !== false, sound: item.sound !== false });
            video.src = item.src;
            video.load();
            syncPlayback();
            synchronizeVideoControls();
            return;
        }
        synchronizeVideoControls();

        loadImage(item);
    };

    const open = (source, sequence) => {
        const normalized = Array.from(sequence.querySelectorAll('[data-artwork-viewer-item]')).map(normalizeItem);
        const start = normalized.findIndex((item) => item.key === source.dataset.viewerKey);
        if (start < 0) {
            throw new Error('Artwork viewer trigger is not present in its canonical sequence.');
        }
        trigger = source;
        sourceSequence = sequence;
        items = normalized;
        const version = ++manifestVersion;
        const manifestUrl = sequence.dataset.galleryViewerManifest;
        manifestPending = Boolean(manifestUrl);
        zoomTracked.clear();
        resetAttention();
        preferredVolume = 1;
        lastAudibleVolume = 1;
        showItem(start);
        if (normalized[start].analyticsKey) trackMatomoEvent('Artwork', 'artwork_open', normalized[start].analyticsKey, null, root);
        // Native dialog restoration must remember the real opener even on
        // browsers that do not focus an image/button on a pointer click.
        source.focus({ preventScroll: true });
        dialog.showModal();
        document.dispatchEvent(new Event('public:video-context-change'));
        syncPlayback();
        close.focus({ preventScroll: true });

        if (manifestUrl) {
            // The Gallery's server batches deliberately omit future cards.
            // Obtain their lightweight canonical Viewer metadata only on
            // demand, without fetching thumbnails or appending offscreen DOM.
            if (!manifestCache.has(manifestUrl)) {
                const promise = fetch(manifestUrl, {
                    headers: { 'Accept': 'application/json', 'X-Gallery-Viewer': '1' },
                    credentials: 'same-origin',
                    signal: lifetime.signal,
                }).then((response) => {
                    if (!response.ok) throw new Error('Gallery Viewer sequence request failed');
                    return response.json();
                }).then((payload) => {
                    if (!Array.isArray(payload.items)) throw new Error('Invalid Gallery Viewer sequence');
                    const rows = payload.items;
                    if (!rows.every((item) => item && typeof item.key === 'string'
                        && typeof item.src === 'string' && item.src
                        && typeof item.alt === 'string' && typeof item.title === 'string'
                        && item.title && typeof item.analyticsKey === 'string' && item.analyticsKey)) {
                        throw new Error('Incomplete Gallery Viewer sequence');
                    }
                    return rows.map((item) => ({
                        ...item, kind: normalizeViewerKind(item.kind),
                        page: item.page || null, navigation: item.navigation !== false,
                        cyclic: item.cyclic === true,
                        autoplay: item.autoplay !== false, sound: item.sound !== false,
                    }));
                }).catch((error) => {
                    manifestCache.delete(manifestUrl);
                    throw error;
                });
                manifestCache.set(manifestUrl, promise);
            }
            void manifestCache.get(manifestUrl).then((allItems) => {
                if (lifetime.signal.aborted || version !== manifestVersion || !dialog.open) return;
                const key = currentItem()?.key;
                const newIndex = allItems.findIndex((item) => item.key === key);
                if (newIndex < 0) throw new Error('Visible Artwork is missing from Viewer sequence');
                items = allItems;
                index = newIndex;
                manifestPending = false;
                updateSequenceControls();
            }).catch(() => {
                if (lifetime.signal.aborted || version !== manifestVersion || !dialog.open) return;
                // Keep the current Artwork usable if the optional sequence
                // request fails. The existing visible-item fallback is intact.
                manifestPending = false;
                updateSequenceControls();
            });
        }
        return true;
    };

    const trackZoomIfNeeded = () => {
        const item = currentItem();
        if (!item?.analyticsKey || item.kind !== 'image' || state.scale <= MIN_SCALE || zoomTracked.has(item.analyticsKey)) return;
        zoomTracked.add(item.analyticsKey);
        trackMatomoEvent('Artwork', 'artwork_zoom_used', item.analyticsKey, null, root);
    };

    const changeZoom = (nextScale, pointX = 0, pointY = 0) => {
        if (!currentIsImage() || !originalVisible()) return;
        state = zoomAroundPoint(state, nextScale, pointX, pointY);
        updateTransform();
        trackZoomIfNeeded();
    };

    const navigate = (direction, action) => {
        if (!navigationAllowed()) return;
        const destination = adjacentIndex(index, direction, items.length, currentItem()?.cyclic);
        if (destination === null) return;
        flushAttention();
        showItem(destination);
        const item = currentItem();
        if (item?.analyticsKey) trackMatomoEvent('Artwork', action, item.analyticsKey, null, root);
    };

    const stagePoint = (event) => {
        const rect = stage.getBoundingClientRect();
        return {
            x: event.clientX - (rect.left + rect.width / 2),
            y: event.clientY - (rect.top + rect.height / 2),
        };
    };

    root.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== undefined && event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const source = event.target.closest?.('[data-artwork-viewer-trigger]');
        if (!source) return;
        const sequence = source.closest('[data-artwork-viewer-sequence]');
        if (sequence && open(source, sequence)) event.preventDefault();
    }, { signal: lifetime.signal });

    root.addEventListener('keydown', (event) => {
        if ((event.key !== 'Enter' && event.key !== ' ') || !event.target.matches?.('img[data-artwork-viewer-trigger]')) return;
        const source = event.target;
        const sequence = source.closest('[data-artwork-viewer-sequence]');
        if (!sequence) return;
        event.preventDefault();
        open(source, sequence);
    }, { signal: lifetime.signal });

    close.addEventListener('click', () => dialog.close());
    previous.addEventListener('click', () => navigate(-1, 'artwork_previous'));
    next.addEventListener('click', () => navigate(1, 'artwork_next'));
    zoomOut.addEventListener('click', () => changeZoom(state.scale / 1.25));
    zoomIn.addEventListener('click', () => changeZoom(state.scale * 1.25));
    reset.addEventListener('click', resetState);

    playPause.addEventListener('click', () => {
        if (currentItem()?.kind !== 'video' || video.hidden || video.error) return;
        if (!video.paused && !video.ended) {
            video.pause();
            return;
        }
        const attempt = video.play();
        attempt?.catch(() => synchronizeVideoControls());
    });
    muteButton.addEventListener('click', () => {
        if (currentItem()?.kind !== 'video' || video.hidden || video.error) return;
        if (video.muted || video.volume === 0) {
            if (video.volume === 0) video.volume = lastAudibleVolume || 1;
            video.muted = false;
        } else {
            lastAudibleVolume = video.volume;
            video.muted = true;
        }
        synchronizeVideoControls();
    });
    volumeRange.addEventListener('input', () => {
        if (currentItem()?.kind !== 'video' || video.hidden || video.error) return;
        const volume = volumeFromPercent(volumeRange.value);
        if (volume > 0) lastAudibleVolume = volume;
        video.volume = volume;
        video.muted = volume === 0;
        synchronizeVideoControls();
    });

    for (const eventName of ['play', 'playing', 'pause', 'ended', 'loadedmetadata', 'volumechange']) {
        video.addEventListener(eventName, () => {
            if (eventName === 'volumechange' && currentItem()?.kind === 'video') {
                preferredVolume = video.volume;
                if (!video.muted && video.volume > 0) lastAudibleVolume = video.volume;
            }
            synchronizeVideoControls();
        });
    }

    const videoReady = () => {
        const item = currentItem();
        if (!item || item.kind !== 'video') return;
        loading.hidden = true;
        missing.hidden = true;
        video.hidden = false;
        fitVideoToStage();
        synchronizeVideoControls();
        resumeAttention();
    };
    video.addEventListener('loadedmetadata', fitVideoToStage);
    video.addEventListener('loadeddata', videoReady);
    video.addEventListener('canplay', videoReady);
    video.addEventListener('error', () => {
        const item = currentItem();
        if (!item || item.kind !== 'video') return;
        resetAttention();
        loading.hidden = true;
        video.hidden = true;
        missing.hidden = false;
        synchronizeVideoControls();
    });

    stage.addEventListener('wheel', (event) => {
        if (!currentIsImage() || !originalVisible()) return;
        event.preventDefault();
        const point = stagePoint(event);
        changeZoom(state.scale * (event.deltaY < 0 ? 1.12 : 1 / 1.12), point.x, point.y);
    }, { passive: false });

    stage.addEventListener('dblclick', (event) => {
        if (!currentIsImage() || !originalVisible()) return;
        event.preventDefault();
        if (state.scale > MIN_SCALE) {
            resetState();
            return;
        }
        const point = stagePoint(event);
        changeZoom(2, point.x, point.y);
    });

    stage.addEventListener('pointerdown', (event) => {
        if (!currentIsImage() || !originalVisible()) return;
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        stage.setPointerCapture?.(event.pointerId);
        if (pointers.size === 1) dragStart = { x: event.clientX, y: event.clientY, panX: state.x, panY: state.y };
        if (pointers.size === 2) {
            const [a, b] = [...pointers.values()];
            const rect = stage.getBoundingClientRect();
            const midpointX = (a.x + b.x) / 2;
            const midpointY = (a.y + b.y) / 2;
            pinchStart = {
                distance: Math.hypot(b.x - a.x, b.y - a.y),
                pointX: midpointX - (rect.left + rect.width / 2),
                pointY: midpointY - (rect.top + rect.height / 2),
                state: { scale: state.scale, x: state.x, y: state.y },
            };
        }
    });

    stage.addEventListener('pointermove', (event) => {
        if (!currentIsImage() || !pointers.has(event.pointerId)) return;
        pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        const values = [...pointers.values()];
        if (values.length >= 2 && pinchStart) {
            const [a, b] = values;
            const distance = Math.hypot(b.x - a.x, b.y - a.y);
            const midpoint = { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2 };
            const rect = stage.getBoundingClientRect();
            const pointX = midpoint.x - (rect.left + rect.width / 2);
            const pointY = midpoint.y - (rect.top + rect.height / 2);
            const nextScale = pinchStart.state.scale * distance / Math.max(1, pinchStart.distance);
            state = pinchFromGestureStart(pinchStart.state, nextScale, pinchStart.pointX, pinchStart.pointY, pointX, pointY);
            updateTransform();
            trackZoomIfNeeded();
        } else if (values.length === 1 && dragStart && stage.dataset.viewerPannable === 'true') {
            state.x = dragStart.panX + event.clientX - dragStart.x;
            state.y = dragStart.panY + event.clientY - dragStart.y;
            updateTransform();
        }
    });

    const releasePointer = (event) => {
        if (!pointers.has(event.pointerId)) return;
        pointers.delete(event.pointerId);
        stage.releasePointerCapture?.(event.pointerId);
        if (pointers.size === 1) {
            const remaining = [...pointers.values()][0];
            dragStart = { x: remaining.x, y: remaining.y, panX: state.x, panY: state.y };
        } else {
            dragStart = null;
        }
        pinchStart = null;
    };
    stage.addEventListener('pointerup', releasePointer);
    stage.addEventListener('pointercancel', releasePointer);

    dialog.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') return;
        const nativeVideoKeyboard = !currentIsImage() && event.target === video;
        const volumeKeyboard = event.target === volumeRange;
        if (!nativeVideoKeyboard && !volumeKeyboard && event.key === 'ArrowLeft' && !previous.disabled) { event.preventDefault(); previous.click(); }
        if (!nativeVideoKeyboard && !volumeKeyboard && event.key === 'ArrowRight' && !next.disabled) { event.preventDefault(); next.click(); }
        if (!currentIsImage()) return;
        if (event.key === '+' || event.key === '=') { event.preventDefault(); changeZoom(state.scale * 1.25); }
        if (event.key === '-' || event.key === '_') { event.preventDefault(); changeZoom(state.scale / 1.25); }
        if (event.key === '0') { event.preventDefault(); resetState(); }
    });

    reducedMotion.addEventListener?.('change', syncPlayback, { signal: lifetime.signal });
    document.addEventListener('visibilitychange', () => {
        syncPlayback();
        if (!dialog.open) return;
        if (document.visibilityState === 'hidden') pauseAttention();
        else resumeAttention();
    }, { signal: lifetime.signal });

    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        manifestVersion += 1;
        manifestPending = false;
        flushAttention();
        clearMedia();
        videoControls.hidden = true;
        sourceSequence = null;
        pointers.clear();
        state = { scale: 1, x: 0, y: 0 };
        loading.hidden = true;
        missing.hidden = true;
        stage.dataset.viewerKind = '';
        stage.dataset.viewerZoomed = 'false';
        stage.dataset.viewerPannable = 'false';
        if (trigger?.isConnected) trigger.focus({ preventScroll: true });
        trigger = null;
        document.dispatchEvent(new Event('public:video-context-change'));
    });

    window.addEventListener('pagehide', () => {
        if (dialog.open) flushAttention();
    }, { signal: lifetime.signal });

    const recalculate = () => {
        resizeFrame = null;
        if (!dialog.open) return;
        if (currentIsImage()) {
            if (image.hidden) return;
            fitImageToStage();
            updateTransform();
        } else if (!video.hidden) {
            fitVideoToStage();
        }
    };
    const scheduleResize = () => {
        if (resizeFrame === null) resizeFrame = requestAnimationFrame(recalculate);
    };
    window.addEventListener('resize', scheduleResize, { signal: lifetime.signal });
    window.addEventListener('orientationchange', scheduleResize, { signal: lifetime.signal });

    return () => {
        lifetime.abort();
        if (resizeFrame !== null) cancelAnimationFrame(resizeFrame);
        // The outgoing page is not a focus-return destination.
        trigger = null;
        if (dialog.open) {
            flushAttention();
            dialog.close();
        }
        // Disposal precedes Livewire's snapshot. Close events are asynchronous,
        // so clear owned media and the initialization marker synchronously.
        clearMedia();
        playback.dispose();
        videoControls.hidden = true;
        sourceSequence = null;
        pointers.clear();
        delete dialog.dataset.viewerInitialized;
    };
}
