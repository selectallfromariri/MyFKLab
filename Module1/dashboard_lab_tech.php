<?php
// module1/dashboard_lab_tech.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

// Strict role guard: only Lab Technical Staff may access this dashboard
requireRole(['Lab Technical Staff']);

$userId     = (int)$_SESSION['user_id'];
$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

// Helper: Check if a table exists before querying
function tableExists(PDO $pdo, string $tableName): bool {
    static $cache = [];
    if (isset($cache[$tableName])) {
        return $cache[$tableName];
    }
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE :t");
        $stmt->execute([':t' => $tableName]);
        $cache[$tableName] = ($stmt->rowCount() > 0);
    } catch (PDOException $e) {
        $cache[$tableName] = false;
    }
    return $cache[$tableName];
}

// =========================================================
// HANDLE APPROVE / REJECT EQUIPMENT POST (AJAX)
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['equipment_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $eqId   = (int)$_POST['equipment_id'];
    $action = $_POST['action'];

    if (!in_array($action, ['approve', 'reject'], true) || $eqId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
        exit();
    }

    $newStatus = ($action === 'approve') ? 'Approved' : 'Rejected';

    try {
        $upd = $pdo->prepare("
            UPDATE equipment
            SET registration_status = :status
            WHERE equipment_id = :id
        ");
        $upd->execute([':status' => $newStatus, ':id' => $eqId]);

        echo json_encode([
            'status'  => 'success',
            'message' => "Equipment marked as {$newStatus}."
        ]);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to update equipment status.']);
    }
    exit();
}

// =========================================================
// FETCH LIVE DATA (with safe defaults if tables are empty/missing)
// =========================================================

$pendingEquipmentCount   = 0;
$pendingBorrowCount      = 0;
$pickupsTodayCount       = 0;
$returnsTodayCount       = 0;
$overdueCount            = 0;

// Module 4 defaults
$penaltiesTodayCount     = 0;
$unpaidPenaltiesCount    = 0;
$collectedFinesTotal     = 0.0;
$activeEnforcementsCount = 0;
$penaltyByViolation      = [];

$pendingEquipmentList    = [];
$counterQueue            = [];

// Chart defaults
$weeklyBorrowLabels = [];
$weeklyBorrowData   = [];
for ($i = 7; $i >= 0; $i--) {
    $weeklyBorrowLabels[] = 'W' . (8 - $i);
    $weeklyBorrowData[]   = 0;
}

$availabilityCategories = [];
$returnConditionCounts  = [
    'Good'          => 0,
    'Minor damage'  => 0,
    'Severe damage' => 0,
    'Missing'       => 0,
];

// 1. Equipment Approvals & Availability by Category (Module 1 / 3)
if (tableExists($pdo, 'equipment')) {
    try {
        $pendingEquipmentCount = (int)$pdo->query("
            SELECT COUNT(*) FROM equipment WHERE registration_status = 'Pending'
        ")->fetchColumn();

        $eqStmt = $pdo->query("
            SELECT e.equipment_id, e.equipment_name, e.registered_at,
                   COALESCE(c.category_name, 'General') AS category_name,
                   COALESCE(CONCAT(l.location_name, IF(l.room_number != '', CONCAT(' (', l.room_number, ')'), '')), 'Unassigned') AS location_label,
                   COALESCE(u.name, '—') AS owner_name
            FROM equipment e
            LEFT JOIN equipment_category c ON e.category_id = c.category_id
            LEFT JOIN lab_location l ON e.location_id = l.location_id
            LEFT JOIN users u ON e.owner_id = u.user_id
            WHERE e.registration_status = 'Pending'
            ORDER BY e.registered_at DESC
            LIMIT 6
        ");
        $pendingEquipmentList = $eqStmt->fetchAll(PDO::FETCH_ASSOC);

        // Availability grouped by category
        if (tableExists($pdo, 'equipment_category')) {
            $availStmt = $pdo->query("
                SELECT c.category_name,
                       SUM(CASE WHEN e.availability_status = 'Available' THEN 1 ELSE 0 END) AS available_cnt,
                       SUM(CASE WHEN e.availability_status IN ('Borrowed', 'In Use') THEN 1 ELSE 0 END) AS borrowed_cnt,
                       SUM(CASE WHEN e.availability_status IN ('Maintenance', 'Damaged') THEN 1 ELSE 0 END) AS maintenance_cnt
                FROM equipment_category c
                LEFT JOIN equipment e ON c.category_id = e.category_id
                GROUP BY c.category_id, c.category_name
                ORDER BY c.category_name ASC
                LIMIT 5
            ");
            $availabilityCategories = $availStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        // Fallback silently if optional columns (like owner_id / availability_status) differ
        try {
            $eqStmt = $pdo->query("
                SELECT e.equipment_id, e.equipment_name, e.registered_at,
                       COALESCE(c.category_name, 'General') AS category_name,
                       COALESCE(l.location_name, 'Unassigned') AS location_label,
                       '—' AS owner_name
                FROM equipment e
                LEFT JOIN equipment_category c ON e.category_id = c.category_id
                LEFT JOIN lab_location l ON e.location_id = l.location_id
                WHERE e.registration_status = 'Pending'
                ORDER BY e.registered_at DESC
                LIMIT 6
            ");
            $pendingEquipmentList = $eqStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e2) {
            $pendingEquipmentList = [];
        }
    }
}

// 2. Borrowing Requests, Pickups, Returns, Overdue & Weekly Trend (Module 3)
if (tableExists($pdo, 'borrowing')) {
    try {
        $pendingBorrowCount = (int)$pdo->query("
            SELECT COUNT(*) FROM borrowing WHERE status = 'Pending'
        ")->fetchColumn();

        $pickupsTodayCount = (int)$pdo->query("
            SELECT COUNT(*) FROM borrowing
            WHERE DATE(borrow_date) = CURDATE() AND status IN ('Approved', 'Ready', 'Active', 'Borrowed')
        ")->fetchColumn();

        $returnsTodayCount = (int)$pdo->query("
            SELECT COUNT(*) FROM borrowing
            WHERE DATE(due_date) = CURDATE() AND status IN ('Active', 'Borrowed', 'Returned')
        ")->fetchColumn();

        $overdueCount = (int)$pdo->query("
            SELECT COUNT(*) FROM borrowing
            WHERE due_date < NOW() AND status IN ('Active', 'Borrowed', 'Overdue')
        ")->fetchColumn();

        // Today's counter queue
        $qStmt = $pdo->query("
            SELECT b.borrowing_id, b.borrow_date, b.due_date, b.status,
                   COALESCE(u.name, 'Student') AS student_name,
                   COALESCE(sp.matric_number, '') AS matric_number,
                   COALESCE(e.equipment_name, 'Equipment') AS equipment_name
            FROM borrowing b
            LEFT JOIN users u ON b.user_id = u.user_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            LEFT JOIN equipment e ON b.equipment_id = e.equipment_id
            WHERE DATE(b.borrow_date) = CURDATE() OR DATE(b.due_date) = CURDATE()
            ORDER BY b.borrow_date ASC
            LIMIT 6
        ");
        $rows = $qStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $isPickup = (!empty($r['borrow_date']) && date('Y-m-d', strtotime($r['borrow_date'])) === date('Y-m-d'));
            $counterQueue[] = [
                'time'    => date('g:i A', strtotime($isPickup ? $r['borrow_date'] : $r['due_date'])),
                'student' => $r['student_name'] . (!empty($r['matric_number']) ? ' · ' . $r['matric_number'] : ''),
                'item'    => $r['equipment_name'],
                'type'    => $isPickup ? 'Pickup' : 'Return',
                'status'  => $r['status']
            ];
        }

        // Borrowings per week (last 8 weeks)
        $wStmt = $pdo->query("
            SELECT YEARWEEK(borrow_date, 1) AS yw, COUNT(*) AS cnt
            FROM borrowing
            WHERE borrow_date >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)
            GROUP BY yw
            ORDER BY yw ASC
        ");
        $weekMap = $wStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $weeklyBorrowLabels = [];
        $weeklyBorrowData   = [];
        for ($i = 7; $i >= 0; $i--) {
            $ts = strtotime("-{$i} weeks");
            $yw = date('oW', $ts);
            $weeklyBorrowLabels[] = 'W' . (8 - $i);
            $weeklyBorrowData[]   = (int)($weekMap[$yw] ?? 0);
        }

        // Return condition breakdown (last 30 days)
        $condStmt = $pdo->query("
            SELECT return_condition, COUNT(*) AS cnt
            FROM borrowing
            WHERE return_condition IS NOT NULL AND return_condition != ''
              AND return_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
            GROUP BY return_condition
        ");
        foreach ($condStmt->fetchAll(PDO::FETCH_ASSOC) as $cRow) {
            $key = $cRow['return_condition'];
            if (isset($returnConditionCounts[$key])) {
                $returnConditionCounts[$key] = (int)$cRow['cnt'];
            }
        }
    } catch (PDOException $e) {
        // Keep safe defaults
    }
}

$totalReturns30Days = array_sum($returnConditionCounts);

// 3. Penalties & Enforcements (Module 4 Integration)
if (tableExists($pdo, 'penalty')) {
    try {
        $penaltiesTodayCount = (int)$pdo->query("
            SELECT COUNT(*) FROM penalty WHERE DATE(issued_at) = CURDATE()
        ")->fetchColumn();

        $unpaidPenaltiesCount = (int)$pdo->query("
            SELECT COUNT(*) FROM penalty WHERE payment_status = 'Unpaid'
        ")->fetchColumn();

        $collectedFinesTotal = (float)$pdo->query("
            SELECT COALESCE(SUM(fine_amount), 0) FROM penalty WHERE payment_status = 'Paid'
        ")->fetchColumn();

        if (tableExists($pdo, 'violation')) {
            $penaltyByViolation = $pdo->query("
                SELECT v.type_name, COUNT(p.penalty_id) AS total
                FROM violation v
                LEFT JOIN penalty p ON v.violation_type_id = p.violation_type_id
                GROUP BY v.violation_type_id, v.type_name
                ORDER BY v.violation_type_id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $e) {
        $penaltiesTodayCount  = 0;
        $unpaidPenaltiesCount = 0;
        $collectedFinesTotal  = 0.0;
    }
}

if (tableExists($pdo, 'student_enforcement')) {
    try {
        $activeEnforcementsCount = (int)$pdo->query("
            SELECT COUNT(*) FROM student_enforcement WHERE status = 1
        ")->fetchColumn();
    } catch (PDOException $e) {
        $activeEnforcementsCount = 0;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Tech Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="css/dashboard_lab_tech.css?v=1">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="app-layout">
        <!-- Centralized Role-Based Sidebar -->
        <?php include '../shared/includes/sidebar.php'; ?>

        <!-- Main Content Area -->
        <div class="main-wrapper">
            <!-- Centralized Top Header -->
            <?php include '../shared/includes/header.php'; ?>

            <!-- Lab Tech Workspace Content -->
            <main class="content-area">
                <!-- 1. Page Header Row -->
                <section class="page-header-row">
                    <div>
                        <span class="page-eyebrow">TECHNICAL OPERATIONS</span>
                        <h1 class="page-heading">Dashboard</h1>
                        <p class="page-subtitle">Monitor equipment approvals, counter activity and returns.</p>
                    </div>
                    <a href="../module3/scan_qr.php" class="btn-gold-action">Scan QR</a>
                </section>

                <!-- Feedback Toast / Alert -->
                <div id="techAlert" class="tech-alert" style="display: none;"></div>

                <!-- 2. 5-Column KPI Row -->
                <section class="kpi-grid-5">
                    <div class="kpi-stat-card accent-teal">
                        <span class="kpi-label">Pending equipment approvals</span>
                        <strong class="kpi-value" id="kpiPendingEq"><?= $pendingEquipmentCount ?></strong>
                        <span class="kpi-meta"><?= $pendingEquipmentCount > 0 ? 'New assets to review' : 'All assets reviewed' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-gold">
                        <span class="kpi-label">Pending borrowing requests</span>
                        <strong class="kpi-value"><?= $pendingBorrowCount ?></strong>
                        <span class="kpi-meta"><?= $pendingBorrowCount > 0 ? 'Awaiting decision' : 'No pending requests' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-blue">
                        <span class="kpi-label">Pickups today</span>
                        <strong class="kpi-value"><?= $pickupsTodayCount ?></strong>
                        <span class="kpi-meta"><?= $pickupsTodayCount > 0 ? 'Scheduled at counter' : 'No pickups today' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-green">
                        <span class="kpi-label">Returns today</span>
                        <strong class="kpi-value"><?= $returnsTodayCount ?></strong>
                        <span class="kpi-meta"><?= $returnsTodayCount > 0 ? 'Due for inspection' : 'No returns due today' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-red">
                        <span class="kpi-label">Overdue items</span>
                        <strong class="kpi-value"><?= $overdueCount ?></strong>
                        <span class="kpi-meta"><?= $overdueCount > 0 ? 'Follow-up required' : 'All items on time' ?></span>
                    </div>
                </section>

                <!-- 3. 3-Column Charts Row -->
                <section class="charts-grid-3">
                    <!-- Borrowings per week (Line) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Borrowings per week</h3>
                                <p class="panel-sub">Last 8 weeks</p>
                            </div>
                        </div>
                        <div class="chart-box-sm">
                            <canvas id="weeklyBorrowChart"></canvas>
                        </div>
                    </div>

                    <!-- Equipment availability by category (Horizontal Stacked Bar) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Equipment availability by category</h3>
                                <p class="panel-sub">Current inventory status</p>
                            </div>
                        </div>
                        <?php if (empty($availabilityCategories)): ?>
                            <p class="empty-inline">No equipment inventory data yet.</p>
                        <?php else: ?>
                            <div class="chart-box-sm">
                                <canvas id="availabilityChart"></canvas>
                            </div>
                            <div class="mini-legend-row">
                                <span><i class="dot" style="background:#0b8787;"></i>Available</span>
                                <span><i class="dot" style="background:#1e429f;"></i>Borrowed</span>
                                <span><i class="dot" style="background:#f4c44e;"></i>Maintenance</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Return condition (Donut) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Return condition</h3>
                                <p class="panel-sub">Last 30 days</p>
                            </div>
                        </div>
                        <?php if ($totalReturns30Days === 0): ?>
                            <p class="empty-inline">No returns recorded in the last 30 days.</p>
                        <?php else: ?>
                            <div class="donut-layout-sm">
                                <div class="donut-wrapper-sm">
                                    <canvas id="returnConditionChart"></canvas>
                                    <div class="donut-center">
                                        <strong><?= $totalReturns30Days ?></strong>
                                        <span>Returns</span>
                                    </div>
                                </div>
                                <ul class="donut-legend-sm">
                                    <li>
                                        <span class="dot" style="background:#0b8787;"></span>
                                        <span class="legend-name">Good</span>
                                        <strong><?= round(($returnConditionCounts['Good'] / $totalReturns30Days) * 100) ?>%</strong>
                                    </li>
                                    <li>
                                        <span class="dot" style="background:#f4c44e;"></span>
                                        <span class="legend-name">Minor damage</span>
                                        <strong><?= round(($returnConditionCounts['Minor damage'] / $totalReturns30Days) * 100) ?>%</strong>
                                    </li>
                                    <li>
                                        <span class="dot" style="background:#dc2626;"></span>
                                        <span class="legend-name">Severe damage</span>
                                        <strong><?= round(($returnConditionCounts['Severe damage'] / $totalReturns30Days) * 100) ?>%</strong>
                                    </li>
                                    <li>
                                        <span class="dot" style="background:#1e429f;"></span>
                                        <span class="legend-name">Missing</span>
                                        <strong><?= round(($returnConditionCounts['Missing'] / $totalReturns30Days) * 100) ?>%</strong>
                                    </li>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- 4. Equipment Awaiting Approval Table -->
                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Equipment awaiting approval</h3>
                            <p class="panel-sub">New inventory records submitted for technical review</p>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Category</th>
                                    <th>Location</th>
                                    <th>Owner</th>
                                    <th>Submitted</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="approvalTableBody">
                                <?php if (empty($pendingEquipmentList)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">No equipment records currently awaiting approval.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($pendingEquipmentList as $eq): ?>
                                    <tr data-eq-id="<?= (int)$eq['equipment_id'] ?>">
                                        <td><strong class="item-name"><?= htmlspecialchars($eq['equipment_name']) ?></strong></td>
                                        <td><?= htmlspecialchars($eq['category_name']) ?></td>
                                        <td><?= htmlspecialchars($eq['location_label']) ?></td>
                                        <td><?= htmlspecialchars($eq['owner_name']) ?></td>
                                        <td><?= !empty($eq['registered_at']) ? date('j M Y', strtotime($eq['registered_at'])) : '—' ?></td>
                                        <td>
                                            <div class="action-btn-group">
                                                <button type="button" class="btn-approve" data-action="approve" data-id="<?= (int)$eq['equipment_id'] ?>">Approve</button>
                                                <button type="button" class="btn-reject" data-action="reject" data-id="<?= (int)$eq['equipment_id'] ?>">Reject</button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 5. Bottom 2-Column Row: Today's Counter Queue + Penalty Action Summary -->
                <section class="bottom-grid-tech">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Today's counter queue</h3>
                                <p class="panel-sub">Scheduled pickups and returns</p>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Time</th>
                                        <th>Student</th>
                                        <th>Item</th>
                                        <th>Type</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($counterQueue)): ?>
                                        <tr>
                                            <td colspan="5" class="empty-cell">No pickups or returns scheduled at the counter today.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($counterQueue as $q):
                                            $typeClass = ($q['type'] === 'Pickup') ? 'info' : 'warning';
                                            $statLower = strtolower($q['status']);
                                            $statClass = in_array($statLower, ['approved', 'ready', 'active', 'borrowed']) ? 'active' : 'neutral';
                                        ?>
                                        <tr>
                                            <td><?= htmlspecialchars($q['time']) ?></td>
                                            <td><?= htmlspecialchars($q['student']) ?></td>
                                            <td><?= htmlspecialchars($q['item']) ?></td>
                                            <td><span class="status-pill <?= $typeClass ?>"><?= htmlspecialchars($q['type']) ?></span></td>
                                            <td><span class="status-pill <?= $statClass ?>"><?= htmlspecialchars($q['status']) ?></span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="panel-card penalty-summary-card">
                        <div class="panel-header">
                            <div>
                                <h3>Penalty action summary</h3>
                                <p class="panel-sub">Module 4 enforcement requiring attention</p>
                            </div>
                            <a href="../module4/penaltydboard.php" class="btn-soft-teal" style="font-size:0.76rem;text-decoration:none;">Open Module 4</a>
                        </div>

                        <div class="penalty-stat-list">
                            <div class="penalty-stat-row">
                                <div>
                                    <span class="ps-label">Overdue accounts</span>
                                    <span class="ps-sub">Items past due date</span>
                                </div>
                                <strong class="ps-value"><?= $overdueCount ?></strong>
                            </div>

                            <div class="penalty-stat-row">
                                <div>
                                    <span class="ps-label">Penalties issued today</span>
                                    <span class="ps-sub">Logged in system</span>
                                </div>
                                <strong class="ps-value"><?= $penaltiesTodayCount ?></strong>
                            </div>

                            <div class="penalty-stat-row">
                                <div>
                                    <span class="ps-label">Unpaid penalties</span>
                                    <span class="ps-sub">Pending student payment</span>
                                </div>
                                <strong class="ps-value"><?= $unpaidPenaltiesCount ?></strong>
                            </div>

                            <div class="penalty-stat-row">
                                <div>
                                    <span class="ps-label">Active enforcements</span>
                                    <span class="ps-sub">Students restricted</span>
                                </div>
                                <strong class="ps-value"><?= $activeEnforcementsCount ?></strong>
                            </div>

                            <div class="penalty-stat-row">
                                <div>
                                    <span class="ps-label">Fines collected</span>
                                    <span class="ps-sub">Total settled receipts</span>
                                </div>
                                <strong class="ps-value">RM <?= number_format($collectedFinesTotal, 2) ?></strong>
                            </div>
                        </div>

                        <div style="display:flex; gap:10px; margin-top:12px;">
                            <a href="../ManagePenalty/penaltylist.php" class="btn-secondary" style="flex:1; text-align:center;">View list</a>
                            <a href="../ManagePenalty/penaltyissue.php" class="btn-gold-full" style="flex:1; text-align:center;">Issue penalty</a>
                        </div>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <script>
        window.LAB_TECH_CHARTS = {
            weeklyLabels:   <?= json_encode($weeklyBorrowLabels) ?>,
            weeklyData:     <?= json_encode($weeklyBorrowData) ?>,
            availLabels:    <?= json_encode(array_column($availabilityCategories, 'category_name')) ?>,
            availFree:      <?= json_encode(array_map('intval', array_column($availabilityCategories, 'available_cnt'))) ?>,
            availUsed:      <?= json_encode(array_map('intval', array_column($availabilityCategories, 'borrowed_cnt'))) ?>,
            availMaint:     <?= json_encode(array_map('intval', array_column($availabilityCategories, 'maintenance_cnt'))) ?>,
            returnCounts:   <?= json_encode(array_values($returnConditionCounts)) ?>,
            penaltyLabels:  <?= json_encode(array_column($penaltyByViolation, 'type_name')) ?>,
            penaltyCounts:  <?= json_encode(array_map('intval', array_column($penaltyByViolation, 'total'))) ?>
        };
    </script>
    <script src="../shared/js/layout.js"></script>
    <script src="js/dashboard_lab_tech.js?v=1"></script>
</body>
</html>