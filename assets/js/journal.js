const promptCards =
    document.querySelectorAll(".prompt-card");

const continueBtn =
    document.getElementById("continueBtn");

const promptScreen =
    document.getElementById("promptScreen");

const writingScreen =
    document.getElementById("writingScreen");

const selectedPrompt =
    document.getElementById("selectedPrompt");

const promptInput =
    document.getElementById("promptInput");


let selectedPromptText = "";


// ==========================
// PROMPT SELECTION
// ==========================

promptCards.forEach(card => {

    card.addEventListener("click", () => {

        promptCards.forEach(item => {

            item.classList.remove("selected");

        });

        card.classList.add("selected");

        selectedPromptText =
            card.dataset.prompt;

    });

});


// ==========================
// CONTINUE TO WRITING
// ==========================

continueBtn.addEventListener("click", () => {

    if (selectedPromptText === "") {

        alert("Please choose a reflection prompt first.");

        return;

    }

    selectedPrompt.textContent =
        selectedPromptText;

    promptInput.value =
        selectedPromptText;

    promptScreen.style.display =
        "none";

    writingScreen.style.display =
        "block";

});