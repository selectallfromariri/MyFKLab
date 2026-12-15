<?php
// Module1/student_documents.php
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

$userId = (int)$_SESSION['user_id'];

// Ensure PDO connection is available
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

function getStudentSummary(PDO $pdo, int $userId): ?array {
    $stmt = $pdo->prepare("
        SELECT u.user_id, u.name, u.email, u.status, r.role_name, sp.matric_number
        FROM users u
        INNER JOIN role r ON u.role_id = r.role_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        WHERE u.user_id = ?
        LIMIT 1
    ");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function getStudentDocs(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare("
        SELECT document_id, document_type, file_path, review_status, uploaded_at
        FROM student_document
        WHERE user_id = ?
        ORDER BY uploaded_at DESC
    ");
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        $row['original_name'] = basename($row['file_path']);
    }
    return $rows;
}

try {
    $student = getStudentSummary($pdo, $userId);
    if (!$student) {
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

    if ($student['role_name'] !== 'Student') {
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'forbidden', 'redirect' => 'dashboard.php']);
        } else {
            header('Location: dashboard.php');
        }
        exit;
    }

    // 2. Handle AJAX JSON Requests
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        // GET: Fetch student info & existing documents
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            echo json_encode([
                'status'    => 'success',
                'user'      => $student,
                'documents' => getStudentDocs($pdo, $userId)
            ]);
            exit;
        }

        // POST: Upload / Replace Student Verification Document
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $docType = trim($_POST['document_type'] ?? '');
            $allowedTypes = ['Student ID', 'Course Enrollment'];

            if (!in_array($docType, $allowedTypes, true)) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid document type specified.']);
                exit;
            }

            if (!isset($_FILES['document_file']) || $_FILES['document_file']['error'] !== UPLOAD_ERR_OK) {
                echo json_encode(['status' => 'error', 'message' => 'Please select a valid file to upload.']);
                exit;
            }

            $file     = $_FILES['document_file'];
            $maxBytes = 5 * 1024 * 1024; // 5 MB

            if ($file['size'] > $maxBytes) {
                echo json_encode(['status' => 'error', 'message' => 'File size exceeds the 5 MB limit.']);
                exit;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
            if (!in_array($ext, $allowedExts, true)) {
                echo json_encode(['status' => 'error', 'message' => 'Only PDF, JPG, and PNG files are allowed.']);
                exit;
            }

            // One level up from Module1/ -> MyFKLab/
            $projectRoot = dirname(__DIR__);
            $uploadDir   = $projectRoot . '/uploads/student_docs/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }

            $prefix   = ($docType === 'Student ID') ? 'student_id' : 'enrollment';
            $matric   = preg_replace('/[^A-Za-z0-9]/', '', $student['matric_number'] ?? ('U' . $userId));
            $fileName = "{$matric}_{$prefix}_" . time() . ".{$ext}";
            $destPath = $uploadDir . $fileName;
            $relPath  = "uploads/student_docs/" . $fileName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                echo json_encode(['status' => 'error', 'message' => 'Failed to save uploaded file on server.']);
                exit;
            }

            // Check if student already uploaded this document type -> replace old file & reset status to Pending
            $check = $pdo->prepare("SELECT document_id, file_path FROM student_document WHERE user_id = ? AND document_type = ? LIMIT 1");
            $check->execute([$userId, $docType]);
            $existing = $check->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                $oldFullPath = $projectRoot . '/' . ltrim($existing['file_path'], '/');
                if (is_file($oldFullPath)) {
                    @unlink($oldFullPath);
                }

                $upd = $pdo->prepare("
                    UPDATE student_document
                    SET file_path = ?, review_status = 'Pending', uploaded_at = NOW()
                    WHERE document_id = ?
                ");
                $upd->execute([$relPath, $existing['document_id']]);
            } else {
                $ins = $pdo->prepare("
                    INSERT INTO student_document (user_id, document_type, file_path, review_status, uploaded_at)
                    VALUES (?, ?, ?, 'Pending', NOW())
                ");
                $ins->execute([$userId, $docType, $relPath]);
            }

            echo json_encode([
                'status'    => 'success',
                'message'   => "{$docType} uploaded successfully and submitted for verification.",
                'user'      => getStudentSummary($pdo, $userId),
                'documents' => getStudentDocs($pdo, $userId)
            ]);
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
    <title>Verification Documents | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/student_documents.css?v=2">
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
                <a href="student_dashboard.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    <span>Dashboard</span>
                </a>

                <div class="nav-group-label">Verification</div>
                <a href="student_documents.php" class="nav-item active">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                    <span>Verification docs</span>
                </a>

                <div class="nav-group-label">Lab booking</div>
                <a href="../Module2/book_lab.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                        <path d="M9 22v-4h6v4"></path>
                    </svg>
                    <span>Book a lab</span>
                </a>
                <a href="../Module2/my_bookings.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    <span>My bookings</span>
                </a>

                <div class="nav-group-label">Equipment loans</div>
                <a href="../Module3/borrow_equipment.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Borrow equipment</span>
                </a>
                <a href="../Module3/my_borrowing.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    <span>My borrowing</span>
                </a>
                <a href="../Module3/borrowing_summary.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                    <span>Borrowing summary</span>
                </a>

                <div class="nav-group-label">Penalties</div>
                <a href="../ManagePenalty/penaltymy.html" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                    <span>My penalties</span>
                </a>
            </nav>
        </aside>

        <!-- Main Content Wrapper -->
        <div class="main-wrapper">
            <!-- Top Sticky Utility Header -->
            <header class="topbar">
                <span class="topbar-crumb">Verification documents</span>

                <div class="user-menu-wrapper" id="userMenuWrapper">
                    <div class="user-profile-box">
                        <div class="user-text">
                            <span class="user-name" id="topUserName"><?= htmlspecialchars($student['name'] ?? 'Loading...') ?></span>
                            <span class="user-role-sub" id="topUserRole">Student</span>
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

            <!-- Workspace Content -->
            <main class="content-area">
                <!-- Page Heading -->
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">STUDENT VERIFICATION</span>
                        <h1>Verification documents</h1>
                        <p>Upload your UMPSA Student ID card and current semester course enrollment slip for account verification.</p>
                    </div>
                    <div class="account-badge-box">
                        <span class="badge-caption">Account status</span>
                        <span class="status-pill" id="accountStatusBadge">Checking...</span>
                    </div>
                </div>

                <!-- Feedback Banner -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <!-- Guidelines Notice -->
                <div class="info-banner">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="16" x2="12" y2="12"></line>
                        <line x1="12" y1="8" x2="12.01" y2="8"></line>
                    </svg>
                    <span>Accepted formats: <strong>PDF, JPG, or PNG</strong> (maximum <strong>5 MB</strong> per file). System Administrators review uploaded documents before approving full lab booking and equipment borrowing privileges.</span>
                </div>

                <!-- 2-Column Document Upload Cards -->
                <section class="docs-grid">
                    <!-- Card 1: Student ID Card -->
                    <div class="panel-card doc-card">
                        <div class="doc-card-top">
                            <div class="doc-icon-box teal">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                                    <circle cx="8" cy="12" r="2"></circle>
                                    <line x1="13" y1="10" x2="18" y2="10"></line>
                                    <line x1="13" y1="14" x2="17" y2="14"></line>
                                </svg>
                            </div>
                            <span class="status-pill pending" id="statusStudentId">Not uploaded</span>
                        </div>

                        <h3>UMPSA Student ID card</h3>
                        <p class="doc-desc">Clear scan or photo showing your full name, matric number, and Faculty of Computing details.</p>

                        <div class="current-file-box" id="boxStudentId">
                            <span class="no-file-text">No document uploaded yet.</span>
                        </div>

                        <form class="upload-form" data-doc-type="Student ID">
                            <label class="file-drop-label">
                                <input type="file" name="document_file" accept=".pdf,.jpg,.jpeg,.png" required>
                                <span class="file-label-text">Choose PDF, JPG, or PNG file...</span>
                            </label>
                            <button type="submit" class="btn-teal">Upload Student ID</button>
                        </form>
                    </div>

                    <!-- Card 2: Course Enrollment Slip -->
                    <div class="panel-card doc-card">
                        <div class="doc-card-top">
                            <div class="doc-icon-box gold">
                                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                    <line x1="16" y1="13" x2="8" y2="13"></line>
                                    <line x1="16" y1="17" x2="8" y2="17"></line>
                                </svg>
                            </div>
                            <span class="status-pill pending" id="statusEnrollment">Not uploaded</span>
                        </div>

                        <h3>Course enrollment verification</h3>
                        <p class="doc-desc">Official semester course registration slip downloaded from UMPSA e-Comm / student portal.</p>

                        <div class="current-file-box" id="boxEnrollment">
                            <span class="no-file-text">No document uploaded yet.</span>
                        </div>

                        <form class="upload-form" data-doc-type="Course Enrollment">
                            <label class="file-drop-label">
                                <input type="file" name="document_file" accept=".pdf,.jpg,.jpeg,.png" required>
                                <span class="file-label-text">Choose PDF, JPG, or PNG file...</span>
                            </label>
                            <button type="submit" class="btn-teal">Upload Enrollment Slip</button>
                        </form>
                    </div>
                </section>

                <!-- Uploaded Documents History Table -->
                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Submitted verification records</h3>
                            <p class="panel-sub">All verification files currently linked to your student profile</p>
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Document type</th>
                                    <th>File name</th>
                                    <th>Uploaded date</th>
                                    <th>Verification status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="documentsTableBody">
                                <tr><td colspan="5" class="empty-cell">Loading verification documents...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <script src="js/student_documents.js?v=2"></script>
</body>
</html>