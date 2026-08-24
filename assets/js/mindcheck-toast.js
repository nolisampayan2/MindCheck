"use strict";

document.addEventListener("DOMContentLoaded", () => {
  const toasts = Array.from(document.querySelectorAll("[data-mindcheck-toast]"));
  const prefersReducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
  const timers = new WeakMap();

  const pauseToast = (toast) => {
    const state = timers.get(toast);
    if (!state || state.timerId === null) {
      return;
    }

    window.clearTimeout(state.timerId);
    state.remaining = Math.max(0, state.remaining - (Date.now() - state.startedAt));
    state.timerId = null;
  };

  const removeToast = (toast) => {
    if (toast.dataset.toastDismissed === "true") {
      return;
    }

    toast.dataset.toastDismissed = "true";
    pauseToast(toast);

    const focusedClose = toast.contains(document.activeElement);
    if (focusedClose) {
      const remainingToasts = toasts.filter((candidate) => (
        candidate !== toast
        && candidate.isConnected
        && candidate.dataset.toastDismissed !== "true"
      ));
      const nextClose = remainingToasts[0]?.querySelector("[data-toast-close]");
      if (nextClose instanceof HTMLButtonElement) {
        nextClose.focus();
      }
    }

    if (prefersReducedMotion.matches) {
      toast.remove();
      return;
    }

    toast.classList.add("is-leaving");
    window.setTimeout(() => toast.remove(), 180);
  };

  const resumeToast = (toast) => {
    const state = timers.get(toast);
    if (
      !state
      || state.timerId !== null
      || state.remaining <= 0
      || toast.dataset.toastDismissed === "true"
      || document.hidden
      || toast.matches(":hover")
      || toast.contains(document.activeElement)
    ) {
      return;
    }

    state.startedAt = Date.now();
    state.timerId = window.setTimeout(() => removeToast(toast), state.remaining);
  };

  toasts.forEach((toast) => {
    const closeButton = toast.querySelector("[data-toast-close]");
    if (closeButton instanceof HTMLButtonElement) {
      closeButton.addEventListener("click", () => removeToast(toast));
    }

    const autoDismiss = Number(toast.dataset.toastAutoDismiss || 0);
    if (Number.isFinite(autoDismiss) && autoDismiss > 0) {
      timers.set(toast, {
        remaining: autoDismiss,
        startedAt: 0,
        timerId: null,
      });
      resumeToast(toast);

      toast.addEventListener("pointerenter", () => pauseToast(toast));
      toast.addEventListener("pointerleave", () => resumeToast(toast));
      toast.addEventListener("focusin", () => pauseToast(toast));
      toast.addEventListener("focusout", (event) => {
        if (!(event.relatedTarget instanceof Node) || !toast.contains(event.relatedTarget)) {
          resumeToast(toast);
        }
      });
    }
  });

  document.addEventListener("visibilitychange", () => {
    toasts.forEach((toast) => {
      if (document.hidden) {
        pauseToast(toast);
      } else {
        resumeToast(toast);
      }
    });
  });
});
