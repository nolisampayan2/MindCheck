(() => {
    'use strict';
    const form = document.querySelector('[data-testing-journal-form]');
    const textarea = document.querySelector('#testing-journal-text');
    const counter = document.querySelector('#testing-character-count');
    const themeCanvas = document.querySelector('[data-testing-theme-canvas]');
    const themeInputs = document.querySelectorAll('input[name="theme"]');
    const allowedThemes = new Set(['default', 'calm', 'ocean', 'blossom', 'dark', 'sunny']);

    const previewTheme = (theme) => {
        if (!themeCanvas || !allowedThemes.has(theme)) return;
        themeCanvas.dataset.theme = theme;
    };

    themeInputs.forEach((input) => {
        input.addEventListener('change', () => {
            if (input.checked) previewTheme(input.value);
        });
        if (input.checked) previewTheme(input.value);
    });

    if (textarea && counter) {
        const updateCounter = () => { counter.textContent = `${Array.from(textarea.value).length} / ${textarea.maxLength}`; };
        textarea.addEventListener('input', updateCounter);
        updateCounter();
    }
    if (!form) return;
    let submissionStarted = false;
    form.addEventListener('submit', (event) => {
        if (submissionStarted) { event.preventDefault(); return; }
        if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
        submissionStarted = true;
        const submit = form.querySelector('[data-testing-submit]');
        if (submit) {
            submit.disabled = true;
            submit.setAttribute('aria-busy', 'true');
            const label = submit.querySelector('span');
            if (label) label.textContent = submit.dataset.busyLabel || 'Saving...';
        }
    });
})();
