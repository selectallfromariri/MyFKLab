// Module1/js/login.js
document.addEventListener('DOMContentLoaded', () => {
    const togglePassword = document.getElementById('togglePassword');
    const passwordInput  = document.getElementById('password');
    const emailInput     = document.getElementById('email');
    const rememberCheck  = document.getElementById('rememberMe');
    const roleGroupInput = document.getElementById('role_group');
    const roleTabs       = document.querySelectorAll('.role-tab');
    const loginForm      = document.getElementById('loginForm');
    const serverAlert    = document.getElementById('serverAlert');
    const loginBtn       = document.getElementById('loginBtn');
    const helpFab        = document.getElementById('helpFab');
    const helpTooltip    = document.getElementById('helpTooltip');

    const showError = (msg) => {
        serverAlert.textContent = msg;
        serverAlert.style.display = 'block';
    };

    const hideError = () => {
        serverAlert.style.display = 'none';
        serverAlert.textContent = '';
    };

    // Restore remembered email if saved previously
    const savedEmail = localStorage.getItem('myfklab_remember_email');
    if (savedEmail) {
        emailInput.value = savedEmail;
        rememberCheck.checked = true;
    }

    // Tab switching handler (updates hidden role_group input)
    roleTabs.forEach(tab => {
        tab.addEventListener('click', () => {
            roleTabs.forEach(t => {
                t.classList.remove('active');
                t.setAttribute('aria-selected', 'false');
            });
            tab.classList.add('active');
            tab.setAttribute('aria-selected', 'true');

            roleGroupInput.value = tab.dataset.group;
            hideError();
        });
    });

    // 1. Check if already logged in via ../php/login.php
    fetch('../php/login.php')
        .then(response => response.json())
        .then(data => {
            if (data.status === 'authenticated') {
                window.location.href = data.redirect;
            }
        })
        .catch(() => {
            showError('Unable to connect to server. Please open via http://localhost/...');
        });

    // 2. Show / Hide password toggle
    togglePassword.addEventListener('click', () => {
        const isPassword = passwordInput.getAttribute('type') === 'password';
        passwordInput.setAttribute('type', isPassword ? 'text' : 'password');
        togglePassword.textContent = isPassword ? 'Hide' : 'Show';
    });

    // 3. Floating help (?) tooltip toggle
    helpFab.addEventListener('click', (e) => {
        e.stopPropagation();
        helpTooltip.classList.toggle('show');
    });

    document.addEventListener('click', (e) => {
        if (!helpTooltip.contains(e.target) && e.target !== helpFab) {
            helpTooltip.classList.remove('show');
        }
    });

    // 4. Submit form to ../php/login.php via fetch()
    loginForm.addEventListener('submit', (e) => {
        e.preventDefault();
        hideError();

        const email    = emailInput.value.trim();
        const password = passwordInput.value;

        if (!email || !password) {
            showError('Please enter your university email and password.');
            return;
        }

        // Save or clear Remember Me email
        if (rememberCheck.checked) {
            localStorage.setItem('myfklab_remember_email', email);
        } else {
            localStorage.removeItem('myfklab_remember_email');
        }

        loginBtn.disabled = true;
        loginBtn.querySelector('span').textContent = 'Signing in...';

        const formData = new FormData(loginForm);

        fetch('../php/login.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.href = data.redirect;
            } else {
                showError(data.message || 'Login failed.');
                loginBtn.disabled = false;
                loginBtn.querySelector('span').textContent = 'Sign in';
            }
        })
        .catch(() => {
            showError('Server error. Make sure Apache and MySQL are running in XAMPP.');
            loginBtn.disabled = false;
            loginBtn.querySelector('span').textContent = 'Sign in';
        });
    });
});