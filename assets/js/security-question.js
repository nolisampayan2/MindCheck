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
