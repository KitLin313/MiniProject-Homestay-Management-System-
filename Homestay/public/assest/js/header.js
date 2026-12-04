document.addEventListener('DOMContentLoaded', () => {
    const threeDotBtn = document.getElementById('Three_dot_btn_header');
    const navBar = document.getElementById('Nav_bar');

    if (threeDotBtn && navBar) {
        // Toggle dropdown on three-dot button click
        threeDotBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            navBar.classList.toggle('is_open');
            threeDotBtn.classList.toggle('is_active');
        });

        // Close dropdown when tapping anywhere outside
        document.addEventListener('click', (e) => {
            if (!navBar.contains(e.target) && !threeDotBtn.contains(e.target)) {
                navBar.classList.remove('is_open');
                threeDotBtn.classList.remove('is_active');
            }
        });
        

        // Close dropdown on screen resize back to desktop
        window.addEventListener('resize', () => {
            if (window.innerWidth > 768) {
                navBar.classList.remove('is_open');
                threeDotBtn.classList.remove('is_active');
            }
        });
    }
});
