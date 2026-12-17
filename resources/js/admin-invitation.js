const token = window.location.hash.slice(1);
const form = document.querySelector('[data-admin-invitation-form]');

if (form) {
    const field = form.elements.namedItem('invitation');
    const submit = form.querySelector('button[type="submit"]');
    const feedback = form.querySelector('[data-admin-invitation-feedback]');

    if (/^[A-Za-z0-9]{64}$/.test(token)) {
        field.value = token;
        window.history.replaceState(null, '', window.location.pathname);
        submit.disabled = false;
    } else {
        feedback.textContent = form.dataset.missingCode;
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (submit.disabled) return;
        submit.disabled = true;
        feedback.textContent = '';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json' },
            });
            if (response.ok) {
                window.location.assign(form.dataset.login);
                return;
            }
            if (response.status === 422) {
                const { errors } = await response.json();
                feedback.textContent = Object.values(errors ?? {}).flat().join(' ') || form.dataset.failure;
            } else {
                feedback.textContent = form.dataset.failure;
            }
        } catch {
            feedback.textContent = form.dataset.failure;
        } finally {
            submit.disabled = false;
        }
    });
}
