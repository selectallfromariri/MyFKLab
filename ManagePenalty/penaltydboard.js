// Penalty Dashboard Charts & Sample Data
document.addEventListener('DOMContentLoaded', () => {
    const recentPenalties = [
        { id: 'PEN-1042', student: 'Nurul Aina', matric: 'CB22045', violation: 'Late Return', fine: '20.00', status: 'Unpaid' },
        { id: 'PEN-1041', student: 'Muhammad Haziq', matric: 'CA21088', violation: 'Hardware Damage Loss', fine: '150.00', status: 'Overdue' },
        { id: 'PEN-1040', student: 'Siti Khadijah', matric: 'CD23012', violation: 'Lab Policy Breach', fine: '25.00', status: 'Paid' },
        { id: 'PEN-1039', student: 'Daniel Tan', matric: 'CB22109', violation: 'Late Return', fine: '10.00', status: 'Paid' }
    ];

    const enforcements = [
        { student: 'Muhammad Haziq', matric: 'CA21088', points: 25, rule: 'Loan Suspended', endDate: '2026-12-28' },
        { student: 'Nurul Aina', matric: 'CB22045', points: 15, rule: 'Booking Restricted', endDate: '2026-12-22' },
        { student: 'Farah Nadia', matric: 'CD22071', points: 15, rule: 'Booking Restricted', endDate: '2026-12-19' }
    ];

    const recentBody = document.getElementById('recentPenaltiesBody');
    if (recentBody) {
        recentBody.innerHTML = recentPenalties.map(item => {
            const pillClass = item.status.toLowerCase();
            return `
                <tr>
                    <td><a href="penaltydetails.html?id=${item.id}" class="serial-badge" style="text-decoration:none;">${item.id}</a></td>
                    <td>
                        <span class="cell-primary">${item.student}</span>
                        <span class="cell-secondary">${item.matric}</span>
                    </td>
                    <td>${item.violation}</td>
                    <td><strong>${item.fine}</strong></td>
                    <td><span class="status-pill ${pillClass}">${item.status}</span></td>
                </tr>
            `;
        }).join('');
    }

    const enfBody = document.getElementById('enforcementBody');
    if (enfBody) {
        enfBody.innerHTML = enforcements.map(item => `
            <tr>
                <td>
                    <span class="cell-primary">${item.student}</span>
                    <span class="cell-secondary">${item.matric}</span>
                </td>
                <td><strong>${item.points} pts</strong></td>
                <td><span class="status-pill ${item.points >= 20 ? 'overdue' : 'warning'}">${item.rule}</span></td>
                <td>${item.endDate}</td>
            </tr>
        `).join('');
    }

    // Chart.js: Violations by Category
    const violationCanvas = document.getElementById('violationChart');
    if (violationCanvas && typeof Chart !== 'undefined') {
        new Chart(violationCanvas, {
            type: 'bar',
            data: {
                labels: ['Late Return', 'Lab Policy Breach', 'Hardware Damage / Loss'],
                datasets: [{
                    label: 'Penalties',
                    data: [9, 5, 4],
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

    // Chart.js: Payment Status Breakdown
    const statusCanvas = document.getElementById('paymentStatusChart');
    if (statusCanvas && typeof Chart !== 'undefined') {
        new Chart(statusCanvas, {
            type: 'doughnut',
            data: {
                labels: ['Paid', 'Unpaid', 'Overdue'],
                datasets: [{
                    data: [12, 4, 2],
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
});
