(() => {
    "use strict";

    const journalText = document.getElementById("editJournalText");
    const characterCount = document.getElementById("editCharacterCount");
    const editJournalForm = document.querySelector(".edit-journal-form");
    const saveButton = editJournalForm
        ? editJournalForm.querySelector(".save-btn")
        : null;
    const saveButtonIdleContent = saveButton instanceof HTMLButtonElement
        ? saveButton.innerHTML
        : "";
    let isSubmitting = false;

    const setSubmitting = submitting => {
        if (!(editJournalForm instanceof HTMLFormElement)
            || !(saveButton instanceof HTMLButtonElement)) {
            return;
        }

        isSubmitting = submitting;
        saveButton.disabled = submitting;
        editJournalForm.setAttribute("aria-busy", String(submitting));
        if (submitting) {
            saveButton.textContent = "Saving...";
        } else {
            saveButton.innerHTML = saveButtonIdleContent;
        }
    };

    if (editJournalForm instanceof HTMLFormElement
        && saveButton instanceof HTMLButtonElement) {
        editJournalForm.addEventListener("submit", event => {
            if (isSubmitting) {
                event.preventDefault();
                return;
            }

            if (event.defaultPrevented || !editJournalForm.checkValidity()) {
                setSubmitting(false);
                return;
            }

            setSubmitting(true);

            window.queueMicrotask(() => {
                if (event.defaultPrevented) {
                    setSubmitting(false);
                }
            });
        });
    }

    if (!journalText || !characterCount) {
        return;
    }

    const maximumLength = Number.parseInt(journalText.getAttribute("maxlength"), 10) || 5000;
    const nearLimitThreshold = Math.floor(maximumLength * 0.9);

    const updateCharacterCount = () => {
        const currentLength = Array.from(journalText.value).length;
        characterCount.textContent = `${currentLength} / ${maximumLength}`;
        characterCount.classList.toggle("is-near-limit", currentLength >= nearLimitThreshold);
    };

    journalText.addEventListener("input", updateCharacterCount);
    updateCharacterCount();
})();
