import '../css/surface-tokens.css';
import '../css/app.css';
import '../css/public-content.css';
import '../css/public-presentation.css';
import '../css/custom-pages.css';
import '../css/journal-presentation.css';
import '../css/rich-text-spacing.css';
import '../css/rich-text-social-icons.css';

import { initializeArtworkViewer } from './artwork-viewer.js';
import { initializeGalleryImageLoading } from './public-gallery-loading.js';
import { initializeGalleryBatches } from './public-gallery-batches.js';
import { initializeGalleryHero } from './gallery-hero.js';
import { initializePublicMediaPlayback } from './public-media-playback.js';
import { initializeJournalPresentation } from './journal-presentation.js';
import { initializeMatomoTracking } from './matomo.js';
import { initializePublicNavigation } from './public-navigation.js';
import { initializePublicHeader } from './public-header.js';
import { applyPublicLayoutFromMeta, initializePublicSpaLinks } from './public-spa.js';
import { revealLinkedLegalSection, syncLegalLanguageFragments } from './public-legal.js';
import { initializeContactReadiness } from './public-contact.js';
import { initializeFooterContact } from './public-footer.js';
import { initializeIndependentColumns } from './public-column-flow.js';

// The module and delegation are loaded once. Page-local resources aren't.
let currentContent = null;
let disposers = [];

function disposePage() {
    for (const dispose of disposers) dispose?.();
    disposers = [];
    currentContent = null;
}

function initializePage() {
    const content = document.querySelector('#content');
    if (!content || content === currentContent) return;
    disposePage();
    currentContent = content;
    const root = document.body;
    disposers.push(initializeArtworkViewer(root));
    disposers.push(initializeGalleryImageLoading(root));
    disposers.push(initializeGalleryHero(root));
    disposers.push(initializePublicMediaPlayback(root));
    disposers.push(initializeJournalPresentation());
    disposers.push(initializeMatomoTracking(root));
    disposers.push(initializeFooterContact(root));
    disposers.push(initializeContactReadiness(root));
    const contactFeedback = root.querySelector('[data-public-contact-feedback]');
    if (contactFeedback) {
        let dismissalTimer;
        const cancelDismissal = () => window.clearTimeout(dismissalTimer);
        const scheduleDismissal = () => {
            cancelDismissal();
            if (!contactFeedback.open || contactFeedback.matches(':hover, :focus-within')) return;
            dismissalTimer = window.setTimeout(() => {
                if (contactFeedback.open) contactFeedback.close();
            }, 6000);
        };
        const disposeFeedback = () => {
            cancelDismissal();
            contactFeedback.remove();
        };
        contactFeedback.addEventListener('mouseenter', cancelDismissal);
        contactFeedback.addEventListener('mouseleave', scheduleDismissal);
        contactFeedback.addEventListener('focusin', cancelDismissal);
        contactFeedback.addEventListener('focusout', (event) => {
            if (!contactFeedback.contains(event.relatedTarget)) scheduleDismissal();
        });
        contactFeedback.addEventListener('close', disposeFeedback, { once: true });
        scheduleDismissal();
        disposers.push(disposeFeedback);
    }
    disposers.push(initializePublicHeader());
    disposers.push(initializePublicNavigation());
    disposers.push(initializeGalleryBatches(root));
    disposers.push(initializeIndependentColumns(root));
    updateLegalFragment();
}

function updateLegalFragment() {
    revealLinkedLegalSection();
    syncLegalLanguageFragments();
}

document.addEventListener('livewire:navigating', (event) => {
    disposePage();
    event.detail.onSwap?.(applyPublicLayoutFromMeta);
});
document.addEventListener('livewire:navigated', initializePage);
window.addEventListener('hashchange', updateLegalFragment);

initializePublicSpaLinks();
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializePage, { once: true });
} else {
    initializePage();
}
