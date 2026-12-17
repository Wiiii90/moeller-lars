// The two authored moving-gallery presentations share one page-local
// navigation owner. The stage fits the whole media set, not the current
// slide, so portrait/landscape changes cannot move controls or following text.
function initializeSteppedGallery(root) {
    const slides = Array.from(root.querySelectorAll('[data-journal-slide]'));
    const authoredCarousel = root.hasAttribute('data-journal-carousel') && slides.length >= 3;
    const previous = root.querySelector('[data-journal-slide-prev]');
    const next = root.querySelector('[data-journal-slide-next]');
    const status = root.querySelector('[data-journal-slide-status]');
    let index = 0;
    let layout = null;
    let touchStart = null;
    let suppressSwipeClick = false;
    let resizeObserver;
    let activeMedia = null;
    let activeCaption = null;
    let captionFrame = 0;
    let incompleteDimensions = false;
    const header = document.querySelector('.site-header');
    const rem = () => parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
    const captionBeside = (width, height, aspect, unit) =>
        window.innerHeight <= 30 * unit && height > 0 && height <= 20 * unit && aspect > 0
        && width >= Math.ceil(height * aspect) + 11 * unit;
    const media = slides.map(slide => ({
        element: slide.querySelector('.journal-entry-media > img, .journal-entry-media > video'),
        hasCaption: Boolean(slide.querySelector('figcaption')),
    }));

    const clearSlideshowFit = () => {
        root.style.removeProperty('--journal-slideshow-fit-width');
        root.style.removeProperty('--journal-slideshow-fit-height');
    };

    // Container queries own the width thresholds; JavaScript owns only the
    // currently rendered slots. The authored choice and selected index never change.
    const updateLayout = () => {
        const requested = authoredCarousel
            ? getComputedStyle(root).getPropertyValue('--journal-carousel-layout').trim()
            : 'slideshow';
        const nextLayout = requested === 'five' && slides.length >= 5
            ? 'five' : ['three', 'five'].includes(requested) ? 'three' : 'slideshow';
        if (nextLayout === layout) return false;
        layout = nextLayout;
        root.classList.toggle('journal-entry-gallery--slideshow', layout === 'slideshow');
        root.classList.toggle('journal-entry-gallery--carousel', layout !== 'slideshow');
        root.toggleAttribute('data-journal-carousel-five', layout === 'five');
        if (layout !== 'slideshow') clearSlideshowFit();
        return true;
    };

    // Derive both axes from the complete media set. Use the independent
    // CSS height limit when fitting width, then measure the resulting slot.
    // Measuring an already fitted stage as its own limit would shrink it
    // repeatedly after resizing. Canonical dimensions require no downloads.
    const fitSlideshow = () => {
        if (layout !== 'slideshow' || slides.length === 0) return;
        const dimensions = media.map(({ element, hasCaption }) => ({
            width: Number(element?.getAttribute('width') || element?.naturalWidth || element?.videoWidth),
            height: Number(element?.getAttribute('height') || element?.naturalHeight || element?.videoHeight),
            hasCaption,
        }));
        incompleteDimensions = dimensions.some(({ width, height }) => !(width > 0 && height > 0));
        if (incompleteDimensions) {
            clearSlideshowFit();
            return;
        }
        const slide = slides[index];
        const slotStyle = getComputedStyle(slide);
        const stageLimit = parseFloat(slotStyle.maxHeight);
        const rail = parseFloat(slotStyle.left) || 0;
        const style = getComputedStyle(root);
        const maxWidth = parseFloat(style.maxWidth);
        const fontSize = parseFloat(style.fontSize);
        if (!(stageLimit > 0 && maxWidth > 0 && fontSize > 0 && slide.getBoundingClientRect().width > 0)) return;
        const captionSpace = 2.5 * fontSize;
        const unit = rem();
        const laneWidth = root.parentElement?.clientWidth || maxWidth;
        const maxSlotWidth = Math.max(0, Math.min(maxWidth, laneWidth) - 2 * rail);
        const sideFor = ({ width, height, hasCaption }) =>
            hasCaption && captionBeside(maxSlotWidth, stageLimit, width / height, unit);
        const contentWidth = Math.max(...dimensions.map(item =>
            sideFor(item)
                ? item.width / item.height * stageLimit + 11 * unit
                : item.width / item.height * Math.max(1, stageLimit - (item.hasCaption ? captionSpace : 0))));
        const width = Math.min(maxWidth, Math.max(20 * fontSize, contentWidth + 2 * rail));
        root.style.setProperty('--journal-slideshow-fit-width', `${Math.ceil(width)}px`);

        // A narrow lane cannot display a landscape image at the full
        // viewport-based height. Reserve only the tallest fitting media,
        // with caption allowance where needed, for every slide in the set.
        const slotWidth = slide.getBoundingClientRect().width;
        const height = Math.max(...dimensions.map(item =>
            sideFor(item)
                ? Math.min(item.width, Math.max(1, slotWidth - 11 * unit)) * item.height / item.width
                : Math.min(item.width, slotWidth) * item.height / item.width + (item.hasCaption ? captionSpace : 0)));
        root.style.setProperty('--journal-slideshow-fit-height', `${Math.ceil(height)}px`);
    };

    // The slot width is intentionally fixed; the actual media inside it is
    // not. Measure only the active image/video and keep the caption on its
    // painted track, even when object-fit adds internal letterboxing.
    const fitCaption = () => {
        captionFrame = 0;
        if (!activeMedia || !activeCaption) return;
        const figure = activeCaption.parentElement;
        const sourceWidth = activeMedia.naturalWidth || activeMedia.videoWidth || Number(activeMedia.getAttribute('width'));
        const sourceHeight = activeMedia.naturalHeight || activeMedia.videoHeight || Number(activeMedia.getAttribute('height'));
        const room = figure.getBoundingClientRect();
        const side = sourceWidth > 0 && sourceHeight > 0
            && captionBeside(room.width, room.height, sourceWidth / sourceHeight, rem());
        figure.toggleAttribute('data-caption-side', side);
        if (side) {
            activeCaption.style.removeProperty('--journal-caption-width');
            return;
        }
        const { width, height } = activeMedia.getBoundingClientRect();
        if (!(width > 0 && height > 0)) return;
        const paintedWidth = sourceWidth > 0 && sourceHeight > 0
            ? Math.min(width, height * sourceWidth / sourceHeight) : width;
        const nextWidth = Math.max(1, Math.floor(paintedWidth * 100) / 100) + 'px';
        if (activeCaption.style.getPropertyValue('--journal-caption-width') !== nextWidth) {
            activeCaption.style.setProperty('--journal-caption-width', nextWidth);
        }
    };
    const scheduleCaptionFit = () => {
        if (!activeCaption || captionFrame) return;
        captionFrame = requestAnimationFrame(fitCaption);
    };
    const observeActiveCaption = () => {
        if (activeMedia) resizeObserver?.unobserve(activeMedia);
        activeCaption?.parentElement?.removeAttribute('data-caption-side');
        const figure = slides[index]?.querySelector('.journal-entry-media');
        activeCaption = figure?.querySelector(':scope > figcaption') ?? null;
        activeMedia = activeCaption ? figure.querySelector(':scope > :is(img, video)') : null;
        if (activeMedia) resizeObserver?.observe(activeMedia);
        scheduleCaptionFit();
    };
    const onMediaReady = (event) => {
        if (incompleteDimensions && media.some(({ element }) => element === event.target)) fitSlideshow();
        if (event.target === activeMedia) scheduleCaptionFit();
    };

    // Preload only current and nearby images. The outer pair is needed only
    // when a gallery is eligible for the wide five-item arrangement.
    const prepareNeighbors = () => {
        if (slides.length === 0) return;
        const offsets = layout === 'five' ? [-2, -1, 0, 1, 2] : [-1, 0, 1];
        const nearby = new Set(offsets.map((offset) => (index + offset + slides.length) % slides.length));
        nearby.forEach((position) => {
            slides[position].querySelectorAll('img[loading="lazy"]').forEach((image) => {
                image.loading = 'eager';
            });
        });
    };

    const render = () => {
        prepareNeighbors();
        slides.forEach((slide, position) => {
            const active = position === index;
            const forward = (position - index + slides.length) % slides.length;
            const backward = (index - position + slides.length) % slides.length;
            let slot = active ? 'active' : null;
            if (layout !== 'slideshow' && !active) {
                if (forward === 1) slot = 'next';
                else if (backward === 1) slot = 'previous';
                else if (layout === 'five' && forward === 2) slot = 'next-far';
                else if (layout === 'five' && backward === 2) slot = 'previous-far';
            }

            slide.hidden = slot === null;
            slide.setAttribute('aria-hidden', active ? 'false' : 'true');
            slide.inert = !active;
            if (slot !== null) slide.dataset.journalSlidePosition = slot;
            else delete slide.dataset.journalSlidePosition;
        });
        if (status) status.textContent = `${index + 1} / ${slides.length}`;
        observeActiveCaption();
        // Reconcile the existing Public playback owner immediately when a
        // previously peeked/hidden video becomes the active frame.
        root.dispatchEvent(new Event('journal:gallery-change', { bubbles: true }));
    };

    const navigate = (direction) => {
        if (slides.length < 2) return;
        // Never leave focus inside a slide that is about to become inert.
        if (slides[index].contains(document.activeElement)) {
            (direction < 0 ? previous : next)?.focus({ preventScroll: true });
        }
        index = (index + direction + slides.length) % slides.length;
        render();
    };
    const goPrevious = () => navigate(-1);
    const goNext = () => navigate(1);
    const onKeyDown = (event) => {
        if (slides.length < 2 || event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
            || event.target.closest('video, input, textarea, select, [contenteditable]')) return;
        if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
        event.preventDefault();
        navigate(event.key === 'ArrowLeft' ? -1 : 1);
    };
    const onPointerDown = (event) => {
        suppressSwipeClick = false;
        touchStart = null;
        if (layout !== 'slideshow' || slides.length < 2 || event.pointerType !== 'touch'
            || !event.isPrimary || !event.target.closest('img') || !slides[index].contains(event.target)) return;
        touchStart = { id: event.pointerId, x: event.clientX, y: event.clientY };
    };
    const onPointerUp = (event) => {
        if (!touchStart || touchStart.id !== event.pointerId) return;
        const x = event.clientX - touchStart.x;
        const y = event.clientY - touchStart.y;
        touchStart = null;
        if (Math.abs(x) < 40 || Math.abs(x) <= Math.abs(y) * 1.5) return;
        suppressSwipeClick = true;
        navigate(x > 0 ? -1 : 1);
    };
    const onPointerCancel = () => { touchStart = null; };
    const onClick = (event) => {
        if (!suppressSwipeClick || event.detail === 0) return;
        suppressSwipeClick = false;
        event.preventDefault();
        event.stopPropagation();
    };

    previous?.addEventListener('click', goPrevious);
    next?.addEventListener('click', goNext);
    root.addEventListener('keydown', onKeyDown);
    root.addEventListener('pointerdown', onPointerDown);
    root.addEventListener('pointerup', onPointerUp);
    root.addEventListener('pointercancel', onPointerCancel);
    root.addEventListener('click', onClick, true);
    const onResize = () => {
        if (updateLayout()) render();
        if (header) {
            const value = header.getBoundingClientRect().height + 'px';
            if (root.style.getPropertyValue('--journal-public-header-height') !== value) {
                root.style.setProperty('--journal-public-header-height', value);
            }
        }
        fitSlideshow();
        scheduleCaptionFit();
    };
    window.addEventListener('resize', onResize);
    root.addEventListener('load', onMediaReady, true);
    root.addEventListener('loadedmetadata', onMediaReady, true);
    if (typeof ResizeObserver === 'function') {
        let parentWidth;
        let headerHeight;
        resizeObserver = new ResizeObserver((entries) => {
            const parent = entries.find(entry => entry.target === root.parentElement);
            const menu = entries.find(entry => entry.target === header);
            const widthChanged = parent && parent.contentRect.width !== parentWidth;
            const heightChanged = menu && menu.contentRect.height !== headerHeight;
            if (parent) parentWidth = parent.contentRect.width;
            if (menu) headerHeight = menu.contentRect.height;
            if (widthChanged || heightChanged) onResize();
            else scheduleCaptionFit();
        });
        if (root.parentElement) resizeObserver.observe(root.parentElement);
        if (header) resizeObserver.observe(header);
    }
    onResize();

    return () => {
        previous?.removeEventListener('click', goPrevious);
        next?.removeEventListener('click', goNext);
        root.removeEventListener('keydown', onKeyDown);
        root.removeEventListener('pointerdown', onPointerDown);
        root.removeEventListener('pointerup', onPointerUp);
        root.removeEventListener('pointercancel', onPointerCancel);
        root.removeEventListener('click', onClick, true);
        window.removeEventListener('resize', onResize);
        root.removeEventListener('load', onMediaReady, true);
        root.removeEventListener('loadedmetadata', onMediaReady, true);
        resizeObserver?.disconnect();
        if (captionFrame) cancelAnimationFrame(captionFrame);
        clearSlideshowFit();
        root.style.removeProperty('--journal-public-header-height');
        slides.forEach((slide) => {
            slide.querySelector('.journal-entry-media')?.removeAttribute('data-caption-side');
            slide.querySelector('figcaption')?.style.removeProperty('--journal-caption-width');
        });
    };
}

// Leaflet is a local, version-pinned asset. Only visitors explicitly opening
// an Exhibition map load the library, its stylesheet, or third-party map tiles.
let leafletAssetsPromise;

function loadLeaflet(scriptUrl, stylesheetUrl) {
    // Cache the pair, not the global script alone: a failed stylesheet must
    // not make later attempts reuse an incompletely loaded map runtime.
    leafletAssetsPromise ??= new Promise((resolve, reject) => {
        const style = document.createElement('link');
        style.rel = 'stylesheet';
        style.href = stylesheetUrl;
        const script = document.createElement('script');
        script.src = scriptUrl;
        script.async = true;

        const fail = (message) => {
            style.remove();
            script.remove();
            reject(new Error(message));
        };
        let loaded = 0;
        const ready = () => {
            loaded++;
            if (loaded !== 2) return;
            if (window.L?.map) resolve(window.L);
            else fail('Leaflet did not initialize');
        };
        style.addEventListener('load', ready, { once: true });
        script.addEventListener('load', ready, { once: true });
        style.addEventListener('error', () => fail('Map styles unavailable'), { once: true });
        script.addEventListener('error', () => fail('Map library unavailable'), { once: true });
        document.head.append(style, script);
    }).catch((error) => {
        leafletAssetsPromise = undefined;
        throw error;
    });

    return leafletAssetsPromise;
}

function initializeExhibitionMap(button) {
    const dialogId = button.getAttribute('aria-controls');
    const dialog = dialogId ? document.getElementById(dialogId) : null;
    if (!(dialog instanceof HTMLDialogElement)) return;

    const canvas = dialog.querySelector('[data-exhibition-map-canvas]');
    const status = dialog.querySelector('[data-exhibition-map-status]');
    const closeButton = dialog.querySelector('[data-exhibition-map-close]');
    if (!canvas || !status || !closeButton) return;

    let map = null;
    let opening = false;
    let disposed = false;
    // Observe the map viewport rather than guessing device breakpoints or
    // polling after a device rotation / dialog layout change.
    const resizeObserver = typeof ResizeObserver !== 'undefined'
        ? new ResizeObserver(() => {
            if (dialog.open && map) map.invalidateSize({ pan: false });
        })
        : null;

    const destroyMap = () => {
        resizeObserver?.disconnect();
        const previousMap = map;
        map = null;
        previousMap?.remove();
    };

    // A provider or asset failure is not a change to the Exhibition's
    // published map eligibility. Keep the dialog, its location link and the
    // opener intact; the next deliberate opening may retry the same map.
    const showUnavailableMap = () => {
        if (disposed) return;
        destroyMap();
        status.textContent = 'Map unavailable. Close and reopen to try again, or open in OpenStreetMap.';
        status.hidden = false;
    };

    const openMap = async () => {
        if (disposed) return;
        try {
            if (!dialog.open) {
                button.focus({ preventScroll: true });
                dialog.showModal();
            }
            closeButton.focus({ preventScroll: true });

            if (map) {
                map.invalidateSize({ pan: false });
                return;
            }
            if (opening) return;
            opening = true;
            status.hidden = false;
            status.textContent = 'Loading map…';

            const L = await loadLeaflet(canvas.dataset.leafletScript, canvas.dataset.leafletStyle);
            if (disposed || !dialog.isConnected || !dialog.open) return;

            const latitude = Number(canvas.dataset.latitude);
            const longitude = Number(canvas.dataset.longitude);
            if (!Number.isFinite(latitude) || Math.abs(latitude) > 90
                || !Number.isFinite(longitude) || Math.abs(longitude) > 180) {
                throw new Error('Invalid exhibition map coordinates');
            }

            const instance = L.map(canvas, {
                zoomControl: false,
                scrollWheelZoom: false,
            });
            map = instance;
            instance.setView([latitude, longitude], 15);
            L.control.zoom({ position: 'topright', zoomInTitle: 'Zoom in', zoomOutTitle: 'Zoom out' }).addTo(instance);
            L.circleMarker([latitude, longitude], {
                radius: 7, weight: 2, color: '#fff', fillColor: '#4b443d', fillOpacity: 1,
            }).addTo(instance);
            instance.attributionControl.setPrefix(false);
            resizeObserver?.observe(canvas);
            instance.invalidateSize({ pan: false });

            let loadedTiles = 0;
            let failedTiles = 0;
            let hasDisplayedTiles = false;
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
            }).on({
                loading: () => {
                    if (map !== instance) return;
                    loadedTiles = 0;
                    failedTiles = 0;
                    // Keep the neutral loading surface until a real tile arrived;
                    // initializing Leaflet alone is not a successful map load.
                    if (!hasDisplayedTiles) status.hidden = false;
                },
                tileload: () => {
                    if (map !== instance) return;
                    loadedTiles++;
                    hasDisplayedTiles = true;
                    status.hidden = true;
                },
                tileerror: () => { if (map === instance) failedTiles++; },
                load: () => {
                    if (map === instance && failedTiles > 0 && loadedTiles === 0) {
                        showUnavailableMap();
                    }
                },
            }).addTo(instance);
        } catch {
            // Browser network diagnostics are not suppressible, but a failed
            // optional map must not produce an unhandled application error.
            showUnavailableMap();
        } finally {
            opening = false;
        }
    };

    const closeMap = () => dialog.close();
    const restoreOpener = () => {
        if (!disposed && button.isConnected) button.focus({ preventScroll: true });
    };
    const closeOnBackdrop = (event) => {
        if (event.target === dialog) dialog.close();
    };
    button.addEventListener('click', openMap);
    closeButton.addEventListener('click', closeMap);
    dialog.addEventListener('click', closeOnBackdrop);
    dialog.addEventListener('close', restoreOpener);

    return () => {
        disposed = true;
        button.removeEventListener('click', openMap);
        closeButton.removeEventListener('click', closeMap);
        dialog.removeEventListener('click', closeOnBackdrop);
        dialog.removeEventListener('close', restoreOpener);
        destroyMap();
        if (dialog.open) dialog.close();
    };
}

// The native disclosure owns visibility and keyboard interaction. This
// page-local handoff only coordinates the two existing media elements.
function initializeExhibitionCover(disclosure) {
    const cover = disclosure.querySelector('.exhibition-entry__cover > :is(img, video)');
    if (!cover) return null;
    const image = cover instanceof HTMLImageElement ? cover : null;
    const video = cover instanceof HTMLVideoElement ? cover : null;
    const preview = disclosure.querySelector('.exhibition-entry__teaser-media img');
    // Video posters and catalogue previews use the same canonical variant.
    // Reuse that already-rendered image, rather than requesting another one.
    const poster = video?.poster && preview instanceof HTMLImageElement
        && (preview.currentSrc || preview.src) === video.poster ? preview : null;
    const lifetime = new AbortController();
    const options = { signal: lifetime.signal };
    let generation = 0;
    let decoding = false;
    let wasOpen = null;

    const pending = () => !lifetime.signal.aborted && disclosure.open
        && disclosure.dataset.exhibitionCoverState === 'pending';
    const finish = (state) => {
        if (pending()) disclosure.dataset.exhibitionCoverState = state;
    };
    const prepareImage = () => {
        if (!pending() || decoding) return;
        const candidate = image ?? poster;
        if (!candidate?.complete) return;
        if (!candidate.naturalWidth) {
            finish('error');
            return;
        }
        if (typeof candidate.decode !== 'function') {
            finish('ready');
            return;
        }
        const opening = generation;
        decoding = true;
        const settle = (state) => {
            if (lifetime.signal.aborted || opening !== generation) return;
            decoding = false;
            finish(state);
        };
        // A load event is not sufficient: async decoding can still leave
        // the first frame blank. A rejection releases native failure UI.
        Promise.resolve().then(() => candidate.decode()).then(
            () => settle('ready'), () => settle('error'),
        );
    };
    const prepare = () => {
        if (!pending()) return;
        if (video?.error) finish('error');
        else if (video && video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA) finish('ready');
        else prepareImage();
    };
    const synchronize = () => {
        if (wasOpen === disclosure.open) return;
        wasOpen = disclosure.open;
        generation++;
        decoding = false;
        disclosure.dataset.exhibitionCoverState = 'pending';
        if (!disclosure.open) return;
        if (image) image.loading = 'eager';
        if (poster) poster.loading = 'eager';
        prepare();
    };
    const onError = () => finish('error');
    for (const candidate of [image, poster].filter(Boolean)) {
        candidate.addEventListener('load', prepare, options);
        candidate.addEventListener('error', onError, options);
    }
    video?.addEventListener('loadeddata', prepare, options);
    video?.addEventListener('playing', prepare, options);
    video?.addEventListener('error', onError, options);
    disclosure.addEventListener('toggle', synchronize, options);
    synchronize();

    return () => {
        lifetime.abort();
        delete disclosure.dataset.exhibitionCoverState;
    };
}

function initializeExhibitionVideoPreview(button) {
    const details = button.closest('details.exhibition-entry__disclosure');
    const video = details?.querySelector('.exhibition-entry__cover video');
    if (!details || !(video instanceof HTMLVideoElement)) return null;

    // The catalogue preview is a poster, not a miniature player. Clicking
    // its play symbol opens the original Folio and plays the existing video.
    const openAndPlay = (event) => {
        event.preventDefault();
        event.stopPropagation();
        details.open = true;
        const result = video.play();
        result?.catch(() => {
            // Browser media policies can reject play(). The expanded Exhibition
            // cover always has native controls for a manual start.
        });
    };
    button.addEventListener('click', openAndPlay);

    return () => button.removeEventListener('click', openAndPlay);
}

// An Exhibition permalink is a stable public anchor. When preview selection
// changes, open the existing native disclosure before focusing its location.
function initializeExhibitionAnchorFocus() {
    const focus = () => {
        const match = /^#exhibition-(\d+)$/.exec(window.location.hash);
        if (!match) return;
        const entry = document.getElementById('exhibition-' + match[1]);
        if (!entry?.classList.contains('exhibition-entry')) return;
        const disclosure = entry.querySelector(':scope > details.exhibition-entry__disclosure');
        if (disclosure) disclosure.open = true;
        requestAnimationFrame(() => {
            if (entry.isConnected && window.location.hash === match[0]) {
                // Scroll only the Public document. scrollIntoView may also
                // scroll the Admin page when this route is inside its iframe.
                const header = document.querySelector('.site-header');
                const top = entry.getBoundingClientRect().top + window.scrollY
                    - (header?.getBoundingClientRect().height ?? 0);
                window.scrollTo({ top: Math.max(0, top), behavior: 'instant' });
            }
        });
    };
    window.addEventListener('hashchange', focus);
    focus();
    return () => window.removeEventListener('hashchange', focus);
}

export function initializeJournalPresentation() {
    const disposers = [
        ...Array.from(document.querySelectorAll('.exhibition-entry__disclosure'))
            .map(initializeExhibitionCover),
        initializeExhibitionAnchorFocus(),
        ...Array.from(document.querySelectorAll('[data-journal-slideshow], [data-journal-carousel]'))
            .map(initializeSteppedGallery),
        ...Array.from(document.querySelectorAll('[data-exhibition-map-open]'))
            .map(initializeExhibitionMap),
        ...Array.from(document.querySelectorAll('[data-exhibition-video-play]'))
            .map(initializeExhibitionVideoPreview),
    ].filter(Boolean);
    return () => disposers.forEach((dispose) => dispose());
}
