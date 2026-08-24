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
