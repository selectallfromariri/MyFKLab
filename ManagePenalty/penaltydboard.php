<?php
// ManagePenalty/penaltydboard.php
// Admin / Staff Penalty Dashboard API (Students are strictly blocked)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$user = requireStaffOrAdminJson();

try {
    // 1. KPI Summary Queries
    $totalPenalties = (int)$pdo->query("SELECT COUNT(*) FROM penalty")->fetchColumn();
    $unpaidPenalties = (int)$pdo->query("SELECT COUNT(*) FROM penalty WHERE payment_status = 'Unpaid'")->fetchColumn();
    $collectedFines = (float)$pdo->query("SELECT COALESCE(SUM(fine_amount), 0) FROM penalty WHERE payment_status = 'Paid'")->fetchColumn();
    $activeEnforcements = (int)$pdo->query("SELECT COUNT(*) FROM student_enforcement WHERE status = 1")->fetchColumn();

    // 2. Violation Breakdown (LEFT JOIN so all violation types appear even at 0)
    $byViolation = $pdo->query("
        SELECT v.type_name, COUNT(p.penalty_id) AS total
        FROM violation v
        LEFT JOIN penalty p ON v.violation_type_id = p.violation_type_id
        GROUP BY v.violation_type_id, v.type_name
        ORDER BY v.violation_type_id ASC
    ")->fetchAll();

    // 3. Payment & Overdue Status Breakdown
    $statusRow = $pdo->query("
        SELECT
            COALESCE(SUM(CASE WHEN payment_status = 'Paid' THEN 1 ELSE 0 END), 0) AS paid_count,
            COALESCE(SUM(CASE WHEN payment_status = 'Unpaid' AND due_date >= CURDATE() THEN 1 ELSE 0 END), 0) AS unpaid_count,
            COALESCE(SUM(CASE WHEN payment_status = 'Unpaid' AND due_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count
        FROM penalty
    ")->fetch();

    // 4. Recent 5 Penalties
    $recentPenalties = $pdo->query("
        SELECT
            p.penalty_id,
            p.qr_code,
            p.fine_amount,
            p.due_date,
            p.payment_status,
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
        ORDER BY p.issued_at DESC, p.penalty_id DESC
        LIMIT 5
    ")->fetchAll();

    // 5. Active Student Enforcements
    $enforcementList = $pdo->query("
        SELECT
            se.enforcement_id,
            se.student_id,
            se.start_date,
            se.end_date,
            u.name AS student_name,
            sp.matric_number,
            e.enforcement_type,
            e.revoke_borrowing,
            e.revoke_booking,
            (
                SELECT COALESCE(SUM(v2.demerit_points), 0)
                FROM penalty p2
                INNER JOIN violation v2 ON p2.violation_type_id = v2.violation_type_id
                WHERE p2.student_id = se.student_id
            ) AS total_points
        FROM student_enforcement se
        INNER JOIN users u ON se.student_id = u.user_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        INNER JOIN enforcement e ON se.rule_id = e.rule_id
        WHERE se.status = 1
        ORDER BY se.start_date DESC, se.enforcement_id DESC
        LIMIT 5
    ")->fetchAll();

    // 6. Violation & Enforcement Rules for Policy Card
    $violations = $pdo->query("SELECT type_name, demerit_points FROM violation ORDER BY violation_type_id ASC")->fetchAll();
    $rules = $pdo->query("SELECT min_points, max_points, enforcement_type FROM enforcement ORDER BY min_points ASC")->fetchAll();

    jsonResponse([
        'status' => 'success',
        'user'   => $user,
        'kpis'   => [
            'total_penalties'     => $totalPenalties,
            'unpaid_penalties'    => $unpaidPenalties,
            'collected_fines'     => $collectedFines,
            'active_enforcements' => $activeEnforcements,
        ],
        'charts' => [
            'by_violation' => $byViolation,
            'by_status'    => [
                'paid'    => (int)($statusRow['paid_count'] ?? 0),
                'unpaid'  => (int)($statusRow['unpaid_count'] ?? 0),
                'overdue' => (int)($statusRow['overdue_count'] ?? 0),
            ],
        ],
        'tables' => [
            'recent_penalties'   => $recentPenalties,
            'active_enforcements' => $enforcementList,
        ],
        'policies' => [
            'violations'  => $violations,
            'enforcement' => $rules,
        ],
    ]);
} catch (PDOException $e) {
    jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty dashboard data.'], 500);
}
