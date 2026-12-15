<?php
// Module1/login.php
session_start();
require_once '../shared/includes/db.php';

// Redirect immediately if user already has an active session
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_SESSION['user_id'])) {
    $redirectPage = (($_SESSION['role_name'] ?? '') === 'Student') ? 'student_dashboard.php' : 'dashboard.php';
    header("Location: {$redirectPage}");
    exit();
}

// Handle POST request: Authenticate user login by email, password & selected tab group
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');

    $email      = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';
    $role_group = trim($_POST['role_group'] ?? 'general');

    if (empty($email) || empty($password)) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Please enter your university email and password.'
        ]);
        exit();
    }

    try {
        if ($role_group === 'admin') {
            $roleFilter = "r.role_name IN ('System Administrator', 'Lab Administrator')";
        } else {
            $roleFilter = "r.role_name IN ('Student', 'Lab Technical Staff')";
        }

        $sql = "SELECT u.user_id, u.role_id, u.name, u.email, u.password, u.status, r.role_name 
                FROM users u
                INNER JOIN role r ON u.role_id = r.role_id
                WHERE u.email = :email AND $roleFilter
                LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] === 'Pending') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Your account is still pending verification by the System Administrator.'
                ]);
            } elseif ($user['status'] === 'Rejected') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Your account registration was rejected. Please contact the FK Lab Admin.'
                ]);
            } elseif ($user['status'] === 'Approved') {
                session_regenerate_id(true);

                $_SESSION['user_id']   = $user['user_id'];
                $_SESSION['name']      = $user['name'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['role_id']   = $user['role_id'];
                $_SESSION['role_name'] = $user['role_name'];

                $redirectPage = ($user['role_name'] === 'Student') ? 'student_dashboard.php' : 'dashboard.php';

                echo json_encode([
                    'status'   => 'success',
                    'redirect' => $redirectPage
                ]);
            }
        } else {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Invalid email, password, or selected role.'
            ]);
        }
    } catch (PDOException $e) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Database error occurred. Please try again.'
        ]);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="split-container">
        <!-- Left Teal Branding Panel -->
        <aside class="left-panel">
            <div class="bg-circle circle-top"></div>
            <div class="bg-circle circle-bottom"></div>

            <div class="brand-header">
                <div class="brand-badge">
                    <img src="../shared/assets/umpsa-logo.png" alt="UMPSA Logo">
                </div>
                <div class="brand-text">
                    <span class="brand-title">MyFKLab</span>
                    <span class="brand-sub">Faculty of Computing</span>
                </div>
            </div>

            <!-- Hero Copy & Feature List -->
            <div class="hero-content">
                <div class="eyebrow-tag">
                    <span class="eyebrow-line"></span>
                    <span>FACULTY FACILITIES, SIMPLIFIED</span>
                </div>

                <h1>One place for every<br>lab booking.</h1>
                <p class="hero-desc">
                    Reserve computing labs, borrow equipment and stay on top of your faculty activities with MyFKLab.
                </p>

                <ul class="feature-list">
                    <li class="feature-item">
                        <div class="feature-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </div>
                        <div>
                            <strong>Quick reservations</strong>
                            <span>Find and book available labs in minutes.</span>
                        </div>
                    </li>

                    <li class="feature-item">
                        <div class="feature-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                <line x1="12" y1="22.08" x2="12" y2="12"></line>
                            </svg>
                        </div>
                        <div>
                            <strong>Equipment tracking</strong>
                            <span>Manage loans and return dates with ease.</span>
                        </div>
                    </li>

                    <li class="feature-item">
                        <div class="feature-icon">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="20 6 9 17 4 12"></polyline>
                            </svg>
                        </div>
                        <div>
                            <strong>Clear status updates</strong>
                            <span>See approvals, reminders and penalties.</span>
                        </div>
                    </li>
                </ul>
            </div>

            <!-- Footer -->
            <div class="panel-footer">
                Universiti Malaysia Pahang Al-Sultan Abdullah
            </div>
        </aside>

        <!-- Right Sign-In Form Workspace -->
        <main class="right-panel">
            <div class="signin-wrapper">
                <div class="signin-header">
                    <span class="welcome-tag">Welcome back</span>
                    <h2>Sign in to your account</h2>
                    <p>Enter your university credentials to continue.</p>
                </div>

                <!-- Segmented Role Category Switcher -->
                <div class="role-tabs" role="tablist" aria-label="Account Type">
                    <button type="button" class="role-tab active" data-group="general" role="tab" aria-selected="true">
                        Student / Staff
                    </button>
                    <button type="button" class="role-tab" data-group="admin" role="tab" aria-selected="false">
                        Administrator
                    </button>
                </div>

                <!-- Error Alert Box -->
                <div class="alert-error" id="serverAlert" style="display: none;"></div>

                <form id="loginForm" novalidate>
                    <input type="hidden" name="role_group" id="role_group" value="general">

                    <!-- 1. University Email -->
                    <div class="form-group">
                        <label for="email">University email</label>
                        <input type="email" name="email" id="email" 
                               placeholder="name@umpsa.edu.my" required>
                    </div>

                    <!-- 2. Password -->
                    <div class="form-group">
                        <label for="password">Password</label>
                        <div class="password-wrapper">
                            <input type="password" name="password" id="password" 
                                   placeholder="Enter your password" required>
                            <button type="button" id="togglePassword" class="toggle-btn" aria-label="Show password">Show</button>
                        </div>
                    </div>

                    <!-- Utility Row: Remember Me + Forgot Password -->
                    <div class="utility-row">
                        <label class="remember-check">
                            <input type="checkbox" id="rememberMe">
                            <span>Remember me</span>
                        </label>
                        <a href="forgot_password.php" class="forgot-link">Forgot password?</a>
                    </div>

                    <!-- Gold Primary Button -->
                    <button type="submit" class="btn-login" id="loginBtn">
                        <span>Sign in</span>
                        <span class="btn-arrow">&rsaquo;</span>
                    </button>
                </form>

                <div class="register-prompt">
                    New to MyFKLab? <a href="register.php">Create an account</a>
                </div>

                <div class="support-note">
                    Need help? Contact the Faculty of Computing administrator.
                </div>
            </div>

            <!-- Floating Help Button & Verification Tooltip -->
            <div class="help-widget">
                <div class="help-tooltip" id="helpTooltip" role="tooltip">
                    <strong>Account Verification Notice</strong>
                    <p>New student accounts must be approved by the System Administrator before you can log in.</p>
                </div>
                <button type="button" class="help-fab" id="helpFab" aria-label="Account verification help">?</button>
            </div>
        </main>
    </div>

    <script src="js/login.js"></script>
</body>
</html>