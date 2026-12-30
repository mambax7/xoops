// theme-toggle.js

document.addEventListener("DOMContentLoaded", () => {
    const safeGet = (key) => { try { return localStorage.getItem(key); } catch (e) { return null; } };
    const safeSet = (key, value) => { try { localStorage.setItem(key, value); } catch (e) {} };
    // The bar that stays on top while scrolling is a copy, so there are two buttons.
    const buttons = document.querySelectorAll(".theme-toggle");
    const prefersDark = window.matchMedia("(prefers-color-scheme: dark)").matches;

    applyTheme(safeGet("theme") || (prefersDark ? "dark" : "light"));

    for (const button of buttons) {
        button.addEventListener("click", () => {
            applyTheme(document.documentElement.getAttribute("data-theme") === "dark" ? "light" : "dark");
        });
    }

    function applyTheme(theme) {
        document.documentElement.setAttribute("data-theme", theme);
        document.documentElement.setAttribute("data-bs-theme", theme);
        safeSet("theme", theme);
        for (const button of buttons) {
            button.textContent = theme === "dark" ? "☀️" : "🌙";
            button.setAttribute("aria-pressed", String(theme === "dark"));
        }
    }
});
