// module1/js/dashboard_lab_tech.js
document.addEventListener('DOMContentLoaded', () => {
    const data = window.LAB_TECH_CHARTS || {};
    const techAlert = document.getElementById('techAlert');

    const showAlert = (msg, type = 'success') => {
        if (!techAlert) return;
        techAlert.textContent = msg;
        techAlert.className = `tech-alert ${type}`;
        techAlert.style.display = 'block';
        setTimeout(() => {
            techAlert.style.display = 'none';
        }, 3500);
    };

    // 1. Weekly Borrowings Line Chart
    const weeklyCtx = document.getElementById('weeklyBorrowChart');
    if (weeklyCtx) {
        new Chart(weeklyCtx, {
            type: 'line',
            data: {
                labels: data.weeklyLabels || [],
                datasets: [{
                    label: 'Borrowings',
                    data: data.weeklyData || [],
                    borderColor: '#1e429f',
                    backgroundColor: 'rgba(30, 66, 159, 0.08)',
                    borderWidth: 2,
                    pointRadius: 3,
                    pointBackgroundColor: '#1e429f',
                    tension: 0.25,
                    fill: true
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

    // 2. Equipment Availability Horizontal Stacked Bar
    const availCtx = document.getElementById('availabilityChart');
    if (availCtx && (data.availLabels || []).length > 0) {
        new Chart(availCtx, {
            type: 'bar',
            data: {
                labels: data.availLabels,
                datasets: [
                    { label: 'Available',   data: data.availFree,  backgroundColor: '#0b8787', barThickness: 12 },
                    { label: 'Borrowed',    data: data.availUsed,  backgroundColor: '#1e429f', barThickness: 12 },
                    { label: 'Maintenance', data: data.availMaint, backgroundColor: '#f4c44e', barThickness: 12 }
                ]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { stacked: true, display: false },
                    y: { stacked: true, grid: { display: false }, border: { display: false } }
                }
            }
        });
    }

    // 3. Return Condition Donut Chart
    const condCtx = document.getElementById('returnConditionChart');
    if (condCtx && (data.returnCounts || []).some(v => v > 0)) {
        new Chart(condCtx, {
            type: 'doughnut',
            data: {
                labels: ['Good', 'Minor damage', 'Severe damage', 'Missing'],
                datasets: [{
                    data: data.returnCounts,
                    backgroundColor: ['#0b8787', '#f4c44e', '#dc2626', '#1e429f'],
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

    // 4. Approve / Reject Equipment Row Actions
    const tableBody = document.getElementById('approvalTableBody');
    const kpiPendingEq = document.getElementById('kpiPendingEq');

    if (tableBody) {
        tableBody.addEventListener('click', (e) => {
            const btn = e.target.closest('button[data-action]');
            if (!btn) return;

            const action = btn.dataset.action;
            const eqId   = btn.dataset.id;
            const row    = btn.closest('tr');

            if (!confirm(`Are you sure you want to ${action} this equipment?`)) {
                return;
            }

            btn.disabled = true;

            const formData = new FormData();
            formData.append('action', action);
            formData.append('equipment_id', eqId);

            fetch('dashboard_lab_tech.php', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(res => {
                if (res.status === 'success') {
                    showAlert(res.message, 'success');
                    if (row) row.remove();

                    if (kpiPendingEq) {
                        const current = Math.max(0, parseInt(kpiPendingEq.textContent, 10) - 1);
                        kpiPendingEq.textContent = current;
                    }

                    if (tableBody.querySelectorAll('tr').length === 0) {
                        tableBody.innerHTML = '<tr><td colspan="6" class="empty-cell">No equipment records currently awaiting approval.</td></tr>';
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