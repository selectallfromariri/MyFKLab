// Module1/js/user_management.js
document.addEventListener('DOMContentLoaded', () => {
    const userAvatarEl  = document.getElementById('userAvatar');
    const userDropdown  = document.getElementById('userDropdown');
    const logoutBtn     = document.getElementById('logoutBtn');
    const alertBanner   = document.getElementById('alertBanner');
    const usersTbody    = document.getElementById('usersTableBody');
    const searchInput   = document.getElementById('searchInput');
    const roleFilter    = document.getElementById('roleFilterSelect');

    let allUsers        = [];
    let allRoles        = [];
    let allPrograms     = [];
    let currentAdmin    = null;
    let statusFilter    = 'All';
    let reviewingUserId = null;

    // 1. Global Click Handler for Avatar Dropdown & Modal Close Buttons
    document.addEventListener('click', (e) => {
        const clickedAvatar = e.target.closest('#userAvatar');
        if (clickedAvatar && userDropdown) {
            e.stopPropagation();
            const isOpen = userDropdown.classList.toggle('show');
            clickedAvatar.setAttribute('aria-expanded', String(isOpen));
            return;
        }

        if (userDropdown && !userDropdown.contains(e.target)) {
            userDropdown.classList.remove('show');
            if (userAvatarEl) userAvatarEl.setAttribute('aria-expanded', 'false');
        }

        const closeTarget = e.target.closest('[data-close-modal]');
        if (closeTarget) {
            const modal = document.getElementById(closeTarget.dataset.closeModal);
            if (modal) modal.classList.remove('show');
        }

        if (e.target.classList.contains('modal-backdrop')) {
            e.target.classList.remove('show');
        }
    });

    // 2. Logout Handler
    if (logoutBtn) {
        logoutBtn.addEventListener('click', () => {
            if (!confirm('Are you sure you want to log out of MyFKLab?')) return;
            fetch('logout.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(res => res.json())
                .then(data => { window.location.href = data.redirect || 'login.php'; })
                .catch(() => { window.location.href = 'logout.php'; });
        });
    }

    function showAlert(message, type = 'success') {
        alertBanner.textContent = message;
        alertBanner.className = `alert-banner ${type}`;
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function getStatusClass(status) {
        const s = (status || '').toLowerCase();
        if (s === 'approved' || s === 'verified') return 'approved';
        if (s === 'rejected') return 'rejected';
        return 'pending';
    }

    function updateStats() {
        const total = allUsers.length;
        const pending = allUsers.filter(u => u.status === 'Pending').length;
        const approvedStudents = allUsers.filter(u => u.role_name === 'Student' && u.status === 'Approved').length;
        const staffCount = allUsers.filter(u => u.role_name !== 'Student').length;

        document.getElementById('statTotalUsers').textContent       = total;
        document.getElementById('statPendingUsers').textContent     = pending;
        document.getElementById('statApprovedStudents').textContent = approvedStudents;
        document.getElementById('statStaffCount').textContent       = staffCount;

        const badge = document.getElementById('sidebarPendingBadge');
        if (badge) {
            if (pending > 0) {
                badge.textContent = pending;
                badge.style.display = 'inline-flex';
            } else {
                badge.style.display = 'none';
            }
        }
    }

    function renderUsersTable() {
        const query = searchInput.value.trim().toLowerCase();
        const roleVal = roleFilter.value;

        const filtered = allUsers.filter(u => {
            const matchStatus = (statusFilter === 'All') || (u.status === statusFilter);
            const matchRole   = (roleVal === 'All') || (u.role_name === roleVal);
            const matchQuery  = !query ||
                (u.name || '').toLowerCase().includes(query) ||
                (u.email || '').toLowerCase().includes(query) ||
                (u.matric_number || '').toLowerCase().includes(query);
            return matchStatus && matchRole && matchQuery;
        });

        if (!filtered.length) {
            usersTbody.innerHTML = '<tr><td colspan="6" class="empty-cell">No matching user accounts found.</td></tr>';
            return;
        }

        usersTbody.innerHTML = filtered.map(u => {
            const isStudent = u.role_name === 'Student';
            const idDisplay = isStudent
                ? escapeHtml(u.matric_number || '—')
                : `STF-${String(u.user_id).padStart(4, '0')}`;

            const secondaryInfo = isStudent
                ? escapeHtml(u.program_name ? `${u.study_level} - ${u.program_name}` : 'Programme not set')
                : escapeHtml(u.phone_number || 'No phone');

            const reviewBtn = isStudent
                ? `<button type="button" class="btn-xs ${u.status === 'Pending' ? 'btn-xs-gold' : 'btn-xs-gray'}" data-action="review" data-id="${u.user_id}">
                    ${u.status === 'Pending' ? 'Review registration' : 'Registration info'}
                   </button>`
                : '';

            const deleteBtn = (currentAdmin && Number(u.user_id) === Number(currentAdmin.user_id))
                ? ''
                : `<button type="button" class="btn-xs btn-xs-red" data-action="delete" data-id="${u.user_id}">Delete</button>`;

            return `
                <tr>
                    <td>
                        <span class="user-cell-name">${escapeHtml(u.name)}</span>
                        <span class="user-cell-email">${escapeHtml(u.email)}</span>
                    </td>
                    <td>${escapeHtml(u.role_name)}</td>
                    <td>${idDisplay}</td>
                    <td>${secondaryInfo}</td>
                    <td><span class="status-pill ${getStatusClass(u.status)}">${escapeHtml(u.status)}</span></td>
                    <td>
                        <div class="table-actions">
                            ${reviewBtn}
                            <button type="button" class="btn-xs btn-xs-teal" data-action="edit" data-id="${u.user_id}">Edit</button>
                            ${deleteBtn}
                        </div>
                    </td>
                </tr>
            `;
        }).join('');
    }

    function populateDropdownOptions() {
        const staffRoleSelect = document.getElementById('staffRoleId');
        const editRoleSelect  = document.getElementById('editRoleId');
        const editProgSelect  = document.getElementById('editProgramId');

        const staffRoles = allRoles.filter(r => r.role_name !== 'Student');
        staffRoleSelect.innerHTML = staffRoles
            .map(r => `<option value="${r.role_id}">${escapeHtml(r.role_name)}</option>`)
            .join('');

        editRoleSelect.innerHTML = allRoles
            .map(r => `<option value="${r.role_id}">${escapeHtml(r.role_name)}</option>`)
            .join('');

        editProgSelect.innerHTML = '<option value="">Select programme</option>' +
            allPrograms.map(p => `<option value="${p.program_id}">${escapeHtml(p.study_level)} - ${escapeHtml(p.program_name)}</option>`).join('');
    }

    function loadUsersData() {
        fetch('user_management.php?ajax=1', {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'unauthenticated') {
                    window.location.href = data.redirect;
                    return;
                }
                if (data.status === 'forbidden') {
                    window.location.href = data.redirect || 'dashboard.php';
                    return;
                }
                if (data.status !== 'success') {
                    showAlert(data.message || 'Unable to load users.', 'error');
                    return;
                }

                currentAdmin = data.admin;
                allUsers     = data.users || [];
                allRoles     = data.roles || [];
                allPrograms  = data.programs || [];

                document.getElementById('topUserName').textContent = currentAdmin.name;
                document.getElementById('topUserRole').textContent = currentAdmin.role_name;
                userAvatarEl.textContent = getInitials(currentAdmin.name);

                const docsBadge = document.getElementById('sidebarPendingDocsBadge');
                if (docsBadge && data.pending_docs > 0) {
                    docsBadge.textContent = data.pending_docs;
                    docsBadge.style.display = 'inline-flex';
                }

                populateDropdownOptions();
                updateStats();
                renderUsersTable();
            })
            .catch(() => showAlert('Error connecting to server.', 'error'));
    }

    // Filter Tabs
    document.querySelectorAll('.filter-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            document.querySelectorAll('.filter-tab').forEach(t => t.classList.remove('active'));
            tab.classList.add('active');
            statusFilter = tab.dataset.filter;
            renderUsersTable();
        });
    });

    searchInput.addEventListener('input', renderUsersTable);
    roleFilter.addEventListener('change', renderUsersTable);

    // Table Action Delegation (Review, Edit, Delete)
    usersTbody.addEventListener('click', (e) => {
        const btn = e.target.closest('button[data-action]');
        if (!btn) return;

        const userId = Number(btn.dataset.id);
        const user   = allUsers.find(u => Number(u.user_id) === userId);
        if (!user) return;

        if (btn.dataset.action === 'review') {
            openReviewModal(user);
        } else if (btn.dataset.action === 'edit') {
            openEditModal(user);
        } else if (btn.dataset.action === 'delete') {
            handleDeleteUser(user);
        }
    });

    // Modal 1: Open Student Registration Review Modal
    function openReviewModal(user) {
        reviewingUserId = user.user_id;
        const infoEl = document.getElementById('reviewStudentInfo');

        const emergencyInfo = user.emergency_contact_name
            ? `${escapeHtml(user.emergency_contact_name)}${user.emergency_contact_relationship ? ` (${escapeHtml(user.emergency_contact_relationship)})` : ''} — ${escapeHtml(user.emergency_contact_phone || '—')}`
            : '—';

        infoEl.innerHTML = `
            <div class="review-field"><span>Full name</span><strong>${escapeHtml(user.name)}</strong></div>
            <div class="review-field"><span>Matric number</span><strong>${escapeHtml(user.matric_number || '—')}</strong></div>
            <div class="review-field"><span>University email</span><strong>${escapeHtml(user.email)}</strong></div>
            <div class="review-field"><span>Academic programme</span><strong>${escapeHtml(user.program_name ? `${user.study_level} - ${user.program_name}` : '—')}</strong></div>
            <div class="review-field"><span>Enrollment status</span><strong>${escapeHtml(user.enrollment_status || '—')}</strong></div>
            <div class="review-field"><span>Registration status</span><strong>${escapeHtml(user.status)}</strong></div>
            <div class="review-field"><span>Uploaded documents</span><strong>${Number(user.approved_doc_count || 0)} / ${Number(user.doc_count || 0)} approved</strong></div>
            <div class="review-field"><span>Emergency contact</span><strong>${emergencyInfo}</strong></div>
        `;

        const docsLink = document.getElementById('viewStudentDocsLink');
        if (docsLink) {
            docsLink.href = `document_verification.php?search=${encodeURIComponent(user.matric_number || user.name)}`;
        }

        document.getElementById('reviewModal').classList.add('show');
    }

    function submitRegistrationDecision(decision) {
        if (!reviewingUserId) return;
        fetch('user_management.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'verify_registration',
                user_id: reviewingUserId,
                decision: decision
            })
        })
            .then(res => res.json())
            .then(data => {
                document.getElementById('reviewModal').classList.remove('show');
                if (data.status === 'success') {
                    allUsers = data.users || allUsers;
                    updateStats();
                    renderUsersTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Action failed.', 'error');
                }
            })
            .catch(() => showAlert('Server error while updating student registration status.', 'error'));
    }

    document.getElementById('btnApproveStudent').addEventListener('click', () => submitRegistrationDecision('Approved'));
    document.getElementById('btnRejectStudent').addEventListener('click', () => submitRegistrationDecision('Rejected'));

    // Modal 2: Create Staff Account
    document.getElementById('openCreateStaffBtn').addEventListener('click', () => {
        document.getElementById('createStaffForm').reset();
        document.getElementById('createStaffModal').classList.add('show');
    });

    document.getElementById('createStaffForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitCreateStaffBtn');
        btn.disabled = true;
        btn.textContent = 'Creating...';

        fetch('user_management.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'create_staff',
                name: document.getElementById('staffName').value.trim(),
                email: document.getElementById('staffEmail').value.trim(),
                phone_number: document.getElementById('staffPhone').value.trim(),
                role_id: document.getElementById('staffRoleId').value,
                password: document.getElementById('staffPassword').value
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Create account';
                if (data.status === 'success') {
                    document.getElementById('createStaffModal').classList.remove('show');
                    allUsers = data.users || allUsers;
                    updateStats();
                    renderUsersTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Unable to create staff account.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Create account';
                showAlert('Server error while creating staff account.', 'error');
            });
    });

    // Modal 3: Edit User Profile (Admin CRUD)
    function openEditModal(user) {
        document.getElementById('editUserId').value = user.user_id;
        document.getElementById('editName').value   = user.name || '';
        document.getElementById('editEmail').value  = user.email || '';
        document.getElementById('editPhone').value  = user.phone_number || '';
        document.getElementById('editRoleId').value = user.role_id;
        document.getElementById('editStatus').value = user.status || 'Approved';

        const isStudent = user.role_name === 'Student';
        const stuFields = document.getElementById('editStudentFields');
        stuFields.style.display = isStudent ? 'flex' : 'none';

        if (isStudent) {
            document.getElementById('editMatric').value    = user.matric_number || '';
            const yearEl = document.getElementById('editYear');
            if (yearEl) yearEl.value = user.year_of_study || '1';
            document.getElementById('editProgramId').value = user.program_id || '';
        }

        document.getElementById('editUserModal').classList.add('show');
    }

    document.getElementById('editUserForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const btn = document.getElementById('submitEditUserBtn');
        btn.disabled = true;
        btn.textContent = 'Saving...';

        const yearEl = document.getElementById('editYear');

        fetch('user_management.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'update_user',
                user_id: document.getElementById('editUserId').value,
                name: document.getElementById('editName').value.trim(),
                email: document.getElementById('editEmail').value.trim(),
                phone_number: document.getElementById('editPhone').value.trim(),
                role_id: document.getElementById('editRoleId').value,
                status: document.getElementById('editStatus').value,
                matric_number: document.getElementById('editMatric').value.trim(),
                year_of_study: yearEl ? yearEl.value : '1',
                program_id: document.getElementById('editProgramId').value
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Save changes';
                if (data.status === 'success') {
                    document.getElementById('editUserModal').classList.remove('show');
                    allUsers = data.users || allUsers;
                    updateStats();
                    renderUsersTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Unable to update user.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Save changes';
                showAlert('Server error while updating user.', 'error');
            });
    });

    // Delete User
    function handleDeleteUser(user) {
        if (!confirm(`Permanently delete user "${user.name}" (${user.email})? This action cannot be undone.`)) {
            return;
        }

        fetch('user_management.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'delete_user',
                user_id: user.user_id
            })
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    allUsers = data.users || allUsers;
                    updateStats();
                    renderUsersTable();
                    showAlert(data.message, 'success');
                } else {
                    showAlert(data.message || 'Unable to delete user.', 'error');
                }
            })
            .catch(() => showAlert('Server error while deleting user.', 'error'));
    }

    loadUsersData();
});