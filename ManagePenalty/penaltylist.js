// Penalty List Filtering & Record Actions
document.addEventListener('DOMContentLoaded', () => {
    const samplePenalties = [
        { id: 'PEN-1042', student: 'Nurul Aina', matric: 'CB22045', violation: 'Late Return', points: 5, fine: 20.00, status: 'Unpaid', dueDate: '2026-12-18' },
        { id: 'PEN-1041', student: 'Muhammad Haziq', matric: 'CA21088', violation: 'Hardware Damage Loss', points: 20, fine: 150.00, status: 'Overdue', dueDate: '2026-12-08' },
        { id: 'PEN-1040', student: 'Siti Khadijah', matric: 'CD23012', violation: 'Lab Policy Breach', points: 10, fine: 25.00, status: 'Paid', dueDate: '2026-12-10' },
        { id: 'PEN-1039', student: 'Daniel Tan', matric: 'CB22109', violation: 'Late Return', points: 5, fine: 10.00, status: 'Paid', dueDate: '2026-12-05' },
        { id: 'PEN-1038', student: 'Farah Nadia', matric: 'CD22071', violation: 'Lab Policy Breach', points: 10, fine: 25.00, status: 'Unpaid', dueDate: '2026-12-20' },
        { id: 'PEN-1037', student: 'Aiman Hakim', matric: 'CA22014', violation: 'Hardware Damage Loss', points: 20, fine: 200.00, status: 'Overdue', dueDate: '2026-12-01' }
    ];

    let records = [...samplePenalties];
    let activeTabStatus = 'All';

    const tableBody = document.getElementById('penaltyTableBody');
    const filterForm = document.getElementById('penaltyFilterForm');
    const searchInput = document.getElementById('searchStudent');
    const violationSelect = document.getElementById('violationFilter');
    const paymentSelect = document.getElementById('paymentStatusFilter');
    const tabs = document.querySelectorAll('#statusFilterTabs .filter-tab');
    const alertBanner = document.getElementById('alertBanner');

    function showAlert(msg, type = 'success') {
        if (!alertBanner) return;
        alertBanner.textContent = msg;
        alertBanner.className = `alert-banner ${type}`;
        setTimeout(() => {
            alertBanner.className = 'alert-banner';
        }, 3500);
    }

    function updateKpis() {
        const total = records.length;
        const unpaid = records.filter(r => r.status === 'Unpaid').length;
        const overdue = records.filter(r => r.status === 'Overdue').length;
        const paid = records.filter(r => r.status === 'Paid').length;

        document.getElementById('statTotalPenalties').textContent = total;
        document.getElementById('statUnpaidPenalties').textContent = unpaid;
        document.getElementById('statOverduePenalties').textContent = overdue;
        document.getElementById('statPaidPenalties').textContent = paid;

        const badge = document.getElementById('sidebarUnpaidBadge');
        if (badge) {
            const outstanding = unpaid + overdue;
            badge.textContent = outstanding;
            badge.style.display = outstanding > 0 ? 'inline-flex' : 'none';
        }
    }

    function renderTable() {
        const q = (searchInput.value || '').trim().toLowerCase();
        const violationVal = violationSelect.value;
        const paymentVal = paymentSelect.value;

        const filtered = records.filter(item => {
            const matchesTab = activeTabStatus === 'All' || item.status === activeTabStatus;
            const matchesPayment = paymentVal === 'All' || item.status === paymentVal;
            const matchesViolation = violationVal === 'All' || item.violation === violationVal;
            const matchesSearch = !q ||
                item.id.toLowerCase().includes(q) ||
                item.student.toLowerCase().includes(q) ||
                item.matric.toLowerCase().includes(q);
            return matchesTab && matchesPayment && matchesViolation && matchesSearch;
        });

        if (filtered.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="7" class="empty-cell">No penalty records match your filters.</td></tr>';
            return;
        }

        tableBody.innerHTML = filtered.map(item => {
            const statusClass = item.status.toLowerCase();
            return `
                <tr>
                    <td><span class="serial-badge">${item.id}</span></td>
                    <td>
                        <span class="cell-primary">${item.student}</span>
                        <span class="cell-secondary">${item.matric} &bull; Due ${item.dueDate}</span>
                    </td>
                    <td>${item.violation}</td>
                    <td><span class="points-chip">${item.points} pts</span></td>
                    <td><span class="fine-amount">RM ${item.fine.toFixed(2)}</span></td>
                    <td><span class="status-pill ${statusClass}">${item.status}</span></td>
                    <td>
                        <div class="table-actions">
                            <a href="penaltydetails.html?id=${item.id}" class="btn-xs btn-xs-teal">View</a>
                            <a href="penaltyissue.html?edit=${item.id}" class="btn-xs btn-xs-gold">Edit</a>
                            <button type="button" class="btn-xs btn-xs-red delete-penalty-btn" data-id="${item.id}">Delete</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        document.querySelectorAll('.delete-penalty-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetId = btn.getAttribute('data-id');
                if (confirm(`Delete penalty record ${targetId}?`)) {
                    records = records.filter(r => r.id !== targetId);
                    updateKpis();
                    renderTable();
                    showAlert(`Penalty record ${targetId} removed.`, 'success');
                }
            });
        });
    }

    tabs.forEach(tab => {
        tab.addEventListener('click', () => {
            tabs.forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            activeTabStatus = tab.getAttribute('data-filter');
            paymentSelect.value = 'All';
            renderTable();
        });
    });

    if (filterForm) {
        filterForm.addEventListener('submit', (e) => {
            e.preventDefault();
            renderTable();
        });
    }

    searchInput.addEventListener('input', renderTable);
    violationSelect.addEventListener('change', renderTable);
    paymentSelect.addEventListener('change', () => {
        tabs.forEach(t => t.classList.remove('active'));
        const matchingTab = Array.from(tabs).find(t => t.getAttribute('data-filter') === paymentSelect.value);
        if (matchingTab) {
            matchingTab.classList.add('active');
            activeTabStatus = paymentSelect.value;
        } else {
            tabs[0].classList.add('active');
            activeTabStatus = 'All';
        }
        renderTable();
    });

    updateKpis();
    renderTable();
});
