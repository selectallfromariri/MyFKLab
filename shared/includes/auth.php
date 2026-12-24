<?php
// shared/includes/auth.php
// Session authentication, role helpers, and enforcement sync for all MyFKLab modules

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/db.php';

define('LOGIN_REDIRECT_URL', '/MyFKLab/Module1/login.php');

// Provide HTML escape helper e() for ManageVenue pages (Module3 files define their own e())
$scriptFileNorm = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
if (strpos($scriptFileNorm, '/ManageVenue/') !== false && !function_exists('e')) {
    function e(string $v): string {
        return htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    }
}

function jsonResponse(array $payload, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload);
    exit;
}

function getDashboardUrlByRole(string $roleName): string {
    return match ($roleName) {
        'Student'              => '/MyFKLab/Module1/dashboard_student.php',
        'Lab Technical Staff'  => '/MyFKLab/Module1/dashboard_lab_tech.php',
        'Lab Administrator'    => '/MyFKLab/Module1/dashboard_lab_admin.php',
        'System Administrator' => '/MyFKLab/Module1/dashboard_sys_admin.php',
        default                => '/MyFKLab/Module1/dashboard_student.php',
    };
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

// Roles allowed to manage penalties (Dashboard, List, Issue, Edit, Mark Paid, Delete)
function canManagePenalties(string $roleName): bool {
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
 * Page-level role check (redirects unauthorized users to their role dashboard)
 */
function requireRole(array $allowedRoles): array {
    $user = requireAuth();
    if (!in_array($user['role_name'], $allowedRoles, true)) {
        header('Location: ' . getDashboardUrlByRole($user['role_name']));
        exit;
    }
    return $user;
}

// Alias for ManageVenue (Module 2) pages
function require_role(array $allowedRoles): array {
    return requireRole($allowedRoles);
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
            'redirect' => '/MyFKLab/ManagePenalty/penaltymy.php',
        ], 403);
    }
    return $user;
}

function requirePenaltyManagerJson(): array {
    $user = requireStaffOrAdminJson();
    if (!canManagePenalties($user['role_name'])) {
        jsonResponse([
            'status'   => 'forbidden',
            'message'  => 'Only administrators or lab staff can manage penalties.',
            'redirect' => '/MyFKLab/ManagePenalty/penaltydboard.php',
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
 * Recalculates a student's total demerit points from `penalty` + `violation`,
 * updates `student_enforcement`, and returns enforcement details for A1 feedback.
 */
function syncStudentEnforcement(PDO $pdo, int $studentId): array {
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
        return [
            'total_points'      => 0,
            'rule_id'           => null,
            'enforcement_type'  => 'No active enforcement',
            'revoke_borrowing'  => 0,
            'revoke_booking'    => 0,
            'end_date'          => null,
            'threshold_crossed' => false,
        ];
    }

    $ruleStmt = $pdo->prepare("
        SELECT rule_id, enforcement_type, revoke_borrowing, revoke_booking, duration_semesters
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
        return [
            'total_points'      => $totalPoints,
            'rule_id'           => null,
            'enforcement_type'  => 'No matching rule',
            'revoke_borrowing'  => 0,
            'revoke_booking'    => 0,
            'end_date'          => null,
            'threshold_crossed' => false,
        ];
    }

    $ruleId = (int)$rule['rule_id'];

    $activeStmt = $pdo->prepare('
        SELECT enforcement_id, rule_id, end_date
        FROM student_enforcement
        WHERE student_id = :sid AND status = 1
        ORDER BY enforcement_id DESC
        LIMIT 1
    ');
    $activeStmt->execute([':sid' => $studentId]);
    $active = $activeStmt->fetch();

    if ($active && (int)$active['rule_id'] === $ruleId) {
        return [
            'total_points'      => $totalPoints,
            'rule_id'           => $ruleId,
            'enforcement_type'  => $rule['enforcement_type'],
            'revoke_borrowing'  => (int)$rule['revoke_borrowing'],
            'revoke_booking'    => (int)$rule['revoke_booking'],
            'end_date'          => $active['end_date'],
            'threshold_crossed' => false,
        ];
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

    return [
        'total_points'      => $totalPoints,
        'rule_id'           => $ruleId,
        'enforcement_type'  => $rule['enforcement_type'],
        'revoke_borrowing'  => (int)$rule['revoke_borrowing'],
        'revoke_booking'    => (int)$rule['revoke_booking'],
        'end_date'          => $endDate,
        'threshold_crossed' => true,
    ];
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
