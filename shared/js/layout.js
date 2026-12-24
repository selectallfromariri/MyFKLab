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

    function getMainDashboardHref(roleName) {
        switch (roleName) {
            case 'Lab Technical Staff':  return '/MyFKLab/Module1/dashboard_lab_tech.php';
            case 'Lab Administrator':    return '/MyFKLab/Module1/dashboard_lab_admin.php';
            case 'System Administrator': return '/MyFKLab/Module1/dashboard_sys_admin.php';
            default:                     return '/MyFKLab/Module1/dashboard_student.php';
        }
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
    }

    function handleAuthRedirect(data) {
        if (!data) return false;
        if (data.status === 'unauthenticated' || data.status === 'forbidden') {
            window.location.replace(data.redirect || '/MyFKLab/Module1/login.php');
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

    document.addEventListener('click', (e) => {
        if (userDropdown && userDropdown.classList.contains('show') && !userDropdown.contains(e.target)) {
            userDropdown.classList.remove('show');
            if (userAvatarBtn) userAvatarBtn.setAttribute('aria-expanded', 'false');
        }
        if (helpTooltip && helpTooltip.classList.contains('show') && !helpTooltip.contains(e.target)) {
            helpTooltip.classList.remove('show');
        }
        const closeBtn = e.target.closest('.alert-close');
        if (closeBtn) {
            const alertBox = closeBtn.closest('.alert');
            if (alertBox) alertBox.remove();
        }
    });

    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            if (confirm('Are you sure you want to log out?')) {
                window.location.href = '/MyFKLab/shared/includes/auth.php?action=logout';
            }
        });
    }

    // Mobile sidebar toggle (when menuBtn is present)
    const menuBtn = document.getElementById('menuBtn');
    const backdrop = document.getElementById('sidebarBackdrop');
    function setSidebar(open) {
        document.body.classList.toggle('sidebar-open', open);
        if (menuBtn) menuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (menuBtn) {
        menuBtn.addEventListener('click', () => setSidebar(!document.body.classList.contains('sidebar-open')));
    }
    if (backdrop) {
        backdrop.addEventListener('click', () => setSidebar(false));
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') setSidebar(false);
    });
});
