// Module1/js/student_dashboard.js
document.addEventListener('DOMContentLoaded', () => {
    const userNameEl   = document.getElementById('userName');
    const userRoleEl   = document.getElementById('userRole');
    const userAvatarEl = document.getElementById('userAvatar');
    const userDropdown = document.getElementById('userDropdown');
    const logoutBtn    = document.getElementById('logoutBtn');
    const helpFab      = document.getElementById('helpFab');
    const helpTooltip  = document.getElementById('helpTooltip');

    // 1. Reliable Global Click Handler for Avatar Dropdown & Help Tooltip
    document.addEventListener('click', (e) => {
        const clickedAvatar = e.target.closest('#userAvatar');
        if (clickedAvatar && userDropdown) {
            e.stopPropagation();
            const isOpen = userDropdown.classList.toggle('show');
            clickedAvatar.setAttribute('aria-expanded', String(isOpen));
            return;
        }

        if (userDropdown && !userDropdown.contains(e.target)) {
            userDropdown.classList.remove('show');
            if (userAvatarEl) userAvatarEl.setAttribute('aria-expanded', 'false');
        }

        const clickedHelp = e.target.closest('#helpFab');
        if (clickedHelp && helpTooltip) {
            e.stopPropagation();
            helpTooltip.classList.toggle('show');
            return;
        }

        if (helpTooltip && !helpTooltip.contains(e.target)) {
            helpTooltip.classList.remove('show');
        }
    });

    // 2. Logout Handler
    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            if (!confirm('Are you sure you want to log out of MyFKLab?')) {
                return;
            }

            logoutBtn.disabled = true;
            const labelSpan = logoutBtn.querySelector('span');
            if (labelSpan) labelSpan.textContent = 'Logging out...';

            fetch('logout.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(res => res.json())
                .then(data => {
                    window.location.href = data.redirect || 'login.php';
                })
                .catch(() => {
                    window.location.href = 'logout.php';
                });
        });
    }

    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    // 3. Populate Today's Date in Hero & Schedule Tile
    const now = new Date();
    const heroDateEl   = document.getElementById('studentHeroDate');
    const schedDayEl   = document.getElementById('schedDay');
    const schedMonthEl = document.getElementById('schedMonth');

    if (heroDateEl) {
        heroDateEl.textContent = now.toLocaleDateString('en-US', {
            weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
        }).toUpperCase();
    }
    if (schedDayEl) {
        schedDayEl.textContent = String(now.getDate()).padStart(2, '0');
    }
    if (schedMonthEl) {
        schedMonthEl.textContent = now.toLocaleDateString('en-US', { month: 'short' }).toUpperCase();
    }

    // 4. Fetch Session & Student Info from student_dashboard.php?ajax=1
    fetch('student_dashboard.php?ajax=1', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'unauthenticated' || data.status === 'forbidden') {
                window.location.href = data.redirect;
                return;
            }

            if (data.status !== 'success') {
                alert(data.message || 'Unable to load student dashboard.');
                return;
            }

            // Redirect non-students to dashboard.php
            if (data.user.role_name !== 'Student') {
                window.location.href = 'dashboard.php';
                return;
            }

            const { name, matric_number } = data.user;
            const firstName = name.split(/\s+/)[0] || name;

            if (userNameEl) userNameEl.textContent = name;
            if (userRoleEl) userRoleEl.textContent = matric_number ? `Student • ${matric_number}` : 'Student';
            if (userAvatarEl) userAvatarEl.textContent = getInitials(name);

            const welcomeTitleEl = document.getElementById('studentWelcomeTitle');
            if (welcomeTitleEl) {
                welcomeTitleEl.textContent = `Welcome back, ${firstName}`;
            }
        })
        .catch(() => {
            alert('Error connecting to server. Please check Apache & MySQL.');
        });
});