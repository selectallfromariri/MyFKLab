// Module1/js/profile.js
document.addEventListener('DOMContentLoaded', () => {
    const userAvatarEl    = document.getElementById('userAvatar');
    const userDropdown    = document.getElementById('userDropdown');
    const logoutBtn       = document.getElementById('logoutBtn');
    const toggleEditBtn   = document.getElementById('toggleEditBtn');
    const cancelEditBtn   = document.getElementById('cancelEditBtn');
    const profileForm     = document.getElementById('profileForm');
    const profileActions  = document.getElementById('profileFormActions');
    const editModeBadge   = document.getElementById('editModeBadge');
    const alertBanner     = document.getElementById('alertBanner');
    const passwordForm    = document.getElementById('passwordForm');
    const deleteModal     = document.getElementById('deleteModal');
    const deleteAccForm   = document.getElementById('deleteAccountForm');

    let currentProfileData = null;
    let cachedPrograms     = [];
    let isEditing          = false;

    // 1. Global Click Handler for Top-Right Avatar Dropdown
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

    function clearAlert() {
        alertBanner.className = 'alert-banner';
        alertBanner.textContent = '';
    }

    function getInitials(fullName) {
        if (!fullName) return 'FK';
        const cleaned = fullName.replace(/\(.*?\)/g, '').trim();
        const parts = cleaned.split(/\s+/);
        if (parts.length === 1) return parts[0].substring(0, 2).toUpperCase();
        return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
    }

    function renderSidebarNav(roleName) {
        const dashLink = document.getElementById('dashboardHomeLink');
        const roleNavLinks = document.getElementById('roleNavLinks');

        if (roleName === 'Student') {
            dashLink.href = 'student_dashboard.php';
            roleNavLinks.innerHTML = `
                <div class="nav-group-label">Verification</div>
                <a href="student_documents.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    <span>Verification docs</span>
                </a>
                <div class="nav-group-label">Lab booking</div>
                <a href="../Module2/book_lab.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                        <path d="M9 22v-4h6v4"></path>
                    </svg>
                    <span>Book a lab</span>
                </a>
                <a href="../Module2/my_bookings.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    <span>My bookings</span>
                </a>
                <div class="nav-group-label">Equipment loans</div>
                <a href="../Module3/borrow_equipment.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                    </svg>
                    <span>Borrow equipment</span>
                </a>
                <a href="../Module3/my_borrowing.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    </svg>
                    <span>My borrowing</span>
                </a>
            `;
        } else {
            dashLink.href = 'dashboard.php';
            let adminHtml = '';
            if (roleName === 'System Administrator') {
                adminHtml += `
                    <a href="user_management.php" class="nav-item">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                        </svg>
                        <span>Users</span>
                    </a>
                    <a href="document_verification.php" class="nav-item">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                            <polyline points="14 2 14 8 20 8"></polyline>
                        </svg>
                        <span>Student Verification</span>
                    </a>`;
            }
            if (roleName === 'System Administrator' || roleName === 'Lab Technical Staff') {
                adminHtml += `
                    <a href="equipment.php" class="nav-item">
                        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        </svg>
                        <span>Equipment</span>
                    </a>`;
            }
            roleNavLinks.innerHTML = adminHtml ? `<div class="nav-group-label">Management</div>${adminHtml}` : '';
        }
    }

    function populateProfile(user, programs) {
        currentProfileData = user;
        if (Array.isArray(programs) && programs.length) {
            cachedPrograms = programs;
        }

        const isStudent = user.role_name === 'Student';
        const initials  = getInitials(user.name);

        renderSidebarNav(user.role_name);

        // Topbar & Left Identity Summary Card (Full Name, Student/Staff ID, Email, Phone)
        document.getElementById('topUserName').textContent = user.name;
        document.getElementById('topUserRole').textContent = isStudent && user.matric_number
            ? `Student • ${user.matric_number}`
            : user.role_name;
        userAvatarEl.textContent = initials;

        document.getElementById('portalEyebrow').textContent  = isStudent ? 'STUDENT PORTAL' : 'STAFF / ADMIN PORTAL';
        document.getElementById('largeAvatar').textContent    = initials;
        document.getElementById('cardFullName').textContent   = user.name;
        document.getElementById('cardRoleSub').textContent    = isStudent ? 'Undergraduate student' : user.role_name;
        document.getElementById('cardEmailValue').textContent = user.email || '—';
        document.getElementById('cardPhoneValue').textContent = user.phone || 'Not provided';

        const statusPill = document.getElementById('accountStatusPill');
        if (user.status === 'Approved') {
            statusPill.textContent = 'Active account';
            statusPill.className = 'account-status-pill';
        } else {
            statusPill.textContent = `${user.status} account`;
            statusPill.className = 'account-status-pill pending';
        }

        // Combined Form Fields (Personal + Emergency Contact)
        document.getElementById('fullName').value              = user.name || '';
        document.getElementById('email').value                 = user.email || '';
        document.getElementById('phone').value                 = user.phone || '';
        document.getElementById('accountType').value           = user.role_name || '';
        document.getElementById('emergencyName').value         = user.emergency_contact_name || '';
        document.getElementById('emergencyRelationship').value = user.emergency_contact_relationship || '';
        document.getElementById('emergencyPhone').value        = user.emergency_contact_phone || '';

        if (isStudent) {
            document.getElementById('cardIdLabel').textContent  = 'Student ID';
            document.getElementById('cardIdValue').textContent  = user.matric_number || '—';
            document.getElementById('idFieldLabel').textContent = 'Student ID';
            document.getElementById('matricNumber').value       = user.matric_number || '';

            document.getElementById('programFieldGroup').style.display = 'flex';
            document.getElementById('yearFieldGroup').style.display    = 'flex';
            document.getElementById('emergencySection').style.display  = 'block';

            const programSelect = document.getElementById('programId');
            programSelect.innerHTML = '<option value="">Select academic programme</option>' +
                cachedPrograms.map(p => `<option value="${p.program_id}">${p.program_code} - ${p.program_name}</option>`).join('');
            programSelect.value = user.program_id || '';

            document.getElementById('yearOfStudy').value = user.year_of_study || '1';
        } else {
            const staffCode = `STF-${String(user.user_id).padStart(4, '0')}`;
            document.getElementById('cardIdLabel').textContent  = 'Staff ID';
            document.getElementById('cardIdValue').textContent  = staffCode;
            document.getElementById('idFieldLabel').textContent = 'Staff ID';
            document.getElementById('matricNumber').value       = staffCode;

            document.getElementById('programFieldGroup').style.display = 'none';
            document.getElementById('yearFieldGroup').style.display    = 'none';
            document.getElementById('emergencySection').style.display  = 'block';
        }
    }

    function setEditMode(enable) {
        isEditing = enable;
        const editableIds = [
            'fullName', 'phone', 'programId', 'yearOfStudy',
            'emergencyName', 'emergencyRelationship', 'emergencyPhone'
        ];
        editableIds.forEach(id => {
            const el = document.getElementById(id);
            if (el) el.disabled = !enable;
        });

        profileActions.classList.toggle('hidden', !enable);
        toggleEditBtn.textContent = enable ? 'Cancel editing' : 'Edit profile';
        editModeBadge.textContent = enable ? 'Editing mode' : 'Read-only';
        editModeBadge.classList.toggle('editing', enable);
    }

    // Load Profile Data
    fetch('profile.php?ajax=1', {
        headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'unauthenticated') {
                window.location.href = data.redirect;
                return;
            }
            if (data.status !== 'success') {
                showAlert(data.message || 'Unable to load profile.', 'error');
                return;
            }
            populateProfile(data.user, data.programs || []);
        })
        .catch(() => showAlert('Error connecting to server.', 'error'));

    // Toggle Edit Mode
    toggleEditBtn.addEventListener('click', () => {
        clearAlert();
        if (isEditing && currentProfileData) {
            populateProfile(currentProfileData, cachedPrograms);
            setEditMode(false);
        } else {
            setEditMode(true);
        }
    });

    cancelEditBtn.addEventListener('click', () => {
        clearAlert();
        if (currentProfileData) {
            populateProfile(currentProfileData, cachedPrograms);
        }
        setEditMode(false);
    });

    // Save Combined Personal & Emergency Contact Changes
    profileForm.addEventListener('submit', (e) => {
        e.preventDefault();
        clearAlert();
        const saveBtn = document.getElementById('saveProfileBtn');
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';

        const payload = {
            action: 'update_profile',
            name: document.getElementById('fullName').value.trim(),
            phone: document.getElementById('phone').value.trim(),
            program_id: document.getElementById('programId').value,
            year_of_study: document.getElementById('yearOfStudy').value,
            emergency_contact_name: document.getElementById('emergencyName').value.trim(),
            emergency_contact_relationship: document.getElementById('emergencyRelationship').value,
            emergency_contact_phone: document.getElementById('emergencyPhone').value.trim()
        };

        fetch('profile.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload)
        })
            .then(res => res.json())
            .then(data => {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save changes';

                if (data.status === 'success') {
                    setEditMode(false);
                    populateProfile(data.user, data.programs || cachedPrograms);
                    showAlert(data.message || 'Profile updated successfully.', 'success');
                } else {
                    showAlert(data.message || 'Failed to update profile.', 'error');
                }
            })
            .catch(() => {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save changes';
                showAlert('Server error while saving profile.', 'error');
            });
    });

    // Update Password Form with Strict Criteria & Match Validation
    passwordForm.addEventListener('submit', (e) => {
        e.preventDefault();
        clearAlert();

        const currentPassword = document.getElementById('currentPassword').value;
        const newPassword     = document.getElementById('newPassword').value;
        const confirmPassword = document.getElementById('confirmPassword').value;

        if (!currentPassword || !newPassword || !confirmPassword) {
            showAlert('Please fill in all password fields.', 'error');
            return;
        }

        const criteriaRegex = /^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/;
        if (!criteriaRegex.test(newPassword) || !criteriaRegex.test(confirmPassword)) {
            showAlert('The password does not follow the criteria. It must be at least 8 characters long and contain at least one uppercase letter, one number, and one special character.', 'error');
            return;
        }

        if (newPassword !== confirmPassword) {
            showAlert('New password and confirmation password do not match.', 'error');
            return;
        }

        const btn = document.getElementById('updatePasswordBtn');
        btn.disabled = true;
        btn.textContent = 'Updating...';

        fetch('profile.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'update_password',
                current_password: currentPassword,
                new_password: newPassword,
                confirm_password: confirmPassword
            })
        })
            .then(res => res.json())
            .then(data => {
                btn.disabled = false;
                btn.textContent = 'Update password';

                if (data.status === 'success') {
                    passwordForm.reset();
                    showAlert(data.message || 'Password updated successfully.', 'success');
                } else {
                    showAlert(data.message || 'Unable to update password.', 'error');
                }
            })
            .catch(() => {
                btn.disabled = false;
                btn.textContent = 'Update password';
                showAlert('Server error while updating password.', 'error');
            });
    });

    // Delete Account Modal Open/Close
    document.getElementById('openDeleteModalBtn').addEventListener('click', () => {
        deleteAccForm.reset();
        deleteModal.classList.add('show');
    });

    document.getElementById('closeDeleteModalBtn').addEventListener('click', () => {
        deleteModal.classList.remove('show');
    });

    deleteModal.addEventListener('click', (e) => {
        if (e.target === deleteModal) {
            deleteModal.classList.remove('show');
        }
    });

    // Delete Account Submit
    deleteAccForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const confirmBtn = document.getElementById('confirmDeleteBtn');
        confirmBtn.disabled = true;
        confirmBtn.textContent = 'Deleting...';

        fetch('profile.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({
                action: 'delete_account',
                password: document.getElementById('deleteConfirmPassword').value
            })
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    alert(data.message || 'Your account has been permanently deleted.');
                    window.location.href = data.redirect || 'login.php';
                } else {
                    confirmBtn.disabled = false;
                    confirmBtn.textContent = 'Yes, delete my account';
                    deleteModal.classList.remove('show');
                    showAlert(data.message || 'Unable to delete account.', 'error');
                }
            })
            .catch(() => {
                confirmBtn.disabled = false;
                confirmBtn.textContent = 'Yes, delete my account';
                showAlert('Server error while deleting account.', 'error');
            });
    });
});