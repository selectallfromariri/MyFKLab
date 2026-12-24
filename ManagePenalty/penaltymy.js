// Student My Penalties Connected to penaltymy.php
document.addEventListener('DOMContentLoaded', () => {
    const { escapeHtml, applyUserSession, handleAuthRedirect } = window.MyFKLabLayout;

    let myRecords = [];
    let activeFilter = 'All';

    const tbody = document.getElementById('myPenaltiesBody');
    const searchInput = document.getElementById('mySearchInput');
    const tabs = document.querySelectorAll('#myFilterTabs .filter-tab');

    function render() {
        const q = (searchInput.value || '').trim().toLowerCase();
        const filtered = myRecords.filter(r => {
            const status = r.display_status || r.payment_status;
            const matchesTab = activeFilter === 'All' ||
                (activeFilter === 'Unpaid' ? (status === 'Unpaid' || status === 'Overdue') : status === activeFilter);
            const code = (r.qr_code || `PEN-${r.penalty_id}`).toLowerCase();
            const matchesQuery = !q ||
                code.includes(q) ||
                String(r.penalty_id).includes(q) ||
                (r.violation_name || '').toLowerCase().includes(q);
            return matchesTab && matchesQuery;
        });

        if (filtered.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" class="empty-cell">No penalty records found for your account.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(item => {
            const status = item.display_status || item.payment_status;
            const code = item.qr_code || `PEN-${item.penalty_id}`;
            return `
                <tr>
                    <td><span class="serial-badge">${escapeHtml(code)}</span></td>
                    <td>
                        <span class="cell-primary">${escapeHtml(item.student_name)}</span>
                        <span class="cell-secondary">${escapeHtml(item.matric_number || 'Student')} &bull; Due ${escapeHtml(item.due_date)}</span>
                    </td>
                    <td>${escapeHtml(item.violation_name)}</td>
                    <td><span class="points-chip">${Number(item.demerit_points)} pts</span></td>
                    <td><strong>RM ${Number(item.fine_amount).toFixed(2)}</strong></td>
                    <td><span class="status-pill ${status.toLowerCase()}">${escapeHtml(status)}</span></td>
                    <td>
                        <a href="penaltydetails.php?id=${item.penalty_id}" class="btn-xs btn-xs-teal">View</a>
                    </td>
                </tr>
            `;
        }).join('');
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

    fetch('penaltymy.php?ajax=1')
        .then(res => res.json())
        .then(data => {
            if (handleAuthRedirect(data)) return;
            if (data.status !== 'success') {
                tbody.innerHTML = `<tr><td colspan="7" class="empty-cell">${escapeHtml(data.message || 'Unable to load penalties.')}</td></tr>`;
                return;
            }

            applyUserSession(data.user, 'penaltymy');

            const summary = data.summary || {};
            document.getElementById('myTotalPoints').textContent = `${Number(summary.total_points || 0)} pts`;
            document.getElementById('myEnforcement').textContent = summary.enforcement_type || 'Clear';
            document.getElementById('myEndDate').textContent = summary.end_date || '—';
            document.getElementById('myOutstandingFine').textContent = `RM ${Number(summary.outstanding_fine || 0).toFixed(2)}`;

            const privCard = document.getElementById('privilegeStatusCard');
            const borrowPill = document.getElementById('borrowPrivPill');
            const bookingPill = document.getElementById('bookingPrivPill');
            if (privCard && borrowPill && bookingPill) {
                privCard.style.display = 'block';
                const borrowRevoked = Number(summary.revoke_borrowing) === 1;
                const bookingRevoked = Number(summary.revoke_booking) === 1;
                borrowPill.className = `status-pill ${borrowRevoked ? 'overdue' : 'clear'}`;
                borrowPill.textContent = `Hardware borrowing: ${borrowRevoked ? 'Revoked' : 'Allowed'}`;
                bookingPill.className = `status-pill ${bookingRevoked ? 'overdue' : 'clear'}`;
                bookingPill.textContent = `Lab room booking: ${bookingRevoked ? 'Revoked' : 'Allowed'}`;
            }

            myRecords = data.penalties || [];
            render();
        })
        .catch(() => {
            tbody.innerHTML = '<tr><td colspan="7" class="empty-cell">Network error loading your penalty records.</td></tr>';
        });
});
