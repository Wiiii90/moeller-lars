// Shared by the Footer and Custom Page form. The actual submit and its
// validation remain native/server-owned; Preview renders a non-form group.
export function initializeContactReadiness(root) {
    const surfaces = new Map();
    for (const surface of root.querySelectorAll('[data-contact-composer]')) {
        const send = surface.querySelector('.contact-form__send');
        const fields = [...surface.querySelectorAll('.contact-form__field :is(input, textarea)')];
        if (!send || !fields.length) continue;
        const update = () => {
            send.disabled = fields.some(field => !field.validity.valid || (field.required && !field.value.trim()));
        };
        surfaces.set(surface, update);
        update();
    }
    if (!surfaces.size) return;

    const lifetime = new AbortController();
    const options = { signal: lifetime.signal };
    const updateField = event => surfaces.get(event.target.closest?.('[data-contact-composer]'))?.();
    for (const type of ['input', 'change', 'focusin']) {
        root.addEventListener(type, updateField, options);
    }
    window.addEventListener('pageshow', () => surfaces.forEach(update => update()), options);
    return () => lifetime.abort();
}
