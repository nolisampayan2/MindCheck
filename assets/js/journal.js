// ==========================
// PROMPT ELEMENTS
// ==========================

const promptCards = document.querySelectorAll(".prompt-card");

const continueBtn = document.getElementById("continueBtn");

const promptSelectionError = document.getElementById("promptSelectionError");

const promptScreen = document.getElementById("promptScreen");

const writingScreen = document.getElementById("writingScreen");

const selectedPrompt = document.getElementById("selectedPrompt");

const promptInput = document.getElementById("promptInput");

const writingTitle = document.getElementById("writingTitle");

let selectedPromptText = "";
let selectedPromptId = "";


// ==========================
// PROMPT SELECTION
// ==========================

promptCards.forEach(card => {

    card.addEventListener("click", () => {

        promptCards.forEach(item => {
            item.classList.remove("selected");
            item.setAttribute("aria-pressed", "false");
        });

        card.classList.add("selected");
        card.setAttribute("aria-pressed", "true");

        selectedPromptText = card.dataset.promptText;
        selectedPromptId = card.dataset.promptId;
        continueBtn.disabled = false;

        if (promptSelectionError) {
            promptSelectionError.hidden = true;
        }

    });

});


// ==========================
// CONTINUE BUTTON
// ==========================

if (continueBtn) {
    continueBtn.addEventListener("click", () => {

    if (selectedPromptText === "" || selectedPromptId === "") {

        if (promptSelectionError) {
            promptSelectionError.hidden = false;
            const prefersReducedMotion = window.matchMedia(
                "(prefers-reduced-motion: reduce)"
            ).matches;

            promptSelectionError.scrollIntoView({
                behavior: prefersReducedMotion ? "auto" : "smooth",
                block: "center",
                inline: "nearest"
            });
        }

        const firstPromptCard = promptCards.item(0);
        if (firstPromptCard instanceof HTMLElement) {
            window.requestAnimationFrame(() => {
                firstPromptCard.focus({ preventScroll: true });
            });
        }

        return;

    }

    selectedPrompt.textContent = selectedPromptText;

    promptInput.value = selectedPromptId;

    promptScreen.style.display = "none";

    writingScreen.style.display = "block";

    window.requestAnimationFrame(() => {
        if (writingTitle) {
            writingTitle.focus();
        }
    });

    });
}


// ==========================
// THEME SWITCHER
// ==========================

const themeButtons = document.querySelectorAll(".theme-btn");

const themeInput = document.getElementById("themeInput");

const themes = {

    default: {

        "--bg":"#f7f2e8",
        "--paper":"#fffdf7",
        "--card":"#fffdf8",
        "--navbar":"#fbf8f1",
        "--accent":"#71866a",
        "--accent-hover":"#5f7559",
        "--accent-light":"#e8eee2",
        "--border":"#d8ddcf",
        "--text":"#3d4038",
        "--text-light":"#6f7168",
        "--placeholder":"#92958a",
        "--page-background":"linear-gradient(145deg, #f8f3e9 0%, #edf1e7 100%)",
        "--paper-background":"linear-gradient(180deg, rgba(255, 255, 255, 0.72), rgba(248, 247, 237, 0.45)), #fffdf7",
        "--paper-border":"#d8ddcf",
        "--paper-shadow":"0 18px 45px rgba(77, 86, 68, 0.11)",
        "--paper-highlight":"rgba(113, 134, 106, 0.045)",
        "--textarea-background":"rgba(255, 254, 249, 0.92)",
        "--selected-background":"linear-gradient(135deg, #edf2e8, #e5ecdf)",
        "--selected-border":"#71866a",
        "--control-background":"rgba(255, 253, 247, 0.9)",
        "--control-hover":"#edf2e8",
        "--button-text":"#ffffff",
        "--focus-ring":"rgba(113, 134, 106, 0.42)",
        "--theme-decoration":"url('../../assets/images/themes/calm/calm-corner.webp')",
        "--decoration-top":"auto",
        "--decoration-bottom":"8px"

    },

    ocean: {

        "--bg":"#eef8fc",
        "--paper":"#fbfeff",
        "--card":"#fbfeff",
        "--navbar":"#f7fcfe",
        "--accent":"#397ea3",
        "--accent-hover":"#2f6c8e",
        "--accent-light":"#e2f2f8",
        "--border":"#c9e0ea",
        "--text":"#263f50",
        "--text-light":"#5f7786",
        "--placeholder":"#879faa",
        "--page-background":"linear-gradient(145deg, #f1f9fc 0%, #e3f1f7 100%)",
        "--paper-background":"linear-gradient(180deg, rgba(255, 255, 255, 0.82), rgba(232, 246, 251, 0.42)), #fbfeff",
        "--paper-border":"#c9e0ea",
        "--paper-shadow":"0 18px 45px rgba(53, 104, 130, 0.12)",
        "--paper-highlight":"rgba(57, 126, 163, 0.045)",
        "--textarea-background":"rgba(251, 254, 255, 0.94)",
        "--selected-background":"linear-gradient(135deg, #e9f6fb, #dceef6)",
        "--selected-border":"#397ea3",
        "--control-background":"rgba(251, 254, 255, 0.92)",
        "--control-hover":"#e4f3f9",
        "--button-text":"#ffffff",
        "--focus-ring":"rgba(57, 126, 163, 0.4)",
        "--theme-decoration":"url('../../assets/images/themes/ocean/ocean-corner.webp')",
        "--decoration-top":"auto",
        "--decoration-bottom":"8px"

    },

    blossom: {

        "--bg":"#fff5f8",
        "--paper":"#fffafd",
        "--card":"#fffafd",
        "--navbar":"#fff9fb",
        "--accent":"#a8657f",
        "--accent-hover":"#91556d",
        "--accent-light":"#f7e5ec",
        "--border":"#ead2dc",
        "--text":"#503b44",
        "--text-light":"#79616b",
        "--placeholder":"#a38b95",
        "--page-background":"linear-gradient(145deg, #fff7fa 0%, #f9eaf0 100%)",
        "--paper-background":"radial-gradient(circle at 100% 0%, rgba(218, 166, 186, 0.1), transparent 34%), #fffafd",
        "--paper-border":"#ead2dc",
        "--paper-shadow":"0 18px 45px rgba(126, 78, 97, 0.11)",
        "--paper-highlight":"rgba(168, 101, 127, 0.04)",
        "--textarea-background":"rgba(255, 251, 253, 0.94)",
        "--selected-background":"linear-gradient(135deg, #faedf2, #f5e1e9)",
        "--selected-border":"#a8657f",
        "--control-background":"rgba(255, 250, 253, 0.92)",
        "--control-hover":"#f8e8ee",
        "--button-text":"#ffffff",
        "--focus-ring":"rgba(168, 101, 127, 0.4)",
        "--theme-decoration":"url('../../assets/images/themes/blossom/blossom-corner.webp')",
        "--decoration-top":"8px",
        "--decoration-bottom":"auto"

    },

    dark: {

        "--bg":"#191b29",
        "--paper":"#292b3d",
        "--card":"#2d2f42",
        "--navbar":"#222435",
        "--accent":"#9188d8",
        "--accent-hover":"#a39be4",
        "--accent-light":"#3b3b57",
        "--border":"#494b65",
        "--text":"#f1eff7",
        "--text-light":"#c7c3d4",
        "--placeholder":"#9995aa",
        "--page-background":"linear-gradient(145deg, #191b29 0%, #25243a 100%)",
        "--paper-background":"linear-gradient(180deg, rgba(145, 136, 216, 0.06), transparent 42%), #292b3d",
        "--paper-border":"#494b65",
        "--paper-shadow":"0 20px 50px rgba(7, 8, 18, 0.34), 0 0 0 1px rgba(145, 136, 216, 0.05)",
        "--paper-highlight":"rgba(145, 136, 216, 0.055)",
        "--textarea-background":"rgba(31, 33, 48, 0.72)",
        "--selected-background":"linear-gradient(135deg, #3d3d5b, #35354f)",
        "--selected-border":"#9188d8",
        "--control-background":"rgba(45, 47, 66, 0.94)",
        "--control-hover":"#3b3b57",
        "--button-text":"#171824",
        "--focus-ring":"rgba(163, 155, 228, 0.55)",
        "--theme-decoration":"url('../../assets/images/themes/dark/dark-corner.webp')",
        "--decoration-top":"8px",
        "--decoration-bottom":"auto"

    },

    sunny: {

        "--bg":"#fffaf0",
        "--paper":"#fffdf6",
        "--card":"#fffdf7",
        "--navbar":"#fffaf0",
        "--accent":"#b17a2d",
        "--accent-hover":"#956522",
        "--accent-light":"#f7eccd",
        "--border":"#eadbb5",
        "--text":"#4c412d",
        "--text-light":"#786b4e",
        "--placeholder":"#a29677",
        "--page-background":"linear-gradient(145deg, #fffaf0 0%, #f8efd3 100%)",
        "--paper-background":"radial-gradient(circle at 100% 0%, rgba(225, 187, 105, 0.1), transparent 36%), #fffdf6",
        "--paper-border":"#eadbb5",
        "--paper-shadow":"0 18px 45px rgba(120, 94, 44, 0.12)",
        "--paper-highlight":"rgba(177, 122, 45, 0.04)",
        "--textarea-background":"rgba(255, 253, 246, 0.94)",
        "--selected-background":"linear-gradient(135deg, #fbf2d9, #f5e8c3)",
        "--selected-border":"#b17a2d",
        "--control-background":"rgba(255, 253, 247, 0.92)",
        "--control-hover":"#f8edcf",
        "--button-text":"#ffffff",
        "--focus-ring":"rgba(177, 122, 45, 0.42)",
        "--theme-decoration":"url('../../assets/images/themes/sunny/sunny-corner.webp')",
        "--decoration-top":"8px",
        "--decoration-bottom":"auto"

    }

};

const applyTheme = themeName => {
    const canonicalTheme = Object.prototype.hasOwnProperty.call(themes, themeName)
        ? themeName
        : "default";

    themeButtons.forEach(button => {
        const isActive = button.dataset.theme === canonicalTheme;
        button.classList.toggle("active", isActive);
        button.setAttribute("aria-pressed", String(isActive));
    });

    if (themeInput) {
        themeInput.value = canonicalTheme;
    }

    if (writingScreen) {
        writingScreen.dataset.theme = canonicalTheme;
    }

    const selectedTheme = themes[canonicalTheme];

    for (const variable in selectedTheme) {
        document.documentElement.style.setProperty(
            variable,
            selectedTheme[variable]
        );
    }
};

themeButtons.forEach(button => {

    button.addEventListener("click", () => {
        applyTheme(button.dataset.theme);
    });

});

applyTheme(themeInput ? themeInput.value : "default");


// ==========================
// CHARACTER COUNTER
// ==========================

const journalText = document.getElementById("journalText");
const journalCharacterCount = document.getElementById("journalCharacterCount");
const journalForm = writingScreen ? writingScreen.querySelector("form") : null;
const saveJournalButton = journalForm
    ? journalForm.querySelector(".save-journal-btn")
    : null;
const saveJournalButtonIdleContent = saveJournalButton instanceof HTMLButtonElement
    ? saveJournalButton.innerHTML
    : "";
let isJournalSubmitting = false;

const setJournalSubmitting = submitting => {
    if (!(journalForm instanceof HTMLFormElement)
        || !(saveJournalButton instanceof HTMLButtonElement)) {
        return;
    }

    isJournalSubmitting = submitting;
    saveJournalButton.disabled = submitting;
    journalForm.setAttribute("aria-busy", String(submitting));
    if (submitting) {
        saveJournalButton.textContent = "Saving...";
    } else {
        saveJournalButton.innerHTML = saveJournalButtonIdleContent;
    }
};

if (journalForm instanceof HTMLFormElement
    && saveJournalButton instanceof HTMLButtonElement) {
    journalForm.addEventListener("submit", event => {
        if (isJournalSubmitting) {
            event.preventDefault();
            return;
        }

        if (event.defaultPrevented || !journalForm.checkValidity()) {
            setJournalSubmitting(false);
            return;
        }

        setJournalSubmitting(true);

        window.queueMicrotask(() => {
            if (event.defaultPrevented) {
                setJournalSubmitting(false);
            }
        });
    });
}

const updateCharacterCount = () => {
    if (!journalText || !journalCharacterCount) {
        return;
    }

    const currentLength = Array.from(journalText.value).length;
    const maximumLength = journalText.maxLength;

    journalCharacterCount.textContent = `${currentLength} / ${maximumLength}`;
    journalCharacterCount.classList.toggle(
        "is-near-limit",
        currentLength >= Math.floor(maximumLength * 0.9)
    );
};

if (journalText) {
    journalText.addEventListener("input", updateCharacterCount);
}

updateCharacterCount();
