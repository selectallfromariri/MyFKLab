<?php
// Module1/php/profile.php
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
        echo json_encode([
            'status' => 'error',
            'message' => 'Database connection failed: ' . $e->getMessage()
        ]);
        exit;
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

try {
    // GET: Fetch current user's profile & academic programs
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $user = fetchFullUserProfile($pdo, $userId);
        if (!$user) {
            session_destroy();
            echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.html']);
            exit;
        }

        echo json_encode([
            'status' => 'success',
            'user' => $user,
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

            // Validate password criteria: min 8 chars, 1 uppercase, 1 number, 1 special character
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
                echo json_encode(['status' => 'error', 'message' => 'Incorrect password. Account deletion cancelled.']);
                exit;
            }

            if ($row['role_name'] === 'System Administrator') {
                $adminCount = (int)$pdo->query("
                    SELECT COUNT(*) FROM users u
                    INNER JOIN role r ON u.role_id = r.role_id
                    WHERE r.role_name = 'System Administrator'
                ")->fetchColumn();

                if ($adminCount <= 1) {
                    echo json_encode(['status' => 'error', 'message' => 'Cannot delete the only remaining System Administrator account.']);
                    exit;
                }
            }

            $pdo->beginTransaction();
            try { $pdo->prepare("DELETE FROM student_document WHERE user_id = ?")->execute([$userId]); } catch (Exception $e) {}
            try { $pdo->prepare("DELETE FROM student_profile WHERE user_id = ?")->execute([$userId]); } catch (Exception $e) {}
            $pdo->prepare("DELETE FROM users WHERE user_id = ?")->execute([$userId]);
            $pdo->commit();

            $_SESSION = [];
            session_destroy();

            echo json_encode([
                'status'   => 'success',
                'message'  => 'Your account has been permanently deleted.',
                'redirect' => 'login.html'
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
        'status' => 'error',
        'message' => 'Server error: ' . $e->getMessage()
    ]);
    exit;
}