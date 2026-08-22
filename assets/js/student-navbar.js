const dashboardNavToggle = document.querySelector(".dashboard-nav-toggle");
const dashboardMenu = document.querySelector(".dashboard-menu");

if (dashboardNavToggle && dashboardMenu) {
    const closeDashboardMenu = () => {
        dashboardNavToggle.setAttribute("aria-expanded", "false");
        dashboardNavToggle.setAttribute("aria-label", "Open dashboard navigation");
        dashboardMenu.classList.remove("is-open");
    };

    dashboardNavToggle.addEventListener("click", () => {
        const isOpen = dashboardNavToggle.getAttribute("aria-expanded") === "true";

        dashboardNavToggle.setAttribute("aria-expanded", String(!isOpen));
        dashboardNavToggle.setAttribute(
            "aria-label",
            isOpen ? "Open dashboard navigation" : "Close dashboard navigation"
        );
        dashboardMenu.classList.toggle("is-open", !isOpen);
    });

    dashboardMenu.querySelectorAll("a").forEach(link => {
        link.addEventListener("click", closeDashboardMenu);
    });

    document.addEventListener("keydown", event => {
        if (
            event.key === "Escape" &&
            dashboardNavToggle.getAttribute("aria-expanded") === "true"
        ) {
            closeDashboardMenu();
            dashboardNavToggle.focus();
        }
    });

    document.addEventListener("click", event => {
        if (
            dashboardNavToggle.getAttribute("aria-expanded") === "true" &&
            !dashboardMenu.contains(event.target) &&
            !dashboardNavToggle.contains(event.target)
        ) {
            closeDashboardMenu();
        }
    });

    window.addEventListener("resize", () => {
        if (window.innerWidth > 760) {
            closeDashboardMenu();
        }
    });
}
