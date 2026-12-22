<?php
// Module1/php/register.php
require_once '../shared/includes/db.php';

$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

// Helper to fetch academic programs
function fetchAcademicPrograms(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT program_id, program_name, study_level
        FROM academic_program
        ORDER BY study_level ASC, program_name ASC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 1. AJAX GET: Support register.js fetch('../php/register.php')
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        echo json_encode([
            'status'   => 'success',
            'programs' => fetchAcademicPrograms($pdo)
        ]);
    } catch (PDOException $e) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Failed to load academic programs.'
        ]);
    }
    exit();
}

$errorMsg   = '';
$successMsg = '';

// 2. POST: Register new student into `users` and `student_profile`
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name            = trim($_POST['name'] ?? '');
    $matric_number   = strtoupper(trim($_POST['matric_number'] ?? ''));
    $phone_number    = trim($_POST['phone_number'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $program_id      = trim($_POST['program_id'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirm_pass    = $_POST['confirm_password'] ?? '';

    // Optional emergency contact fields (store NULL if left blank)
    $ec_name         = trim($_POST['emergency_contact_name'] ?? '');
    $ec_relationship = trim($_POST['emergency_contact_relationship'] ?? '');
    $ec_phone        = trim($_POST['emergency_contact_phone'] ?? '');

    $ec_name         = ($ec_name !== '') ? $ec_name : null;
    $ec_relationship = ($ec_relationship !== '') ? $ec_relationship : null;
    $ec_phone        = ($ec_phone !== '') ? $ec_phone : null;

    if (
        empty($name) || empty($matric_number) || empty($phone_number) ||
        empty($email) || empty($program_id) || empty($password)
    ) {
        $errorMsg = 'Please fill in all required fields.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Please enter a valid email address.';
    } elseif (strlen($password) < 8) {
        $errorMsg = 'Password must be at least 8 characters long.';
    } elseif ($password !== $confirm_pass) {
        $errorMsg = 'Passwords do not match.';
    } else {
        try {
            // Check if email already exists
            $checkEmail = $pdo->prepare("SELECT user_id FROM users WHERE email = :email LIMIT 1");
            $checkEmail->execute([':email' => $email]);
            if ($checkEmail->fetch()) {
                $errorMsg = 'This email address is already registered.';
            }

            // Check if matric number already exists
            if ($errorMsg === '') {
                $checkMatric = $pdo->prepare("SELECT student_profile_id FROM student_profile WHERE matric_number = :matric LIMIT 1");
                $checkMatric->execute([':matric' => $matric_number]);
                if ($checkMatric->fetch()) {
                    $errorMsg = 'This matric number is already registered.';
                }
            }

            if ($errorMsg === '') {
                $roleStmt = $pdo->prepare("SELECT role_id FROM role WHERE role_name = 'Student' LIMIT 1");
                $roleStmt->execute();
                $studentRole   = $roleStmt->fetch();
                $studentRoleId = $studentRole ? $studentRole['role_id'] : 1;

                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

                $pdo->beginTransaction();

                $insertUser = $pdo->prepare("
                    INSERT INTO users (
                        role_id, name, email, password, phone_number,
                        emergency_contact_name, emergency_contact_relationship, emergency_contact_phone, status
                    ) VALUES (
                        :role_id, :name, :email, :password, :phone_number,
                        :ec_name, :ec_relationship, :ec_phone, 'Pending'
                    )
                ");
                $insertUser->execute([
                    ':role_id'         => $studentRoleId,
                    ':name'            => $name,
                    ':email'           => $email,
                    ':password'        => $hashedPassword,
                    ':phone_number'    => $phone_number,
                    ':ec_name'         => $ec_name,
                    ':ec_relationship' => $ec_relationship,
                    ':ec_phone'        => $ec_phone
                ]);

                $newUserId = $pdo->lastInsertId();

                $insertProfile = $pdo->prepare("
                    INSERT INTO student_profile (
                        user_id, program_id, matric_number, enrollment_status
                    ) VALUES (
                        :user_id, :program_id, :matric_number, 'Active'
                    )
                ");
                $insertProfile->execute([
                    ':user_id'       => $newUserId,
                    ':program_id'    => $program_id,
                    ':matric_number' => $matric_number
                ]);

                $pdo->commit();
                $successMsg = 'Registration submitted! Please wait for System Administrator approval before logging in.';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errorMsg = 'Registration failed due to a database error. Please check your input lengths.';
        }
    }

    // Return JSON if submitted via fetch() from register.js
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        if ($errorMsg !== '') {
            echo json_encode(['status' => 'error', 'message' => $errorMsg]);
        } else {
            echo json_encode([
                'status'   => 'success',
                'message'  => $successMsg,
                'redirect' => 'login.php'
            ]);
        }
        exit();
    }
}

// 3. Render HTML Page (Server-side pre-loaded programs)
$programs = [];
try {
    $programs = fetchAcademicPrograms($pdo);
} catch (PDOException $e) {
    $errorMsg = $errorMsg ?: 'Failed to load academic programs.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Registration | MyFKLab - UMPSA Faculty of Computing</title>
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

        <!-- Right Registration Workspace -->
        <main class="right-panel">
            <div class="signin-wrapper register-wrapper">
                <div class="signin-header">
                    <span class="welcome-tag">Student onboarding</span>
                    <h2>Create your account</h2>
                    <p>Register as a Faculty of Computing student to access lab facilities.</p>
                </div>

                <!-- Dynamic Error / Success Alert Boxes -->
                <div class="alert-error" id="errorAlert" style="display: <?= $errorMsg !== '' ? 'block' : 'none' ?>;">
                    <?= htmlspecialchars($errorMsg) ?>
                </div>
                <div class="alert-success" id="successAlert" style="display: <?= $successMsg !== '' ? 'block' : 'none' ?>;">
                    <?= htmlspecialchars($successMsg) ?>
                </div>

                <form id="registerForm" method="POST" action="register.php" novalidate>
                    <!-- Personal Details -->
                    <div class="form-group">
                        <label for="name">Full name (as per Student ID)</label>
                        <input type="text" name="name" id="name" maxlength="50"
                               value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                               placeholder="e.g., Ahmad Bin Abdullah" required>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="matric_number">Matric number</label>
                            <input type="text" name="matric_number" id="matric_number" maxlength="10"
                                   value="<?= htmlspecialchars($_POST['matric_number'] ?? '') ?>"
                                   placeholder="e.g., CB23001" required>
                        </div>

                        <div class="form-group">
                            <label for="phone_number">Phone number</label>
                            <input type="tel" name="phone_number" id="phone_number" maxlength="11"
                                   value="<?= htmlspecialchars($_POST['phone_number'] ?? '') ?>"
                                   placeholder="e.g., 0123456789" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="email">UMPSA student email</label>
                        <input type="email" name="email" id="email" maxlength="100"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                               placeholder="e.g., cb23001@adab.umpsa.edu.my" required>
                    </div>

                    <div class="form-group">
                        <label for="program_id">Academic program</label>
                        <div class="select-wrapper">
                            <select name="program_id" id="program_id" required>
                                <option value="" disabled <?= empty($_POST['program_id']) ? 'selected' : '' ?>>Choose your academic program</option>
                                <?php foreach ($programs as $prog): ?>
                                    <?php
                                        $pid   = (string)$prog['program_id'];
                                        $label = $prog['study_level'] . ' - ' . $prog['program_name'];
                                        $sel   = (isset($_POST['program_id']) && (string)$_POST['program_id'] === $pid) ? 'selected' : '';
                                    ?>
                                    <option value="<?= htmlspecialchars($pid) ?>" <?= $sel ?>>
                                        <?= htmlspecialchars($label) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Emergency Contact Details (Optional) -->
                    <div class="section-divider">Emergency Contact Information (Optional)</div>

                    <div class="form-group">
                        <label for="emergency_contact_name">Emergency contact name</label>
                        <input type="text" name="emergency_contact_name" id="emergency_contact_name" maxlength="50"
                               value="<?= htmlspecialchars($_POST['emergency_contact_name'] ?? '') ?>"
                               placeholder="Parent or guardian full name">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="emergency_contact_relationship">Relationship</label>
                            <div class="select-wrapper">
                                <select name="emergency_contact_relationship" id="emergency_contact_relationship">
                                    <?php $rel = $_POST['emergency_contact_relationship'] ?? ''; ?>
                                    <option value="" <?= $rel === '' ? 'selected' : '' ?>>Select relationship (optional)</option>
                                    <option value="Father" <?= $rel === 'Father' ? 'selected' : '' ?>>Father</option>
                                    <option value="Mother" <?= $rel === 'Mother' ? 'selected' : '' ?>>Mother</option>
                                    <option value="Guardian" <?= $rel === 'Guardian' ? 'selected' : '' ?>>Guardian</option>
                                    <option value="Sibling" <?= $rel === 'Sibling' ? 'selected' : '' ?>>Sibling</option>
                                    <option value="Spouse" <?= $rel === 'Spouse' ? 'selected' : '' ?>>Spouse</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="emergency_contact_phone">Emergency contact phone</label>
                            <input type="tel" name="emergency_contact_phone" id="emergency_contact_phone" maxlength="11"
                                   value="<?= htmlspecialchars($_POST['emergency_contact_phone'] ?? '') ?>"
                                   placeholder="e.g., 0198765432">
                        </div>
                    </div>

                    <!-- Account Security -->
                    <div class="section-divider">Account Security</div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="password">Password</label>
                            <div class="password-wrapper">
                                <input type="password" name="password" id="password" 
                                       placeholder="Min. 8 characters" required>
                                <button type="button" class="toggle-btn" data-target="password">Show</button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="confirm_password">Confirm password</label>
                            <div class="password-wrapper">
                                <input type="password" name="confirm_password" id="confirm_password" 
                                       placeholder="Re-enter password" required>
                                <button type="button" class="toggle-btn" data-target="confirm_password">Show</button>
                            </div>
                        </div>
                    </div>

                    <ul class="field-hint-list">
                        <li>Password must be at least 8 characters long</li>
                        <li>Contain at least one uppercase letter</li>
                        <li>Contain at least one number</li>
                        <li>Contain at least one special character</li>
                    </ul>

                    <button type="submit" class="btn-login" id="registerBtn">
                        <span>Create account</span>
                        <span class="btn-arrow">&rsaquo;</span>
                    </button>
                </form>

                <div class="register-prompt">
                    Already have an account? <a href="login.php">Sign in here</a>
                </div>

                <div class="verification-notice">
                    Your registration will be reviewed by the System Administrator. You can log in once your account status is approved.
                </div>
            </div>
        </main>
    </div>

    <script src="js/register.js"></script>
</body>
</html>