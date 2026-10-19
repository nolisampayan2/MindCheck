const faqQuestions = document.querySelectorAll(".faq-question");

faqQuestions.forEach(question => {

    question.addEventListener("click", () => {

        const faqItem = question.parentElement;
        const answer = question.nextElementSibling;
        const icon = question.querySelector(".faq-icon");

        if (faqItem.classList.contains("active")) {

            faqItem.classList.remove("active");

            answer.style.maxHeight = null;

            icon.style.transform = "rotate(0deg)";

        } else {

            faqItem.classList.add("active");

            answer.style.maxHeight = answer.scrollHeight + "px";

            icon.style.transform = "rotate(90deg)";

        }

    });

});


/* ==========================
   SCROLL REVEAL
========================== */
const reveals = document.querySelectorAll(".reveal");

window.addEventListener("scroll", () => {

    reveals.forEach(reveal => {

        const top = reveal.getBoundingClientRect().top;

        const windowHeight = window.innerHeight;

        if(top < windowHeight - 120){

            reveal.classList.add("active");

        }

    });

});


/* ==========================
   MOBILE NAVIGATION
========================== */
const navToggle = document.querySelector(".nav-toggle");
const mobileMenu = document.querySelector(".mobile-menu");

if (navToggle && mobileMenu) {
    const closeMobileMenu = () => {
        navToggle.setAttribute("aria-expanded", "false");
        navToggle.setAttribute("aria-label", "Open navigation menu");
        mobileMenu.classList.remove("is-open");
    };

    navToggle.addEventListener("click", () => {
        const isOpen = navToggle.getAttribute("aria-expanded") === "true";

        navToggle.setAttribute("aria-expanded", String(!isOpen));
        navToggle.setAttribute(
            "aria-label",
            isOpen ? "Open navigation menu" : "Close navigation menu"
        );
        mobileMenu.classList.toggle("is-open", !isOpen);
    });

    mobileMenu.querySelectorAll("a").forEach(link => {
        link.addEventListener("click", closeMobileMenu);
    });

    document.addEventListener("keydown", event => {
        if (
            event.key === "Escape" &&
            navToggle.getAttribute("aria-expanded") === "true"
        ) {
            closeMobileMenu();
            navToggle.focus();
        }
    });

    window.addEventListener("resize", () => {
        if (window.innerWidth > 992) {
            closeMobileMenu();
        }
    });
}
