<?php
// Module1/forgot_password.php
require_once '../shared/includes/db.php';

// Handle POST: Account verification or password update (JSON API for forgot_password.js)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    $action = $_POST['action'] ?? '';

    // Step 1: Verify Email + Role Group exists in users table
    if ($action === 'verify') {
        $email      = trim($_POST['email'] ?? '');
        $role_group = trim($_POST['role_group'] ?? 'general');

        if (empty($email)) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Please enter your registered university email.'
            ]);
            exit();
        }

        try {
            if ($role_group === 'admin') {
                $roleFilter = "r.role_name IN ('System Administrator', 'Lab Administrator')";
            } else {
                $roleFilter = "r.role_name IN ('Student', 'Lab Technical Staff')";
            }

            $sql = "SELECT u.user_id, u.name, u.status 
                    FROM users u
                    INNER JOIN role r ON u.role_id = r.role_id
                    WHERE u.email = :email AND $roleFilter
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'No account found matching that email and role.'
                ]);
            } elseif ($user['status'] === 'Rejected') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'This account was rejected and cannot reset its password.'
                ]);
            } else {
                echo json_encode([
                    'status'  => 'success',
                    'user_id' => $user['user_id'],
                    'name'    => $user['name']
                ]);
            }
        } catch (PDOException $e) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Database error while verifying account.'
            ]);
        }
        exit();
    }

    // Step 2: Update password in users table
    if ($action === 'reset') {
        $user_id          = trim($_POST['user_id'] ?? '');
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($user_id) || empty($new_password) || empty($confirm_password)) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Please fill in both password fields.'
            ]);
            exit();
        }

        if (strlen($new_password) < 6) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Password must be at least 6 characters long.'
            ]);
            exit();
        }

        if ($new_password !== $confirm_password) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Passwords do not match. Please try again.'
            ]);
            exit();
        }

        try {
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("UPDATE users SET password = :password WHERE user_id = :user_id");
            $stmt->execute([
                ':password' => $hashedPassword,
                ':user_id'  => $user_id
            ]);

            echo json_encode([
                'status'   => 'success',
                'message'  => 'Password updated successfully! Redirecting to login...',
                'redirect' => 'login.php'
            ]);
        } catch (PDOException $e) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Failed to update password. Please try again.'
            ]);
        }
        exit();
    }

    echo json_encode([
        'status'  => 'error',
        'message' => 'Invalid request action.'
    ]);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="split-container">
        <!-- Left Branding Panel -->
        <aside class="left-panel">
            <div class="bg-circle circle-top"></div>
            <div class="bg-circle circle-bottom"></div>

            <!-- Top Brand Badge with UMPSA Logo -->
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

        <!-- Right Password Recovery Workspace -->
        <main class="right-panel">
            <div class="signin-wrapper">
                <div class="signin-header">
                    <span class="welcome-tag" id="stepTag">Account recovery</span>
                    <h2>Reset your password</h2>
                    <p id="stepSubtitle">Select your account type and enter your registered university email.</p>
                </div>

                <!-- Segmented Role Category Switcher (Visible in Step 1) -->
                <div class="role-tabs" id="roleTabs" role="tablist" aria-label="Account Type">
                    <button type="button" class="role-tab active" data-group="general" role="tab" aria-selected="true">
                        Student / Staff
                    </button>
                    <button type="button" class="role-tab" data-group="admin" role="tab" aria-selected="false">
                        Administrator
                    </button>
                </div>

                <!-- Dynamic Error / Success Alert Boxes -->
                <div class="alert-error" id="errorAlert" style="display: none;"></div>
                <div class="alert-success" id="successAlert" style="display: none;"></div>

                <!-- STEP 1: Verify Email & Role Group -->
                <form id="verifyForm" novalidate>
                    <input type="hidden" name="role_group" id="role_group" value="general">

                    <div class="form-group">
                        <label for="email">University email</label>
                        <input type="email" name="email" id="email" 
                               placeholder="name@umpsa.edu.my" required>
                    </div>

                    <button type="submit" class="btn-login" id="verifyBtn">
                        <span>Verify account</span>
                        <span class="btn-arrow">&rsaquo;</span>
                    </button>
                </form>

                <!-- STEP 2: Set New Password (Hidden until Step 1 succeeds) -->
                <form id="resetForm" style="display: none;" novalidate>
                    <input type="hidden" name="user_id" id="verified_user_id">

                    <div class="form-group">
                        <label for="new_password">New password</label>
                        <div class="password-wrapper">
                            <input type="password" name="new_password" id="new_password" 
                                   placeholder="Minimum 6 characters" required>
                            <button type="button" class="toggle-btn" data-target="new_password">Show</button>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="confirm_password">Confirm new password</label>
                        <div class="password-wrapper">
                            <input type="password" name="confirm_password" id="confirm_password" 
                                   placeholder="Re-enter new password" required>
                            <button type="button" class="toggle-btn" data-target="confirm_password">Show</button>
                        </div>
                    </div>

                    <button type="submit" class="btn-login" id="resetBtn">
                        <span>Update password</span>
                        <span class="btn-arrow">&rsaquo;</span>
                    </button>
                </form>

                <div class="register-prompt">
                    Remember your password? <a href="login.php">Back to Sign in</a>
                </div>

                <div class="support-note">
                    Need help? Contact the Faculty of Computing administrator.
                </div>
            </div>
        </main>
    </div>

    <script src="js/forgot_password.js"></script>
</body>
</html>