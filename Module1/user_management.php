<?php
// module1/user_management.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

$pageTitle  = 'User Management';
$pageCrumb  = 'User management';
$activePage = 'users';

$isAjax = (
    $_SERVER['REQUEST_METHOD'] === 'POST' ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if ($isAjax) {
    ini_set('display_errors', '0');
    ob_start();
}

// Strict role guard: only System Administrators may access this page
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'unauthenticated',
            'redirect' => '/MyFKLabCombine/module1/login.php'
        ]);
    } else {
        header('Location: /MyFKLabCombine/module1/login.php');
    }
    exit;
}

if (($_SESSION['role_name'] ?? '') !== 'System Administrator') {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'forbidden',
            'redirect' => '/MyFKLabCombine/module1/dashboard_student.php'
        ]);
    } else {
        requireRole(['System Administrator']);
    }
    exit;
}

$adminId = (int)$_SESSION['user_id'];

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
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
            exit;
        }
        die('Database connection failed.');
    }
}

function getAllUsers(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT 
            u.user_id,
            u.name,
            u.email,
            u.phone_number,
            u.emergency_contact_name,
            u.emergency_contact_relationship,
            u.emergency_contact_phone,
            u.status,
            u.role_id,
            u.verified_by,
            u.verified_at,
            r.role_name,
            sp.matric_number,
            sp.program_id,
            sp.enrollment_status,
            ap.program_name,
            ap.study_level,
            (SELECT COUNT(*) FROM student_document sd WHERE sd.user_id = u.user_id) AS doc_count,
            (SELECT COUNT(*) FROM student_document sd WHERE sd.user_id = u.user_id AND sd.review_status = 'Approved') AS approved_doc_count
        FROM users u
        INNER JOIN role r ON u.role_id = r.role_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        LEFT JOIN academic_program ap ON sp.program_id = ap.program_id
        ORDER BY FIELD(u.status, 'Pending', 'Approved', 'Rejected'), u.user_id DESC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Handle AJAX JSON Requests
try {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        // GET: Fetch directory, roles & academic programs
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $roles       = $pdo->query("SELECT role_id, role_name FROM role ORDER BY role_id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $programs    = $pdo->query("SELECT program_id, program_name, study_level FROM academic_program ORDER BY program_id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $pendingDocs = (int)$pdo->query("SELECT COUNT(*) FROM student_document WHERE review_status = 'Pending'")->fetchColumn();

            echo json_encode([
                'status'       => 'success',
                'users'        => getAllUsers($pdo),
                'roles'        => $roles,
                'programs'     => $programs,
                'pending_docs' => $pendingDocs
            ]);
            exit;
        }

        // POST: Admin actions (verify_registration, create_staff, update_user, delete_user)
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!is_array($input)) {
                $input = $_POST;
            }

            $action = $input['action'] ?? '';

            // 1. Approve / Reject student account registration
            if ($action === 'verify_registration') {
                $targetId = (int)($input['user_id'] ?? 0);
                $decision = $input['decision'] ?? '';

                if ($targetId <= 0 || !in_array($decision, ['Approved', 'Rejected'], true)) {
                    echo json_encode(['status' => 'error', 'message' => 'Invalid registration decision request.']);
                    exit;
                }

                $updUser = $pdo->prepare("
                    UPDATE users
                    SET status = ?, verified_by = ?, verified_at = NOW()
                    WHERE user_id = ?
                ");
                $updUser->execute([$decision, $adminId, $targetId]);

                echo json_encode([
                    'status'  => 'success',
                    'message' => "Student registration status has been updated to {$decision}.",
                    'users'   => getAllUsers($pdo)
                ]);
                exit;
            }

            // 2. Create FK Staff / Admin account
            if ($action === 'create_staff') {
                $name     = trim($input['name'] ?? '');
                $email    = trim($input['email'] ?? '');
                $phone    = trim($input['phone_number'] ?? ($input['phone'] ?? ''));
                $roleId   = (int)($input['role_id'] ?? 0);
                $password = $input['password'] ?? '';

                if ($name === '' || $email === '' || $roleId <= 0 || strlen($password) < 6) {
                    echo json_encode(['status' => 'error', 'message' => 'Please complete all required fields (password min 6 chars).']);
                    exit;
                }

                $dup = $pdo->prepare("SELECT user_id FROM users WHERE email = ? LIMIT 1");
                $dup->execute([$email]);
                if ($dup->fetch()) {
                    echo json_encode(['status' => 'error', 'message' => 'An account with this email address already exists.']);
                    exit;
                }

                $hash = password_hash($password, PASSWORD_DEFAULT);
                $ins  = $pdo->prepare("
                    INSERT INTO users (role_id, name, email, password, phone_number, status, verified_by, verified_at)
                    VALUES (?, ?, ?, ?, ?, 'Approved', ?, NOW())
                ");
                $ins->execute([$roleId, $name, $email, $hash, $phone !== '' ? $phone : null, $adminId]);

                echo json_encode([
                    'status'  => 'success',
                    'message' => "Staff account for {$name} created successfully.",
                    'users'   => getAllUsers($pdo)
                ]);
                exit;
            }

            // 3. Update user details (Admin CRUD)
            if ($action === 'update_user') {
                $targetId = (int)($input['user_id'] ?? 0);
                $name     = trim($input['name'] ?? '');
                $email    = trim($input['email'] ?? '');
                $phone    = trim($input['phone_number'] ?? ($input['phone'] ?? ''));
                $roleId   = (int)($input['role_id'] ?? 0);
                $status   = $input['status'] ?? 'Approved';

                if ($targetId <= 0 || $name === '' || $email === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Name and email are required.']);
                    exit;
                }

                $dup = $pdo->prepare("SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1");
                $dup->execute([$email, $targetId]);
                if ($dup->fetch()) {
                    echo json_encode(['status' => 'error', 'message' => 'Another account already uses this email address.']);
                    exit;
                }

                $pdo->beginTransaction();
                $upd = $pdo->prepare("
                    UPDATE users
                    SET name = ?, email = ?, phone_number = ?, role_id = ?, status = ?
                    WHERE user_id = ?
                ");
                $upd->execute([$name, $email, $phone !== '' ? $phone : null, $roleId, $status, $targetId]);

                $chkStu = $pdo->prepare("SELECT user_id FROM student_profile WHERE user_id = ? LIMIT 1");
                $chkStu->execute([$targetId]);
                if ($chkStu->fetch()) {
                    $matric    = trim($input['matric_number'] ?? '');
                    $programId = !empty($input['program_id']) ? (int)$input['program_id'] : null;

                    $updStu = $pdo->prepare("
                        UPDATE student_profile
                        SET matric_number = ?, program_id = ?
                        WHERE user_id = ?
                    ");
                    $updStu->execute([$matric, $programId, $targetId]);
                }

                $pdo->commit();

                echo json_encode([
                    'status'  => 'success',
                    'message' => 'User account updated successfully.',
                    'users'   => getAllUsers($pdo)
                ]);
                exit;
            }

            // 4. Delete user account
            if ($action === 'delete_user') {
                $targetId = (int)($input['user_id'] ?? 0);
                if ($targetId <= 0 || $targetId === $adminId) {
                    echo json_encode(['status' => 'error', 'message' => 'Cannot delete your currently logged-in administrator account here.']);
                    exit;
                }

                $pdo->beginTransaction();
                try { $pdo->prepare("DELETE FROM student_document WHERE user_id = ?")->execute([$targetId]); } catch (Exception $e) {}
                try { $pdo->prepare("DELETE FROM student_profile WHERE user_id = ?")->execute([$targetId]); } catch (Exception $e) {}
                $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$targetId]);
                $pdo->commit();

                echo json_encode([
                    'status'  => 'success',
                    'message' => 'User account permanently deleted.',
                    'users'   => getAllUsers($pdo)
                ]);
                exit;
            }

            echo json_encode(['status' => 'error', 'message' => 'Invalid request action.']);
            exit;
        }
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'error',
            'message' => 'Server error: ' . $e->getMessage()
        ]);
        exit;
    }
    die('Server error: ' . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="css/user_management.css?v=6">
</head>
<body>
    <div class="app-layout">
        <!-- Centralized Role-Based Sidebar -->
        <?php include '../shared/includes/sidebar.php'; ?>

        <!-- Main Content Area -->
        <div class="main-wrapper">
            <!-- Centralized Top Header -->
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <!-- Page Header -->
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">SYSTEM ADMINISTRATION</span>
                        <h1>User management</h1>
                        <p>Approve or reject student account registrations and manage FK faculty staff accounts.</p>
                    </div>
                    <button type="button" class="btn-gold" id="openCreateStaffBtn">+ Add staff account</button>
                </div>

                <!-- Feedback Banner -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <!-- KPI Strip -->
                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total users</span>
                        <strong class="kpi-value" id="statTotalUsers">0</strong>
                        <span class="kpi-meta">Registered students &amp; staff</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Pending registrations</span>
                        <strong class="kpi-value" id="statPendingUsers">0</strong>
                        <span class="kpi-meta">Awaiting account approval</span>
                    </div>
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Approved students</span>
                        <strong class="kpi-value" id="statApprovedStudents">0</strong>
                        <span class="kpi-meta">Active student accounts</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Faculty staff</span>
                        <strong class="kpi-value" id="statStaffCount">0</strong>
                        <span class="kpi-meta">Technical &amp; admin roles</span>
                    </div>
                </section>

                <!-- Users Directory Table Card -->
                <section class="panel-card">
                    <div class="toolbar-row">
                        <div class="filter-tabs" id="statusFilterTabs">
                            <button type="button" class="filter-tab active" data-filter="All">All users</button>
                            <button type="button" class="filter-tab" data-filter="Pending">Pending</button>
                            <button type="button" class="filter-tab" data-filter="Approved">Approved</button>
                            <button type="button" class="filter-tab" data-filter="Rejected">Rejected</button>
                        </div>

                        <div class="search-controls">
                            <select id="roleFilterSelect" class="filter-select" aria-label="Filter by role">
                                <option value="All">All roles</option>
                                <option value="Student">Student</option>
                                <option value="Lab Technical Staff">Lab Technical Staff</option>
                                <option value="System Administrator">System Administrator</option>
                                <option value="Lab Administrator">Lab Administrator</option>
                            </select>
                            <input type="text" id="searchInput" class="search-input" placeholder="Search name, email, matric, or phone...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>User</th>
                                    <th>Role</th>
                                    <th>Matric / ID</th>
                                    <th>Program</th>
                                    <th>Contact</th>
                                    <th>Account status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="usersTableBody">
                                <tr><td colspan="7" class="empty-cell">Loading user records...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>

        <!-- MODAL 1: REVIEW STUDENT REGISTRATION DETAILS -->
        <div class="modal-backdrop" id="reviewModal" aria-hidden="true">
            <div class="modal-card modal-lg" role="dialog" aria-labelledby="reviewModalTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="reviewModalTitle">Student registration details</h3>
                        <p class="modal-sub" id="reviewModalSub">Inspect student profile registration information.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="reviewModal">&times;</button>
                </div>

                <div class="review-details-grid" id="reviewStudentInfo"></div>

                <div class="modal-actions space-between">
                    <a href="document_verification.php" id="viewStudentDocsLink" class="btn-secondary" style="text-decoration:none;">Inspect documents &rarr;</a>
                    <div class="action-btn-group">
                        <button type="button" class="btn-secondary" data-close-modal="reviewModal">Close</button>
                        <button type="button" class="btn-danger-outline" id="btnRejectStudent">Reject registration</button>
                        <button type="button" class="btn-teal" id="btnApproveStudent">Approve registration</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL 2: CREATE STAFF / ADMIN ACCOUNT -->
        <div class="modal-backdrop" id="createStaffModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="createStaffTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="createStaffTitle">Create FK staff account</h3>
                        <p class="modal-sub">Register a new Lab Technical Staff, Lab Administrator, or System Administrator.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="createStaffModal">&times;</button>
                </div>

                <form id="createStaffForm">
                    <div class="form-stack">
                        <div class="form-group">
                            <label for="staffName">Full name</label>
                            <input type="text" id="staffName" class="form-control" placeholder="e.g. Ts. Ahmad bin Zulkifli" required>
                        </div>
                        <div class="form-group">
                            <label for="staffEmail">UMPSA staff email</label>
                            <input type="email" id="staffEmail" class="form-control" placeholder="e.g. ahmad@umpsa.edu.my" required>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="staffPhone">Phone number</label>
                                <input type="text" id="staffPhone" class="form-control" placeholder="+60 12-345 6789">
                            </div>
                            <div class="form-group">
                                <label for="staffRoleId">Staff role</label>
                                <select id="staffRoleId" class="form-control" required></select>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="staffPassword">Temporary password</label>
                            <input type="password" id="staffPassword" class="form-control" placeholder="Minimum 6 characters" minlength="6" required>
                        </div>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" data-close-modal="createStaffModal">Cancel</button>
                        <button type="submit" class="btn-teal" id="submitCreateStaffBtn">Create account</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL 3: EDIT USER DETAILS -->
        <div class="modal-backdrop" id="editUserModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="editUserTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="editUserTitle">Edit user details</h3>
                        <p class="modal-sub">Update user account information, role, or status.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="editUserModal">&times;</button>
                </div>

                <form id="editUserForm">
                    <input type="hidden" id="editUserId">
                    <div class="form-stack">
                        <div class="form-group">
                            <label for="editName">Full name</label>
                            <input type="text" id="editName" class="form-control" required>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="editEmail">University email</label>
                                <input type="email" id="editEmail" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label for="editPhone">Phone number</label>
                                <input type="text" id="editPhone" class="form-control">
                            </div>
                        </div>
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="editRoleId">Account role</label>
                                <select id="editRoleId" class="form-control" required></select>
                            </div>
                            <div class="form-group">
                                <label for="editStatus">Account status</label>
                                <select id="editStatus" class="form-control" required>
                                    <option value="Approved">Approved</option>
                                    <option value="Pending">Pending</option>
                                    <option value="Rejected">Rejected</option>
                                </select>
                            </div>
                        </div>

                        <div id="editStudentFields" class="form-stack" style="display:none;">
                            <div class="form-group">
                                <label for="editMatric">Matric number</label>
                                <input type="text" id="editMatric" class="form-control">
                            </div>
                            <div class="form-group">
                                <label for="editProgramId">Academic program</label>
                                <select id="editProgramId" class="form-control"></select>
                            </div>
                        </div>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" data-close-modal="editUserModal">Cancel</button>
                        <button type="submit" class="btn-teal" id="submitEditUserBtn">Save changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="../shared/js/layout.js"></script>
    <script src="js/user_management.js?v=6"></script>
</body>
</html>