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

const securityQuestionForm = document.querySelector(".security-question-page form");
const securityQuestionSubmit = securityQuestionForm
    ? securityQuestionForm.querySelector(".security-save-btn")
    : null;
const securityQuestionSubmitIdleContent = securityQuestionSubmit instanceof HTMLButtonElement
    ? securityQuestionSubmit.innerHTML
    : "";
let isUpdatingSecurityQuestion = false;

const setUpdatingSecurityQuestion = submitting => {
    if (!(securityQuestionForm instanceof HTMLFormElement)
        || !(securityQuestionSubmit instanceof HTMLButtonElement)) {
        return;
    }

    isUpdatingSecurityQuestion = submitting;
    securityQuestionSubmit.disabled = submitting;
    securityQuestionForm.setAttribute("aria-busy", String(submitting));
    if (submitting) {
        securityQuestionSubmit.textContent = "Updating...";
    } else {
        securityQuestionSubmit.innerHTML = securityQuestionSubmitIdleContent;
    }
};

if (securityQuestionForm instanceof HTMLFormElement
    && securityQuestionSubmit instanceof HTMLButtonElement) {
    securityQuestionForm.addEventListener("submit", event => {
        if (isUpdatingSecurityQuestion) {
            event.preventDefault();
            return;
        }

        if (event.defaultPrevented || !securityQuestionForm.checkValidity()) {
            setUpdatingSecurityQuestion(false);
            return;
        }

        setUpdatingSecurityQuestion(true);

        window.queueMicrotask(() => {
            if (event.defaultPrevented) {
                setUpdatingSecurityQuestion(false);
            }
        });
    });
}
