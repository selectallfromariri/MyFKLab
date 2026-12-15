<?php
// Module1/profile.php
session_start();
require_once '../shared/includes/db.php';

$isAjax = (
    $_SERVER['REQUEST_METHOD'] === 'POST' ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

// 1. Check Authentication
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'unauthenticated',
            'redirect' => 'login.php'
        ]);
    } else {
        header('Location: login.php');
    }
    exit;
}

$userId = (int)$_SESSION['user_id'];

// Ensure a PDO connection is available even if db.php only defines $conn (MySQLi)
if (!isset($pdo) || !($pdo instanceof PDO)) {
    $host = defined('DB_HOST') ? DB_HOST : ($servername ?? ($host ?? 'localhost'));
    $db   = defined('DB_NAME') ? DB_NAME : ($dbname ?? ($database ?? 'myfklab'));
    $user = defined('DB_USER') ? DB_USER : ($username ?? ($user ?? 'root'));
    $pass = defined('DB_PASS') ? DB_PASS : ($password ?? ($pass ?? ''));

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    } catch (Exception $e) {
        if ($isAjax) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'status'  => 'error',
                'message' => 'Database connection failed: ' . $e->getMessage()
            ]);
            exit;
        }
        die('Database connection failed.');
    }
}

function getTableColumns(PDO $pdo, string $table): array {
    try {
        $stmt = $pdo->query("DESCRIBE `$table`");
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        return [];
    }
}

function fetchFullUserProfile(PDO $pdo, int $userId): ?array {
    $userCols    = getTableColumns($pdo, 'users');
    $studentCols = getTableColumns($pdo, 'student_profile');

    $phoneExpr = in_array('phone', $userCols)
        ? 'u.phone'
        : (in_array('phone_number', $userCols) ? 'u.phone_number AS phone' : 'NULL AS phone');

    $statusExpr = in_array('status', $userCols)
        ? 'u.status'
        : (in_array('account_status', $userCols) ? 'u.account_status AS status' : "'Approved' AS status");

    $hasStudentTable = !empty($studentCols);
    $joinStudent = $hasStudentTable ? 'LEFT JOIN student_profile sp ON u.user_id = sp.user_id' : '';

    $matricExpr = ($hasStudentTable && in_array('matric_number', $studentCols)) ? 'sp.matric_number' : 'NULL AS matric_number';
    $progIdExpr = ($hasStudentTable && in_array('program_id', $studentCols)) ? 'sp.program_id' : 'NULL AS program_id';
    $yearExpr   = ($hasStudentTable && in_array('year_of_study', $studentCols)) ? 'sp.year_of_study' : '1 AS year_of_study';

    // Support emergency contact columns on either `users` or `student_profile`
    if (in_array('emergency_contact_name', $userCols)) {
        $emNameExpr = 'u.emergency_contact_name';
    } elseif ($hasStudentTable && in_array('emergency_contact_name', $studentCols)) {
        $emNameExpr = 'sp.emergency_contact_name';
    } else {
        $emNameExpr = 'NULL AS emergency_contact_name';
    }

    if (in_array('emergency_contact_relationship', $userCols)) {
        $emRelExpr = 'u.emergency_contact_relationship';
    } elseif ($hasStudentTable && in_array('emergency_contact_relationship', $studentCols)) {
        $emRelExpr = 'sp.emergency_contact_relationship';
    } else {
        $emRelExpr = 'NULL AS emergency_contact_relationship';
    }

    if (in_array('emergency_contact_phone', $userCols)) {
        $emPhoneExpr = 'u.emergency_contact_phone';
    } elseif ($hasStudentTable && in_array('emergency_contact_phone', $studentCols)) {
        $emPhoneExpr = 'sp.emergency_contact_phone';
    } else {
        $emPhoneExpr = 'NULL AS emergency_contact_phone';
    }

    $stmt = $pdo->prepare("
        SELECT 
            u.user_id,
            u.name,
            u.email,
            $phoneExpr,
            $statusExpr,
            r.role_name,
            $matricExpr,
            $progIdExpr,
            $yearExpr,
            $emNameExpr,
            $emRelExpr,
            $emPhoneExpr
        FROM users u
        INNER JOIN role r ON u.role_id = r.role_id
        $joinStudent
        WHERE u.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    return $user ?: null;
}

function fetchAcademicPrograms(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT program_id, program_code, program_name FROM academic_program ORDER BY program_code ASC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

// 2. Handle AJAX JSON Requests (GET ?ajax=1 or POST actions)
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');

    try {
        // GET: Fetch current user's profile & academic programs
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $user = fetchFullUserProfile($pdo, $userId);
            if (!$user) {
                session_destroy();
                echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.php']);
                exit;
            }

            echo json_encode([
                'status'   => 'success',
                'user'     => $user,
                'programs' => fetchAcademicPrograms($pdo)
            ]);
            exit;
        }

        // POST: Handle Update Profile, Update Password, or Delete Account
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!is_array($input)) {
                $input = $_POST;
            }

            $action = $input['action'] ?? '';

            // ---------------------------------------------------------
            // ACTION 1: UPDATE COMBINED PERSONAL & EMERGENCY DETAILS
            // ---------------------------------------------------------
            if ($action === 'update_profile') {
                $name    = trim($input['name'] ?? '');
                $phone   = trim($input['phone'] ?? '');
                $emName  = trim($input['emergency_contact_name'] ?? '');
                $emRel   = trim($input['emergency_contact_relationship'] ?? '');
                $emPhone = trim($input['emergency_contact_phone'] ?? '');

                if ($name === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Full name cannot be empty.']);
                    exit;
                }

                $phoneVal   = $phone !== '' ? $phone : null;
                $emNameVal  = $emName !== '' ? $emName : null;
                $emRelVal   = $emRel !== '' ? $emRel : null;
                $emPhoneVal = $emPhone !== '' ? $emPhone : null;

                $userCols    = getTableColumns($pdo, 'users');
                $studentCols = getTableColumns($pdo, 'student_profile');

                $pdo->beginTransaction();

                $userSet    = ['name = ?'];
                $userParams = [$name];

                if (in_array('phone', $userCols)) {
                    $userSet[]    = 'phone = ?';
                    $userParams[] = $phoneVal;
                } elseif (in_array('phone_number', $userCols)) {
                    $userSet[]    = 'phone_number = ?';
                    $userParams[] = $phoneVal;
                }

                if (in_array('emergency_contact_name', $userCols)) {
                    $userSet[]    = 'emergency_contact_name = ?';
                    $userParams[] = $emNameVal;
                }
                if (in_array('emergency_contact_relationship', $userCols)) {
                    $userSet[]    = 'emergency_contact_relationship = ?';
                    $userParams[] = $emRelVal;
                }
                if (in_array('emergency_contact_phone', $userCols)) {
                    $userSet[]    = 'emergency_contact_phone = ?';
                    $userParams[] = $emPhoneVal;
                }

                $userParams[] = $userId;
                $pdo->prepare("UPDATE users SET " . implode(', ', $userSet) . " WHERE user_id = ?")->execute($userParams);

                $_SESSION['name'] = $name;

                $currentUser = fetchFullUserProfile($pdo, $userId);
                if ($currentUser && $currentUser['role_name'] === 'Student' && !empty($studentCols)) {
                    $setParts = [];
                    $params   = [];

                    if (in_array('program_id', $studentCols)) {
                        $setParts[] = 'program_id = ?';
                        $params[]   = !empty($input['program_id']) ? (int)$input['program_id'] : null;
                    }
                    if (in_array('year_of_study', $studentCols)) {
                        $setParts[] = 'year_of_study = ?';
                        $params[]   = !empty($input['year_of_study']) ? (int)$input['year_of_study'] : 1;
                    }
                    if (in_array('emergency_contact_name', $studentCols)) {
                        $setParts[] = 'emergency_contact_name = ?';
                        $params[]   = $emNameVal;
                    }
                    if (in_array('emergency_contact_relationship', $studentCols)) {
                        $setParts[] = 'emergency_contact_relationship = ?';
                        $params[]   = $emRelVal;
                    }
                    if (in_array('emergency_contact_phone', $studentCols)) {
                        $setParts[] = 'emergency_contact_phone = ?';
                        $params[]   = $emPhoneVal;
                    }

                    if (!empty($setParts)) {
                        $params[] = $userId;
                        $sql = "UPDATE student_profile SET " . implode(', ', $setParts) . " WHERE user_id = ?";
                        $pdo->prepare($sql)->execute($params);
                    }
                }

                $pdo->commit();

                echo json_encode([
                    'status'   => 'success',
                    'message'  => 'Profile information updated successfully.',
                    'user'     => fetchFullUserProfile($pdo, $userId),
                    'programs' => fetchAcademicPrograms($pdo)
                ]);
                exit;
            }

            // ---------------------------------------------------------
            // ACTION 2: UPDATE PASSWORD
            // ---------------------------------------------------------
            if ($action === 'update_password') {
                $currentPassword = $input['current_password'] ?? '';
                $newPassword     = $input['new_password'] ?? '';
                $confirmPassword = $input['confirm_password'] ?? $newPassword;

                if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Please fill in all password fields.']);
                    exit;
                }

                $criteriaPattern = '/^(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,}$/';
                if (!preg_match($criteriaPattern, $newPassword) || !preg_match($criteriaPattern, $confirmPassword)) {
                    echo json_encode([
                        'status'  => 'error',
                        'message' => 'The password does not follow the criteria. It must be at least 8 characters long and contain at least one uppercase letter, one number, and one special character.'
                    ]);
                    exit;
                }

                if ($newPassword !== $confirmPassword) {
                    echo json_encode([
                        'status'  => 'error',
                        'message' => 'New password and confirmation password do not match.'
                    ]);
                    exit;
                }

                $userCols = getTableColumns($pdo, 'users');
                $passCol  = in_array('password_hash', $userCols) ? 'password_hash' : 'password';

                $stmt = $pdo->prepare("SELECT `$passCol` AS pwd FROM users WHERE user_id = ? LIMIT 1");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$row || !password_verify($currentPassword, $row['pwd'])) {
                    echo json_encode(['status' => 'error', 'message' => 'Current password is incorrect.']);
                    exit;
                }

                $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
                $upd = $pdo->prepare("UPDATE users SET `$passCol` = ? WHERE user_id = ?");
                $upd->execute([$newHash, $userId]);

                echo json_encode([
                    'status'  => 'success',
                    'message' => 'Password updated successfully.'
                ]);
                exit;
            }

            // ---------------------------------------------------------
            // ACTION 3: DELETE ACCOUNT
            // ---------------------------------------------------------
            if ($action === 'delete_account') {
                $password = $input['password'] ?? '';
                if ($password === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Please enter your password to confirm account deletion.']);
                    exit;
                }

                $userCols = getTableColumns($pdo, 'users');
                $passCol  = in_array('password_hash', $userCols) ? 'password_hash' : 'password';

                $stmt = $pdo->prepare("
                    SELECT u.`$passCol` AS pwd, r.role_name
                    FROM users u
                    INNER JOIN role r ON u.role_id = r.role_id
                    WHERE u.user_id = ?
                    LIMIT 1
                ");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$row || !password_verify($password, $row['pwd'])) {
                    echo json_encode(['status' => 'error', 'message' => 'Incorrect password. Account was not deleted.']);
                    exit;
                }

                // Prevent deleting the last System Administrator
                if ($row['role_name'] === 'System Administrator') {
                    $adminCount = (int)$pdo->query("
                        SELECT COUNT(*) FROM users u
                        INNER JOIN role r ON u.role_id = r.role_id
                        WHERE r.role_name = 'System Administrator'
                    ")->fetchColumn();

                    if ($adminCount <= 1) {
                        echo json_encode([
                            'status'  => 'error',
                            'message' => 'Cannot delete the only remaining System Administrator account.'
                        ]);
                        exit;
                    }
                }

                $pdo->beginTransaction();

                // Clean up child records if foreign keys do not cascade
                $optionalTables = ['student_document', 'student_profile'];
                foreach ($optionalTables as $tbl) {
                    if (!empty(getTableColumns($pdo, $tbl))) {
                        $pdo->prepare("DELETE FROM `$tbl` WHERE user_id = ?")->execute([$userId]);
                    }
                }

                $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$userId]);
                $pdo->commit();

                $_SESSION = [];
                session_destroy();

                echo json_encode([
                    'status'   => 'success',
                    'message'  => 'Your account has been permanently deleted.',
                    'redirect' => 'login.php'
                ]);
                exit;
            }

            echo json_encode(['status' => 'error', 'message' => 'Invalid action requested.']);
            exit;
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode([
            'status'  => 'error',
            'message' => 'Server error: ' . $e->getMessage()
        ]);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/profile.css?v=3">
</head>
<body>
    <div class="app-layout">
        <!-- Left Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="../shared/assets/umpsa-logo.png" alt="UMPSA Logo" class="brand-logo-img">
                <div>
                    <span class="brand-title">MyFKLab</span>
                    <span class="brand-sub">Faculty of Computing</span>
                </div>
            </div>
            <div class="brand-gold-bar"></div>

            <!-- Role-based Navigation Populated by profile.js -->
            <nav class="sidebar-nav" id="sidebarNav">
                <div class="nav-group-label">Overview</div>
                <a href="dashboard.php" class="nav-item" id="dashboardHomeLink">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    <span>Dashboard</span>
                </a>
                <div id="roleNavLinks"></div>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="main-wrapper">
            <!-- Top Sticky Utility Header -->
            <header class="topbar">
                <span class="topbar-crumb">My profile</span>

                <div class="user-menu-wrapper" id="userMenuWrapper">
                    <div class="user-profile-box">
                        <div class="user-text">
                            <span class="user-name" id="topUserName"><?= htmlspecialchars($_SESSION['name'] ?? 'Loading...') ?></span>
                            <span class="user-role-sub" id="topUserRole"><?= htmlspecialchars($_SESSION['role_name'] ?? 'Account') ?></span>
                        </div>
                        <button type="button" class="user-avatar-btn" id="userAvatar" aria-haspopup="true" aria-expanded="false" title="Account menu">FK</button>
                    </div>

                    <div class="user-dropdown" id="userDropdown" role="menu">
                        <a href="profile.php" class="dropdown-item active-item" role="menuitem">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Manage profile</span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <button type="button" id="logoutBtn" class="dropdown-item danger" role="menuitem">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                <polyline points="16 17 21 12 16 7"></polyline>
                                <line x1="21" y1="12" x2="9" y2="12"></line>
                            </svg>
                            <span>Log out</span>
                        </button>
                    </div>
                </div>
            </header>

            <!-- Profile Workspace Content -->
            <main class="content-area">
                <!-- Page Header with Gold Edit Profile Button -->
                <div class="profile-page-header">
                    <div>
                        <span class="portal-eyebrow" id="portalEyebrow">STUDENT / STAFF PORTAL</span>
                        <h1>My profile</h1>
                        <p>View and manage your personal and university information.</p>
                    </div>
                    <button type="button" class="btn-gold" id="toggleEditBtn">Edit profile</button>
                </div>

                <!-- Alert Banner for Feedback -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <!-- 2-Column Main Profile Grid -->
                <div class="profile-main-grid">
                    <!-- Left Identity Summary Card -->
                    <aside class="panel-card identity-card">
                        <div class="large-avatar" id="largeAvatar">FK</div>
                        <h2 class="identity-name" id="cardFullName">Loading...</h2>
                        <p class="identity-sub" id="cardRoleSub">Faculty of Computing</p>

                        <span class="account-status-pill" id="accountStatusPill">Active account</span>

                        <div class="identity-divider"></div>

                        <div class="identity-meta-list">
                            <div class="identity-meta-item" id="cardIdRow">
                                <div class="meta-icon">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                        <circle cx="12" cy="7" r="4"></circle>
                                    </svg>
                                </div>
                                <div>
                                    <span class="meta-label" id="cardIdLabel">Student ID</span>
                                    <strong class="meta-value" id="cardIdValue">—</strong>
                                </div>
                            </div>

                            <div class="identity-meta-item">
                                <div class="meta-icon">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="2" y="4" width="20" height="16" rx="2"></rect>
                                        <path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"></path>
                                    </svg>
                                </div>
                                <div>
                                    <span class="meta-label">University email</span>
                                    <strong class="meta-value" id="cardEmailValue">—</strong>
                                </div>
                            </div>

                            <div class="identity-meta-item">
                                <div class="meta-icon">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"></path>
                                    </svg>
                                </div>
                                <div>
                                    <span class="meta-label">Phone number</span>
                                    <strong class="meta-value" id="cardPhoneValue">—</strong>
                                </div>
                            </div>
                        </div>
                    </aside>

                    <!-- Right Stacked Forms -->
                    <div class="profile-forms-column">
                        <!-- Card 1: Personal, University & Emergency Information -->
                        <section class="panel-card">
                            <div class="panel-header">
                                <div>
                                    <h3>Personal information</h3>
                                    <p class="panel-sub">Information associated with your MyFKLab account.</p>
                                </div>
                                <span class="mode-badge" id="editModeBadge">Read-only</span>
                            </div>

                            <form id="profileForm">
                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label for="fullName">Full name</label>
                                        <input type="text" id="fullName" name="name" class="form-control" disabled required>
                                    </div>

                                    <div class="form-group" id="idFieldGroup">
                                        <label for="matricNumber" id="idFieldLabel">Student ID</label>
                                        <input type="text" id="matricNumber" class="form-control" disabled readonly>
                                    </div>

                                    <div class="form-group">
                                        <label for="email">University email</label>
                                        <input type="email" id="email" class="form-control" disabled readonly>
                                    </div>

                                    <div class="form-group">
                                        <label for="phone">Phone number</label>
                                        <input type="text" id="phone" name="phone" class="form-control" placeholder="+60 12-345 6789" disabled>
                                    </div>

                                    <div class="form-group">
                                        <label for="faculty">Faculty</label>
                                        <input type="text" id="faculty" class="form-control" value="Faculty of Computing" disabled readonly>
                                    </div>

                                    <div class="form-group" id="programFieldGroup">
                                        <label for="programId">Programme</label>
                                        <select id="programId" name="program_id" class="form-control" disabled>
                                            <option value="">Select academic programme</option>
                                        </select>
                                    </div>

                                    <div class="form-group" id="yearFieldGroup">
                                        <label for="yearOfStudy">Year of study</label>
                                        <select id="yearOfStudy" name="year_of_study" class="form-control" disabled>
                                            <option value="1">Year 1</option>
                                            <option value="2">Year 2</option>
                                            <option value="3">Year 3</option>
                                            <option value="4">Year 4</option>
                                        </select>
                                    </div>

                                    <div class="form-group">
                                        <label for="accountType">Account type</label>
                                        <input type="text" id="accountType" class="form-control" disabled readonly>
                                    </div>
                                </div>

                                <!-- Emergency Contact Sub-Section -->
                                <div id="emergencySection" class="sub-section">
                                    <h4 class="sub-section-title">Emergency contact details</h4>
                                    <div class="form-grid-3">
                                        <div class="form-group">
                                            <label for="emergencyName">Emergency contact name</label>
                                            <input type="text" id="emergencyName" name="emergency_contact_name" class="form-control" maxlength="50" placeholder="Parent / Guardian full name" disabled>
                                        </div>

                                        <div class="form-group">
                                            <label for="emergencyRelationship">Relationship</label>
                                            <select id="emergencyRelationship" name="emergency_contact_relationship" class="form-control" disabled>
                                                <option value="">Select relationship</option>
                                                <option value="Father">Father</option>
                                                <option value="Mother">Mother</option>
                                                <option value="Guardian">Guardian</option>
                                                <option value="Sibling">Sibling</option>
                                                <option value="Spouse">Spouse</option>
                                            </select>
                                        </div>

                                        <div class="form-group">
                                            <label for="emergencyPhone">Emergency contact phone</label>
                                            <input type="text" id="emergencyPhone" name="emergency_contact_phone" class="form-control" maxlength="15" placeholder="+60 19-876 5432" disabled>
                                        </div>
                                    </div>
                                </div>

                                <div class="form-actions hidden" id="profileFormActions">
                                    <button type="button" class="btn-secondary" id="cancelEditBtn">Cancel</button>
                                    <button type="submit" class="btn-teal" id="saveProfileBtn">Save changes</button>
                                </div>
                            </form>
                        </section>

                        <!-- Card 2: Security & Password -->
                        <section class="panel-card">
                            <div class="panel-header">
                                <div>
                                    <h3>Security &amp; password</h3>
                                    <p class="panel-sub">Update your password to keep your MyFKLab account secure.</p>
                                </div>
                            </div>

                            <form id="passwordForm" novalidate>
                                <div class="form-grid-3">
                                    <div class="form-group">
                                        <label for="currentPassword">Current password</label>
                                        <input type="password" id="currentPassword" name="current_password" class="form-control editable-always" placeholder="Enter current password" required>
                                    </div>

                                    <div class="form-group">
                                        <label for="newPassword">New password</label>
                                        <input type="password" id="newPassword" name="new_password" class="form-control editable-always" placeholder="Min. 8 characters" required>
                                    </div>

                                    <div class="form-group">
                                        <label for="confirmPassword">Confirm new password</label>
                                        <input type="password" id="confirmPassword" name="confirm_password" class="form-control editable-always" placeholder="Re-enter new password" required>
                                    </div>
                                </div>

                                <ul class="field-hint-list">
                                    <li>Password must be at least 8 characters long</li>
                                    <li>Contain at least one uppercase letter</li>
                                    <li>Contain at least one number</li>
                                    <li>Contain at least one special character (such as #, @, $)</li>
                                </ul>

                                <div class="form-actions">
                                    <button type="submit" class="btn-teal" id="updatePasswordBtn">Update password</button>
                                </div>
                            </form>
                        </section>

                        <!-- Card 3: Danger Zone - Delete Account -->
                        <section class="panel-card danger-zone-card">
                            <div class="danger-zone-row">
                                <div>
                                    <h3>Delete account</h3>
                                    <p class="panel-sub">Permanently remove your MyFKLab account and personal profile data. This action cannot be undone.</p>
                                </div>
                                <button type="button" class="btn-danger-outline" id="openDeleteModalBtn">Delete account</button>
                            </div>
                        </section>
                    </div>
                </div>
            </main>
        </div>

        <!-- Delete Account Confirmation Modal -->
        <div class="modal-backdrop" id="deleteModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="deleteModalTitle">
                <h3 id="deleteModalTitle">Delete your MyFKLab account?</h3>
                <p>This will permanently delete your account, student/staff profile records, and uploaded verification documents. Please enter your password to confirm.</p>

                <form id="deleteAccountForm">
                    <div class="form-group">
                        <label for="deleteConfirmPassword">Account password</label>
                        <input type="password" id="deleteConfirmPassword" class="form-control editable-always" placeholder="Enter your password" required>
                    </div>
                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" id="closeDeleteModalBtn">Cancel</button>
                        <button type="submit" class="btn-danger-solid" id="confirmDeleteBtn">Yes, delete my account</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="js/profile.js?v=3"></script>
</body>
</html>