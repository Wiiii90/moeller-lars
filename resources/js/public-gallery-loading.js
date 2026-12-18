// Gallery Artwork cards carry one native lazy-loaded src. Server batches
// limit initial markup; no second image-fetch queue or <noscript> duplicate.
// Fitted pages and scrolling Gallery cards use the same shallow reading
// room rule: the actual reading area's proportions, not a viewport height
// cutoff, determine when the adjacent arrangement is suitable.
// A wide image may be width-limited; never overflow or crop it.
export function adjacentCaptionFit(width, height, aspect, rem) {
    const minimum = 12 * rem;
    const gap = .75 * rem;
    if (!(height > 0 && aspect > 0 && width >= 1.6 * height
        && width >= minimum + gap + 8 * rem)) return null;
    const imageWidth = Math.min(height * aspect, width - minimum - gap);
    return {
        imageWidth,
        captionWidth: Math.min(16 * rem, width - imageWidth - gap),
    };
}

/* The shared fitted-media owner. Both a Gallery's individual Artwork and
   Home's currently visible Hero slide use the same measured width/height
   budget, so captions and bottom padding cannot diverge between templates. */
function fitMedia(page, owner, availableWidth, sourceWidth, sourceHeight, footer, controls, fitStyle) {
    const reveal = page.querySelector(':scope > .public-content-reveal');
    const viewportHeight = (reveal && Number.parseFloat(getComputedStyle(reveal, '::before').height))
        || document.documentElement.clientHeight;
    const pageStyle = getComputedStyle(page);
    const outerHeight = (element) => {
        if (!element) return 0;
        const style = getComputedStyle(element);
        if (style.display === 'none') return 0;
        return element.getBoundingClientRect().height
            + (Number.parseFloat(style.marginTop) || 0)
            + (Number.parseFloat(style.marginBottom) || 0);
    };
    // The media group may overflow during its initial fit and move its own
    // rectangle. The Page top plus visible heading/folio heights is stable.
    const heading = reveal?.querySelector(':scope > .public-page-heading');
    const folio = owner.querySelector('.artwork-folio');
    const frame = page.closest('.public-paper-frame');
    // Measure against the first Page frame, not the current scroll position.
    const stageStart = page.getBoundingClientRect().top - (frame?.getBoundingClientRect().top ?? -window.scrollY)
        + (Number.parseFloat(pageStyle.paddingTop) || 0)
        + outerHeight(heading) + outerHeight(folio);
    const imageTop = Math.max(0, stageStart);
    // Include the Page frame's real lower gap in the same viewport budget,
    // so only an actual Footer or overflowing content adds scroll.
    const pageEndGap = frame ? Number.parseFloat(getComputedStyle(frame).paddingBottom) || 0 : 0;
    const fixedReserve = outerHeight(controls)
        + (Number.parseFloat(pageStyle.paddingBottom) || 0)
        + pageEndGap;
    const mediaHeight = viewportHeight - imageTop - fixedReserve;
    const aspect = sourceWidth / sourceHeight;
    const rem = Number.parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
    const adjacent = footer ? adjacentCaptionFit(availableWidth, mediaHeight, aspect, rem) : null;

    // The decision never depends on the previously fitted caption height.
    if (adjacent) {
        fitStyle.setProperty('--public-fitted-image-width', Math.max(1, Math.floor(adjacent.imageWidth)) + 'px');
        fitStyle.setProperty('--public-fitted-caption-width', Math.floor(adjacent.captionWidth) + 'px');
        page.dataset.fittedCaption = 'side';
        return;
    }

    // Restore the normal composition before measuring its caption. Do not
    // use the adjacent track's dimensions as input to the stacked layout.
    if (page.dataset.fittedCaption === 'side') {
        delete page.dataset.fittedCaption;
        fitStyle.removeProperty('--public-fitted-caption-width');
        fitStyle.setProperty('--public-fitted-image-width', Math.floor(availableWidth) + 'px');
    }
    const reserveBelow = outerHeight(footer) + fixedReserve;
    const remaining = viewportHeight - imageTop - reserveBelow;
    // Exceptionally long Artwork information may scroll below the Page.
    // Never shrink the image toward zero through a feedback loop where its
    // narrower caption track creates still more wrapped metadata lines.
    const minimumMediaHeight = Math.min(240, viewportHeight * .3);
    const heightForImage = Math.max(
        minimumMediaHeight, remaining > 0 ? remaining : viewportHeight - reserveBelow,
    );
    fitStyle.setProperty('--public-fitted-image-width', Math.max(1, Math.floor(Math.min(availableWidth, heightForImage * aspect))) + 'px');
}

function clearMediaFit(page, fitStyle) {
    if (page) delete page.dataset.fittedCaption;
    fitStyle?.removeProperty('--public-fitted-image-width');
    fitStyle?.removeProperty('--public-fitted-caption-width');
    fitStyle?.removeProperty('--public-fitted-paper-width');
}

function fittedStyleRule() {
    const stylesheet = [...document.querySelectorAll('style[data-public-layout-style]')].at(-1)?.sheet;
    return [...(stylesheet?.cssRules ?? [])].find((rule) => rule.selectorText === ':root')?.style ?? null;
}

// The same Artwork image lifecycle also resolves the short-lived native ALT
// placeholder on detail routes. The server owns the pending state so the
// placeholder is hidden before JavaScript starts, including during SPA swaps.
function revealDecodedImage(image, key, signal) {
    const source = image.currentSrc || image.src;
    const done = () => {
        if (signal.aborted || (image.currentSrc || image.src) !== source) return;
        image.dataset[key] = image.naturalWidth > 0 ? 'ready' : 'error';
    };
    if (image.naturalWidth <= 0 || typeof image.decode !== 'function') {
        done();
        return null;
    }
    try {
        // Callers can keep a speculative request's budget occupied until
        // the actual image is ready to paint, not merely until bytes arrive.
        return image.decode().then(done, done);
    } catch {
        done();
        return null;
    }
}

function initializeArtworkDetailMedia(root) {
    const media = root.querySelector?.('.artwork-detail__media-stage :is(.artwork-detail__image, .artwork-detail__video)');
    if (!media) return () => {};

    const image = media.matches('.artwork-detail__image') ? media : null;
    const lifetime = new AbortController();
    const page = media.closest('#content');
    const detail = media.closest('.artwork-detail');
    const stage = detail?.querySelector('.artwork-detail__media-stage');
    const fitStyle = fittedStyleRule();
    let frameRequest = 0;

    const clearFit = () => clearMediaFit(page, fitStyle);

    const fit = () => {
        if (lifetime.signal.aborted || !fitStyle || !page || !detail || !stage) return;
        // Available poster attributes provide an immediate stable ratio;
        // older videos fall back to their actual decoded metadata.
        const sourceWidth = Number(media.getAttribute('width'))
            || Number(image?.naturalWidth) || Number(media.videoWidth) || 0;
        const sourceHeight = Number(media.getAttribute('height'))
            || Number(image?.naturalHeight) || Number(media.videoHeight) || 0;
        if (sourceWidth <= 0 || sourceHeight <= 0) return;

        fitMedia(
            page, detail, Math.max(1, detail.getBoundingClientRect().width),
            sourceWidth, sourceHeight, detail.querySelector('.artwork-detail__footer'),
            detail.querySelector('.artwork-detail__viewer-trigger--video-action'), fitStyle,
        );
    };

    const scheduleFit = () => {
        if (frameRequest) cancelAnimationFrame(frameRequest);
        frameRequest = requestAnimationFrame(() => {
            frameRequest = 0;
            fit();
        });
    };

    if (page?.classList.contains('site-content--fitted-artwork') && fitStyle) {
        fit();
        window.addEventListener('resize', scheduleFit, { passive: true, signal: lifetime.signal });
        // Fonts and folio/navigation can settle after the initial layout.
        scheduleFit();
        document.fonts?.ready?.then(() => {
            if (!lifetime.signal.aborted) scheduleFit();
        });
        // An old video may have no poster dimensions; fit its real frame once
        // native metadata resolves, without creating a second video fitter.
        media.addEventListener('loadedmetadata', scheduleFit, { signal: lifetime.signal });
    }

    if (image) {
        const ready = () => revealDecodedImage(image, 'artworkImageState', lifetime.signal);
        const failed = () => {
            image.dataset.artworkImageState = 'error';
        };
        image.addEventListener('load', ready, { signal: lifetime.signal });
        image.addEventListener('error', failed, { signal: lifetime.signal });
        if (image.complete) ready();
    }

    return () => {
        lifetime.abort();
        if (frameRequest) cancelAnimationFrame(frameRequest);
        clearFit();
    };
}

/* Home switches among already-present slides. Fit only the active member
   using exactly the same General content/viewport/metadata calculation as
   an individual Artwork. No inline style attributes or extra style owners. */
function initializeGalleryHeroFitting(root) {
    const page = root.querySelector?.('#content.site-content--gallery-hero-fitted');
    const group = page?.querySelector('.gallery-hero-presentation');
    const fitStyle = fittedStyleRule();
    if (!page || !group || !fitStyle) return () => {};

    const lifetime = new AbortController();
    let frameRequest = 0;
    const fit = () => {
        if (lifetime.signal.aborted) return;
        const active = [...group.querySelectorAll(':scope > [data-gallery-hero-slide]')]
            .find((slide) => !slide.hidden);
        const owner = active?.querySelector('.artwork-card');
        const media = owner?.querySelector('.artwork-card__composition--gallery-hero :is(.artwork-card__image, .artwork-card__video)');
        if (!owner || !media) {
            clearMediaFit(page, fitStyle);
            return;
        }

        const width = Number(media.getAttribute('width')) || Number(media.naturalWidth)
            || Number(media.videoWidth) || 0;
        const height = Number(media.getAttribute('height')) || Number(media.naturalHeight)
            || Number(media.videoHeight) || 0;
        if (width <= 0 || height <= 0) {
            clearMediaFit(page, fitStyle);
            return;
        }
        fitMedia(
            page, owner, Math.max(1, owner.getBoundingClientRect().width),
            width, height, owner.querySelector('.artwork-card__footer'),
            owner.querySelector('.public-video__controls'), fitStyle,
        );
    };
    const schedule = () => {
        if (frameRequest) cancelAnimationFrame(frameRequest);
        frameRequest = requestAnimationFrame(() => {
            frameRequest = 0;
            fit();
        });
    };

    fit();
    window.addEventListener('resize', schedule, { passive: true, signal: lifetime.signal });
    group.addEventListener('gallery-hero-change', schedule, { signal: lifetime.signal });
    group.addEventListener('load', schedule, { capture: true, signal: lifetime.signal });
    group.addEventListener('loadedmetadata', schedule, { capture: true, signal: lifetime.signal });
    // A media-width change can wrap long captions into additional lines.
    // Re-measure their real height without adding a separate fitting owner.
    const footerObserver = typeof ResizeObserver === 'function'
        ? new ResizeObserver(schedule) : null;
    group.querySelectorAll('.artwork-card__footer, .public-video__controls').forEach((element) => {
        footerObserver?.observe(element);
    });
    document.fonts?.ready?.then(() => {
        if (!lifetime.signal.aborted) schedule();
    });
    return () => {
        lifetime.abort();
        footerObserver?.disconnect();
        if (frameRequest) cancelAnimationFrame(frameRequest);
        clearMediaFit(page, fitStyle);
    };
}

// The scrolling Gallery retains its aspect-derived card widths and drift.
// Only the adjacent composition uses the reading height below the sticky
// header. Card width also reflects an embedded Custom Page Layout area.
function initializeGalleryCaptionFitting(root) {
    if (!root.querySelector?.('.artwork-list')) return () => {};
    const fitStyle = fittedStyleRule();
    if (!fitStyle) return () => {};

    const lifetime = new AbortController();
    const header = root.querySelector('.site-header');
    const selector = '.artwork-list > .artwork-card--gallery-dimensioned';
    // Only a standalone Gallery opens at the top of the Page. An embedded
    // Gallery may begin anywhere in an editorial stream.
    const first = root.querySelector('#content > .public-content-reveal > .artwork-list > .artwork-card--gallery-dimensioned:first-child');
    const page = first?.closest('#content');
    const paper = page?.closest('.public-paper-frame');
    const cards = new Set();
    const widths = new WeakMap();
    let frame = 0;
    const heading = page?.querySelector(':scope > .public-content-reveal > .public-page-heading');
    const heights = new WeakMap();
    const fit = () => {
        frame = 0;
        if (lifetime.signal.aborted) return;
        const rem = Number.parseFloat(getComputedStyle(document.documentElement).fontSize) || 16;
        const viewportHeight = window.visualViewport?.height ?? window.innerHeight;
        // A scrolling card occupies the reading viewport independently of
        // the Page's first/last insets. Keep one rem above and below.
        const mediaHeight = Math.floor(viewportHeight - (header?.getBoundingClientRect().height ?? 0) - 2 * rem);
        const decisions = [...cards].map(card => {
            const aspect = Number(card.dataset.galleryMediaAspect);
            const width = card.getBoundingClientRect().width;
            const footer = card.querySelector(':scope > .artwork-card__composition > .artwork-card__footer');
            return [card, Boolean(footer && adjacentCaptionFit(width, mediaHeight, aspect, rem))];
        });
        const height = Math.max(0, mediaHeight) + 'px';
        if (fitStyle.getPropertyValue('--public-gallery-available-height') !== height) {
            fitStyle.setProperty('--public-gallery-available-height', height);
        }
        for (const [card, side] of decisions) {
            if (side) card.dataset.fittedCaption = 'side';
            else delete card.dataset.fittedCaption;
        }

        if (first && page) {
            // Use the initial document position, not the current scroll
            // offset or the sticky header's displaced viewport position.
            const top = first.getBoundingClientRect().top
                - (paper?.getBoundingClientRect().top ?? -window.scrollY);
            const bottomInset = Number.parseFloat(getComputedStyle(page).paddingBottom) || 0;
            const room = Math.max(1, Math.floor(viewportHeight - top - bottomInset));
            const setLimit = value => {
                const px = Math.max(1, Math.floor(value)) + 'px';
                if (fitStyle.getPropertyValue('--public-gallery-first-height') !== px) {
                    fitStyle.setProperty('--public-gallery-first-height', px);
                }
            };
            const composition = first.querySelector(':scope > .artwork-card__composition');
            const footer = composition?.querySelector(':scope > .artwork-card__footer');
            const controls = composition?.querySelector(':scope > .public-video__controls');
            const outerHeight = node => {
                if (!node) return 0;
                const style = getComputedStyle(node);
                if (style.display === 'none') return 0;
                return node.getBoundingClientRect().height
                    + (Number.parseFloat(style.marginTop) || 0)
                    + (Number.parseFloat(style.marginBottom) || 0);
            };
            // The first Artwork uses the same proportions and presentation
            // mode as later cards, but cannot spend the space above it twice.
            // Reset the bound before measuring actual wrapped information.
            let limit = room;
            setLimit(limit);
            if (first.dataset.fittedCaption === 'side' && outerHeight(footer) + outerHeight(controls) > room) {
                // Exceptionally long captions cannot fit next to the first
                // image. Keep the image visible and let the text scroll below.
                delete first.dataset.fittedCaption;
            }
            if (composition) {
                // Width changes can wrap a stacked caption. Re-evaluate only
                // while the limit decreases, never chase a growing caption
                // down to a vanishing image. The image itself always fits.
                for (let pass = 0; pass < 4; pass++) {
                    const overflow = composition.getBoundingClientRect().height - room;
                    if (overflow <= 1) break;
                    const next = Math.floor(limit - overflow);
                    const textHeight = outerHeight(footer) + outerHeight(controls);
                    if (next < Math.min(room, textHeight)) break;
                    limit = next;
                    setLimit(limit);
                }
            }
        }
    };
    const schedule = () => {
        if (!frame) frame = requestAnimationFrame(fit);
    };
    // Width can change within an authored column without a window resize.
    // Ignore card-height notifications caused by our own composition.
    const observer = typeof ResizeObserver === 'function' ? new ResizeObserver(entries => {
        let changed = false;
        for (const entry of entries) {
            if (entry.target === header || entry.target === heading) {
                if (heights.get(entry.target) !== entry.contentRect.height) {
                    heights.set(entry.target, entry.contentRect.height);
                    changed = true;
                }
            } else if (widths.get(entry.target) !== entry.contentRect.width) {
                widths.set(entry.target, entry.contentRect.width);
                changed = true;
            }
        }
        if (changed) schedule();
    }) : null;
    const track = card => {
        if (cards.has(card) || (card !== first && !card.querySelector(':scope > .artwork-card__composition > .artwork-card__footer'))) return;
        cards.add(card);
        observer?.observe(card);
    };
    root.querySelectorAll(selector).forEach(track);
    if (header) observer?.observe(header);
    if (heading) observer?.observe(heading);
    document.fonts?.ready?.then(() => {
        if (!lifetime.signal.aborted) schedule();
    });
    window.addEventListener('resize', schedule, { passive: true, signal: lifetime.signal });
    window.visualViewport?.addEventListener('resize', schedule, { passive: true, signal: lifetime.signal });
    root.addEventListener('gallery:items-appended', event => {
        for (const element of event.detail.elements) {
            if (element.matches(selector)) track(element);
        }
        schedule();
    }, { signal: lifetime.signal });
    fit();
    return () => {
        lifetime.abort();
        observer?.disconnect();
        if (frame) cancelAnimationFrame(frame);
        for (const card of cards) delete card.dataset.fittedCaption;
        fitStyle.removeProperty('--public-gallery-available-height');
        fitStyle.removeProperty('--public-gallery-first-height');
    };
}

export function initializeGalleryImageLoading(root = document) {
    const disposeDetail = initializeArtworkDetailMedia(root);
    const disposeGalleryHero = initializeGalleryHeroFitting(root);
    const disposeGalleryCaptions = initializeGalleryCaptionFitting(root);
    const disposeFitted = () => {
        disposeDetail();
        disposeGalleryHero();
        disposeGalleryCaptions();
    };
    const images = new Set(root.querySelectorAll('.artwork-card__image'));
    if (images.size === 0 && !root.querySelector?.('[data-gallery-infinite]')) return disposeFitted;

    const lifetime = new AbortController();
    const settled = (event) => {
        const image = event.target;
        if (lifetime.signal.aborted || !images.has(image)) return;
        if (event.type === 'error') {
            // Preserve the canonical ALT text on a genuine media failure.
            image.dataset.galleryImageState = 'error';
        } else {
            revealDecodedImage(image, 'galleryImageState', lifetime.signal);
        }
    };

    // Every image already has its canonical src. Hide native ALT rendering
    // until decoding finishes while intrinsic dimensions reserve its space.
    root.addEventListener('load', settled, { capture: true, signal: lifetime.signal });
    root.addEventListener('error', settled, { capture: true, signal: lifetime.signal });

    const track = (image) => {
        if (images.has(image) && image.dataset.galleryImageState === 'ready') return;
        images.add(image);
        if (image.src && image.complete) {
            revealDecodedImage(image, 'galleryImageState', lifetime.signal);
        }
    };
    images.forEach(track);

    // Server-rendered batches enter the same decode/error lifecycle.
    // Browser-native loading="lazy" also works when JavaScript is disabled.
    root.addEventListener('gallery:items-appended', (event) => {
        for (const element of event.detail.elements) {
            element.querySelectorAll('.artwork-card__image').forEach(track);
        }
    }, { signal: lifetime.signal });

    return () => {
        lifetime.abort();
        disposeFitted();
    };
}
