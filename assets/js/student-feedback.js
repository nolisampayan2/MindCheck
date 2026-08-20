"use strict";

document.addEventListener("DOMContentLoaded", () => {
  const dialog = document.querySelector("[data-feedback-dialog]");

  if (!(dialog instanceof HTMLDialogElement)) {
    return;
  }

  const cancelButton = dialog.querySelector("[data-feedback-cancel]");
  const confirmButton = dialog.querySelector("[data-feedback-confirm-action]");
  let pendingForm = null;
  let returnFocusTarget = null;

  document.querySelectorAll("form[data-feedback-confirm]").forEach((form) => {
    form.addEventListener("submit", (event) => {
      if (typeof dialog.showModal !== "function") {
        return;
      }

      event.preventDefault();
      pendingForm = form;
      returnFocusTarget = event.submitter instanceof HTMLElement
        ? event.submitter
        : form.querySelector('button[type="submit"]');

      if (!dialog.open) {
        dialog.showModal();
      }

      if (cancelButton instanceof HTMLElement) {
        cancelButton.focus();
      }
    });
  });

  if (cancelButton instanceof HTMLButtonElement) {
    cancelButton.addEventListener("click", () => {
      dialog.close("cancelled");
    });
  }

  if (confirmButton instanceof HTMLButtonElement) {
    confirmButton.addEventListener("click", () => {
      if (!(pendingForm instanceof HTMLFormElement)) {
        dialog.close("cancelled");
        return;
      }

      confirmButton.disabled = true;
      dialog.returnValue = "confirmed";
      HTMLFormElement.prototype.submit.call(pendingForm);
    });
  }

  dialog.addEventListener("close", () => {
    if (dialog.returnValue !== "confirmed" && returnFocusTarget instanceof HTMLElement) {
      returnFocusTarget.focus();
    }

    pendingForm = null;
    returnFocusTarget = null;

    if (confirmButton instanceof HTMLButtonElement) {
      confirmButton.disabled = false;
    }
  });

  if (dialog.hasAttribute("data-feedback-auto-open") && typeof dialog.showModal === "function") {
    dialog.showModal();

    const initialFocusTarget = dialog.querySelector("[autofocus]");
    if (initialFocusTarget instanceof HTMLElement) {
      initialFocusTarget.focus();
    }
  }
});
