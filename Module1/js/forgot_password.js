// module1/js/forgot_password.js
document.addEventListener('DOMContentLoaded', () => {
    const roleSelect     = document.getElementById('role_group');
    const stepTag        = document.getElementById('stepTag');
    const verifyForm     = document.getElementById('verifyForm');
    const resetForm      = document.getElementById('resetForm');
    const errorAlert     = document.getElementById('errorAlert');
    const successAlert   = document.getElementById('successAlert');
    const stepSubtitle   = document.getElementById('stepSubtitle');
    const verifiedUserId = document.getElementById('verified_user_id');
    const verifyBtn      = document.getElementById('verifyBtn');
    const resetBtn       = document.getElementById('resetBtn');

    const showError = (msg) => {
        successAlert.style.display = 'none';
        errorAlert.textContent = msg;
        errorAlert.style.display = 'block';
    };

    const showSuccess = (msg) => {
        errorAlert.style.display = 'none';
        successAlert.textContent = msg;
        successAlert.style.display = 'block';
    };

    const clearAlerts = () => {
        errorAlert.style.display = 'none';
        successAlert.style.display = 'none';
    };

    // 1. Gray placeholder color for unselected role dropdown + clear alerts on change
    const updateRoleColor = () => {
        roleSelect.style.color = roleSelect.value === '' ? '#9ca3af' : '#111827';
    };
    updateRoleColor();
    roleSelect.addEventListener('change', () => {
        updateRoleColor();
        clearAlerts();
    });

    // 2. Show/Hide toggles for both new password inputs
    document.querySelectorAll('.toggle-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const targetInput = document.getElementById(btn.dataset.target);
            const isPassword = targetInput.getAttribute('type') === 'password';
            targetInput.setAttribute('type', isPassword ? 'text' : 'password');
            btn.textContent = isPassword ? 'Hide' : 'Show';
        });
    });

    // 3. Handle Step 1: Verify Account
    verifyForm.addEventListener('submit', (e) => {
        e.preventDefault();
        clearAlerts();

        const email = document.getElementById('email').value.trim();
        const role  = roleSelect.value;

        if (!email) {
            showError('Please enter your registered university email.');
            return;
        }

        if (!role) {
            showError('Please select your role.');
            return;
        }

        verifyBtn.disabled = true;
        verifyBtn.querySelector('span').textContent = 'Verifying...';

        const formData = new FormData(verifyForm);
        formData.append('action', 'verify');

        fetch('forgot_password.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                verifiedUserId.value = data.user_id;
                verifyForm.style.display = 'none';
                resetForm.style.display = 'block';
                stepTag.textContent = 'Step 2 of 2';
                stepSubtitle.textContent = `Account verified for ${data.name}. Enter your new password below.`;
                showSuccess('Account verified! Please set your new password.');
            } else {
                showError(data.message || 'Verification failed.');
                verifyBtn.disabled = false;
                verifyBtn.querySelector('span').textContent = 'Verify account';
            }
        })
        .catch(() => {
            showError('Server error occurred. Please try again.');
            verifyBtn.disabled = false;
            verifyBtn.querySelector('span').textContent = 'Verify account';
        });
    });

    // 4. Handle Step 2: Update Password
    resetForm.addEventListener('submit', (e) => {
        e.preventDefault();
        clearAlerts();

        const newPass     = document.getElementById('new_password').value;
        const confirmPass = document.getElementById('confirm_password').value;

        if (!newPass || !confirmPass) {
            showError('Please enter and confirm your new password.');
            return;
        }

        if (newPass.length < 6) {
            showError('Password must be at least 6 characters long.');
            return;
        }

        if (newPass !== confirmPass) {
            showError('Passwords do not match.');
            return;
        }

        resetBtn.disabled = true;
        resetBtn.querySelector('span').textContent = 'Updating...';

        const formData = new FormData(resetForm);
        formData.append('action', 'reset');

        fetch('forgot_password.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showSuccess(data.message);
                setTimeout(() => {
                    window.location.href = data.redirect;
                }, 1500);
            } else {
                showError(data.message || 'Could not update password.');
                resetBtn.disabled = false;
                resetBtn.querySelector('span').textContent = 'Update password';
            }
        })
        .catch(() => {
            showError('Server error occurred. Please try again.');
            resetBtn.disabled = false;
            resetBtn.querySelector('span').textContent = 'Update password';
        });
    });
});