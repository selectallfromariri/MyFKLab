// Penalty Dashboard Connected to penaltydboard.php
document.addEventListener('DOMContentLoaded', () => {
    const { escapeHtml, applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    fetch('penaltydboard.php')
        .then(res => res.json())
        .then(data => {
            if (handleAuthRedirect(data)) return;
            if (data.status !== 'success') {
                alert(data.message || 'Unable to load penalty dashboard.');
                return;
            }

            applyUserSession(data.user, 'penaltydboard');

            // 1. KPI Cards
            document.getElementById('kpiTotalPenalties').textContent = data.kpis.total_penalties;
            document.getElementById('kpiUnpaidPenalties').textContent = data.kpis.unpaid_penalties;
            document.getElementById('kpiCollectedFines').textContent = `RM ${Number(data.kpis.collected_fines || 0).toFixed(2)}`;
            document.getElementById('kpiActiveEnforcements').textContent = data.kpis.active_enforcements;

            const badge = document.getElementById('sidebarUnpaidBadge');
            if (badge) {
                const unpaid = Number(data.kpis.unpaid_penalties || 0);
                badge.textContent = unpaid;
                badge.style.display = unpaid > 0 ? 'inline-flex' : 'none';
            }

            // 2. Policy List from violation & enforcement tables
            const policyList = document.querySelector('.policy-list');
            if (policyList && data.policies) {
                const vItems = (data.policies.violations || []).map(v =>
                    `<li>${escapeHtml(v.type_name)}: +${v.demerit_points} demerit points</li>`
                );
                const rItems = (data.policies.enforcement || []).map(r => {
                    const range = r.max_points !== null ? `${r.min_points}–${r.max_points} pts` : `${r.min_points}+ pts`;
                    return `<li>${range}: ${escapeHtml(r.enforcement_type)}</li>`;
                });
                if (vItems.length || rItems.length) {
                    policyList.innerHTML = [...vItems, ...rItems].join('');
                }
            }

            // 3. Recent Penalties Table
            const recentBody = document.getElementById('recentPenaltiesBody');
            const recentList = data.tables.recent_penalties || [];
            if (recentBody) {
                if (recentList.length === 0) {
                    recentBody.innerHTML = '<tr><td colspan="5" class="empty-cell">No penalties recorded yet.</td></tr>';
                } else {
                    recentBody.innerHTML = recentList.map(item => {
                        const code = item.qr_code || `PEN-${item.penalty_id}`;
                        const statusClass = (item.display_status || 'Unpaid').toLowerCase();
                        return `
                            <tr>
                                <td><a href="penaltydetails.html?id=${item.penalty_id}" class="serial-badge" style="text-decoration:none;">${escapeHtml(code)}</a></td>
                                <td>
                                    <span class="cell-primary">${escapeHtml(item.student_name)}</span>
                                    <span class="cell-secondary">${escapeHtml(item.matric_number || 'No matric')}</span>
                                </td>
                                <td>${escapeHtml(item.violation_name)}</td>
                                <td><strong>${Number(item.fine_amount).toFixed(2)}</strong></td>
                                <td><span class="status-pill ${statusClass}">${escapeHtml(item.display_status)}</span></td>
                            </tr>
                        `;
                    }).join('');
                }
            }

            // 4. Active Enforcements Table
            const enfBody = document.getElementById('enforcementBody');
            const enfList = data.tables.active_enforcements || [];
            if (enfBody) {
                if (enfList.length === 0) {
                    enfBody.innerHTML = '<tr><td colspan="4" class="empty-cell">No students currently under enforcement.</td></tr>';
                } else {
                    enfBody.innerHTML = enfList.map(item => {
                        const isStrict = Number(item.revoke_borrowing) === 1 || Number(item.revoke_booking) === 1;
                        return `
                            <tr>
                                <td>
                                    <span class="cell-primary">${escapeHtml(item.student_name)}</span>
                                    <span class="cell-secondary">${escapeHtml(item.matric_number || 'No matric')}</span>
                                </td>
                                <td><strong>${Number(item.total_points || 0)} pts</strong></td>
                                <td><span class="status-pill ${isStrict ? 'overdue' : 'warning'}">${escapeHtml(item.enforcement_type)}</span></td>
                                <td>${escapeHtml(item.end_date || 'Entire study')}</td>
                            </tr>
                        `;
                    }).join('');
                }
            }

            // 5. Charts
            const violationCanvas = document.getElementById('violationChart');
            if (violationCanvas && typeof Chart !== 'undefined') {
                const byV = data.charts.by_violation || [];
                new Chart(violationCanvas, {
                    type: 'bar',
                    data: {
                        labels: byV.map(v => v.type_name),
                        datasets: [{
                            label: 'Penalties',
                            data: byV.map(v => Number(v.total)),
                            backgroundColor: ['#0b6e6e', '#f4c44e', '#dc2626'],
                            borderRadius: 8,
                            barThickness: 38
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            y: { beginAtZero: true, ticks: { precision: 0 } },
                            x: { grid: { display: false } }
                        }
                    }
                });
            }

            const statusCanvas = document.getElementById('paymentStatusChart');
            if (statusCanvas && typeof Chart !== 'undefined') {
                const bs = data.charts.by_status || { paid: 0, unpaid: 0, overdue: 0 };
                new Chart(statusCanvas, {
                    type: 'doughnut',
                    data: {
                        labels: ['Paid', 'Unpaid', 'Overdue'],
                        datasets: [{
                            data: [bs.paid, bs.unpaid, bs.overdue],
                            backgroundColor: ['#0b6e6e', '#f4c44e', '#dc2626'],
                            borderWidth: 0
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '66%',
                        plugins: {
                            legend: {
                                position: 'bottom',
                                labels: { boxWidth: 12, padding: 16 }
                            }
                        }
                    }
                });
            }
        })
        .catch(() => {
            alert('Network error loading penalty dashboard.');
        });
});
