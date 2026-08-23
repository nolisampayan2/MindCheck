const studentNavToggle = document.querySelector(".student-navbar__toggle");
const studentNavMenu = document.querySelector(".student-navbar__menu");

if (studentNavToggle && studentNavMenu) {
    const closeStudentMenu = () => {
        studentNavToggle.setAttribute("aria-expanded", "false");
        studentNavToggle.setAttribute("aria-label", "Open Student navigation");
        studentNavMenu.classList.remove("is-open");
    };

    studentNavToggle.addEventListener("click", () => {
        const isOpen = studentNavToggle.getAttribute("aria-expanded") === "true";

        studentNavToggle.setAttribute("aria-expanded", String(!isOpen));
        studentNavToggle.setAttribute(
            "aria-label",
            isOpen ? "Open Student navigation" : "Close Student navigation"
        );
        studentNavMenu.classList.toggle("is-open", !isOpen);
    });

    studentNavMenu.querySelectorAll("a").forEach(link => {
        link.addEventListener("click", closeStudentMenu);
    });

    document.addEventListener("keydown", event => {
        if (
            event.key === "Escape" &&
            studentNavToggle.getAttribute("aria-expanded") === "true"
        ) {
            closeStudentMenu();
            studentNavToggle.focus();
        }
    });

    document.addEventListener("click", event => {
        if (
            studentNavToggle.getAttribute("aria-expanded") === "true" &&
            !studentNavMenu.contains(event.target) &&
            !studentNavToggle.contains(event.target)
        ) {
            closeStudentMenu();
        }
    });

    window.addEventListener("resize", () => {
        if (window.innerWidth > 760) {
            closeStudentMenu();
        }
    });
}
