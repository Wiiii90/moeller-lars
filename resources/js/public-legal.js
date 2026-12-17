// Reopen an existing embedded disclosure after a document swap or fragment change.
// The standalone Legal page and Footer links use native anchors.
export function revealLinkedLegalSection(root = document, location = window.location) {
    const id = location.hash?.slice(1) ?? '';
    if (!/^legal-(imprint|privacy|copyright-ai|external-links)$/.test(id)) return;
    const target = root.getElementById?.(id);
    if (target?.tagName === 'DETAILS') target.open = true;
}

export function syncLegalLanguageFragments(root = document, location = window.location) {
    const links = root.querySelectorAll('[data-legal-languages] [data-legal-language-link]');
    if (!links.length) return;

    const section = root.getElementById(location.hash.slice(1));
    const hash = section?.matches('.public-legal-page__copy > [data-legal-section]') ? location.hash : '';
    for (const link of links) {
        const url = new URL(link.href);
        url.hash = hash;
        link.href = url.href;
    }
}
