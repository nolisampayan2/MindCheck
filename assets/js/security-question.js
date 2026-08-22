document.querySelectorAll("[data-security-visibility-toggle]").forEach(toggle => {
    toggle.addEventListener("click", () => {
        const field = document.getElementById(
            toggle.dataset.securityVisibilityToggle
        );

        if (!field) {
            return;
        }

        const shouldShow = field.type === "password";
        field.type = shouldShow ? "text" : "password";
        toggle.textContent = shouldShow ? "Hide" : "Show";
        toggle.setAttribute("aria-pressed", String(shouldShow));
        toggle.setAttribute(
            "aria-label",
            `${shouldShow ? "Hide" : "Show"} ${toggle.dataset.securityFieldLabel}`
        );
    });
});

const securityQuestionSuccessDialog = document.querySelector(
    ".security-question-success-dialog"
);

if (securityQuestionSuccessDialog) {
    const focusableElements = Array.from(
        securityQuestionSuccessDialog.querySelectorAll(
            "a[href], button:not([disabled])"
        )
    );

    const firstFocusableElement = focusableElements[0];
    const lastFocusableElement = focusableElements[focusableElements.length - 1];

    firstFocusableElement?.focus();

    securityQuestionSuccessDialog.addEventListener("keydown", event => {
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
