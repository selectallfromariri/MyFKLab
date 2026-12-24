<?php
// ManagePenalty/penaltydboard.php
// Unified Lab Administrator, Lab Technical Staff & System Administrator Penalty Dashboard

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$isAjax = (
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
);

if ($isAjax) {
    $user = requireStaffOrAdminJson();

    try {
        $range = trim((string)($_GET['range'] ?? 'all'));
        $from  = trim((string)($_GET['from'] ?? ''));
        $to    = trim((string)($_GET['to'] ?? ''));

        $dateWhereP = '';
        $dateJoinP  = '';
        $params     = [];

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

        // 1. Single-table KPI Summary Queries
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
            'status'     => 'success',
            'user'       => $user,
            'can_manage' => canManagePenalties($user['role_name']),
            'kpis'       => [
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
}

requireRole(['Lab Technical Staff', 'Lab Administrator', 'System Administrator']);
$activePage = 'penaltydboard';
$pageCrumb  = 'Penalty dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penalty Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="penaltydboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="app-layout">
        <?php include '../shared/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">MODULE 4 &bull; PENALTY &amp; DEMERIT SYSTEM</span>
                        <h1>Penalty Dashboard</h1>
                        <p>Monitor lab violations, fine collection statistics, violation trends, and demerit enforcement.</p>
                    </div>
                    <div class="header-btn-group">
                        <a href="penaltylist.php" class="btn-secondary" id="viewAllPenaltiesBtn">View all penalties</a>
                        <a href="penaltyissue.php" class="btn-gold" id="issuePenaltyBtn">+ Issue new penalty</a>
                    </div>
                </div>

                <section class="panel-card filter-bar-card">
                    <form id="dashboardFilterForm" class="dashboard-filter-form">
                        <div class="filter-label-group">
                            <strong>Report date range</strong>
                            <span>Filter statistics, trends, and top demerit rankings</span>
                        </div>
                        <div class="filter-inputs-group">
                            <select id="dateRangeSelect" class="filter-select" aria-label="Date range">
                                <option value="all">All time</option>
                                <option value="7d">Last 7 days</option>
                                <option value="30d">Last 30 days</option>
                                <option value="month">This month</option>
                                <option value="custom">Custom range</option>
                            </select>
                            <input type="date" id="filterFromDate" class="filter-select date-field" style="display:none;" aria-label="From date">
                            <input type="date" id="filterToDate" class="filter-select date-field" style="display:none;" aria-label="To date">
                            <button type="submit" class="btn-teal">Apply filter</button>
                        </div>
                    </form>
                </section>

                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total penalties issued</span>
                        <strong class="kpi-value" id="kpiTotalPenalties">0</strong>
                        <span class="kpi-meta" id="kpiTotalMeta">Recorded violations</span>
                    </div>

                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Fines collected</span>
                        <strong class="kpi-value" id="kpiCollectedFines">RM 0.00</strong>
                        <span class="kpi-meta">Verified &amp; settled receipts</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Outstanding fines</span>
                        <strong class="kpi-value" id="kpiOutstandingFines">RM 0.00</strong>
                        <span class="kpi-meta" id="kpiUnpaidMeta">0 unpaid / 0 overdue</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Active enforcements</span>
                        <strong class="kpi-value" id="kpiActiveEnforcements">0</strong>
                        <span class="kpi-meta">Students under active rule</span>
                    </div>
                </section>

                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Demerit &amp; enforcement policy (Table 3)</h3>
                            <p class="panel-sub">Standard FK lab compliance thresholds applied across student accounts</p>
                        </div>
                    </div>
                    <ul class="policy-list"></ul>
                </section>

                <section class="charts-grid-3">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Violations by type</h3>
                                <p class="panel-sub">Distribution of recorded lab offences</p>
                            </div>
                            <span class="query-tag">JOIN Query</span>
                        </div>
                        <div class="chart-box">
                            <canvas id="violationChart"></canvas>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Monthly violation trend</h3>
                                <p class="panel-sub">Penalties issued over time</p>
                            </div>
                            <span class="query-tag">Trend Query</span>
                        </div>
                        <div class="chart-box">
                            <canvas id="trendChart"></canvas>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Collected vs outstanding</h3>
                                <p class="panel-sub">Paid, unpaid, and overdue cases</p>
                            </div>
                            <span class="query-tag">Single Query</span>
                        </div>
                        <div class="chart-box">
                            <canvas id="paymentStatusChart"></canvas>
                        </div>
                    </div>
                </section>

                <section class="tables-grid">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Recent penalty records</h3>
                                <p class="panel-sub">Latest penalties issued to FK students</p>
                            </div>
                            <a href="penaltylist.php" class="btn-soft-teal" id="manageAllLink">Manage all</a>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Student</th>
                                        <th>Violation</th>
                                        <th>Fine (RM)</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="recentPenaltiesBody"></tbody>
                            </table>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Top students by demerit points</h3>
                                <p class="panel-sub">Accumulated demerit scores &amp; active enforcement</p>
                            </div>
                            <span class="query-tag">JOIN Query</span>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Student</th>
                                        <th>Points</th>
                                        <th>Enforcement</th>
                                        <th>End date</th>
                                    </tr>
                                </thead>
                                <tbody id="topStudentsBody"></tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </main>
        </div>

        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>MyFKLab ManagePenalty</strong>
                <p>Filter dashboard statistics by date range, review violation trends, and track student demerit enforcement.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Penalty dashboard help">?</button>
        </div>
    </div>

    <script src="../shared/js/layout.js?v=4"></script>
    <script src="penaltydboard.js?v=4"></script>
</body>
</html>
