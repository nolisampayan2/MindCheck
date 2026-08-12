// ==========================
// PROMPT ELEMENTS
// ==========================

const promptCards = document.querySelectorAll(".prompt-card");

const continueBtn = document.getElementById("continueBtn");

const promptScreen = document.getElementById("promptScreen");

const writingScreen = document.getElementById("writingScreen");

const selectedPrompt = document.getElementById("selectedPrompt");

const promptInput = document.getElementById("promptInput");

let selectedPromptText = "";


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

        selectedPromptText = card.dataset.prompt;
        continueBtn.disabled = false;

    });

});


// ==========================
// CONTINUE BUTTON
// ==========================

continueBtn.addEventListener("click", () => {

    if (selectedPromptText === "") {

        alert("Please choose a reflection prompt first.");

        return;

    }

    selectedPrompt.textContent = selectedPromptText;

    promptInput.value = selectedPromptText;

    promptScreen.style.display = "none";

    writingScreen.style.display = "block";

});


// ==========================
// THEME SWITCHER
// ==========================

const themeButtons = document.querySelectorAll(".theme-btn");

const themes = {

    default: {

        "--bg":"#f7f1e8",
        "--paper":"#fffdf9",
        "--card":"#ffffff",
        "--navbar":"#fffdf9",
        "--accent":"#c58b55",
        "--accent-hover":"#b87945",
        "--accent-light":"#f3e2d5",
        "--border":"#eadfd5",
        "--text":"#3e3028",
        "--text-light":"#6f625a",
        "--placeholder":"#a99b91"

    },

    ocean: {

        "--bg":"#eef7fd",
        "--paper":"#ffffff",
        "--card":"#ffffff",
        "--navbar":"#ffffff",
        "--accent":"#4ea5d9",
        "--accent-hover":"#2f8fc7",
        "--accent-light":"#dff2ff",
        "--border":"#c9e7f8",
        "--text":"#24445f",
        "--text-light":"#5a7a94",
        "--placeholder":"#89a6bf"

    },

    blossom: {

        "--bg":"#fff4f8",
        "--paper":"#ffffff",
        "--card":"#ffffff",
        "--navbar":"#ffffff",
        "--accent":"#d88cb3",
        "--accent-hover":"#c86a99",
        "--accent-light":"#fde6ef",
        "--border":"#f2cfe0",
        "--text":"#5a3d4d",
        "--text-light":"#866272",
        "--placeholder":"#b497a3"

    },

    dark: {

        "--bg":"#1f2028",
        "--paper":"#2b2c36",
        "--card":"#31323d",
        "--navbar":"#272833",
        "--accent":"#7d6cff",
        "--accent-hover":"#6554ef",
        "--accent-light":"#403a62",
        "--border":"#4a4c5a",
        "--text":"#ffffff",
        "--text-light":"#d0d0d0",
        "--placeholder":"#8b8b8b"

    },

    sunny: {

        "--bg":"#fff9e8",
        "--paper":"#ffffff",
        "--card":"#ffffff",
        "--navbar":"#ffffff",
        "--accent":"#f2b84b",
        "--accent-hover":"#e49d18",
        "--accent-light":"#fff1c8",
        "--border":"#f6df9d",
        "--text":"#5c4822",
        "--text-light":"#80663a",
        "--placeholder":"#b79b67"

    }

};

themeButtons.forEach(button => {

    button.addEventListener("click", () => {

        themeButtons.forEach(btn =>
            btn.classList.remove("active")
        );

        button.classList.add("active");
        document.getElementById("themeInput").value =
    button.dataset.theme;

        const selectedTheme = themes[button.dataset.theme];

        for (const variable in selectedTheme) {

            document.documentElement.style.setProperty(
                variable,
                selectedTheme[variable]
            );

        }

    });

});
