// module1/js/profile.js
document.addEventListener('DOMContentLoaded', () => {
    const userAvatarEl   = document.getElementById('userAvatar');
    const toggleEditBtn  = document.getElementById('toggleEditBtn');
    const cancelEditBtn  = document.getElementById('cancelEditBtn');
    const profileForm    = document.getElementById('profileForm');
    const profileActions = document.getElementById('profileFormActions');
    const editModeBadge  = document.getElementById('editModeBadge');
    const alertBanner    = document.getElementById('alertBanner');
    const passwordForm   = document.getElementById('passwordForm');
    const deleteModal    = document.getElementById('deleteModal');
    const deleteAccForm  = document.getElementById('deleteAccountForm');

    let currentProfileData = null;
    let cachedPrograms     = [];
    let isEditing          = false;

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

    function populateProfile(user, programs) {
        currentProfileData = user;
        if (Array.isArray(programs) && programs.length) {
            cachedPrograms = programs;
        }

        const isStudent = user.role_name === 'Student';
        const initials  = getInitials(user.name);

        // Topbar (rendered by shared/includes/header.php)
        const topNameEl = document.getElementById('topUserName');
        const topRoleEl = document.getElementById('topUserRole');
        if (topNameEl) topNameEl.textContent = user.name;
        if (topRoleEl) {
            topRoleEl.textContent = isStudent && user.matric_number
                ? `Student • ${user.matric_number}`
                : user.role_name;
        }
        if (userAvatarEl) userAvatarEl.textContent = initials;

        // Left Identity Summary Card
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
                window.location.href = data.redirect || '/MyFKLabCombine/module1/login.php';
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

    // Update Password Form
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
        deleteModal.classList.remove('hidden');
        deleteModal.classList.add('show');
    });

    document.getElementById('closeDeleteModalBtn').addEventListener('click', () => {
        deleteModal.classList.remove('show');
        deleteModal.classList.add('hidden');
    });

    deleteModal.addEventListener('click', (e) => {
        if (e.target === deleteModal) {
            deleteModal.classList.remove('show');
            deleteModal.classList.add('hidden');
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
                password: document.getElementById('deletePassword').value
            })
        })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'success') {
                    alert(data.message || 'Your account has been permanently deleted.');
                    window.location.href = data.redirect || '/MyFKLabCombine/module1/login.php';
                } else {
                    confirmBtn.disabled = false;
                    confirmBtn.textContent = 'Permanently delete';
                    deleteModal.classList.remove('show');
                    deleteModal.classList.add('hidden');
                    showAlert(data.message || 'Unable to delete account.', 'error');
                }
            })
            .catch(() => {
                confirmBtn.disabled = false;
                confirmBtn.textContent = 'Permanently delete';
                showAlert('Server error while deleting account.', 'error');
            });
    });
});