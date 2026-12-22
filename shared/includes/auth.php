<?php
// shared/includes/auth.php
// Session authentication, role helpers, and enforcement sync for MyFKLab

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Relative path from any module subfolder (module1/, module2/, module3/, module4/)
define('LOGIN_REDIRECT_URL', '../module1/login.php');

function jsonResponse(array $payload, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function getAuthenticatedUser(): ?array {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    return [
        'user_id'   => (int)$_SESSION['user_id'],
        'name'      => $_SESSION['name'] ?? 'User',
        'email'     => $_SESSION['email'] ?? '',
        'role_id'   => (int)($_SESSION['role_id'] ?? 0),
        'role_name' => $_SESSION['role_name'] ?? 'Student',
    ];
}

function isStaffOrAdmin(string $roleName): bool {
    return in_array($roleName, [
        'Lab Technical Staff',
        'Lab Administrator',
        'System Administrator',
    ], true);
}

/**
 * Page-level auth check (redirects to login.php if not signed in)
 */
function requireAuth(): array {
    $user = getAuthenticatedUser();
    if (!$user) {
        header('Location: ' . LOGIN_REDIRECT_URL);
        exit;
    }
    return $user;
}

/**
 * Page-level role check (redirects unauthorized users to their dashboard)
 */
function requireRole(array $allowedRoles): array {
    $user = requireAuth();
    if (!in_array($user['role_name'], $allowedRoles, true)) {
        $fallback = ($user['role_name'] === 'Student')
            ? '../module1/student_dashboard.php'
            : '../module1/dashboard.php';
        header('Location: ' . $fallback);
        exit;
    }
    return $user;
}

function requireAuthJson(): array {
    $user = getAuthenticatedUser();
    if (!$user) {
        jsonResponse([
            'status'   => 'unauthenticated',
            'message'  => 'Please log in to continue.',
            'redirect' => LOGIN_REDIRECT_URL,
        ], 401);
    }
    return $user;
}

function requireStaffOrAdminJson(): array {
    $user = requireAuthJson();
    if (!isStaffOrAdmin($user['role_name'])) {
        jsonResponse([
            'status'   => 'forbidden',
            'message'  => 'Access denied. Students can only access My Penalties.',
            'redirect' => '../module4/penaltymy.php',
        ], 403);
    }
    return $user;
}

function enrichUserMatric(PDO $pdo, array $user): array {
    $stmt = $pdo->prepare('SELECT matric_number FROM student_profile WHERE user_id = :uid LIMIT 1');
    $stmt->execute([':uid' => $user['user_id']]);
    $user['matric_number'] = $stmt->fetchColumn() ?: null;
    return $user;
}

/**
 * Recalculates a student's total demerit points from `penalty` + `violation`
 * and updates `student_enforcement` to match the active rule in `enforcement`.
 */
function syncStudentEnforcement(PDO $pdo, int $studentId): void {
    $ptsStmt = $pdo->prepare("
        SELECT COALESCE(SUM(v.demerit_points), 0) AS total_points
        FROM penalty p
        INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
        WHERE p.student_id = :sid
    ");
    $ptsStmt->execute([':sid' => $studentId]);
    $totalPoints = (int)$ptsStmt->fetchColumn();

    if ($totalPoints <= 0) {
        $clearStmt = $pdo->prepare('UPDATE student_enforcement SET status = 0 WHERE student_id = :sid AND status = 1');
        $clearStmt->execute([':sid' => $studentId]);
        return;
    }

    $ruleStmt = $pdo->prepare("
        SELECT rule_id, duration_semesters
        FROM enforcement
        WHERE min_points <= :pts_min
          AND (max_points IS NULL OR max_points >= :pts_max)
        ORDER BY min_points DESC
        LIMIT 1
    ");
    $ruleStmt->execute([
        ':pts_min' => $totalPoints,
        ':pts_max' => $totalPoints,
    ]);
    $rule = $ruleStmt->fetch();
    if (!$rule) {
        return;
    }

    $ruleId = (int)$rule['rule_id'];

    $activeStmt = $pdo->prepare('
        SELECT enforcement_id, rule_id
        FROM student_enforcement
        WHERE student_id = :sid AND status = 1
        ORDER BY enforcement_id DESC
        LIMIT 1
    ');
    $activeStmt->execute([':sid' => $studentId]);
    $active = $activeStmt->fetch();

    if ($active && (int)$active['rule_id'] === $ruleId) {
        return;
    }

    $deactivateStmt = $pdo->prepare('UPDATE student_enforcement SET status = 0 WHERE student_id = :sid AND status = 1');
    $deactivateStmt->execute([':sid' => $studentId]);

    $endDate = null;
    if ($rule['duration_semesters'] !== null) {
        $semesters = (int)$rule['duration_semesters'];
        if ($semesters === 0) {
            $endDate = date('Y-m-d');
        } else {
            $months = $semesters * 6;
            $endDate = date('Y-m-d', strtotime("+{$months} months"));
        }
    }

    $insertStmt = $pdo->prepare('
        INSERT INTO student_enforcement (student_id, rule_id, start_date, end_date, status)
        VALUES (:sid, :rid, CURDATE(), :end_date, 1)
    ');
    $insertStmt->execute([
        ':sid'      => $studentId,
        ':rid'      => $ruleId,
        ':end_date' => $endDate,
    ]);
}

// Handle direct logout / session ping requests
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'auth.php') {
    $action = $_GET['action'] ?? '';
    if ($action === 'logout') {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();

        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            jsonResponse(['status' => 'success', 'redirect' => LOGIN_REDIRECT_URL]);
        }
        header('Location: ' . LOGIN_REDIRECT_URL);
        exit;
    }

    if ($action === 'session') {
        $user = getAuthenticatedUser();
        if (!$user) {
            jsonResponse(['status' => 'unauthenticated', 'redirect' => LOGIN_REDIRECT_URL], 401);
        }
        jsonResponse(['status' => 'success', 'user' => $user]);
    }
}