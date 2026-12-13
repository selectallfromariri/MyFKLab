// Student My Penalties Filter & Table Rendering
document.addEventListener('DOMContentLoaded', () => {
    const myRecords = [
        { id: 'PEN-1042', student: 'Nurul Aina', matric: 'CB22045', violation: 'Late Return', points: 5, fine: 20.00, status: 'Unpaid', dueDate: '2026-12-18' },
        { id: 'PEN-1029', student: 'Nurul Aina', matric: 'CB22045', violation: 'Lab Policy Breach', points: 10, fine: 25.00, status: 'Paid', dueDate: '2026-11-12' }
    ];

    let activeFilter = 'All';
    const tbody = document.getElementById('myPenaltiesBody');
    const searchInput = document.getElementById('mySearchInput');
    const tabs = document.querySelectorAll('#myFilterTabs .filter-tab');

    function render() {
        const q = (searchInput.value || '').trim().toLowerCase();
        const filtered = myRecords.filter(r => {
            const matchesTab = activeFilter === 'All' || r.status === activeFilter;
            const matchesQuery = !q ||
                r.id.toLowerCase().includes(q) ||
                r.violation.toLowerCase().includes(q);
            return matchesTab && matchesQuery;
        });

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="empty-cell">No penalty records found.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(item => `
            <tr>
                <td><span class="serial-badge">${item.id}</span></td>
                <td>
                    <span class="cell-primary">${item.student}</span>
                    <span class="cell-secondary">${item.matric} &bull; Due ${item.dueDate}</span>
                </td>
                <td>${item.violation}</td>
                <td><span class="points-chip">${item.points} pts</span></td>
                <td><strong>RM ${item.fine.toFixed(2)}</strong></td>
                <td><span class="status-pill ${item.status.toLowerCase()}">${item.status}</span></td>
                <td>
                    <a href="penaltydetails.html?id=${item.id}" class="btn-xs btn-xs-teal">View</a>
                </td>
            </tr>
        `).join('');
    }

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            activeFilter = tab.getAttribute('data-filter');
            render();
        });
    });

    searchInput.addEventListener('input', render);
    render();
});
