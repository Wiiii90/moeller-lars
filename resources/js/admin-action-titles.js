const actionSelector = '.admin-action, .admin-add-row, .admin-drag-handle';

function normalizedText(value) {
    return String(value ?? '').replace(/\s+/g, ' ').trim();
}

function semanticActionLabel(action) {
    const explicitLabel = action.querySelector('.admin-action__label')?.textContent
        || action.querySelector('.admin-selection__trigger-text')?.textContent;

    if (normalizedText(explicitLabel) !== '') {
        return normalizedText(explicitLabel);
    }

    if (action.classList.contains('admin-add-row')) {
        const addLabel = action.querySelector(':scope > span:last-child')?.textContent;
        if (normalizedText(addLabel) !== '') {
            return normalizedText(addLabel);
        }
    }

    const text = normalizedText(action.textContent);
    if (text !== '' && ! /^[↑↓+⋮\s]+$/u.test(text)) {
        return text;
    }

    return normalizedText(action.getAttribute('aria-label'));
}

function enhanceAction(action) {
    if (! (action instanceof HTMLElement)) return;

    const label = semanticActionLabel(action);
    if (label === '') return;

    if (! action.hasAttribute('title')) {
        action.setAttribute('title', label);
    }

    if (! action.hasAttribute('aria-label')) {
        action.setAttribute('aria-label', label);
    }
}

function enhanceActionTree(root) {
    if (! (root instanceof Element || root instanceof Document)) return;

    if (root instanceof Element && root.matches(actionSelector)) {
        enhanceAction(root);
    }

    for (const action of root.querySelectorAll(actionSelector)) {
        enhanceAction(action);
    }
}

enhanceActionTree(document);

new MutationObserver((records) => {
    for (const record of records) {
        for (const node of record.addedNodes) {
            if (node instanceof Element) {
                enhanceActionTree(node);
            }
        }
    }
}).observe(document.documentElement, {
    childList: true,
    subtree: true,
});

// Select titles are read from the current DOM on demand, not cached from an
// earlier Livewire render. Do not overwrite an explicitly authored tooltip.
const nativeSelectSelector = 'select:not([multiple]):is(:not([size]), [size="1"]):not(.admin-live-preview__device-select, .media-workspace__view-select)';
const selectTriggerSelector = '.fi-select-input-ctn:not(.fi-select-input-ctn-multiple) > .fi-select-input-btn:not(.admin-media-picker__trigger)';
const selectOptionSelector = '.fi-select-input-option';
const ownedControlTitles = new WeakMap();

function setControlTitle(element, value) {
    const label = normalizedText(value);
    const existing = element.getAttribute('title');
    if (existing !== null && existing !== ownedControlTitles.get(element)) return;
    if (label === '') {
        element.removeAttribute('title');
        ownedControlTitles.delete(element);
        return;
    }
    element.setAttribute('title', label);
    ownedControlTitles.set(element, label);
}

function refreshSelectTitle(event) {
    if (!(event.target instanceof Element)) return;
    const native = event.target.closest(nativeSelectSelector);
    if (native) {
        setControlTitle(native, native.selectedOptions[0]?.label);
        // Browser-managed popups retain their native behavior. Customizable
        // native pickers can also expose the option's own title.
        if (event.type !== 'change') {
            for (const option of native.options) setControlTitle(option, option.label);
        }
        return;
    }

    const option = event.target.closest(selectOptionSelector);
    if (option) {
        setControlTitle(option, option.querySelector('.fi-select-input-option-label, :scope > span')?.textContent);
        return;
    }

    const trigger = event.target.closest(selectTriggerSelector);
    if (trigger) {
        setControlTitle(trigger, trigger.querySelector('.fi-select-input-value-label')?.textContent);
    }
}

// Compact fields truncate only the text track. Help's own trigger and
// tooltip remain independent; title text must not contain Help descriptions.
const compactTextSelector = '[data-admin-inline-text], .admin-option-panel__heading, .admin-option-panel .fi-fo-field-label-content, .admin-option-panel .fi-fo-checkbox-list-option-label, .admin-visual-stage__field-scroll .fi-fo-field-label-content';

function refreshCompactTextTitle(event) {
    if (!(event.target instanceof Element) || event.target.closest('.admin-help')) return;
    const label = event.target.closest(compactTextSelector)
        ?? event.target.closest('th, .admin-partial-date__trigger, .fi-fo-field-label, .admin-option-panel .fi-fo-checkbox-list-option')?.querySelector(compactTextSelector);
    if (!label) return;

    const help = label.querySelector('[data-admin-full-label]');
    if (help) {
        const text = help.querySelector('.admin-form-label-with-help__text');
        if (text) setControlTitle(text, text.scrollWidth > text.clientWidth ? help.dataset.adminFullLabel : '');
        return;
    }

    setControlTitle(label, label.scrollWidth > label.clientWidth ? label.textContent : '');
}

for (const event of ['pointerover', 'focusin', 'change']) {
    document.addEventListener(event, refreshSelectTitle, true);
    document.addEventListener(event, refreshCompactTextTitle, true);
}
