// module1/js/equipment.js
document.addEventListener('DOMContentLoaded', () => {
    const alertBanner = document.getElementById('alertBanner');
    const eqTbody     = document.getElementById('equipmentTableBody');
    const searchInput = document.getElementById('searchInput');
    const catFilter   = document.getElementById('categoryFilterSelect');

    let allEquipment  = [];
    let allCategories = [];
    let allLocations  = [];
    let allStaff      = [];
    let canApprove    = false;
    let regFilter     = 'All';

    // Handle URL query parameters (?action=register or ?tab=approvals)
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('tab') === 'approvals') {
        regFilter = 'Pending';
        document.querySelectorAll('.filter-tab').forEach(t => {
            t.classList.toggle('active', t.dataset.filter === 'Pending');
        });
    }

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
        if (s === 'approved' || s === 'available') return 'approved';
        if (s === 'rejected' || s === 'damaged' || s === 'unavailable') return 'rejected';
        return 'pending';
    }

    function updateStats() {
        const pending = allEquipment.filter(e => e.registration_status === 'Pending').length;

        // Update Lab Administrator sidebar badge if present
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

    function populateDropdowns() {
        const catOptions = allCategories.map(c =>
            `<option value="${c.category_id}">${escapeHtml(c.category_name)}</option>`
        ).join('');

        const locOptions = allLocations.map(l =>
            `<option value="${l.location_id}">${escapeHtml(l.location_name)} (${escapeHtml(l.room_number)})</option>`
        ).join('');

        const ownerOptions = '<option value="">-- Faculty of Computing (Default) --</option>' +
            allStaff.map(s => `<option value="${s.user_id}">${escapeHtml(s.name)} (${escapeHtml(s.role_name)})</option>`).join('');

        document.getElementById('regCategory').innerHTML  = catOptions;
        document.getElementById('editCategory').innerHTML = catOptions;

        document.getElementById('regLocation').innerHTML  = locOptions;
        document.getElementById('editLocation').innerHTML = locOptions;

        document.getElementById('regOwner').innerHTML  = ownerOptions;
        document.getElementById('editOwner').innerHTML = ownerOptions;

        catFilter.innerHTML = '<option value="All">All categories</option>' + catOptions;
    }

    function renderEquipmentTable() {
        const query  = searchInput.value.trim().toLowerCase();
        const catVal = catFilter.value;

        const filtered = allEquipment.filter(eq => {
            const matchReg   = (regFilter === 'All') || (eq.registration_status === regFilter);
            const matchCat   = (catVal === 'All') || (String(eq.category_id) === String(catVal));
            const matchQuery = !query ||
                (eq.equipment_name || '').toLowerCase().includes(query) ||
                (eq.model || '').toLowerCase().includes(query) ||
                (eq.serial_number || '').toLowerCase().includes(query) ||
                (eq.qr_code || '').toLowerCase().includes(query);
            return matchReg && matchCat && matchQuery;
        });

        if (!filtered.length) {
            eqTbody.innerHTML = '<tr><td colspan="7" class="empty-cell">No equipment records found.</td></tr>';
            return;
        }

        eqTbody.innerHTML = filtered.map(eq => {
            const isApproved = eq.registration_status === 'Approved' && eq.qr_code;
            const qrCell = isApproved
                ? `<button type="button" class="btn-xs btn-xs-teal" data-action="view-qr" data-id="${eq.equipment_id}">${escapeHtml(eq.qr_code)}</button>`
                : `<span class="cell-secondary">Generated on approval</span>`;

            const approvalBtns = (canApprove && eq.registration_status === 'Pending')
                ? `<button type="button" class="btn-xs btn-xs-gold" data-action="approve" data-id="${eq.equipment_id}">Approve &amp; QR</button>
                   <button type="button" class="btn-xs btn-xs-red" data-action="reject" data-id="${eq.equipment_id}">Reject</button>`
                : '';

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
                    <td><span class="status-pill ${getStatusClass(eq.availability_status)}">${escapeHtml(eq.availability_status)}</span></td>
                    <td><span class="status-pill ${getStatusClass(eq.registration_status)}">${escapeHtml(eq.registration_status)}</span></td>
                    <td>${qrCell}</td>
                    <td>
                        <div class="table-actions">
                            ${approvalBtns}
                            <button type="button" class="btn-xs btn-xs-teal" data-action="edit" data-id="${eq.equipment_id}">Edit</button>
                            <button type="button" class="btn-xs btn-xs-red" data-action="delete" data-id="${eq.equipment_id}">Delete</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function loadEquipmentData() {
        fetch('equipment.php?ajax=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;
                if (data.status !== 'success') {
                    showAlert(data.message || 'Unable to load equipment.', 'error');
                    return;
                }

                canApprove    = Boolean(data.can_approve);
                allEquipment  = data.equipment || [];
                allCategories = data.categories || [];
                allLocations  = data.locations || [];
                allStaff      = data.staff || [];

                populateDropdowns();
                updateStats();
                renderEquipmentTable();

                // Auto-open Register modal if navigated via ?action=register
                if (urlParams.get('action') === 'register') {
                    const regBtn = document.getElementById('openRegisterEqBtn');
                    if (regBtn) {
                        document.getElementById('registerEqForm').reset();
                        const regModal = document.getElementById('registerEqModal');
                        regModal.classList.add('show');
                        regModal.setAttribute('aria-hidden', 'false');
                    }
                }
            })
            .catch(() => showAlert('Error connecting to server.', 'error'));
    }

    // Filter Tabs & Search
    document.querySelectorAll('.filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            regFilter = tab.dataset.filter;
            renderEquipmentTable();
        });
    });

    searchInput.addEventListener('input', renderEquipmentTable);
    catFilter.addEventListener('change', renderEquipmentTable);

    // Open Modals (guarded for roles where buttons are hidden)
    const openRegisterEqBtn = document.getElementById('openRegisterEqBtn');
    if (openRegisterEqBtn) {
        openRegisterEqBtn.addEventListener('click', () => {
            document.getElementById('registerEqForm').reset();
            const modal = document.getElementById('registerEqModal');
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
        });
    }

    const openQuickMetaBtn = document.getElementById('openQuickMetaBtn');
    if (openQuickMetaBtn) {
        openQuickMetaBtn.addEventListener('click', () => {
            document.getElementById('addCategoryForm').reset();
            document.getElementById('addLocationForm').reset();
            const modal = document.getElementById('quickMetaModal');
            modal.classList.add('show');
            modal.setAttribute('aria-hidden', 'false');
        });
    }

    // Register Equipment Submit
    document.getElementById('registerEqForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitRegisterEqBtn');
        btn.disabled = true;
        btn.textContent = 'Registering...';

        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'register_equipment',
                equipment_name: document.getElementById('regEqName').value.trim(),
                model: document.getElementById('regEqModel').value.trim(),
                serial_number: document.getElementById('regSerial').value.trim(),
                category_id: document.getElementById('regCategory').value,
                location_id: document.getElementById('regLocation').value,
                owner_id: document.getElementById('regOwner').value
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Register equipment';
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    const modal = document.getElementById('registerEqModal');
                    modal.classList.remove('show');
                    modal.setAttribute('aria-hidden', 'true');
                    allEquipment = data.equipment || allEquipment;
                    updateStats();
                    renderEquipmentTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Unable to register equipment.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Register equipment';
                showAlert('Server error while registering equipment.', 'error');
            });
    });

    // Table Action Delegation
    eqTbody.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;

        const eqId = Number(btn.dataset.id);
        const eq   = allEquipment.find(item => Number(item.equipment_id) === eqId);
        if (!eq) return;

        if (btn.dataset.action === 'approve') {
            approveEquipment(eq);
        } else if (btn.dataset.action === 'reject') {
            rejectEquipment(eq);
        } else if (btn.dataset.action === 'view-qr') {
            openQrModal(eq);
        } else if (btn.dataset.action === 'edit') {
            openEditModal(eq);
        } else if (btn.dataset.action === 'delete') {
            deleteEquipment(eq);
        }
    });

    function approveEquipment(eq) {
        if (!confirm(`Approve "${eq.equipment_name}" (${eq.serial_number}) and generate its unique QR code tag?`)) return;

        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'approve_equipment',
                equipment_id: eq.equipment_id
            })
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    allEquipment = data.equipment || allEquipment;
                    updateStats();
                    renderEquipmentTable();
                    showAlert(data.message, 'success');
                    const updatedEq = allEquipment.find(item => Number(item.equipment_id) === Number(eq.equipment_id));
                    if (updatedEq) openQrModal(updatedEq);
                } else {
                    showAlert(data.message || 'Approval failed.', 'error');
                }
            })
            .catch(() => showAlert('Server error while approving equipment.', 'error'));
    }

    function rejectEquipment(eq) {
        if (!confirm(`Reject registration for "${eq.equipment_name}" (${eq.serial_number})?`)) return;

        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'reject_equipment',
                equipment_id: eq.equipment_id
            })
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    allEquipment = data.equipment || allEquipment;
                    updateStats();
                    renderEquipmentTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Rejection failed.', 'error');
                }
            })
            .catch(() => showAlert('Server error while rejecting equipment.', 'error'));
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
        document.getElementById('qrModalSub').textContent = `${eq.equipment_name} (${eq.model || 'Standard'}) • ${eq.location_name} (${eq.room_number}) • SN: ${eq.serial_number}`;

        const modal = document.getElementById('qrModal');
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');
    }

    function openEditModal(eq) {
        document.getElementById('editEqId').value         = eq.equipment_id;
        document.getElementById('editEqName').value       = eq.equipment_name || '';
        document.getElementById('editEqModel').value      = eq.model || '';
        document.getElementById('editSerial').value       = eq.serial_number || '';
        document.getElementById('editCategory').value     = eq.category_id;
        document.getElementById('editLocation').value     = eq.location_id;
        document.getElementById('editAvailability').value = eq.availability_status || 'Available';
        document.getElementById('editOwner').value        = eq.owner_id || '';

        const modal = document.getElementById('editEqModal');
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');
    }

    document.getElementById('editEqForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitEditEqBtn');
        btn.disabled = true;
        btn.textContent = 'Saving...';

        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'update_equipment',
                equipment_id: document.getElementById('editEqId').value,
                equipment_name: document.getElementById('editEqName').value.trim(),
                model: document.getElementById('editEqModel').value.trim(),
                serial_number: document.getElementById('editSerial').value.trim(),
                category_id: document.getElementById('editCategory').value,
                location_id: document.getElementById('editLocation').value,
                availability_status: document.getElementById('editAvailability').value,
                owner_id: document.getElementById('editOwner').value
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Save changes';
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    const modal = document.getElementById('editEqModal');
                    modal.classList.remove('show');
                    modal.setAttribute('aria-hidden', 'true');
                    allEquipment = data.equipment || allEquipment;
                    updateStats();
                    renderEquipmentTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Update failed.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Save changes';
                showAlert('Server error while updating equipment.', 'error');
            });
    });

    function deleteEquipment(eq) {
        if (!confirm(`Delete "${eq.equipment_name}" (${eq.serial_number}) permanently?`)) return;

        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'delete_equipment',
                equipment_id: eq.equipment_id
            })
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    allEquipment = data.equipment || allEquipment;
                    updateStats();
                    renderEquipmentTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Delete failed.', 'error');
                }
            })
            .catch(() => showAlert('Server error while deleting equipment.', 'error'));
    }

    // Quick Add Category
    document.getElementById('addCategoryForm').addEventListener('submit', (e) => {
        e.preventDefault();
        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'add_category',
                category_name: document.getElementById('newCatName').value.trim(),
                description: document.getElementById('newCatDesc').value.trim()
            })
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    allCategories = data.categories || allCategories;
                    populateDropdowns();
                    document.getElementById('addCategoryForm').reset();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message, 'error');
                }
            })
            .catch(() => showAlert('Server error while adding category.', 'error'));
    });

    // Quick Add Lab Location
    document.getElementById('addLocationForm').addEventListener('submit', (e) => {
        e.preventDefault();
        fetch('equipment.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'add_location',
                location_name: document.getElementById('newLocName').value.trim(),
                room_number: document.getElementById('newRoomNum').value.trim()
            })
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;

                if (data.status === 'success') {
                    allLocations = data.locations || allLocations;
                    populateDropdowns();
                    document.getElementById('addLocationForm').reset();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message, 'error');
                }
            })
            .catch(() => showAlert('Server error while adding location.', 'error'));
    });

    loadEquipmentData();
});