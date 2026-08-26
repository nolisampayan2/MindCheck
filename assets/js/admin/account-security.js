const passwordForm = document.querySelector('[data-admin-password-form]');
const passwordSubmit = passwordForm?.querySelector('button[type="submit"]');
const passwordSubmitContent = passwordSubmit instanceof HTMLButtonElement ? passwordSubmit.innerHTML : '';
let isSubmittingPasswordChange = false;

function setPasswordChangeSubmitting(submitting) {
    if (!(passwordForm instanceof HTMLFormElement) || !(passwordSubmit instanceof HTMLButtonElement)) {
        return;
    }

    isSubmittingPasswordChange = submitting;
    passwordForm.setAttribute('aria-busy', String(submitting));
    passwordSubmit.disabled = submitting;
    passwordSubmit.innerHTML = submitting ? 'Updating...' : passwordSubmitContent;
}

if (passwordForm instanceof HTMLFormElement && passwordSubmit instanceof HTMLButtonElement) {
    passwordForm.addEventListener('submit', event => {
        if (isSubmittingPasswordChange) {
            event.preventDefault();
            return;
        }

        if (event.defaultPrevented || !passwordForm.checkValidity()) {
            setPasswordChangeSubmitting(false);
            return;
        }

        setPasswordChangeSubmitting(true);
        window.queueMicrotask(() => {
            if (event.defaultPrevented) {
                setPasswordChangeSubmitting(false);
            }
        });
    });
}
