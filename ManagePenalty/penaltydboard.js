// Penalty Dashboard Connected to penaltydboard.php
document.addEventListener('DOMContentLoaded', () => {
    const { escapeHtml, applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    const filterForm = document.getElementById('dashboardFilterForm');
    const rangeSelect = document.getElementById('dateRangeSelect');
    const fromInput = document.getElementById('filterFromDate');
    const toInput = document.getElementById('filterToDate');

    let violationChartInstance = null;
    let trendChartInstance = null;
    let statusChartInstance = null;

    function toggleCustomDates() {
        const isCustom = rangeSelect.value === 'custom';
        fromInput.style.display = isCustom ? 'inline-block' : 'none';
        toInput.style.display = isCustom ? 'inline-block' : 'none';
    }

    function loadDashboard() {
        const params = new URLSearchParams();
        params.set('ajax', '1');
        params.set('range', rangeSelect.value);
        if (rangeSelect.value === 'custom' && fromInput.value && toInput.value) {
            params.set('from', fromInput.value);
            params.set('to', toInput.value);
        }

        fetch(`penaltydboard.php?${params.toString()}`)
            .then(res => res.json())
            .then(data => {
                if (handleAuthRedirect(data)) return;
                if (data.status !== 'success') {
                    alert(data.message || 'Unable to load penalty dashboard.');
                    return;
                }

                applyUserSession(data.user, 'penaltydboard');

                // Hide Issue/Edit links if Lab Administrator (Dashboard-only actor in Figure 5.1.4.1)
                if (!data.can_manage) {
                    const issueBtn = document.getElementById('issuePenaltyBtn');
                    const navIssue = document.getElementById('navIssueLink');
                    if (issueBtn) issueBtn.style.display = 'none';
                    if (navIssue) navIssue.style.display = 'none';
                }

                // 1. KPI Cards
                const k = data.kpis;
                document.getElementById('kpiTotalPenalties').textContent = k.total_penalties;
                document.getElementById('kpiCollectedFines').textContent = `RM ${Number(k.collected_fines || 0).toFixed(2)}`;
                document.getElementById('kpiOutstandingFines').textContent = `RM ${Number(k.outstanding_fines || 0).toFixed(2)}`;
                document.getElementById('kpiUnpaidMeta').textContent = `${k.unpaid_penalties} unpaid (${k.overdue_penalties} overdue)`;
                document.getElementById('kpiActiveEnforcements').textContent = k.active_enforcements;

                const badge = document.getElementById('sidebarUnpaidBadge');
                if (badge) {
                    const unpaid = Number(k.unpaid_penalties || 0);
                    badge.textContent = unpaid;
                    badge.style.display = unpaid > 0 ? 'inline-flex' : 'none';
                }

                // 2. Policy Banner
                const policyList = document.querySelector('.policy-list');
                if (policyList && data.policies) {
                    const vItems = (data.policies.violations || []).map(v =>
                        `<li>${escapeHtml(v.type_name)}: +${v.demerit_points} pts</li>`
                    );
                    const rItems = (data.policies.enforcement || []).map(r => {
                        const range = r.max_points !== null ? `${r.min_points}–${r.max_points} pts` : `${r.min_points}+ pts`;
                        return `<li>${range}: ${escapeHtml(r.enforcement_type)}</li>`;
                    });
                    policyList.innerHTML = [...vItems, ...rItems].join('');
                }

                // 3. Recent Penalties Table
                const recentBody = document.getElementById('recentPenaltiesBody');
                const recentList = data.tables.recent_penalties || [];
                if (recentBody) {
                    if (recentList.length === 0) {
                        recentBody.innerHTML = '<tr><td colspan="5" class="empty-cell">No penalties in this date range.</td></tr>';
                    } else {
                        recentBody.innerHTML = recentList.map(item => {
                            const code = item.qr_code || `PEN-${item.penalty_id}`;
                            const statusClass = (item.display_status || 'Unpaid').toLowerCase();
                            return `
                                <tr>
                                    <td><a href="penaltydetails.php?id=${item.penalty_id}" class="serial-badge" style="text-decoration:none;">${escapeHtml(code)}</a></td>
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

                // 4. Top Students by Demerit Points Table
                const topBody = document.getElementById('topStudentsBody');
                const topList = data.tables.top_students || [];
                if (topBody) {
                    if (topList.length === 0) {
                        topBody.innerHTML = '<tr><td colspan="4" class="empty-cell">No student demerit records yet.</td></tr>';
                    } else {
                        topBody.innerHTML = topList.map(item => {
                            const pts = Number(item.total_points || 0);
                            const pillClass = pts >= 50 ? 'overdue' : (pts >= 20 ? 'warning' : 'clear');
                            return `
                                <tr>
                                    <td>
                                        <span class="cell-primary">${escapeHtml(item.student_name)}</span>
                                        <span class="cell-secondary">${escapeHtml(item.matric_number || 'No matric')} &bull; ${item.penalty_count} case(s)</span>
                                    </td>
                                    <td><strong>${pts} pts</strong></td>
                                    <td><span class="status-pill ${pillClass}">${escapeHtml(item.current_enforcement || 'Warning given')}</span></td>
                                    <td>${escapeHtml(item.enforcement_end_date || '—')}</td>
                                </tr>
                            `;
                        }).join('');
                    }
                }

                // 5. Charts (Bar, Line Trend, Doughnut)
                if (typeof Chart !== 'undefined') {
                    const violationCanvas = document.getElementById('violationChart');
                    if (violationCanvas) {
                        if (violationChartInstance) violationChartInstance.destroy();
                        const byV = data.charts.by_violation || [];
                        violationChartInstance = new Chart(violationCanvas, {
                            type: 'bar',
                            data: {
                                labels: byV.map(v => v.type_name),
                                datasets: [{
                                    label: 'Penalties',
                                    data: byV.map(v => Number(v.total)),
                                    backgroundColor: ['#0b6e6e', '#f4c44e', '#dc2626'],
                                    borderRadius: 8,
                                    barThickness: 32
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

                    const trendCanvas = document.getElementById('trendChart');
                    if (trendCanvas) {
                        if (trendChartInstance) trendChartInstance.destroy();
                        const trend = data.charts.monthly_trend || [];
                        trendChartInstance = new Chart(trendCanvas, {
                            type: 'line',
                            data: {
                                labels: trend.length ? trend.map(t => t.month_label) : ['No Data'],
                                datasets: [{
                                    label: 'Violations',
                                    data: trend.length ? trend.map(t => Number(t.total_cases)) : [0],
                                    borderColor: '#0b6e6e',
                                    backgroundColor: 'rgba(11, 110, 110, 0.12)',
                                    tension: 0.35,
                                    fill: true,
                                    pointBackgroundColor: '#f4c44e',
                                    pointBorderColor: '#0b6e6e',
                                    pointRadius: 4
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
                    if (statusCanvas) {
                        if (statusChartInstance) statusChartInstance.destroy();
                        const bs = data.charts.by_status || { paid: 0, unpaid: 0, overdue: 0 };
                        statusChartInstance = new Chart(statusCanvas, {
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
                                        labels: { boxWidth: 12, padding: 14 }
                                    }
                                }
                            }
                        });
                    }
                }
            })
            .catch(() => {
                alert('Network error loading penalty dashboard.');
            });
    }

    rangeSelect.addEventListener('change', toggleCustomDates);
    if (filterForm) {
        filterForm.addEventListener('submit', (e) => {
            e.preventDefault();
            loadDashboard();
        });
    }

    toggleCustomDates();
    loadDashboard();
});
