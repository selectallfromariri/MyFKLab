<?php
// ManagePenalty/penaltydetails.php
// View Penalty Details & QR Receipt (Students: read-only & own penalties only; Staff/Admin: full control)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$user = requireAuthJson();
$user = enrichUserMatric($pdo, $user);
$canManage = canManagePenalties($user['role_name']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Strictly block students & non-managers from modifying, marking paid, or deleting penalties
    if (!$canManage) {
        jsonResponse([
            'status'  => 'forbidden',
            'message' => 'Access denied. Only Lab Technical Staff or System Administrators can update or delete penalties.'
        ], 403);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';
    $penaltyId = (int)($input['penalty_id'] ?? 0);

    if ($penaltyId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Invalid penalty ID.'], 400);
    }

    try {
        if ($action === 'mark_paid') {
            $stmt = $pdo->prepare("
                UPDATE penalty
                SET payment_status = 'Paid', paid_at = NOW()
                WHERE penalty_id = :pid
            ");
            $stmt->execute([':pid' => $penaltyId]);
            jsonResponse(['status' => 'success', 'message' => 'Penalty marked as Paid.']);
        }

        if ($action === 'delete') {
            $pdo->beginTransaction();
            $findStmt = $pdo->prepare('SELECT student_id FROM penalty WHERE penalty_id = :pid LIMIT 1');
            $findStmt->execute([':pid' => $penaltyId]);
            $row = $findStmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                jsonResponse(['status' => 'error', 'message' => 'Penalty record not found.'], 404);
            }

            $delStmt = $pdo->prepare('DELETE FROM penalty WHERE penalty_id = :pid');
            $delStmt->execute([':pid' => $penaltyId]);

            syncStudentEnforcement($pdo, (int)$row['student_id']);
            $pdo->commit();

            jsonResponse(['status' => 'success', 'message' => 'Penalty deleted successfully.', 'redirect' => 'penaltylist.html']);
        }

        jsonResponse(['status' => 'error', 'message' => 'Unsupported action.'], 400);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['status' => 'error', 'message' => 'Database error while updating penalty.'], 500);
    }
}

try {
    $penaltyId = (int)($_GET['id'] ?? 0);
    $qrParam   = trim((string)($_GET['qr'] ?? ''));

    $baseSql = "
        SELECT
            p.penalty_id,
            p.student_id,
            p.issued_by,
            p.violation_type_id,
            p.borrowing_id,
            p.remarks,
            p.fine_amount,
            DATE_FORMAT(p.issued_at, '%Y-%m-%d %H:%i') AS issued_at_label,
            p.due_date,
            p.payment_status,
            p.paid_at,
            p.qr_code,
            CASE
                WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 'Overdue'
                ELSE p.payment_status
            END AS display_status,
            stu.name AS student_name,
            stu.email AS student_email,
            sp.matric_number,
            issuer.name AS issued_by_name,
            issuer_role.role_name AS issued_by_role,
            v.type_name AS violation_name,
            v.description AS violation_description,
            v.demerit_points,
            eq.equipment_name,
            eq.serial_number
        FROM penalty p
        INNER JOIN users stu ON p.student_id = stu.user_id
        LEFT JOIN student_profile sp ON stu.user_id = sp.user_id
        INNER JOIN users issuer ON p.issued_by = issuer.user_id
        INNER JOIN role issuer_role ON issuer.role_id = issuer_role.role_id
        INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
        LEFT JOIN borrowing b ON p.borrowing_id = b.borrowing_id
        LEFT JOIN equipment eq ON b.equipment_id = eq.equipment_id
    ";

    if ($penaltyId > 0) {
        $stmt = $pdo->prepare($baseSql . ' WHERE p.penalty_id = :pid LIMIT 1');
        $stmt->execute([':pid' => $penaltyId]);
    } elseif ($qrParam !== '') {
        $stmt = $pdo->prepare($baseSql . ' WHERE p.qr_code = :qr LIMIT 1');
        $stmt->execute([':qr' => $qrParam]);
    } elseif ($user['role_name'] === 'Student') {
        $stmt = $pdo->prepare($baseSql . ' WHERE p.student_id = :sid ORDER BY p.issued_at DESC, p.penalty_id DESC LIMIT 1');
        $stmt->execute([':sid' => $user['user_id']]);
    } else {
        $stmt = $pdo->query($baseSql . ' ORDER BY p.issued_at DESC, p.penalty_id DESC LIMIT 1');
    }

    $penalty = $stmt->fetch();

    if (!$penalty) {
        jsonResponse([
            'status'      => 'empty',
            'message'     => 'No penalty record found.',
            'user'        => $user,
            'permissions' => [
                'can_edit'      => $canManage,
                'can_delete'    => $canManage,
                'can_mark_paid' => $canManage,
            ],
        ]);
    }

    // Students may ONLY view their own penalty records
    if ($user['role_name'] === 'Student' && (int)$penalty['student_id'] !== $user['user_id']) {
        jsonResponse([
            'status'   => 'forbidden',
            'message'  => 'Access denied. You can only view your own penalty records.',
            'redirect' => 'penaltymy.html',
        ], 403);
    }

    $studentId = (int)$penalty['student_id'];

    $ptsStmt = $pdo->prepare("
        SELECT COALESCE(SUM(v.demerit_points), 0) AS total_points
        FROM penalty p
        INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
        WHERE p.student_id = :sid
    ");
    $ptsStmt->execute([':sid' => $studentId]);
    $totalPoints = (int)$ptsStmt->fetchColumn();

    $enfStmt = $pdo->prepare("
        SELECT se.start_date, se.end_date, e.enforcement_type, e.revoke_borrowing, e.revoke_booking
        FROM student_enforcement se
        INNER JOIN enforcement e ON se.rule_id = e.rule_id
        WHERE se.student_id = :sid AND se.status = 1
        ORDER BY se.enforcement_id DESC
        LIMIT 1
    ");
    $enfStmt->execute([':sid' => $studentId]);
    $activeEnf = $enfStmt->fetch() ?: null;

    jsonResponse([
        'status'      => 'success',
        'user'        => $user,
        'permissions' => [
            'can_edit'      => $canManage,
            'can_delete'    => $canManage,
            'can_mark_paid' => $canManage,
        ],
        'penalty'     => $penalty,
        'summary'     => [
            'total_points'     => $totalPoints,
            'enforcement_type' => $activeEnf['enforcement_type'] ?? 'No active enforcement',
            'end_date'         => $activeEnf ? ($activeEnf['end_date'] ?? 'Entire study duration') : '—',
        ],
    ]);
} catch (PDOException $e) {
    jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty details.'], 500);
}
