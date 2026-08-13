(() => {
    'use strict';

    const sidebar = document.querySelector('#admin-sidebar');
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const closeButton = document.querySelector('[data-sidebar-close]');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');

    if (!sidebar || !toggle || !closeButton || !backdrop) {
        return;
    }

    let lastFocusedElement = null;

    const setSidebarOpen = (isOpen) => {
        sidebar.classList.toggle('is-open', isOpen);
        document.body.classList.toggle('sidebar-open', isOpen);
        toggle.setAttribute('aria-expanded', String(isOpen));
        backdrop.hidden = !isOpen;

        requestAnimationFrame(() => {
            backdrop.classList.toggle('is-visible', isOpen);
        });

        if (isOpen) {
            lastFocusedElement = document.activeElement;
            closeButton.focus();
        } else if (lastFocusedElement instanceof HTMLElement) {
            lastFocusedElement.focus();
        }
    };

    toggle.addEventListener('click', () => setSidebarOpen(true));
    closeButton.addEventListener('click', () => setSidebarOpen(false));
    backdrop.addEventListener('click', () => setSidebarOpen(false));

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && sidebar.classList.contains('is-open')) {
            setSidebarOpen(false);
        }
    });

    window.matchMedia('(min-width: 821px)').addEventListener('change', (event) => {
        if (event.matches) {
            setSidebarOpen(false);
        }
    });
})();
