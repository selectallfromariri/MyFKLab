<?php
// ManagePenalty/penaltylist.php
// Penalty List & Delete API (Students blocked; Delete restricted to Lab Technical Staff & System Admin)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requirePenaltyManagerJson();

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';
    $penaltyId = (int)($input['penalty_id'] ?? 0);

    if ($action === 'delete' && $penaltyId > 0) {
        try {
            $pdo->beginTransaction();

            $findStmt = $pdo->prepare('SELECT student_id FROM penalty WHERE penalty_id = :pid LIMIT 1');
            $findStmt->execute([':pid' => $penaltyId]);
            $row = $findStmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                jsonResponse(['status' => 'error', 'message' => 'Penalty record not found.'], 404);
            }

            $studentId = (int)$row['student_id'];
            $delStmt = $pdo->prepare('DELETE FROM penalty WHERE penalty_id = :pid');
            $delStmt->execute([':pid' => $penaltyId]);

            syncStudentEnforcement($pdo, $studentId);
            $pdo->commit();

            jsonResponse(['status' => 'success', 'message' => 'Penalty record deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['status' => 'error', 'message' => 'Failed to delete penalty record.'], 500);
        }
    }

    jsonResponse(['status' => 'error', 'message' => 'Invalid action or penalty ID.'], 400);
}

$user = requireStaffOrAdminJson();

try {
    $violations = $pdo->query('SELECT violation_type_id, type_name, demerit_points FROM violation ORDER BY violation_type_id ASC')->fetchAll();

    $penalties = $pdo->query("
        SELECT
            p.penalty_id,
            p.student_id,
            p.violation_type_id,
            p.borrowing_id,
            p.remarks,
            p.fine_amount,
            p.issued_at,
            p.due_date,
            p.payment_status,
            p.paid_at,
            p.qr_code,
            CASE
                WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 'Overdue'
                ELSE p.payment_status
            END AS display_status,
            u.name AS student_name,
            u.email AS student_email,
            sp.matric_number,
            v.type_name AS violation_name,
            v.demerit_points,
            issuer.name AS issued_by_name,
            eq.equipment_name
        FROM penalty p
        INNER JOIN users u ON p.student_id = u.user_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
        INNER JOIN users issuer ON p.issued_by = issuer.user_id
        LEFT JOIN borrowing b ON p.borrowing_id = b.borrowing_id
        LEFT JOIN equipment eq ON b.equipment_id = eq.equipment_id
        ORDER BY p.issued_at DESC, p.penalty_id DESC
    ")->fetchAll();

    $total = count($penalties);
    $unpaid = 0;
    $overdue = 0;
    $paid = 0;

    foreach ($penalties as $p) {
        if ($p['display_status'] === 'Paid') {
            $paid++;
        } elseif ($p['display_status'] === 'Overdue') {
            $overdue++;
        } else {
            $unpaid++;
        }
    }

    jsonResponse([
        'status'     => 'success',
        'user'       => $user,
        'can_manage' => canManagePenalties($user['role_name']),
        'violations' => $violations,
        'kpis'       => [
            'total'   => $total,
            'unpaid'  => $unpaid,
            'overdue' => $overdue,
            'paid'    => $paid,
        ],
        'penalties'  => $penalties,
    ]);
} catch (PDOException $e) {
    jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty list.'], 500);
}
