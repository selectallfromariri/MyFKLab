<?php
// Module1/document_verification.php
session_start();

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

require_once '../shared/includes/db.php';

// 1. Check Authentication
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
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

function getAllStudentDocuments(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT 
            sd.document_id,
            sd.user_id,
            sd.document_type,
            sd.file_path,
            sd.review_status,
            sd.uploaded_at,
            sd.reviewed_by,
            sd.reviewed_at,
            u.name AS student_name,
            u.email AS student_email,
            u.status AS account_status,
            sp.matric_number,
            ap.program_name,
            rev.name AS reviewed_by_name
        FROM student_document sd
        INNER JOIN users u ON sd.user_id = u.user_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        LEFT JOIN academic_program ap ON sp.program_id = ap.program_id
        LEFT JOIN users rev ON sd.reviewed_by = rev.user_id
        ORDER BY FIELD(sd.review_status, 'Pending', 'Approved', 'Rejected'), sd.uploaded_at DESC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        $row['original_name'] = basename($row['file_path']);
    }
    return $rows;
}

// 2. Verify current user is System Administrator
try {
    $adminStmt = $pdo->prepare("
        SELECT u.user_id, u.name, u.email, r.role_name
        FROM users u
        INNER JOIN role r ON u.role_id = r.role_id
        WHERE u.user_id = ?
        LIMIT 1
    ");
    $adminStmt->execute([$adminId]);
    $admin = $adminStmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin) {
        session_destroy();
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.php']);
        } else {
            header('Location: login.php');
        }
        exit;
    }

    if ($admin['role_name'] !== 'System Administrator') {
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'forbidden', 'redirect' => 'dashboard.php']);
        } else {
            header('Location: dashboard.php');
        }
        exit;
    }

    // 3. Handle AJAX JSON Requests
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $pendingUsers = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE status = 'Pending'")->fetchColumn();

            echo json_encode([
                'status'        => 'success',
                'admin'         => $admin,
                'documents'     => getAllStudentDocuments($pdo),
                'pending_users' => $pendingUsers
            ]);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!is_array($input)) {
                $input = $_POST;
            }

            $action = $input['action'] ?? '';

            // Approve or Reject a single document
            if ($action === 'review_document') {
                $docId    = (int)($input['document_id'] ?? 0);
                $decision = $input['decision'] ?? '';

                if ($docId <= 0 || !in_array($decision, ['Approved', 'Rejected'], true)) {
                    echo json_encode(['status' => 'error', 'message' => 'Invalid document verification request.']);
                    exit;
                }

                $upd = $pdo->prepare("
                    UPDATE student_document
                    SET review_status = ?, reviewed_by = ?, reviewed_at = NOW()
                    WHERE document_id = ?
                ");
                $upd->execute([$decision, $adminId, $docId]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => "Document status updated to {$decision}.",
                    'documents' => getAllStudentDocuments($pdo)
                ]);
                exit;
            }

            echo json_encode(['status' => 'error', 'message' => 'Invalid request action.']);
            exit;
        }
    }
} catch (Exception $e) {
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
    <title>Document Verification | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/user_management.css?v=3">
</head>
<body>
    <div class="app-layout">
        <!-- Left Sticky Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="../shared/assets/umpsa-logo.png" alt="UMPSA Logo" class="brand-logo-img">
                <div>
                    <span class="brand-title">MyFKLab</span>
                    <span class="brand-sub">Faculty of Computing</span>
                </div>
            </div>
            <div class="brand-gold-bar"></div>

            <nav class="sidebar-nav">
                <div class="nav-group-label">Overview</div>
                <a href="dashboard.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    <span>Dashboard</span>
                </a>

                <div class="nav-group-label">Administration</div>
                <a href="user_management.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    <span>Users</span>
                    <span class="nav-badge" id="sidebarPendingUsersBadge" style="display:none;">0</span>
                </a>
                <a href="document_verification.php" class="nav-item active">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <path d="M9 15l2 2 4-4"></path>
                    </svg>
                    <span>Document verification</span>
                    <span class="nav-badge" id="sidebarPendingDocsBadge" style="display:none;">0</span>
                </a>
                <a href="equipment.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Equipment</span>
                </a>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="main-wrapper">
            <header class="topbar">
                <span class="topbar-crumb">Student document verification</span>

                <div class="user-menu-wrapper" id="userMenuWrapper">
                    <div class="user-profile-box">
                        <div class="user-text">
                            <span class="user-name" id="topUserName"><?= htmlspecialchars($admin['name'] ?? 'Loading...') ?></span>
                            <span class="user-role-sub" id="topUserRole"><?= htmlspecialchars($admin['role_name'] ?? 'System Administrator') ?></span>
                        </div>
                        <button type="button" class="user-avatar-btn" id="userAvatar" aria-haspopup="true" aria-expanded="false" title="Account menu">FK</button>
                    </div>

                    <div class="user-dropdown" id="userDropdown" role="menu">
                        <a href="profile.php" class="dropdown-item" role="menuitem">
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

            <main class="content-area">
                <!-- Page Header -->
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">STUDENT VERIFICATION</span>
                        <h1>Document verification</h1>
                        <p>Inspect uploaded UMPSA Student ID cards and Course Enrollment slips, and approve or reject each document.</p>
                    </div>
                    <a href="user_management.php" class="btn-secondary" style="text-decoration:none;">Manage registrations &rarr;</a>
                </div>

                <!-- Feedback Banner -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <!-- KPI Strip -->
                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total documents</span>
                        <strong class="kpi-value" id="statTotalDocs">0</strong>
                        <span class="kpi-meta">All uploaded verification files</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Pending review</span>
                        <strong class="kpi-value" id="statPendingDocs">0</strong>
                        <span class="kpi-meta">Awaiting document verification</span>
                    </div>
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Approved documents</span>
                        <strong class="kpi-value" id="statApprovedDocs">0</strong>
                        <span class="kpi-meta">Verified student records</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Rejected documents</span>
                        <strong class="kpi-value" id="statRejectedDocs">0</strong>
                        <span class="kpi-meta">Requires re-upload by student</span>
                    </div>
                </section>

                <!-- Documents Verification Table Card -->
                <section class="panel-card">
                    <div class="toolbar-row">
                        <div class="filter-tabs" id="statusFilterTabs">
                            <button type="button" class="filter-tab active" data-filter="All">All documents</button>
                            <button type="button" class="filter-tab" data-filter="Pending">Pending</button>
                            <button type="button" class="filter-tab" data-filter="Approved">Approved</button>
                            <button type="button" class="filter-tab" data-filter="Rejected">Rejected</button>
                        </div>

                        <div class="search-controls">
                            <select id="typeFilterSelect" class="filter-select" aria-label="Filter by document type">
                                <option value="All">All document types</option>
                                <option value="Student ID">Student ID</option>
                                <option value="Course Enrollment">Course Enrollment</option>
                            </select>
                            <input type="text" id="searchInput" class="search-input" placeholder="Search student, matric no, or file...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Matric no.</th>
                                    <th>Document type</th>
                                    <th>Uploaded file</th>
                                    <th>Account status</th>
                                    <th>Document status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="documentsTableBody">
                                <tr><td colspan="7" class="empty-cell">Loading verification documents...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>

        <!-- =========================================================
             MODAL: INSPECT & VERIFY DOCUMENT
             ========================================================= -->
        <div class="modal-backdrop" id="docReviewModal" aria-hidden="true">
            <div class="modal-card modal-lg" role="dialog" aria-labelledby="docReviewTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="docReviewTitle">Verify student document</h3>
                        <p class="modal-sub">Preview the submitted file and confirm whether it satisfies UMPSA verification requirements.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="docReviewModal">&times;</button>
                </div>

                <div class="review-details-grid" id="docReviewDetails"></div>

                <div class="modal-actions space-between">
                    <a href="#" id="modalPreviewFileLink" target="_blank" class="btn-secondary" style="text-decoration:none;">Open file in new tab</a>
                    <div class="action-btn-group">
                        <button type="button" class="btn-danger-outline" id="btnRejectDoc">Reject document</button>
                        <button type="button" class="btn-teal" id="btnApproveDoc">Approve document</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="js/document_verification.js?v=1"></script>
</body>
</html>