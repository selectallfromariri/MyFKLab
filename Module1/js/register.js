// Module1/js/register.js
document.addEventListener('DOMContentLoaded', () => {
    const programSelect   = document.getElementById('program_id');
    const relationshipSel = document.getElementById('emergency_contact_relationship');
    const registerForm    = document.getElementById('registerForm');
    const errorAlert      = document.getElementById('errorAlert');
    const successAlert    = document.getElementById('successAlert');
    const registerBtn     = document.getElementById('registerBtn');

    const showError = (msg) => {
        successAlert.style.display = 'none';
        errorAlert.textContent = msg;
        errorAlert.style.display = 'block';
        errorAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    const showSuccess = (msg) => {
        errorAlert.style.display = 'none';
        successAlert.textContent = msg;
        successAlert.style.display = 'block';
        successAlert.scrollIntoView({ behavior: 'smooth', block: 'center' });
    };

    // 1. Load academic programs from ../php/register.php
    fetch('../php/register.php')
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success' && Array.isArray(data.programs)) {
                data.programs.forEach(prog => {
                    const option = document.createElement('option');
                    option.value = prog.program_id;
                    option.textContent = `${prog.study_level} - ${prog.program_name}`;
                    programSelect.appendChild(option);
                });
            }
        })
        .catch(() => {
            showError('Unable to connect to server. Make sure Apache and MySQL are running.');
        });

    // Gray placeholder color for unselected dropdowns
    [programSelect, relationshipSel].forEach(sel => {
        const updateColor = () => {
            sel.style.color = sel.value === '' ? '#9ca3af' : '#1f2937';
        };
        updateColor();
        sel.addEventListener('change', updateColor);
    });

    // 2. Show/Hide toggles for Password and Confirm Password
    document.querySelectorAll('.toggle-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const targetInput = document.getElementById(btn.dataset.target);
            const isPassword = targetInput.getAttribute('type') === 'password';
            targetInput.setAttribute('type', isPassword ? 'text' : 'password');
            btn.textContent = isPassword ? 'Hide' : 'Show';
        });
    });

    // 3. Submit student registration form
    registerForm.addEventListener('submit', (e) => {
        e.preventDefault();
        errorAlert.style.display = 'none';
        successAlert.style.display = 'none';

        const name        = document.getElementById('name').value.trim();
        const matric      = document.getElementById('matric_number').value.trim();
        const phone       = document.getElementById('phone_number').value.trim();
        const email       = document.getElementById('email').value.trim();
        const programId   = document.getElementById('program_id').value.trim();
        const password    = document.getElementById('password').value;
        const confirmPass = document.getElementById('confirm_password').value;

        // 1. Check required fields
        if (
            !name || !matric || !phone || !email ||
            !programId || !password || !confirmPass
        ) {
            showError('One or more required fields are empty. Please fill in all required fields (Full Name, Matric Number, Phone Number, Student Email, Academic Program, Password, and Confirm Password).');
            return;
        }

        // 2. Check official UMPSA student email (@adab.umpsa.edu.my)
        if (!/^[a-zA-Z0-9._%+-]+@adab\.umpsa\.edu\.my$/i.test(email)) {
            showError('Invalid student email. Only official UMPSA student email addresses ending with @adab.umpsa.edu.my are allowed to register.');
            return;
        }

        // 3. Check password length (min 8) + uppercase + number + special char
        if (!/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/.test(password)) {
            showError('Password must be at least 8 characters long and contain at least one uppercase letter, one number, and one special character (such as #, @, $).');
            return;
        }

        // 4. Check password and confirm password match
        if (password !== confirmPass) {
            showError('Password and confirm password do not match.');
            return;
        }

        registerBtn.disabled = true;
        registerBtn.querySelector('span').textContent = 'Creating account...';

        const formData = new FormData(registerForm);

        fetch('../php/register.php', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                registerForm.reset();
                [programSelect, relationshipSel].forEach(sel => {
                    sel.style.color = '#9ca3af';
                });
                showSuccess(data.message);
                setTimeout(() => {
                    window.location.href = data.redirect;
                }, 2500);
            } else {
                showError(data.message || 'Registration failed.');
                registerBtn.disabled = false;
                registerBtn.querySelector('span').textContent = 'Create account';
            }
        })
        .catch(() => {
            showError('Server error occurred. Please try again.');
            registerBtn.disabled = false;
            registerBtn.querySelector('span').textContent = 'Create account';
        });
    });
});