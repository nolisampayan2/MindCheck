const profileForm = document.querySelector('[data-admin-profile-form]');
const profileSubmit = profileForm?.querySelector('button[type="submit"]');
let isSubmittingProfile = false;

if (profileForm instanceof HTMLFormElement && profileSubmit instanceof HTMLButtonElement) {
    profileForm.addEventListener('submit', event => {
        if (isSubmittingProfile) {
            event.preventDefault();
            return;
        }

        if (event.defaultPrevented || !profileForm.checkValidity()) {
            return;
        }

        isSubmittingProfile = true;
        profileForm.setAttribute('aria-busy', 'true');
        profileSubmit.disabled = true;
        profileSubmit.textContent = 'Saving...';
    });
}
