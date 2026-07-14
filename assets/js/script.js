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