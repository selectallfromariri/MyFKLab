<?php
// module1/document_verification.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

$pageTitle  = 'Document Verification';
$pageCrumb  = 'Document verification';
$activePage = 'verification';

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

// 1. Check Authentication & Role (Lab Technical Staff only)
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

if (($_SESSION['role_name'] ?? '') !== 'Lab Technical Staff') {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'forbidden',
            'redirect' => '/MyFKLabCombine/module1/dashboard_student.php'
        ]);
    } else {
        requireRole(['Lab Technical Staff']);
    }
    exit;
}

$staffId = (int)$_SESSION['user_id'];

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

// 2. Handle AJAX JSON Requests
try {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            echo json_encode([
                'status'    => 'success',
                'documents' => getAllStudentDocuments($pdo)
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
                $upd->execute([$decision, $staffId, $docId]);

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
                        <span class="portal-eyebrow">STUDENT VERIFICATION</span>
                        <h1>Document verification</h1>
                        <p>Inspect uploaded UMPSA Student ID cards and Course Enrollment slips before approving equipment borrowing eligibility.</p>
                    </div>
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

        <!-- MODAL: INSPECT & VERIFY DOCUMENT -->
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

    <script src="../shared/js/layout.js"></script>
    <script src="js/document_verification.js?v=2"></script>
</body>
</html>