/**
 * Eduvay Superadmin — Theme & Mobile Navigation Controller
 * Default: light (framed-sheet). Supports true-neutral dark mode.
 */
(function () {
    const saved = localStorage.getItem('superadmin_theme') || 'light';
    document.documentElement.setAttribute('data-theme', saved);
})();

(function initSuperadminUI() {
    if (window.__saUIInitialized) return;
    window.__saUIInitialized = true;

    function syncThemeButton(theme) {
        const icon = document.getElementById('themeToggleIcon');
        const text = document.getElementById('themeToggleText');
        if (theme === 'dark') {
            if (icon) icon.className = 'fas fa-sun';
            if (text) text.textContent = 'Terang';
        } else {
            if (icon) icon.className = 'fas fa-moon';
            if (text) text.textContent = 'Gelap';
        }
    }

    function toggleTheme() {
        const current = document.documentElement.getAttribute('data-theme') || 'light';
        const next = current === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', next);
        localStorage.setItem('superadmin_theme', next);
        syncThemeButton(next);
    }

    function openDrawer() {
        document.body.classList.add('nav-open');
    }

    function closeDrawer() {
        document.body.classList.remove('nav-open');
    }

    function bind() {
        syncThemeButton(document.documentElement.getAttribute('data-theme') || 'light');

        const themeBtn = document.getElementById('themeToggleBtn');
        if (themeBtn) {
            themeBtn.addEventListener('click', toggleTheme);
        }

        const menuBtn = document.getElementById('mobileMenuBtn');
        const closeBtn = document.getElementById('mobileCloseBtn');
        const backdrop = document.getElementById('navBackdrop');

        if (menuBtn) menuBtn.addEventListener('click', openDrawer);
        if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
        if (backdrop) backdrop.addEventListener('click', closeDrawer);

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') closeDrawer();
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind);
    } else {
        bind();
    }
})();
