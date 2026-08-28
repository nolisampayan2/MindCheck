(() => {
    const form = document.querySelector('[data-admin-recovery-request-form], [data-admin-recovery-verify-form], [data-admin-recovery-reset-form]');
    if (!form) {
        return;
    }

    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === 'true') {
            event.preventDefault();
            return;
        }

        const submitButton = form.querySelector('button[type="submit"]');
        if (!(submitButton instanceof HTMLButtonElement)) {
            return;
        }

        form.dataset.submitting = 'true';
        submitButton.disabled = true;
        submitButton.setAttribute('aria-busy', 'true');
        const label = form.dataset.busyLabel;
        if (label) {
            submitButton.querySelector('span')?.replaceChildren(label);
        }
    });
})();
