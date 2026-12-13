// MyFKLab Shared Layout Interactions (User Dropdown & Help Widget)
document.addEventListener('DOMContentLoaded', () => {
    const userAvatarBtn = document.getElementById('userAvatar');
    const userDropdown  = document.getElementById('userDropdown');
    const helpFab       = document.getElementById('helpFab');
    const helpTooltip   = document.getElementById('helpTooltip');
    const logoutBtn     = document.getElementById('logoutBtn');

    if (userAvatarBtn && userDropdown) {
        userAvatarBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            const isOpen = userDropdown.classList.toggle('show');
            userAvatarBtn.setAttribute('aria-expanded', String(isOpen));
        });
    }

    if (helpFab && helpTooltip) {
        helpFab.addEventListener('click', (e) => {
            e.stopPropagation();
            helpTooltip.classList.toggle('show');
        });
    }

    document.addEventListener('click', () => {
        if (userDropdown && userDropdown.classList.contains('show')) {
            userDropdown.classList.remove('show');
            if (userAvatarBtn) userAvatarBtn.setAttribute('aria-expanded', 'false');
        }
        if (helpTooltip && helpTooltip.classList.contains('show')) {
            helpTooltip.classList.remove('show');
        }
    });

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            // Wire to shared logout endpoint when backend auth is connected
            if (confirm('Are you sure you want to log out?')) {
                window.location.href = '../shared/includes/auth.php?action=logout';
            }
        });
    }
});
