// module1/js/dashboard_student.js
document.addEventListener('DOMContentLoaded', () => {
    const userNameEl   = document.getElementById('userName');
    const userRoleEl   = document.getElementById('userRole');
    const userAvatarEl = document.getElementById('userAvatar');
    const helpFab      = document.getElementById('helpFab');
    const helpTooltip  = document.getElementById('helpTooltip');

    // 1. Floating Help (?) Tooltip Toggle
    document.addEventListener('click', (e) => {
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

    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    // 2. Populate Today's Date in Hero Banner
    const now = new Date();
    const heroDateEl = document.getElementById('studentHeroDate');
    if (heroDateEl) {
        heroDateEl.textContent = now.toLocaleDateString('en-US', {
            weekday: 'long', day: 'numeric', month: 'long', year: 'numeric'
        }).toUpperCase();
    }

    // 3. Fetch Session & Student Info from dashboard_student.php?ajax=1
    fetch('dashboard_student.php?ajax=1', {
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