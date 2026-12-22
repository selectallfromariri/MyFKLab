<?php
// ManagePenalty/penaltymy.php
// Student My Penalties API (returns only the authenticated user's own penalties & enforcement privileges)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$user = requireAuthJson();
if (isStaffOrAdmin($user['role_name'])) {
    jsonResponse([
        'status'   => 'forbidden',
        'message'  => 'Access denied. My Penalties is only for student accounts.',
        'redirect' => 'penaltydboard.html',
    ], 403);
}
$user = enrichUserMatric($pdo, $user);

try {
    $studentId = $user['user_id'];

    $stmt = $pdo->prepare("
        SELECT
            p.penalty_id,
            p.qr_code,
            p.fine_amount,
            p.issued_at,
            p.due_date,
            p.payment_status,
            p.paid_at,
            CASE
                WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 'Overdue'
                ELSE p.payment_status
            END AS display_status,
            u.name AS student_name,
            sp.matric_number,
            v.type_name AS violation_name,
            v.demerit_points
        FROM penalty p
        INNER JOIN users u ON p.student_id = u.user_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
        WHERE p.student_id = :sid
        ORDER BY p.issued_at DESC, p.penalty_id DESC
    ");
    $stmt->execute([':sid' => $studentId]);
    $penalties = $stmt->fetchAll();

    $totalPoints = 0;
    $outstandingFine = 0.0;
    foreach ($penalties as $p) {
        $totalPoints += (int)$p['demerit_points'];
        if ($p['payment_status'] === 'Unpaid') {
            $outstandingFine += (float)$p['fine_amount'];
        }
    }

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
        'status'    => 'success',
        'user'      => $user,
        'is_staff'  => isStaffOrAdmin($user['role_name']),
        'summary'   => [
            'total_points'     => $totalPoints,
            'enforcement_type' => $activeEnf['enforcement_type'] ?? 'Clear (No enforcement)',
            'end_date'         => $activeEnf ? ($activeEnf['end_date'] ?? 'Entire study duration') : '—',
            'revoke_borrowing' => $activeEnf ? (int)$activeEnf['revoke_borrowing'] : 0,
            'revoke_booking'   => $activeEnf ? (int)$activeEnf['revoke_booking'] : 0,
            'outstanding_fine' => $outstandingFine,
        ],
        'penalties' => $penalties,
    ]);
} catch (PDOException $e) {
    jsonResponse(['status' => 'error', 'message' => 'Failed to load your penalties.'], 500);
}
