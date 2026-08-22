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

const passwordSuccessDialog = document.querySelector(".password-success-dialog");

if (passwordSuccessDialog) {
    const focusableElements = Array.from(
        passwordSuccessDialog.querySelectorAll("a[href], button:not([disabled])")
    );

    const firstFocusableElement = focusableElements[0];
    const lastFocusableElement = focusableElements[focusableElements.length - 1];

    firstFocusableElement?.focus();

    passwordSuccessDialog.addEventListener("keydown", event => {
        if (event.key !== "Tab" || focusableElements.length === 0) {
            return;
        }

        if (event.shiftKey && document.activeElement === firstFocusableElement) {
            event.preventDefault();
            lastFocusableElement.focus();
        } else if (!event.shiftKey && document.activeElement === lastFocusableElement) {
            event.preventDefault();
            firstFocusableElement.focus();
        }
    });
}
