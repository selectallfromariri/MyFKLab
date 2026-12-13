<?php
// Module1/php/student_documents.php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../../shared/includes/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'status' => 'unauthenticated',
        'redirect' => 'login.html'
    ]);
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
        echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
        exit;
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
        echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.html']);
        exit;
    }

    if ($student['role_name'] !== 'Student') {
        echo json_encode(['status' => 'forbidden', 'redirect' => 'dashboard.html']);
        exit;
    }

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

        $projectRoot = dirname(__DIR__, 2);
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
} catch (Exception $e) {
    echo json_encode([
        'status'  => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    exit;
}