<?php
// Module1/php/user_management.php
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

$adminId = (int)$_SESSION['user_id'];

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

function getAllUsersWithDocs(PDO $pdo): array {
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
            ap.study_level
        FROM users u
        INNER JOIN role r ON u.role_id = r.role_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        LEFT JOIN academic_program ap ON sp.program_id = ap.program_id
        ORDER BY FIELD(u.status, 'Pending', 'Approved', 'Rejected'), u.user_id DESC
    ");
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $docStmt = $pdo->query("
        SELECT document_id, user_id, document_type, file_path, review_status, uploaded_at, reviewed_by, reviewed_at
        FROM student_document
        ORDER BY uploaded_at DESC
    ");
    $allDocs = $docStmt->fetchAll(PDO::FETCH_ASSOC);

    $docsByUser = [];
    foreach ($allDocs as $doc) {
        $uid = (int)$doc['user_id'];
        $docsByUser[$uid][] = $doc;
    }

    foreach ($users as &$u) {
        $uid = (int)$u['user_id'];
        $u['documents'] = $docsByUser[$uid] ?? [];
    }

    return $users;
}

try {
    // Verify current user is System Administrator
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
        echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.html']);
        exit;
    }

    if ($admin['role_name'] !== 'System Administrator') {
        echo json_encode(['status' => 'forbidden', 'redirect' => 'dashboard.html']);
        exit;
    }

    // GET: Fetch directory, roles & academic programs
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $roles    = $pdo->query("SELECT role_id, role_name FROM role ORDER BY role_id ASC")->fetchAll(PDO::FETCH_ASSOC);
        $programs = $pdo->query("SELECT program_id, program_name, study_level FROM academic_program ORDER BY program_id ASC")->fetchAll(PDO::FETCH_ASSOC);

        echo json_encode([
            'status'   => 'success',
            'admin'    => $admin,
            'users'    => getAllUsersWithDocs($pdo),
            'roles'    => $roles,
            'programs' => $programs
        ]);
        exit;
    }

    // POST: Admin actions (verify_student, create_staff, update_user, delete_user)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $action = $input['action'] ?? '';

        // ---------------------------------------------------------
        // 1. APPROVE / REJECT STUDENT & UPDATE DOCUMENT REVIEW STATUS
        // ---------------------------------------------------------
        if ($action === 'verify_student') {
            $targetId = (int)($input['user_id'] ?? 0);
            $decision = $input['decision'] ?? '';

            if ($targetId <= 0 || !in_array($decision, ['Approved', 'Rejected'], true)) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid verification request.']);
                exit;
            }

            $pdo->beginTransaction();

            $updUser = $pdo->prepare("
                UPDATE users
                SET status = ?, verified_by = ?, verified_at = NOW()
                WHERE user_id = ?
            ");
            $updUser->execute([$decision, $adminId, $targetId]);

            $updDocs = $pdo->prepare("
                UPDATE student_document
                SET review_status = ?, reviewed_by = ?, reviewed_at = NOW()
                WHERE user_id = ?
            ");
            $updDocs->execute([$decision, $adminId, $targetId]);

            $pdo->commit();

            echo json_encode([
                'status'  => 'success',
                'message' => "Student account and submitted documents have been marked as {$decision}.",
                'users'   => getAllUsersWithDocs($pdo)
            ]);
            exit;
        }

        // ---------------------------------------------------------
        // 2. CREATE FK STAFF / ADMIN ACCOUNT
        // ---------------------------------------------------------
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
                'users'   => getAllUsersWithDocs($pdo)
            ]);
            exit;
        }

        // ---------------------------------------------------------
        // 3. UPDATE USER DETAILS (ADMIN CRUD)
        // ---------------------------------------------------------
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

            // Update student_profile if present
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
                'users'   => getAllUsersWithDocs($pdo)
            ]);
            exit;
        }

        // ---------------------------------------------------------
        // 4. DELETE USER ACCOUNT
        // ---------------------------------------------------------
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
                'users'   => getAllUsersWithDocs($pdo)
            ]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Invalid request action.']);
        exit;
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo json_encode([
        'status'  => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    exit;
}