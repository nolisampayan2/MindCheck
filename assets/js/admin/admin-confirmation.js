"use strict";

document.addEventListener("DOMContentLoaded", () => {
  const dialog = document.querySelector("[data-admin-confirmation-dialog]");

  if (!(dialog instanceof HTMLDialogElement)) {
    return;
  }

  const title = dialog.querySelector("[data-admin-confirmation-title]");
  const description = dialog.querySelector("[data-admin-confirmation-description]");
  const cancelButton = dialog.querySelector("[data-admin-confirmation-cancel]");
  const confirmButton = dialog.querySelector("[data-admin-confirmation-submit]");

  if (
    !(title instanceof HTMLElement)
    || !(description instanceof HTMLElement)
    || !(cancelButton instanceof HTMLButtonElement)
    || !(confirmButton instanceof HTMLButtonElement)
  ) {
    return;
  }

  let pendingForm = null;
  let pendingSubmitter = null;
  let confirmedSubmission = false;

  document.addEventListener("submit", (event) => {
    const form = event.target;
    const submitter = event.submitter;

    if (
      confirmedSubmission
      || !(form instanceof HTMLFormElement)
      || !(submitter instanceof HTMLButtonElement)
      || !submitter.hasAttribute("data-admin-confirm")
      || typeof dialog.showModal !== "function"
    ) {
      return;
    }

    event.preventDefault();
    pendingForm = form;
    pendingSubmitter = submitter;
    title.textContent = submitter.dataset.confirmTitle || "Confirm this action?";
    description.textContent = submitter.dataset.confirmDescription
      || "Review the effect of this administrative action before continuing.";
    confirmButton.textContent = submitter.dataset.confirmLabel || "Confirm action";

    if (!dialog.open) {
      dialog.showModal();
    }
    cancelButton.focus();
  });

  cancelButton.addEventListener("click", () => {
    dialog.close("cancelled");
  });

  confirmButton.addEventListener("click", () => {
    if (
      !(pendingForm instanceof HTMLFormElement)
      || !(pendingSubmitter instanceof HTMLButtonElement)
    ) {
      dialog.close("cancelled");
      return;
    }

    confirmButton.disabled = true;
    confirmedSubmission = true;
    dialog.returnValue = "confirmed";
    pendingForm.requestSubmit(pendingSubmitter);
  });

  dialog.addEventListener("cancel", (event) => {
    event.preventDefault();
    dialog.close("cancelled");
  });

  dialog.addEventListener("close", () => {
    const returnFocusTarget = pendingSubmitter;
    const wasConfirmed = dialog.returnValue === "confirmed";

    if (!wasConfirmed) {
      pendingForm = null;
      pendingSubmitter = null;
      confirmedSubmission = false;
      confirmButton.disabled = false;

      if (returnFocusTarget instanceof HTMLElement && returnFocusTarget.isConnected) {
        returnFocusTarget.focus();
      }
    }
  });
});
