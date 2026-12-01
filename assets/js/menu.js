document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.menu-toggle').forEach(button => {
        const header = button.closest('header');
        const menu = document.getElementById(button.getAttribute('aria-controls'));
        if (!header || !menu) return;

        const closeMenu = () => {
            header.classList.remove('menu-open');
            button.setAttribute('aria-expanded', 'false');
            button.setAttribute('aria-label', 'Menu openen');
        };

        button.addEventListener('click', () => {
            const isOpen = button.getAttribute('aria-expanded') === 'true';
            header.classList.toggle('menu-open', !isOpen);
            button.setAttribute('aria-expanded', String(!isOpen));
            button.setAttribute('aria-label', isOpen ? 'Menu openen' : 'Menu sluiten');
        });

        menu.addEventListener('click', event => {
            if (event.target.closest('a')) closeMenu();
        });

        document.addEventListener('click', event => {
            if (!header.contains(event.target)) closeMenu();
        });

        document.addEventListener('keydown', event => {
            if (event.key === 'Escape') closeMenu();
        });
    });

    document.querySelectorAll('.header-collapse-toggle').forEach(button => {
        const header = button.closest('header');
        const showButton = header && header.nextElementSibling;
        if (!header || !showButton || !showButton.classList.contains('header-show-toggle')) return;

        button.addEventListener('click', () => {
            header.classList.remove('menu-open');
            const menuToggle = header.querySelector('.menu-toggle');
            if (menuToggle) {
                menuToggle.setAttribute('aria-expanded', 'false');
                menuToggle.setAttribute('aria-label', 'Menu openen');
            }
            header.classList.add('is-collapsed');
            showButton.hidden = false;
            showButton.focus();
        });

        showButton.addEventListener('click', () => {
            header.classList.remove('is-collapsed');
            showButton.hidden = true;
            const brand = header.querySelector('.hua-brand, .admin-brand');
            if (brand) brand.focus();
        });
    });
});
