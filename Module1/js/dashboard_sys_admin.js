// module1/js/dashboard_sys_admin.js
document.addEventListener('DOMContentLoaded', () => {
    const data = window.SYS_ADMIN_CHARTS || {};

    // 1. Users by Role Donut Chart
    const roleCtx = document.getElementById('usersRoleChart');
    if (roleCtx && (data.roleCounts || []).some(v => v > 0)) {
        new Chart(roleCtx, {
            type: 'doughnut',
            data: {
                labels: data.roleLabels || [],
                datasets: [{
                    data: data.roleCounts || [],
                    backgroundColor: data.roleColors || ['#1e429f', '#0b8787', '#f4c44e', '#dc2626'],
                    borderWidth: 0,
                    hoverOffset: 4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: { legend: { display: false } }
            }
        });
    }

    // 2. New Registrations per Week Bar Chart
    const weeklyCtx = document.getElementById('weeklyRegChart');
    if (weeklyCtx) {
        new Chart(weeklyCtx, {
            type: 'bar',
            data: {
                labels: data.weeklyLabels || [],
                datasets: [{
                    label: 'Registrations',
                    data: data.weeklyData || [],
                    backgroundColor: '#1e429f',
                    borderRadius: 6,
                    barThickness: 28
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false }, border: { display: false } },
                    y: { display: false, beginAtZero: true }
                }
            }
        });
    }
});