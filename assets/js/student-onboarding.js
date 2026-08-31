"use strict";

document.addEventListener("DOMContentLoaded", () => {
  const dialog = document.querySelector("[data-student-onboarding]");

  if (!(dialog instanceof HTMLDialogElement)) {
    return;
  }

  const steps = Array.from(dialog.querySelectorAll("[data-onboarding-step]"));
  const headings = steps.map((step) => step.querySelector("[data-onboarding-heading]"));
  const progress = dialog.querySelector("[data-onboarding-progress]");
  const backButton = dialog.querySelector("[data-onboarding-back]");
  const nextButton = dialog.querySelector("[data-onboarding-next]");
  const finishButton = dialog.querySelector("[data-onboarding-finish]");
  const skipButton = dialog.querySelector("[data-onboarding-skip]");
  const errorMessage = dialog.querySelector("[data-onboarding-error]");
  const returnFocusTarget = document.getElementById("dashboard-welcome-title");
  let currentStep = 0;
  let saving = false;

  if (
    steps.length === 0
    || !(progress instanceof HTMLElement)
    || !(backButton instanceof HTMLButtonElement)
    || !(nextButton instanceof HTMLButtonElement)
    || !(finishButton instanceof HTMLButtonElement)
    || !(skipButton instanceof HTMLButtonElement)
    || !(errorMessage instanceof HTMLElement)
  ) {
    return;
  }

  const setSaving = (isSaving) => {
    saving = isSaving;
    backButton.disabled = isSaving;
    nextButton.disabled = isSaving;
    finishButton.disabled = isSaving;
    skipButton.disabled = isSaving;
  };

  const clearError = () => {
    errorMessage.hidden = true;
    errorMessage.textContent = "";
  };

  const showStep = (index, moveFocus = true) => {
    currentStep = Math.max(0, Math.min(index, steps.length - 1));
    steps.forEach((step, stepIndex) => {
      step.hidden = stepIndex !== currentStep;
    });

    progress.textContent = `Step ${currentStep + 1} of ${steps.length}`;
    const activeHeading = headings[currentStep];
    const activeDescription = steps[currentStep].querySelector("p");
    if (activeHeading instanceof HTMLElement && activeHeading.id) {
      dialog.setAttribute("aria-labelledby", activeHeading.id);
    }
    if (activeDescription instanceof HTMLElement && activeDescription.id) {
      dialog.setAttribute("aria-describedby", activeDescription.id);
    }
    backButton.hidden = currentStep === 0;
    nextButton.hidden = currentStep === steps.length - 1;
    finishButton.hidden = currentStep !== steps.length - 1;
    clearError();

    const heading = headings[currentStep];
    if (moveFocus && heading instanceof HTMLElement) {
      heading.focus({ preventScroll: true });
    }
  };

  const persistChoice = async (action) => {
    if (saving) {
      return;
    }

    clearError();
    setSaving(true);

    const payload = new URLSearchParams({
      action,
      version: "1",
      csrf_token: dialog.dataset.csrfToken || "",
    });

    try {
      const response = await fetch(dialog.dataset.updateUrl || "", {
        method: "POST",
        headers: {
          "Content-Type": "application/x-www-form-urlencoded;charset=UTF-8",
          "X-Requested-With": "XMLHttpRequest",
        },
        body: payload.toString(),
        credentials: "same-origin",
      });
      const result = await response.json().catch(() => null);

      if (!response.ok || !result || result.success !== true) {
        throw new Error(result && typeof result.message === "string" ? result.message : "MindCheck could not save your choice yet. Please try again.");
      }

      dialog.close(action);
    } catch (error) {
      errorMessage.textContent = error instanceof Error
        ? error.message
        : "MindCheck could not save your choice yet. Please try again.";
      errorMessage.hidden = false;
      errorMessage.focus?.();
    } finally {
      setSaving(false);
    }
  };

  backButton.addEventListener("click", () => showStep(currentStep - 1));
  nextButton.addEventListener("click", () => showStep(currentStep + 1));
  finishButton.addEventListener("click", () => persistChoice("finish"));
  skipButton.addEventListener("click", () => persistChoice("skip"));

  dialog.addEventListener("cancel", (event) => {
    if (saving) {
      event.preventDefault();
    }
  });

  dialog.addEventListener("close", () => {
    if (returnFocusTarget instanceof HTMLElement) {
      returnFocusTarget.focus({ preventScroll: true });
    }
  });

  if (dialog.dataset.autoOpen === "true" && typeof dialog.showModal === "function") {
    showStep(0, false);
    dialog.showModal();

    if (headings[0] instanceof HTMLElement) {
      headings[0].focus({ preventScroll: true });
    }
  }
});
