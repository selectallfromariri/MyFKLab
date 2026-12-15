<?php
// ManagePenalty/penaltydboard.php
// Lab Administrator & Technical Staff Penalty Dashboard API (Students are strictly blocked)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$user = requireStaffOrAdminJson();

try {
    $range = trim((string)($_GET['range'] ?? 'all'));
    $from  = trim((string)($_GET['from'] ?? ''));
    $to    = trim((string)($_GET['to'] ?? ''));

    $dateWhereP  = '';
    $dateJoinP   = '';
    $params      = [];

    if ($range === '7d') {
        $dateWhereP = ' WHERE p.issued_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)';
        $dateJoinP  = ' AND p.issued_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)';
    } elseif ($range === '30d') {
        $dateWhereP = ' WHERE p.issued_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)';
        $dateJoinP  = ' AND p.issued_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)';
    } elseif ($range === 'month') {
        $dateWhereP = " WHERE DATE_FORMAT(p.issued_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')";
        $dateJoinP  = " AND DATE_FORMAT(p.issued_at, '%Y-%m') = DATE_FORMAT(CURDATE(), '%Y-%m')";
    } elseif ($range === 'custom' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $dateWhereP = ' WHERE DATE(p.issued_at) BETWEEN :from_dt AND :to_dt';
        $dateJoinP  = ' AND DATE(p.issued_at) BETWEEN :from_dt AND :to_dt';
        $params[':from_dt'] = $from;
        $params[':to_dt']   = $to;
    }

    // 1. Single-table KPI Summary Queries (filtered by date range)
    $kpiStmt = $pdo->prepare("
        SELECT
            COUNT(*) AS total_penalties,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Paid' THEN p.fine_amount ELSE 0 END), 0) AS collected_fines,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Unpaid' THEN p.fine_amount ELSE 0 END), 0) AS outstanding_fines,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Unpaid' THEN 1 ELSE 0 END), 0) AS unpaid_count,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 1 ELSE 0 END), 0) AS overdue_count,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Paid' THEN 1 ELSE 0 END), 0) AS paid_count,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Unpaid' AND p.due_date >= CURDATE() THEN 1 ELSE 0 END), 0) AS active_unpaid_count
        FROM penalty p
        $dateWhereP
    ");
    $kpiStmt->execute($params);
    $kpiRow = $kpiStmt->fetch();

    $activeEnforcements = (int)$pdo->query("SELECT COUNT(*) FROM student_enforcement WHERE status = 1")->fetchColumn();

    // 2. JOIN Query: Penalties by Violation Type
    $vioStmt = $pdo->prepare("
        SELECT v.type_name, COUNT(p.penalty_id) AS total
        FROM violation v
        LEFT JOIN penalty p ON v.violation_type_id = p.violation_type_id $dateJoinP
        GROUP BY v.violation_type_id, v.type_name
        ORDER BY v.violation_type_id ASC
    ");
    $vioStmt->execute($params);
    $byViolation = $vioStmt->fetchAll();

    // 3. Single-table Trend Query: Monthly Violation Trend
    $trendStmt = $pdo->prepare("
        SELECT
            DATE_FORMAT(p.issued_at, '%Y-%m') AS month_key,
            DATE_FORMAT(p.issued_at, '%b %Y') AS month_label,
            COUNT(*) AS total_cases,
            COALESCE(SUM(p.fine_amount), 0) AS total_fines
        FROM penalty p
        $dateWhereP
        GROUP BY DATE_FORMAT(p.issued_at, '%Y-%m'), DATE_FORMAT(p.issued_at, '%b %Y')
        ORDER BY month_key ASC
        LIMIT 12
    ");
    $trendStmt->execute($params);
    $monthlyTrend = $trendStmt->fetchAll();

    // 4. JOIN Query: Recent 5 Penalties
    $recentStmt = $pdo->prepare("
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
        $dateWhereP
        ORDER BY p.issued_at DESC, p.penalty_id DESC
        LIMIT 5
    ");
    $recentStmt->execute($params);
    $recentPenalties = $recentStmt->fetchAll();

    // 5. JOIN Query: Top Students by Accumulated Demerit Points
    $topStmt = $pdo->prepare("
        SELECT
            u.user_id,
            u.name AS student_name,
            sp.matric_number,
            COUNT(p.penalty_id) AS penalty_count,
            COALESCE(SUM(v.demerit_points), 0) AS total_points,
            COALESCE(SUM(CASE WHEN p.payment_status = 'Unpaid' THEN p.fine_amount ELSE 0 END), 0) AS unpaid_fine,
            (
                SELECT e.enforcement_type
                FROM student_enforcement se
                INNER JOIN enforcement e ON se.rule_id = e.rule_id
                WHERE se.student_id = u.user_id AND se.status = 1
                ORDER BY se.enforcement_id DESC
                LIMIT 1
            ) AS current_enforcement,
            (
                SELECT se.end_date
                FROM student_enforcement se
                WHERE se.student_id = u.user_id AND se.status = 1
                ORDER BY se.enforcement_id DESC
                LIMIT 1
            ) AS enforcement_end_date
        FROM penalty p
        INNER JOIN users u ON p.student_id = u.user_id
        LEFT JOIN student_profile sp ON u.user_id = sp.user_id
        INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
        $dateWhereP
        GROUP BY u.user_id, u.name, sp.matric_number
        ORDER BY total_points DESC, unpaid_fine DESC
        LIMIT 5
    ");
    $topStmt->execute($params);
    $topStudents = $topStmt->fetchAll();

    // 6. Violation & Enforcement Rules for Policy Banner
    $violations = $pdo->query("SELECT type_name, demerit_points FROM violation ORDER BY violation_type_id ASC")->fetchAll();
    $rules      = $pdo->query("SELECT min_points, max_points, enforcement_type FROM enforcement ORDER BY min_points ASC")->fetchAll();

    jsonResponse([
        'status'      => 'success',
        'user'        => $user,
        'can_manage'  => canManagePenalties($user['role_name']),
        'kpis'        => [
            'total_penalties'     => (int)($kpiRow['total_penalties'] ?? 0),
            'unpaid_penalties'    => (int)($kpiRow['unpaid_count'] ?? 0),
            'overdue_penalties'   => (int)($kpiRow['overdue_count'] ?? 0),
            'collected_fines'     => (float)($kpiRow['collected_fines'] ?? 0),
            'outstanding_fines'   => (float)($kpiRow['outstanding_fines'] ?? 0),
            'active_enforcements' => $activeEnforcements,
        ],
        'charts' => [
            'by_violation'  => $byViolation,
            'monthly_trend' => $monthlyTrend,
            'by_status'     => [
                'paid'    => (int)($kpiRow['paid_count'] ?? 0),
                'unpaid'  => (int)($kpiRow['active_unpaid_count'] ?? 0),
                'overdue' => (int)($kpiRow['overdue_count'] ?? 0),
            ],
        ],
        'tables' => [
            'recent_penalties' => $recentPenalties,
            'top_students'     => $topStudents,
        ],
        'policies' => [
            'violations'  => $violations,
            'enforcement' => $rules,
        ],
    ]);
} catch (PDOException $e) {
    jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty dashboard data.'], 500);
}
