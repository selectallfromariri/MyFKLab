// module1/js/dashboard_lab_admin.js
document.addEventListener('DOMContentLoaded', () => {
    const data = window.LAB_ADMIN_CHARTS || {};
    const adminAlert = document.getElementById('adminAlert');

    const showAlert = (msg, type = 'success') => {
        if (!adminAlert) return;
        adminAlert.textContent = msg;
        adminAlert.className = `admin-alert ${type}`;
        adminAlert.style.display = 'block';
        setTimeout(() => {
            adminAlert.style.display = 'none';
        }, 3500);
    };

    // 1. Bookings per Day Bar Chart
    const dailyCtx = document.getElementById('bookingsPerDayChart');
    if (dailyCtx) {
        new Chart(dailyCtx, {
            type: 'bar',
            data: {
                labels: data.dailyLabels || [],
                datasets: [{
                    label: 'Bookings',
                    data: data.dailyData || [],
                    backgroundColor: '#1e429f',
                    borderRadius: 5,
                    barThickness: 16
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

    // 2. Busiest Time Slots Gold Bar Chart
    const slotCtx = document.getElementById('timeSlotsChart');
    if (slotCtx) {
        new Chart(slotCtx, {
            type: 'bar',
            data: {
                labels: data.slotLabels || [],
                datasets: [{
                    label: 'Bookings',
                    data: data.slotData || [],
                    backgroundColor: '#f4c44e',
                    borderRadius: 5,
                    barThickness: 22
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

    // 3. Booking Status Donut Chart
    const statusCtx = document.getElementById('bookingStatusChart');
    if (statusCtx && (data.statusCounts || []).some(v => v > 0)) {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: ['Pending', 'Confirmed', 'Cancelled', 'Completed'],
                datasets: [{
                    data: data.statusCounts,
                    backgroundColor: ['#f4c44e', '#0b8787', '#dc2626', '#1e429f'],
                    borderWidth: 0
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

    // 4. Penalty Collection Gold Bar Chart
    const penaltyCtx = document.getElementById('penaltyCollectionChart');
    if (penaltyCtx) {
        new Chart(penaltyCtx, {
            type: 'bar',
            data: {
                labels: data.penaltyLabels || [],
                datasets: [{
                    label: 'Fines (RM)',
                    data: data.penaltyData || [],
                    backgroundColor: '#f4c44e',
                    borderRadius: 5,
                    barThickness: 22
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

    // 5. Confirm / Cancel Pending Booking Actions
    const tableBody = document.getElementById('pendingBookingsBody');
    const kpiPendingBookings = document.getElementById('kpiPendingBookings');

    if (tableBody) {
        tableBody.addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-action]');
            if (!btn) return;

            const action = btn.dataset.action;
            const bkId   = btn.dataset.id;
            const row    = btn.closest('tr');

            if (!confirm(`Are you sure you want to ${action} booking BK-${bkId}?`)) {
                return;
            }

            btn.disabled = true;

            const formData = new FormData();
            formData.append('action', action);
            formData.append('booking_id', bkId);

            fetch('dashboard_lab_admin.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(res => {
                if (res.status === 'success') {
                    showAlert(res.message, 'success');
                    if (row) row.remove();

                    if (kpiPendingBookings) {
                        const current = Math.max(0, parseInt(kpiPendingBookings.textContent, 10) - 1);
                        kpiPendingBookings.textContent = current;
                    }

                    if (tableBody.querySelectorAll('tr').length === 0) {
                        tableBody.innerHTML = '<tr><td colspan="6" class="empty-cell">No pending booking requests at the moment.</td></tr>';
                    }
                } else {
                    showAlert(res.message || 'Action failed.', 'error');
                    btn.disabled = false;
                }
            })
            .catch(() => {
                showAlert('Server error occurred. Please try again.', 'error');
                btn.disabled = false;
            });
        });
    }
});