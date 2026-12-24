// Penalty List Connected to penaltylist.php
document.addEventListener('DOMContentLoaded', () => {
    const { escapeHtml, applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    let records = [];
    let canManage = false;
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
        const unpaid = records.filter(r => r.display_status === 'Unpaid').length;
        const overdue = records.filter(r => r.display_status === 'Overdue').length;
        const paid = records.filter(r => r.display_status === 'Paid').length;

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

    function populateViolationOptions(violations) {
        if (!violationSelect || !violations) return;
        violationSelect.innerHTML = '<option value="All">All violation types</option>' +
            violations.map(v => `<option value="${escapeHtml(v.type_name)}">${escapeHtml(v.type_name)}</option>`).join('');
    }

    function renderTable() {
        const q = (searchInput.value || '').trim().toLowerCase();
        const violationVal = violationSelect.value;
        const paymentVal = paymentSelect.value;

        const filtered = records.filter(item => {
            const status = item.display_status || item.payment_status;
            const matchesTab = activeTabStatus === 'All' || status === activeTabStatus;
            const matchesPayment = paymentVal === 'All' || status === paymentVal;
            const matchesViolation = violationVal === 'All' || item.violation_name === violationVal;
            const code = (item.qr_code || `PEN-${item.penalty_id}`).toLowerCase();
            const matric = (item.matric_number || '').toLowerCase();
            const matchesSearch = !q ||
                code.includes(q) ||
                String(item.penalty_id).includes(q) ||
                (item.student_name || '').toLowerCase().includes(q) ||
                matric.includes(q);
            return matchesTab && matchesPayment && matchesViolation && matchesSearch;
        });

        if (filtered.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="7" class="empty-cell">No penalty records match your filters.</td></tr>';
            return;
        }

        tableBody.innerHTML = filtered.map(item => {
            const status = item.display_status || item.payment_status;
            const statusClass = status.toLowerCase();
            const code = item.qr_code || `PEN-${item.penalty_id}`;
            const manageButtons = canManage
                ? `<a href="penaltyissue.php?edit=${item.penalty_id}" class="btn-xs btn-xs-gold">Edit</a>
                   <button type="button" class="btn-xs btn-xs-red delete-penalty-btn" data-id="${item.penalty_id}" data-code="${escapeHtml(code)}">Delete</button>`
                : '';

            return `
                <tr>
                    <td><span class="serial-badge">${escapeHtml(code)}</span></td>
                    <td>
                        <span class="cell-primary">${escapeHtml(item.student_name)}</span>
                        <span class="cell-secondary">${escapeHtml(item.matric_number || 'No matric')} &bull; Due ${escapeHtml(item.due_date)}</span>
                    </td>
                    <td>${escapeHtml(item.violation_name)}</td>
                    <td><span class="points-chip">${Number(item.demerit_points)} pts</span></td>
                    <td><span class="fine-amount">RM ${Number(item.fine_amount).toFixed(2)}</span></td>
                    <td><span class="status-pill ${statusClass}">${escapeHtml(status)}</span></td>
                    <td>
                        <div class="table-actions">
                            <a href="penaltydetails.php?id=${item.penalty_id}" class="btn-xs btn-xs-teal">View</a>
                            ${manageButtons}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');

        document.querySelectorAll('.delete-penalty-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const targetId = Number(btn.getAttribute('data-id'));
                const targetCode = btn.getAttribute('data-code');
                if (!confirm(`Delete penalty record ${targetCode}?`)) return;

                fetch('penaltylist.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'delete', penalty_id: targetId })
                })
                    .then(res => res.json())
                    .then(resp => {
                        if (handleAuthRedirect(resp)) return;
                        if (resp.status === 'success') {
                            records = records.filter(r => Number(r.penalty_id) !== targetId);
                            updateKpis();
                            renderTable();
                            showAlert(resp.message || `Penalty ${targetCode} deleted.`, 'success');
                        } else {
                            showAlert(resp.message || 'Failed to delete penalty.', 'error');
                        }
                    })
                    .catch(() => showAlert('Network error while deleting penalty.', 'error'));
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

    fetch('penaltylist.php?ajax=1')
        .then(res => res.json())
        .then(data => {
            if (handleAuthRedirect(data)) return;
            if (data.status !== 'success') {
                showAlert(data.message || 'Unable to load penalty list.', 'error');
                return;
            }
            applyUserSession(data.user, 'penaltylist');
            canManage = Boolean(data.can_manage);

            if (!canManage) {
                const issueLink = document.querySelector('a[href="penaltyissue.php"].btn-gold');
                if (issueLink) issueLink.style.display = 'none';
            }

            populateViolationOptions(data.violations);
            records = data.penalties || [];
            updateKpis();
            renderTable();
        })
        .catch(() => {
            tableBody.innerHTML = '<tr><td colspan="7" class="empty-cell">Failed to load penalty records.</td></tr>';
        });
});
