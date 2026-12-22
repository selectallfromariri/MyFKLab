// module1/js/user_management.js
document.addEventListener('DOMContentLoaded', () => {
    const alertBanner      = document.getElementById('alertBanner');
    const tableBody        = document.getElementById('usersTableBody');
    const statusFilterTabs = document.getElementById('statusFilterTabs');
    const roleFilterSelect = document.getElementById('roleFilterSelect');
    const searchInput      = document.getElementById('searchInput');

    const statTotalUsers       = document.getElementById('statTotalUsers');
    const statPendingUsers     = document.getElementById('statPendingUsers');
    const statApprovedStudents = document.getElementById('statApprovedStudents');
    const statStaffCount       = document.getElementById('statStaffCount');

    const sidebarPendingBadge     = document.getElementById('sidebarPendingBadge');
    const sidebarPendingDocsBadge = document.getElementById('sidebarPendingDocsBadge');

    // Modals
    const reviewModal      = document.getElementById('reviewModal');
    const createStaffModal = document.getElementById('createStaffModal');
    const editUserModal    = document.getElementById('editUserModal');

    let allUsers      = [];
    let allRoles      = [];
    let allPrograms   = [];
    let currentFilter = 'All';
    let selectedUserId = null;

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showAlert(msg, type = 'success') {
        alertBanner.textContent = msg;
        alertBanner.className = `alert-banner ${type}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
        setTimeout(() => {
            alertBanner.className = 'alert-banner';
            alertBanner.textContent = '';
        }, 4500);
    }

    function openModal(modal) {
        if (!modal) return;
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeModal(modal) {
        if (!modal) return;
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
    }

    // Close modal buttons & backdrop clicks
    document.querySelectorAll('[data-close-modal]').forEach(btn => {
        btn.addEventListener('click', () => {
            const target = document.getElementById(btn.dataset.closeModal);
            closeModal(target);
        });
    });

    [reviewModal, createStaffModal, editUserModal].forEach(modal => {
        if (!modal) return;
        modal.addEventListener('click', (e) => {
            if (e.target === modal) closeModal(modal);
        });
    });

    function updateKPIsAndBadges(pendingDocs = null) {
        const total = allUsers.length;
        const pending = allUsers.filter(u => u.status === 'Pending').length;
        const approvedStudents = allUsers.filter(u => u.role_name === 'Student' && u.status === 'Approved').length;
        const staffCount = allUsers.filter(u => u.role_name !== 'Student').length;

        statTotalUsers.textContent       = total;
        statPendingUsers.textContent     = pending;
        statApprovedStudents.textContent = approvedStudents;
        statStaffCount.textContent       = staffCount;

        if (sidebarPendingBadge) {
            sidebarPendingBadge.textContent = pending;
            sidebarPendingBadge.style.display = pending > 0 ? 'inline-flex' : 'none';
        }
        if (pendingDocs !== null && sidebarPendingDocsBadge) {
            sidebarPendingDocsBadge.textContent = pendingDocs;
            sidebarPendingDocsBadge.style.display = pendingDocs > 0 ? 'inline-flex' : 'none';
        }
    }

    function populateDropdowns() {
        const staffRoleSelect = document.getElementById('staffRoleId');
        const editRoleSelect  = document.getElementById('editRoleId');
        const editProgramSelect = document.getElementById('editProgramId');

        const staffRoles = allRoles.filter(r => r.role_name !== 'Student');
        staffRoleSelect.innerHTML = staffRoles
            .map(r => `<option value="${r.role_id}">${esc(r.role_name)}</option>`)
            .join('');

        editRoleSelect.innerHTML = allRoles
            .map(r => `<option value="${r.role_id}">${esc(r.role_name)}</option>`)
            .join('');

        editProgramSelect.innerHTML = '<option value="">None / Not assigned</option>' +
            allPrograms
                .map(p => `<option value="${p.program_id}">${esc(p.program_name)} (${esc(p.study_level)})</option>`)
                .join('');
    }

    function statusBadge(status) {
        const map = {
            Approved: 'approved',
            Pending:  'pending',
            Rejected: 'rejected'
        };
        const cls = map[status] || 'pending';
        return `<span class="status-pill ${cls}">${esc(status)}</span>`;
    }

    function renderTable() {
        const roleVal = roleFilterSelect.value;
        const q = searchInput.value.trim().toLowerCase();

        const filtered = allUsers.filter(u => {
            if (currentFilter !== 'All' && u.status !== currentFilter) return false;
            if (roleVal !== 'All' && u.role_name !== roleVal) return false;
            if (q) {
                const hay = [
                    u.name, u.email, u.matric_number, u.phone_number, u.program_name, u.role_name
                ].join(' ').toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        if (filtered.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="7" class="empty-cell">No matching user records found.</td></tr>';
            return;
        }

        tableBody.innerHTML = filtered.map(u => {
            const idCode = u.role_name === 'Student'
                ? (u.matric_number || '—')
                : `STF-${String(u.user_id).padStart(4, '0')}`;

            const programText = u.role_name === 'Student'
                ? (u.program_name ? `${esc(u.program_name)}` : '—')
                : 'Faculty of Computing';

            const reviewBtn = u.role_name === 'Student'
                ? `<button type="button" class="btn-sm btn-teal-soft" data-action="review" data-id="${u.user_id}">Review</button>`
                : '';

            return `
                <tr>
                    <td>
                        <strong class="user-cell-name">${esc(u.name)}</strong>
                        <span class="user-cell-email">${esc(u.email)}</span>
                    </td>
                    <td>${esc(u.role_name)}</td>
                    <td><strong>${esc(idCode)}</strong></td>
                    <td>${programText}</td>
                    <td>${esc(u.phone_number || '—')}</td>
                    <td>${statusBadge(u.status)}</td>
                    <td>
                        <div class="action-btn-group">
                            ${reviewBtn}
                            <button type="button" class="btn-sm btn-secondary-soft" data-action="edit" data-id="${u.user_id}">Edit</button>
                            <button type="button" class="btn-sm btn-danger-soft" data-action="delete" data-id="${u.user_id}">Delete</button>
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function loadUsers() {
        fetch('user_management.php?ajax=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                if (window.MyFKLabLayout && window.MyFKLabLayout.handleAuthRedirect(data)) return;
                if (data.status !== 'success') {
                    showAlert(data.message || 'Unable to load users.', 'error');
                    return;
                }
                allUsers    = data.users || [];
                allRoles    = data.roles || [];
                allPrograms = data.programs || [];
                populateDropdowns();
                updateKPIsAndBadges(data.pending_docs ?? 0);
                renderTable();
            })
            .catch(() => {
                tableBody.innerHTML = '<tr><td colspan="7" class="empty-cell">Error loading user directory.</td></tr>';
            });
    }

    // Filters & search
    statusFilterTabs.addEventListener('click', (e) => {
        const tab = e.target.closest('.filter-tab');
        if (!tab) return;
        statusFilterTabs.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        currentFilter = tab.dataset.filter;
        renderTable();
    });

    roleFilterSelect.addEventListener('change', renderTable);
    searchInput.addEventListener('input', renderTable);

    // Table action delegation
    tableBody.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;

        const action = btn.dataset.action;
        const id     = parseInt(btn.dataset.id, 10);
        const user   = allUsers.find(u => Number(u.user_id) === id);
        if (!user) return;

        if (action === 'review') {
            selectedUserId = id;
            const infoGrid = document.getElementById('reviewStudentInfo');
            infoGrid.innerHTML = `
                <div class="detail-item"><span>Full name</span><strong>${esc(user.name)}</strong></div>
                <div class="detail-item"><span>Matric number</span><strong>${esc(user.matric_number || '—')}</strong></div>
                <div class="detail-item"><span>Email</span><strong>${esc(user.email)}</strong></div>
                <div class="detail-item"><span>Phone</span><strong>${esc(user.phone_number || 'Not provided')}</strong></div>
                <div class="detail-item"><span>Program</span><strong>${esc(user.program_name || '—')}</strong></div>
                <div class="detail-item"><span>Study level</span><strong>${esc(user.study_level || '—')}</strong></div>
                <div class="detail-item"><span>Emergency contact</span><strong>${esc(user.emergency_contact_name || '—')}</strong></div>
                <div class="detail-item"><span>Relationship / Phone</span><strong>${esc(user.emergency_contact_relationship || '—')} ${user.emergency_contact_phone ? '· ' + esc(user.emergency_contact_phone) : ''}</strong></div>
                <div class="detail-item"><span>Documents uploaded</span><strong>${user.approved_doc_count || 0} / ${user.doc_count || 0} approved</strong></div>
                <div class="detail-item"><span>Account status</span>${statusBadge(user.status)}</div>
            `;
            openModal(reviewModal);
        }

        if (action === 'edit') {
            document.getElementById('editUserId').value = user.user_id;
            document.getElementById('editName').value   = user.name || '';
            document.getElementById('editEmail').value  = user.email || '';
            document.getElementById('editPhone').value  = user.phone_number || '';
            document.getElementById('editRoleId').value = user.role_id || '';
            document.getElementById('editStatus').value = user.status || 'Approved';

            const studentFields = document.getElementById('editStudentFields');
            if (user.role_name === 'Student') {
                studentFields.style.display = 'flex';
                document.getElementById('editMatric').value    = user.matric_number || '';
                document.getElementById('editProgramId').value = user.program_id || '';
            } else {
                studentFields.style.display = 'none';
            }
            openModal(editUserModal);
        }

        if (action === 'delete') {
            if (!confirm(`Permanently delete ${user.name}? This action cannot be undone.`)) return;
            fetch('user_management.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ action: 'delete_user', user_id: id })
            })
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'success') {
                        allUsers = data.users || allUsers;
                        updateKPIsAndBadges();
                        renderTable();
                        showAlert(data.message, 'success');
                    } else {
                        showAlert(data.message || 'Unable to delete user.', 'error');
                    }
                })
                .catch(() => showAlert('Server error while deleting user.', 'error'));
        }
    });

    // Approve / Reject student from Review modal
    function submitDecision(decision) {
        if (!selectedUserId) return;
        fetch('user_management.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({ action: 'verify_registration', user_id: selectedUserId, decision })
        })
            .then(res => res.json())
            .then(data => {
                closeModal(reviewModal);
                if (data.status === 'success') {
                    allUsers = data.users || allUsers;
                    updateKPIsAndBadges();
                    renderTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Action failed.', 'error');
                }
            })
            .catch(() => showAlert('Server error while updating status.', 'error'));
    }

    document.getElementById('btnApproveStudent').addEventListener('click', () => submitDecision('Approved'));
    document.getElementById('btnRejectStudent').addEventListener('click', () => submitDecision('Rejected'));

    // Open Create Staff Modal
    document.getElementById('openCreateStaffBtn').addEventListener('click', () => {
        document.getElementById('createStaffForm').reset();
        openModal(createStaffModal);
    });

    // Submit Create Staff Form
    document.getElementById('createStaffForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitCreateStaffBtn');
        btn.disabled = true;
        btn.textContent = 'Creating...';

        fetch('user_management.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({
                action: 'create_staff',
                name: document.getElementById('staffName').value.trim(),
                email: document.getElementById('staffEmail').value.trim(),
                phone_number: document.getElementById('staffPhone').value.trim(),
                role_id: parseInt(document.getElementById('staffRoleId').value, 10),
                password: document.getElementById('staffPassword').value
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Create account';
                if (data.status === 'success') {
                    closeModal(createStaffModal);
                    allUsers = data.users || allUsers;
                    updateKPIsAndBadges();
                    renderTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Failed to create staff account.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Create account';
                showAlert('Server error while creating account.', 'error');
            });
    });

    // Submit Edit User Form
    document.getElementById('editUserForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitEditUserBtn');
        btn.disabled = true;
        btn.textContent = 'Saving...';

        fetch('user_management.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: JSON.stringify({
                action: 'update_user',
                user_id: parseInt(document.getElementById('editUserId').value, 10),
                name: document.getElementById('editName').value.trim(),
                email: document.getElementById('editEmail').value.trim(),
                phone_number: document.getElementById('editPhone').value.trim(),
                role_id: parseInt(document.getElementById('editRoleId').value, 10),
                status: document.getElementById('editStatus').value,
                matric_number: document.getElementById('editMatric').value.trim(),
                program_id: document.getElementById('editProgramId').value
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Save changes';
                if (data.status === 'success') {
                    closeModal(editUserModal);
                    allUsers = data.users || allUsers;
                    updateKPIsAndBadges();
                    renderTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Failed to update user.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Save changes';
                showAlert('Server error while updating user.', 'error');
            });
    });

    loadUsers();
});