// shared/js/layout.js
// Unified MyFKLab Shared Layout Interactions, User Header & Auth Redirects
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

    /**
     * Updates the topbar user info from an AJAX/JSON session response.
     * (Sidebar navigation is rendered server-side by shared/includes/sidebar.php)
     */
    function applyUserSession(user) {
        if (!user) return;
        const nameEl   = document.getElementById('userName') || document.getElementById('topUserName');
        const roleEl   = document.getElementById('userRole') || document.getElementById('topUserRole');
        const avatarEl = document.getElementById('userAvatar');

        if (nameEl) nameEl.textContent = user.name || 'User';
        if (roleEl) {
            roleEl.textContent = user.matric_number
                ? `${user.role_name} • ${user.matric_number}`
                : (user.role_name || 'Account');
        }
        if (avatarEl) avatarEl.textContent = getInitials(user.name);
    }

    function handleAuthRedirect(data) {
        if (!data) return false;
        if (data.status === 'unauthenticated') {
            window.location.replace(data.redirect || '../module1/login.php');
            return true;
        }
        if (data.status === 'forbidden') {
            window.location.replace(data.redirect || '../module1/dashboard_student.php');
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
                window.location.href = '/MyFKLabCombine/module1/logout.php';
            }
        });
    }
});