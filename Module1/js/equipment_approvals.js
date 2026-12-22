// module1/js/equipment_approvals.js
document.addEventListener('DOMContentLoaded', () => {
    const alertBanner  = document.getElementById('alertBanner');
    const tbody        = document.getElementById('approvalsTableBody');
    const searchInput  = document.getElementById('searchInput');
    const reviewModal  = document.getElementById('reviewEqModal');
    const qrModal      = document.getElementById('qrModal');

    let allEquipment = [];
    let activeFilter = 'Pending';
    let selectedEqId = null;

    // Modal close handlers
    document.addEventListener('click', (e) => {
        const closeTarget = e.target.closest('[data-close-modal]');
        if (closeTarget) {
            const modal = document.getElementById(closeTarget.dataset.closeModal);
            if (modal) {
                modal.classList.remove('show');
                modal.setAttribute('aria-hidden', 'true');
            }
        }
        if (e.target.classList.contains('modal-backdrop')) {
            e.target.classList.remove('show');
            e.target.setAttribute('aria-hidden', 'true');
        }
    });

    function showAlert(message, type = 'success') {
        alertBanner.textContent = message;
        alertBanner.className = `alert-banner ${type}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        setTimeout(() => {
            alertBanner.className = 'alert-banner';
            alertBanner.textContent = '';
        }, 4500);
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function getStatusClass(status) {
        const s = (status || '').toLowerCase();
        if (s === 'approved') return 'approved';
        if (s === 'rejected') return 'rejected';
        return 'pending';
    }

    function updateStats() {
        const total    = allEquipment.length;
        const pending  = allEquipment.filter(e => e.registration_status === 'Pending').length;
        const approved = allEquipment.filter(e => e.registration_status === 'Approved').length;
        const rejected = allEquipment.filter(e => e.registration_status === 'Rejected').length;

        document.getElementById('statTotal').textContent    = total;
        document.getElementById('statPending').textContent  = pending;
        document.getElementById('statApproved').textContent = approved;
        document.getElementById('statRejected').textContent = rejected;

        const badge = document.getElementById('sidebarPendingEquipBadge');
        if (badge) {
            if (pending > 0) {
                badge.textContent = pending;
                badge.style.display = 'inline-flex';
            } else {
                badge.style.display = 'none';
            }
        }
    }

    function renderTable() {
        const query = searchInput.value.trim().toLowerCase();

        const filtered = allEquipment.filter(eq => {
            const matchStatus = (activeFilter === 'All') || (eq.registration_status === activeFilter);
            const matchQuery  = !query ||
                (eq.equipment_name || '').toLowerCase().includes(query) ||
                (eq.model || '').toLowerCase().includes(query) ||
                (eq.serial_number || '').toLowerCase().includes(query) ||
                (eq.location_name || '').toLowerCase().includes(query) ||
                (eq.registered_by_name || '').toLowerCase().includes(query);
            return matchStatus && matchQuery;
        });

        if (!filtered.length) {
            tbody.innerHTML = '<tr><td colspan="7" class="empty-cell">No equipment records match this filter.</td></tr>';
            return;
        }

        tbody.innerHTML = filtered.map(eq => {
            const isPending  = eq.registration_status === 'Pending';
            const isApproved = eq.registration_status === 'Approved' && eq.qr_code;

            const qrCell = isApproved
                ? `<button type="button" class="btn-xs btn-xs-teal" data-action="view-qr" data-id="${eq.equipment_id}">${escapeHtml(eq.qr_code)}</button>`
                : `<span class="cell-secondary">—</span>`;

            const actions = isPending
                ? `<button type="button" class="btn-xs btn-xs-teal" data-action="review" data-id="${eq.equipment_id}">Review</button>
                   <button type="button" class="btn-xs btn-xs-gold" data-action="approve" data-id="${eq.equipment_id}">Approve &amp; QR</button>
                   <button type="button" class="btn-xs btn-xs-red" data-action="reject" data-id="${eq.equipment_id}">Reject</button>`
                : `<button type="button" class="btn-xs btn-xs-teal" data-action="review" data-id="${eq.equipment_id}">Details</button>`;

            return `
                <tr>
                    <td>
                        <span class="cell-primary">${escapeHtml(eq.equipment_name)}</span>
                        <span class="cell-secondary">${escapeHtml(eq.model || '—')}</span>
                    </td>
                    <td><span class="serial-badge">${escapeHtml(eq.serial_number)}</span></td>
                    <td>
                        <span class="cell-primary">${escapeHtml(eq.category_name)}</span>
                        <span class="cell-secondary">${escapeHtml(eq.location_name)} (${escapeHtml(eq.room_number)})</span>
                    </td>
                    <td>
                        <span class="cell-primary">${escapeHtml(eq.registered_by_name || '—')}</span>
                        <span class="cell-secondary">${escapeHtml(eq.registered_at || '')}</span>
                    </td>
                    <td><span class="status-pill ${getStatusClass(eq.registration_status)}">${escapeHtml(eq.registration_status)}</span></td>
                    <td>${qrCell}</td>
                    <td><div class="table-actions">${actions}</div></td>
                </tr>
            `;
        }).join('');
    }

    function loadData() {
        fetch('equipment_approvals.php?ajax=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;
                if (data.status !== 'success') {
                    showAlert(data.message || 'Unable to load equipment approvals.', 'error');
                    return;
                }
                allEquipment = data.equipment || [];
                updateStats();
                renderTable();
            })
            .catch(() => showAlert('Error connecting to server.', 'error'));
    }

    // Filter tabs & search
    document.querySelectorAll('#statusTabs .filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('#statusTabs .filter-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            activeFilter = tab.dataset.filter;
            renderTable();
        });
    });

    searchInput.addEventListener('input', renderTable);

    // Table actions
    tbody.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;

        const eq = allEquipment.find(item => Number(item.equipment_id) === Number(btn.dataset.id));
        if (!eq) return;

        if (btn.dataset.action === 'review') openReviewModal(eq);
        if (btn.dataset.action === 'approve') submitDecision(eq, 'approve_equipment');
        if (btn.dataset.action === 'reject') submitDecision(eq, 'reject_equipment');
        if (btn.dataset.action === 'view-qr') openQrModal(eq);
    });

    function openReviewModal(eq) {
        selectedEqId = eq.equipment_id;

        document.getElementById('reviewDetailsGrid').innerHTML = `
            <div class="form-group"><label>Equipment name</label><div class="serial-badge">${escapeHtml(eq.equipment_name)}</div></div>
            <div class="form-group"><label>Model / specification</label><div class="serial-badge">${escapeHtml(eq.model || 'Standard')}</div></div>
            <div class="form-group"><label>Serial number</label><div class="serial-badge">${escapeHtml(eq.serial_number)}</div></div>
            <div class="form-group"><label>Category</label><div class="serial-badge">${escapeHtml(eq.category_name)}</div></div>
            <div class="form-group"><label>Lab location</label><div class="serial-badge">${escapeHtml(eq.location_name)} (${escapeHtml(eq.room_number)})</div></div>
            <div class="form-group"><label>Custodian / owner</label><div class="serial-badge">${escapeHtml(eq.owner_name || 'Faculty of Computing')}</div></div>
            <div class="form-group"><label>Registered by</label><div class="serial-badge">${escapeHtml(eq.registered_by_name || '—')}</div></div>
            <div class="form-group"><label>Status</label><div><span class="status-pill ${getStatusClass(eq.registration_status)}">${escapeHtml(eq.registration_status)}</span></div></div>
        `;

        const decisionBtns = document.getElementById('modalDecisionBtns');
        decisionBtns.style.display = eq.registration_status === 'Pending' ? 'flex' : 'none';

        reviewModal.classList.add('show');
        reviewModal.setAttribute('aria-hidden', 'false');
    }

    function openQrModal(eq) {
        const container = document.getElementById('qrCodeCanvas');
        container.innerHTML = '';

        const scanUrl = new URL(`equipment_view.php?code=${encodeURIComponent(eq.qr_code)}`, window.location.href).href;

        new QRCode(container, {
            text: scanUrl,
            width: 170,
            height: 170,
            colorDark: '#075353',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.H
        });

        document.getElementById('qrCodeText').textContent = eq.qr_code;
        document.getElementById('qrEqName').textContent   = `${eq.equipment_name} (${eq.model || 'Standard'})`;
        document.getElementById('qrEqMeta').textContent   = `${eq.location_name} (${eq.room_number}) • SN: ${eq.serial_number}`;

        qrModal.classList.add('show');
        qrModal.setAttribute('aria-hidden', 'false');
    }

    function submitDecision(eq, action) {
        const confirmMsg = action === 'approve_equipment'
            ? `Approve "${eq.equipment_name}" (${eq.serial_number}) and generate its unique QR code tag?`
            : `Reject registration for "${eq.equipment_name}" (${eq.serial_number})?`;

        if (!confirm(confirmMsg)) return;

        fetch('equipment_approvals.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: action,
                equipment_id: eq.equipment_id
            })
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    reviewModal.classList.remove('show');
                    reviewModal.setAttribute('aria-hidden', 'true');
                    allEquipment = data.equipment || allEquipment;
                    updateStats();
                    renderTable();
                    showAlert(data.message, 'success');

                    if (action === 'approve_equipment') {
                        const updated = allEquipment.find(item => Number(item.equipment_id) === Number(eq.equipment_id));
                        if (updated) openQrModal(updated);
                    }
                } else {
                    showAlert(data.message || 'Action failed.', 'error');
                }
            })
            .catch(() => showAlert('Server error while updating equipment status.', 'error'));
    }

    document.getElementById('btnModalApprove').addEventListener('click', () => {
        const eq = allEquipment.find(item => Number(item.equipment_id) === Number(selectedEqId));
        if (eq) submitDecision(eq, 'approve_equipment');
    });

    document.getElementById('btnModalReject').addEventListener('click', () => {
        const eq = allEquipment.find(item => Number(item.equipment_id) === Number(selectedEqId));
        if (eq) submitDecision(eq, 'reject_equipment');
    });

    loadData();
});