

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Theme toggle: dark is the default (the `dark` class on <html>), the choice
// is persisted in localStorage as 'dark' or 'light'.
document.querySelectorAll('[data-theme-toggle]').forEach((button) => {
    button.addEventListener('click', () => {
        const dark = !document.documentElement.classList.contains('dark');

        document.documentElement.classList.toggle('dark', dark);

        try {
            localStorage.setItem('theme', dark ? 'dark' : 'light');
        } catch (error) {
            // storage unavailable — the theme still switches for this page view
        }
    });
});
