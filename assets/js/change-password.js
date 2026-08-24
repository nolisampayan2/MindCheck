document.querySelectorAll("[data-password-toggle]").forEach(toggle => {
    toggle.addEventListener("click", () => {
        const field = document.getElementById(toggle.dataset.passwordToggle);

        if (!field) {
            return;
        }

        const shouldShow = field.type === "password";
        field.type = shouldShow ? "text" : "password";
        toggle.textContent = shouldShow ? "Hide" : "Show";
        toggle.setAttribute("aria-pressed", String(shouldShow));

        const fieldName = field.id === "current_password"
            ? "current password"
            : field.id === "new_password"
                ? "new password"
                : "confirmed new password";

        toggle.setAttribute(
            "aria-label",
            `${shouldShow ? "Hide" : "Show"} ${fieldName}`
        );
    });
});

const changePasswordForm = document.querySelector(".security-form");
const changePasswordSubmit = changePasswordForm
    ? changePasswordForm.querySelector(".security-save-btn")
    : null;
const changePasswordSubmitIdleContent = changePasswordSubmit instanceof HTMLButtonElement
    ? changePasswordSubmit.innerHTML
    : "";
let isChangingPassword = false;

const setChangingPassword = submitting => {
    if (!(changePasswordForm instanceof HTMLFormElement)
        || !(changePasswordSubmit instanceof HTMLButtonElement)) {
        return;
    }

    isChangingPassword = submitting;
    changePasswordSubmit.disabled = submitting;
    changePasswordForm.setAttribute("aria-busy", String(submitting));
    if (submitting) {
        changePasswordSubmit.textContent = "Updating...";
    } else {
        changePasswordSubmit.innerHTML = changePasswordSubmitIdleContent;
    }
};

if (changePasswordForm instanceof HTMLFormElement
    && changePasswordSubmit instanceof HTMLButtonElement) {
    changePasswordForm.addEventListener("submit", event => {
        if (isChangingPassword) {
            event.preventDefault();
            return;
        }

        if (event.defaultPrevented || !changePasswordForm.checkValidity()) {
            setChangingPassword(false);
            return;
        }

        setChangingPassword(true);

        window.queueMicrotask(() => {
            if (event.defaultPrevented) {
                setChangingPassword(false);
            }
        });
    });
}
