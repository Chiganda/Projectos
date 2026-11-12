const menuButton = document.querySelector(".menu-button");
const mobileMenu = document.querySelector(".mobile-nav");
const mobileLinks = document.querySelectorAll(".mobile-nav a");
const desktopLinks = document.querySelectorAll(".desktop-nav a");
const sections = document.querySelectorAll("main section[id]");
const desktopQuery = window.matchMedia("(min-width: 1051px)");

function setMenu(isOpen) {
  menuButton.classList.toggle("open", isOpen);
  mobileMenu.classList.toggle("open", isOpen);
  menuButton.setAttribute("aria-expanded", String(isOpen));
  menuButton.setAttribute("aria-label", isOpen ? "Fechar menu" : "Abrir menu");
}

menuButton.addEventListener("click", () => {
  setMenu(!menuButton.classList.contains("open"));
});

mobileLinks.forEach((link) => link.addEventListener("click", () => setMenu(false)));

// Fecha o menu com Esc (devolvendo o foco ao botão)
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape" && menuButton.classList.contains("open")) {
    setMenu(false);
    menuButton.focus();
  }
});

// Fecha o menu ao clicar fora dele
document.addEventListener("click", (event) => {
  if (!menuButton.classList.contains("open")) return;
  if (menuButton.contains(event.target) || mobileMenu.contains(event.target)) return;
  setMenu(false);
});

// Fecha o menu ao passar para o layout de desktop
desktopQuery.addEventListener("change", (event) => {
  if (event.matches) setMenu(false);
});

// Animação de entrada das secções
const revealObserver = new IntersectionObserver(
  (entries, observer) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add("visible");
        observer.unobserve(entry.target);
      }
    });
  },
  { threshold: 0.12 },
);

document.querySelectorAll(".reveal").forEach((element) => revealObserver.observe(element));

// Marca a secção activa nos dois menus
function setActiveLink(id) {
  [...desktopLinks, ...mobileLinks].forEach((link) => {
    const isActive = link.getAttribute("href") === `#${id}`;
    link.classList.toggle("active", isActive);
    if (isActive) {
      link.setAttribute("aria-current", "page");
    } else {
      link.removeAttribute("aria-current");
    }
  });
}

const sectionObserver = new IntersectionObserver(
  (entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) setActiveLink(entry.target.id);
    });
  },
  { rootMargin: "-35% 0px -55% 0px" },
);

sections.forEach((section) => sectionObserver.observe(section));
