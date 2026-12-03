// The two authored moving-gallery presentations share one page-local
// navigation owner. The fixed CSS stage never derives height from the active
// image, so portrait/landscape changes cannot move controls or following text.
function initializeSteppedGallery(root) {
    const slides = Array.from(root.querySelectorAll('[data-journal-slide]'));
    const isCarousel = root.hasAttribute('data-journal-carousel');
    const previous = root.querySelector('[data-journal-slide-prev]');
    const next = root.querySelector('[data-journal-slide-next]');
    const status = root.querySelector('[data-journal-slide-status]');
    let index = 0;
    const fiveEligible = isCarousel && slides.length >= 5;
    let resizeObserver;
    let activeMedia = null;
    let activeCaption = null;
    let captionFrame = 0;

    // Width is based on the widest naturally displayed media in the whole
    // Slideshow, never on the currently selected image. Canonical image and
    // poster dimensions are already present in HTML (no network measurement).
    const fitSlideshowWidth = () => {
        if (isCarousel || slides.length === 0) return;
        const ratios = slides.map((slide) => {
            const media = slide.querySelector('.journal-entry-media > img, .journal-entry-media > video');
            const width = Number(media?.getAttribute('width') || media?.naturalWidth || media?.videoWidth);
            const height = Number(media?.getAttribute('height') || media?.naturalHeight || media?.videoHeight);
            return width > 0 && height > 0 ? width / height : null;
        });
        // For legacy media without usable dimensions, retain the old cap.
        if (ratios.some((ratio) => ratio === null)) {
            root.style.removeProperty('--journal-slideshow-fit-width');
            return;
        }
        const stageHeight = slides[0].getBoundingClientRect().height;
        const rail = parseFloat(getComputedStyle(slides[0]).left) || 0;
        const style = getComputedStyle(root);
        const maxWidth = parseFloat(style.maxWidth);
        const fontSize = parseFloat(style.fontSize);
        if (!(stageHeight > 0 && maxWidth > 0 && fontSize > 0)) return;
        const creditSpace = slides.some((slide) => slide.querySelector('figcaption')) ? 2.5 * fontSize : 0;
        const contentWidth = Math.max(...ratios) * Math.max(1, stageHeight - creditSpace);
        const width = Math.min(maxWidth, Math.max(20 * fontSize, contentWidth + 2 * rail));
        root.style.setProperty('--journal-slideshow-fit-width', `${Math.round(width)}px`);
    };

    // The slot width is intentionally fixed; the actual media inside it is
    // not. Measure only the active image/video and keep the caption on its
    // painted track, even when object-fit adds internal letterboxing.
    const fitCaption = () => {
        captionFrame = 0;
        if (!activeMedia || !activeCaption) return;
        const { width, height } = activeMedia.getBoundingClientRect();
        if (!(width > 0 && height > 0)) return;
        const sourceWidth = activeMedia.naturalWidth || activeMedia.videoWidth || Number(activeMedia.getAttribute('width'));
        const sourceHeight = activeMedia.naturalHeight || activeMedia.videoHeight || Number(activeMedia.getAttribute('height'));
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
        const figure = slides[index]?.querySelector('.journal-entry-media');
        activeCaption = figure?.querySelector(':scope > figcaption') ?? null;
        activeMedia = activeCaption ? figure.querySelector(':scope > :is(img, video)') : null;
        if (activeMedia) resizeObserver?.observe(activeMedia);
        scheduleCaptionFit();
    };
    const onMediaReady = (event) => {
        if (event.target === activeMedia) scheduleCaptionFit();
    };

    // Preload only current and nearby images. The outer pair is needed only
    // when a gallery is eligible for the wide five-item arrangement.
    const prepareNeighbors = () => {
        if (slides.length === 0) return;
        const offsets = fiveEligible ? [-2, -1, 0, 1, 2] : [-1, 0, 1];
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
            if (isCarousel && !active) {
                if (forward === 1) slot = 'next';
                else if (backward === 1) slot = 'previous';
                else if (fiveEligible && forward === 2) slot = 'next-far';
                else if (fiveEligible && backward === 2) slot = 'previous-far';
            }

            slide.hidden = slot === null;
            slide.setAttribute('aria-hidden', active ? 'false' : 'true');
            slide.inert = !active;
            if (slot !== null) slide.dataset.journalSlidePosition = slot;
            else delete slide.dataset.journalSlidePosition;
            if (!active) slide.querySelectorAll('video').forEach((video) => video.pause());
        });
        if (status) status.textContent = `${index + 1} / ${slides.length}`;
        observeActiveCaption();
        // Reconcile the existing Public playback owner immediately when a
        // previously peeked/hidden video becomes the active frame.
        root.dispatchEvent(new Event('journal:gallery-change', { bubbles: true }));
    };

    const goPrevious = () => {
        index = (index - 1 + slides.length) % slides.length;
        render();
    };
    const goNext = () => {
        index = (index + 1) % slides.length;
        render();
    };

    previous?.addEventListener('click', goPrevious);
    next?.addEventListener('click', goNext);
    fitSlideshowWidth();
    const onResize = () => {
        fitSlideshowWidth();
        scheduleCaptionFit();
    };
    window.addEventListener('resize', onResize);
    root.addEventListener('load', onMediaReady, true);
    root.addEventListener('loadedmetadata', onMediaReady, true);
    if (typeof ResizeObserver === 'function') {
        resizeObserver = new ResizeObserver((entries) => {
            if (!isCarousel && entries.some((entry) => entry.target === root.parentElement)) {
                fitSlideshowWidth();
            }
            scheduleCaptionFit();
        });
        if (!isCarousel && root.parentElement) resizeObserver.observe(root.parentElement);
    }
    render();

    return () => {
        previous?.removeEventListener('click', goPrevious);
        next?.removeEventListener('click', goNext);
        window.removeEventListener('resize', onResize);
        root.removeEventListener('load', onMediaReady, true);
        root.removeEventListener('loadedmetadata', onMediaReady, true);
        resizeObserver?.disconnect();
        if (captionFrame) cancelAnimationFrame(captionFrame);
        root.style.removeProperty('--journal-slideshow-fit-width');
        slides.forEach((slide) => {
            slide.querySelector('figcaption')?.style.removeProperty('--journal-caption-width');
            slide.querySelectorAll('video').forEach((video) => video.pause());
        });
    };
}

// Leaflet is a local, version-pinned asset. Only visitors explicitly opening
// an Exhibition map load the library, its stylesheet, or third-party map tiles.
let leafletAssetsPromise;

function loadLeaflet(scriptUrl, stylesheetUrl) {
    if (window.L?.map) return Promise.resolve(window.L);

    leafletAssetsPromise ??= new Promise((resolve, reject) => {
        const style = document.createElement('link');
        style.rel = 'stylesheet';
        style.href = stylesheetUrl;
        const script = document.createElement('script');
        script.src = scriptUrl;
        script.async = true;

        let loaded = 0;
        const ready = () => {
            loaded++;
            if (loaded !== 2) return;
            if (window.L?.map) resolve(window.L);
            else reject(new Error('Leaflet did not initialize'));
        };
        style.addEventListener('load', ready, { once: true });
        script.addEventListener('load', ready, { once: true });
        style.addEventListener('error', () => reject(new Error('Map styles unavailable')), { once: true });
        script.addEventListener('error', () => reject(new Error('Map library unavailable')), { once: true });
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
    let unavailable = false;
    // Observe the map viewport rather than guessing device breakpoints or
    // polling after a device rotation / dialog layout change.
    const resizeObserver = typeof ResizeObserver !== 'undefined'
        ? new ResizeObserver(() => {
            if (dialog.open && map) map.invalidateSize({ pan: false });
        })
        : null;

    // A failed optional map must never change Exhibition data or leave a
    // broken map in the public layout. Hide only this map's UI for this visit.
    const retireUnavailableMap = () => {
        if (unavailable || disposed) return;
        unavailable = true;
        resizeObserver?.disconnect();
        if (map) {
            map.remove();
            map = null;
        }
        if (dialog.open) dialog.close();
        button.remove();
        dialog.remove();
    };

    const openMap = async () => {
        if (unavailable || disposed) return;
        try {
            if (!dialog.open) dialog.showModal();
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
            if (disposed || unavailable || !dialog.isConnected || !dialog.open) return;

            const latitude = Number(canvas.dataset.latitude);
            const longitude = Number(canvas.dataset.longitude);
            if (!Number.isFinite(latitude) || Math.abs(latitude) > 90
                || !Number.isFinite(longitude) || Math.abs(longitude) > 180) {
                throw new Error('Invalid exhibition map coordinates');
            }

            map = L.map(canvas, {
                zoomControl: false,
                scrollWheelZoom: false,
            }).setView([latitude, longitude], 15);

            let loadedTiles = 0;
            let failedTiles = 0;
            let hasDisplayedTiles = false;
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap contributors</a>',
            }).on({
                loading: () => {
                    loadedTiles = 0;
                    failedTiles = 0;
                    // Keep the neutral loading surface until a real tile arrived;
                    // initializing Leaflet alone is not a successful map load.
                    if (!hasDisplayedTiles) status.hidden = false;
                },
                tileload: () => {
                    loadedTiles++;
                    hasDisplayedTiles = true;
                    status.hidden = true;
                },
                tileerror: () => { failedTiles++; },
                load: () => {
                    if (failedTiles > 0 && loadedTiles === 0) retireUnavailableMap();
                },
            }).addTo(map);

            L.control.zoom({ position: 'topright', zoomInTitle: 'Zoom in', zoomOutTitle: 'Zoom out' }).addTo(map);
            L.circleMarker([latitude, longitude], {
                radius: 7, weight: 2, color: '#fff', fillColor: '#4b443d', fillOpacity: 1,
            }).addTo(map);
            map.attributionControl.setPrefix(false);
            resizeObserver?.observe(canvas);
            map.invalidateSize({ pan: false });
        } catch {
            // Browser network diagnostics are not suppressible, but a failed
            // optional map must not produce an unhandled application error.
            retireUnavailableMap();
        } finally {
            opening = false;
        }
    };

    const closeMap = () => dialog.close();
    const closeOnBackdrop = (event) => {
        if (event.target === dialog) dialog.close();
    };
    button.addEventListener('click', openMap);
    closeButton.addEventListener('click', closeMap);
    dialog.addEventListener('click', closeOnBackdrop);

    return () => {
        disposed = true;
        button.removeEventListener('click', openMap);
        closeButton.removeEventListener('click', closeMap);
        dialog.removeEventListener('click', closeOnBackdrop);
        resizeObserver?.disconnect();
        if (map) map.remove();
        if (dialog.open) dialog.close();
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
    const pauseWhenClosed = () => {
        if (!details.open) video.pause();
    };
    button.addEventListener('click', openAndPlay);
    details.addEventListener('toggle', pauseWhenClosed);

    return () => {
        button.removeEventListener('click', openAndPlay);
        details.removeEventListener('toggle', pauseWhenClosed);
        video.pause();
    };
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
