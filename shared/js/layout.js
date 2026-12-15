// MyFKLab Shared Layout Interactions, User Header & Role-Based Sidebar
window.MyFKLabLayout = (() => {
    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function applyUserSession(user, activePage) {
        if (!user) return;
        const nameEl = document.getElementById('userName') || document.getElementById('topUserName');
        const roleEl = document.getElementById('userRole') || document.getElementById('topUserRole');
        const avatarEl = document.getElementById('userAvatar');

        if (nameEl) nameEl.textContent = user.name || 'User';
        if (roleEl) {
            roleEl.textContent = user.matric_number
                ? `${user.role_name} • ${user.matric_number}`
                : (user.role_name || 'Account');
        }
        if (avatarEl) avatarEl.textContent = getInitials(user.name);

        // Enforce student-only sidebar navigation (students cannot see admin pages)
        const sidebarNav = document.getElementById('sidebarNav');
        if (sidebarNav && user.role_name === 'Student') {
            sidebarNav.innerHTML = `
                <div class="nav-group-label">Student Portal</div>
                <a href="penaltymy.html" class="nav-item ${activePage === 'penaltymy' ? 'active' : ''}">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                    <span>My Penalties</span>
                </a>
            `;
        }

        // Update top-right user dropdown link based on role
        const userDropdown = document.getElementById('userDropdown');
        if (userDropdown) {
            const firstLink = userDropdown.querySelector('a.dropdown-item');
            if (firstLink) {
                if (user.role_name === 'Student') {
                    firstLink.href = 'penaltymy.html';
                    const label = firstLink.querySelector('span');
                    if (label) label.textContent = 'My Penalties';
                } else {
                    firstLink.href = 'penaltydboard.html';
                    const label = firstLink.querySelector('span');
                    if (label) label.textContent = 'Penalty Dashboard';
                }
            }
        }
    }

    function handleAuthRedirect(data) {
        if (!data) return false;
        if (data.status === 'unauthenticated' || data.status === 'forbidden') {
            window.location.replace(data.redirect || 'penaltymy.html');
            return true;
        }
        return false;
    }

    return {
        getInitials,
        escapeHtml,
        applyUserSession,
        handleAuthRedirect,
    };
})();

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
            if (confirm('Are you sure you want to log out?')) {
                window.location.href = '../shared/includes/auth.php?action=logout';
            }
        });
    }
});
