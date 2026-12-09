document.addEventListener('DOMContentLoaded', () => {
    const headerEl = document.querySelector('.header');
    const threeDotBtn = document.getElementById('Three_dot_btn_header');
    const navBar = document.getElementById('Nav_bar');
    const adminMoreDropdown = document.getElementById('Admin_more_dropdown');
    const adminMoreBtn = document.getElementById('Admin_more_btn');

    const closeMobileNav = () => {
        if (navBar && threeDotBtn) {
            navBar.classList.remove('is_open');
            threeDotBtn.classList.remove('is_active');
            threeDotBtn.setAttribute('aria-expanded', 'false');
        }
    };

    const closeAdminMore = () => {
        if (adminMoreDropdown && adminMoreBtn) {
            adminMoreDropdown.classList.remove('is_open');
            adminMoreBtn.setAttribute('aria-expanded', 'false');
        }
    };

    if (threeDotBtn && navBar) {
        threeDotBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = navBar.classList.toggle('is_open');
            threeDotBtn.classList.toggle('is_active', isOpen);
            threeDotBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    if (adminMoreDropdown && adminMoreBtn) {
        adminMoreBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = adminMoreDropdown.classList.toggle('is_open');
            adminMoreBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }

    document.addEventListener('click', (e) => {
        if (navBar && threeDotBtn && !navBar.contains(e.target) && !threeDotBtn.contains(e.target)) {
            closeMobileNav();
        }
        if (adminMoreDropdown && !adminMoreDropdown.contains(e.target)) {
            closeAdminMore();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeMobileNav();
            closeAdminMore();
        }
    });

    window.addEventListener('resize', () => {
        const isAdminHeader = Boolean(headerEl && headerEl.classList.contains('header_admin'));
        const desktopBreakpoint = isAdminHeader ? 1060 : 768;
        if (window.innerWidth > desktopBreakpoint) {
            closeMobileNav();
        } else {
            closeAdminMore();
        }
    });
});
