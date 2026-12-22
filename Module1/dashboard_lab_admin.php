<?php
// module1/dashboard_lab_admin.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

// Strict role guard: only Lab Administrators may access this dashboard
requireRole(['Lab Administrator']);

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
// HANDLE CONFIRM / CANCEL BOOKING POST (AJAX)
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'], $_POST['booking_id'])) {
    header('Content-Type: application/json; charset=utf-8');
    $bookingId = (int)$_POST['booking_id'];
    $action    = $_POST['action'];

    if (!in_array($action, ['confirm', 'cancel'], true) || $bookingId <= 0) {
        echo json_encode(['status' => 'error', 'message' => 'Invalid request.']);
        exit();
    }

    $newStatus = ($action === 'confirm') ? 'Confirmed' : 'Cancelled';

    try {
        $upd = $pdo->prepare("
            UPDATE lab_booking
            SET status = :status
            WHERE booking_id = :id
        ");
        $upd->execute([':status' => $newStatus, ':id' => $bookingId]);

        echo json_encode([
            'status'  => 'success',
            'message' => "Booking marked as {$newStatus}."
        ]);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to update booking status.']);
    }
    exit();
}

// =========================================================
// FETCH LIVE LAB ADMIN DATA (with safe defaults)
// =========================================================

$bookingsToday       = 0;
$pendingBookings     = 0;
$labsOpen            = 0;
$totalLabs           = 0;
$workstationsMaint   = 0;

$dailyBookingLabels  = [];
$dailyBookingData    = [];
$mostBookedLabs      = [];
$timeSlotLabels      = ['08-10', '10-12', '14-16', '16-18'];
$timeSlotData        = [0, 0, 0, 0];
$bookingStatusCounts = [
    'Pending'   => 0,
    'Confirmed' => 0,
    'Cancelled' => 0,
    'Completed' => 0,
];

$pendingBookingList  = [];
$upcomingClosures    = [];

$penaltyMonthLabels  = [];
$penaltyMonthData    = [];
$penaltyCategories   = [];

// Build last 7 days labels (e.g., Mon..Sun)
for ($i = 6; $i >= 0; $i--) {
    $dailyBookingLabels[] = date('D', strtotime("-{$i} days"));
    $dailyBookingData[]   = 0;
}

// Build last 6 months labels for penalty collection
for ($i = 5; $i >= 0; $i--) {
    $penaltyMonthLabels[] = date('M', strtotime("-{$i} months"));
    $penaltyMonthData[]   = 0;
}

// 1. Lab Locations (Open vs Total)
if (tableExists($pdo, 'lab_location')) {
    try {
        $totalLabs = (int)$pdo->query("SELECT COUNT(*) FROM lab_location")->fetchColumn();
        $labsOpen  = (int)$pdo->query("
            SELECT COUNT(*) FROM lab_location
            WHERE status IN ('Open', 'Available', 'Active')
        ")->fetchColumn();
    } catch (PDOException $e) {
        $labsOpen = $totalLabs;
    }
}

// 2. Workstations in Maintenance
if (tableExists($pdo, 'workstation')) {
    try {
        $workstationsMaint = (int)$pdo->query("
            SELECT COUNT(*) FROM workstation
            WHERE status IN ('Maintenance', 'Unavailable', 'Faulty')
        ")->fetchColumn();
    } catch (PDOException $e) {
        $workstationsMaint = 0;
    }
}

// 3. Lab Bookings KPIs, Charts & Pending Table (Module 2)
if (tableExists($pdo, 'lab_booking')) {
    try {
        $bookingsToday = (int)$pdo->query("
            SELECT COUNT(*) FROM lab_booking WHERE booking_date = CURDATE()
        ")->fetchColumn();

        $pendingBookings = (int)$pdo->query("
            SELECT COUNT(*) FROM lab_booking WHERE status = 'Pending'
        ")->fetchColumn();

        // Bookings per day (last 7 days)
        $dStmt = $pdo->query("
            SELECT booking_date, COUNT(*) AS cnt
            FROM lab_booking
            WHERE booking_date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
            GROUP BY booking_date
        ");
        $dayMap = $dStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $dailyBookingLabels = [];
        $dailyBookingData   = [];
        for ($i = 6; $i >= 0; $i--) {
            $dKey = date('Y-m-d', strtotime("-{$i} days"));
            $dailyBookingLabels[] = date('D', strtotime("-{$i} days"));
            $dailyBookingData[]   = (int)($dayMap[$dKey] ?? 0);
        }

        // Most booked labs (current month)
        if (tableExists($pdo, 'lab_location')) {
            $mbStmt = $pdo->query("
                SELECT COALESCE(l.location_name, 'Lab') AS lab_name, COUNT(*) AS cnt
                FROM lab_booking lb
                LEFT JOIN lab_location l ON lb.location_id = l.location_id
                WHERE MONTH(lb.booking_date) = MONTH(CURDATE())
                  AND YEAR(lb.booking_date) = YEAR(CURDATE())
                GROUP BY lb.location_id, l.location_name
                ORDER BY cnt DESC
                LIMIT 4
            ");
            $mostBookedLabs = $mbStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // Busiest time slots
        $tsStmt = $pdo->query("SELECT start_time FROM lab_booking");
        foreach ($tsStmt->fetchAll(PDO::FETCH_COLUMN) as $st) {
            $hour = (int)substr((string)$st, 0, 2);
            if ($hour >= 8 && $hour < 10)      $timeSlotData[0]++;
            elseif ($hour >= 10 && $hour < 13) $timeSlotData[1]++;
            elseif ($hour >= 13 && $hour < 16) $timeSlotData[2]++;
            elseif ($hour >= 16)               $timeSlotData[3]++;
        }

        // Booking status breakdown (current month)
        $stStmt = $pdo->query("
            SELECT status, COUNT(*) AS cnt
            FROM lab_booking
            WHERE MONTH(booking_date) = MONTH(CURDATE())
              AND YEAR(booking_date) = YEAR(CURDATE())
            GROUP BY status
        ");
        foreach ($stStmt->fetchAll(PDO::FETCH_ASSOC) as $sRow) {
            $key = $sRow['status'];
            if (isset($bookingStatusCounts[$key])) {
                $bookingStatusCounts[$key] = (int)$sRow['cnt'];
            }
        }

        // Pending booking requests table
        $pbStmt = $pdo->query("
            SELECT lb.booking_id, lb.booking_date, lb.start_time, lb.end_time,
                   COALESCE(u.name, 'Student') AS user_name,
                   COALESCE(sp.matric_number, '') AS matric_number,
                   COALESCE(l.location_name, 'Computing Lab') AS venue_name
            FROM lab_booking lb
            LEFT JOIN users u ON lb.user_id = u.user_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            LEFT JOIN lab_location l ON lb.location_id = l.location_id
            WHERE lb.status = 'Pending'
            ORDER BY lb.booking_date ASC, lb.start_time ASC
            LIMIT 6
        ");
        $pendingBookingList = $pbStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Keep safe defaults
    }
}

$totalBookingStatus = array_sum($bookingStatusCounts);

// 4. Upcoming Closures (Module 2)
if (tableExists($pdo, 'lab_closure')) {
    try {
        $clStmt = $pdo->query("
            SELECT c.closure_date, c.reason, c.closure_type,
                   COALESCE(l.location_name, 'All lab venues') AS venue_name
            FROM lab_closure c
            LEFT JOIN lab_location l ON c.location_id = l.location_id
            WHERE c.closure_date >= CURDATE()
            ORDER BY c.closure_date ASC
            LIMIT 4
        ");
        $upcomingClosures = $clStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $upcomingClosures = [];
    }
}

// 5. Penalty Collection (Module 4)
if (tableExists($pdo, 'penalty')) {
    try {
        $pStmt = $pdo->query("
            SELECT DATE_FORMAT(issued_at, '%Y-%m') AS ym, COALESCE(SUM(amount), 0) AS total_amt
            FROM penalty
            WHERE issued_at >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
            GROUP BY ym
        ");
        $pMap = $pStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $penaltyMonthLabels = [];
        $penaltyMonthData   = [];
        for ($i = 5; $i >= 0; $i--) {
            $mKey = date('Y-m', strtotime("-{$i} months"));
            $penaltyMonthLabels[] = date('M', strtotime("-{$i} months"));
            $penaltyMonthData[]   = (float)($pMap[$mKey] ?? 0);
        }

        $pcStmt = $pdo->query("
            SELECT COALESCE(reason, 'Policy breach') AS reason, COUNT(*) AS cnt
            FROM penalty
            GROUP BY reason
            ORDER BY cnt DESC
            LIMIT 3
        ");
        $penaltyCategories = $pcStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Keep defaults
    }
}

$maxBookedLabCount = !empty($mostBookedLabs) ? max(array_column($mostBookedLabs, 'cnt')) : 1;
$catColors = ['#1e429f', '#0b8787', '#dc2626'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lab Admin Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="css/dashboard_lab_admin.css?v=1">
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

            <!-- Lab Admin Workspace Content -->
            <main class="content-area">
                <!-- 1. Page Header Row -->
                <section class="page-header-row">
                    <div>
                        <span class="page-eyebrow">LAB ADMINISTRATION</span>
                        <h1 class="page-heading">Dashboard</h1>
                        <p class="page-subtitle">Monitor bookings, lab usage and upcoming closures.</p>
                    </div>
                </section>

                <!-- Feedback Toast / Alert -->
                <div id="adminAlert" class="admin-alert" style="display: none;"></div>

                <!-- 2. 4-Column KPI Row -->
                <section class="kpi-grid-4">
                    <div class="kpi-stat-card accent-teal">
                        <span class="kpi-label">Bookings today</span>
                        <strong class="kpi-value"><?= $bookingsToday ?></strong>
                        <span class="kpi-meta">Across <?= $labsOpen ?> active lab<?= $labsOpen === 1 ? '' : 's' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-gold">
                        <span class="kpi-label">Pending bookings</span>
                        <strong class="kpi-value" id="kpiPendingBookings"><?= $pendingBookings ?></strong>
                        <span class="kpi-meta"><?= $pendingBookings > 0 ? 'Awaiting confirmation' : 'All requests handled' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-blue">
                        <span class="kpi-label">Labs open</span>
                        <strong class="kpi-value"><?= $labsOpen ?> of <?= $totalLabs ?></strong>
                        <span class="kpi-meta"><?= count($upcomingClosures) ?> upcoming closure<?= count($upcomingClosures) === 1 ? '' : 's' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-gray">
                        <span class="kpi-label">Workstations in maintenance</span>
                        <strong class="kpi-value"><?= $workstationsMaint ?></strong>
                        <span class="kpi-meta"><?= $workstationsMaint > 0 ? 'Temporarily unavailable' : 'All stations operational' ?></span>
                    </div>
                </section>

                <!-- 3. 4-Column Charts Row -->
                <section class="charts-grid-4">
                    <!-- Bookings per day (Bar) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Bookings per day</h3>
                                <p class="panel-sub">Last 7 days</p>
                            </div>
                        </div>
                        <div class="chart-box-sm">
                            <canvas id="bookingsPerDayChart"></canvas>
                        </div>
                    </div>

                    <!-- Most booked labs (Horizontal Progress List) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Most booked labs</h3>
                                <p class="panel-sub">Bookings this month</p>
                            </div>
                        </div>
                        <?php if (empty($mostBookedLabs)): ?>
                            <p class="empty-inline">No lab bookings this month yet.</p>
                        <?php else: ?>
                            <div class="lab-rank-list">
                                <?php foreach ($mostBookedLabs as $lab): 
                                    $widthPct = max(8, round(($lab['cnt'] / $maxBookedLabCount) * 100));
                                ?>
                                <div class="lab-rank-row">
                                    <span class="lab-rank-name"><?= htmlspecialchars($lab['lab_name']) ?></span>
                                    <div class="lab-rank-track">
                                        <div class="lab-rank-fill" style="width: <?= $widthPct ?>%;"></div>
                                    </div>
                                    <strong class="lab-rank-cnt"><?= (int)$lab['cnt'] ?></strong>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Busiest time slots (Gold Bar) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Busiest time slots</h3>
                                <p class="panel-sub">Average weekly bookings</p>
                            </div>
                        </div>
                        <div class="chart-box-sm">
                            <canvas id="timeSlotsChart"></canvas>
                        </div>
                    </div>

                    <!-- Booking status (Donut) -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Booking status</h3>
                                <p class="panel-sub">Current month</p>
                            </div>
                        </div>
                        <?php if ($totalBookingStatus === 0): ?>
                            <p class="empty-inline">No bookings recorded this month.</p>
                        <?php else: ?>
                            <div class="donut-layout-sm">
                                <div class="donut-wrapper-sm">
                                    <canvas id="bookingStatusChart"></canvas>
                                    <div class="donut-center">
                                        <strong><?= $totalBookingStatus ?></strong>
                                        <span>Bookings</span>
                                    </div>
                                </div>
                                <ul class="donut-legend-sm">
                                    <li>
                                        <span class="dot" style="background:#f4c44e;"></span>
                                        <span class="legend-name">Pending</span>
                                        <strong><?= round(($bookingStatusCounts['Pending'] / $totalBookingStatus) * 100) ?>%</strong>
                                    </li>
                                    <li>
                                        <span class="dot" style="background:#0b8787;"></span>
                                        <span class="legend-name">Confirmed</span>
                                        <strong><?= round(($bookingStatusCounts['Confirmed'] / $totalBookingStatus) * 100) ?>%</strong>
                                    </li>
                                    <li>
                                        <span class="dot" style="background:#dc2626;"></span>
                                        <span class="legend-name">Cancelled</span>
                                        <strong><?= round(($bookingStatusCounts['Cancelled'] / $totalBookingStatus) * 100) ?>%</strong>
                                    </li>
                                    <li>
                                        <span class="dot" style="background:#1e429f;"></span>
                                        <span class="legend-name">Completed</span>
                                        <strong><?= round(($bookingStatusCounts['Completed'] / $totalBookingStatus) * 100) ?>%</strong>
                                    </li>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                </section>

                <!-- 4. Pending Booking Requests Table -->
                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Pending booking requests</h3>
                            <p class="panel-sub">Requests requiring administrator action</p>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Venue</th>
                                    <th>Date</th>
                                    <th>Time slot</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="pendingBookingsBody">
                                <?php if (empty($pendingBookingList)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">No pending booking requests at the moment.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($pendingBookingList as $bk): ?>
                                    <tr data-booking-id="<?= (int)$bk['booking_id'] ?>">
                                        <td><strong>BK-<?= (int)$bk['booking_id'] ?></strong></td>
                                        <td>
                                            <strong class="item-name"><?= htmlspecialchars($bk['user_name']) ?></strong>
                                            <?php if (!empty($bk['matric_number'])): ?>
                                                <span class="item-code"><?= htmlspecialchars($bk['matric_number']) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= htmlspecialchars($bk['venue_name']) ?></td>
                                        <td><?= !empty($bk['booking_date']) ? date('j M Y', strtotime($bk['booking_date'])) : '—' ?></td>
                                        <td><?= htmlspecialchars($bk['start_time']) ?>–<?= htmlspecialchars($bk['end_time']) ?></td>
                                        <td>
                                            <div class="action-btn-group">
                                                <button type="button" class="btn-confirm" data-action="confirm" data-id="<?= (int)$bk['booking_id'] ?>">Confirm</button>
                                                <button type="button" class="btn-cancel" data-action="cancel" data-id="<?= (int)$bk['booking_id'] ?>">Cancel</button>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 5. Bottom 2-Column Row: Upcoming Closures + Penalty Collection -->
                <section class="bottom-grid-2">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Upcoming closures</h3>
                                <p class="panel-sub">Scheduled lab unavailability</p>
                            </div>
                        </div>

                        <div class="closure-list">
                            <?php if (empty($upcomingClosures)): ?>
                                <p class="empty-inline-left">No upcoming lab closures scheduled.</p>
                            <?php else: ?>
                                <?php foreach ($upcomingClosures as $cl): 
                                    $typeLower = strtolower($cl['closure_type'] ?? 'maintenance');
                                    $pillClass = ($typeLower === 'holiday') ? 'info' : (($typeLower === 'operational') ? 'active' : 'warning');
                                ?>
                                <div class="closure-row">
                                    <div>
                                        <strong><?= htmlspecialchars($cl['venue_name']) ?></strong>
                                        <span>
                                            <?= !empty($cl['closure_date']) ? date('j M', strtotime($cl['closure_date'])) . ' · ' : '' ?>
                                            <?= htmlspecialchars($cl['reason'] ?? 'Scheduled closure') ?>
                                        </span>
                                    </div>
                                    <span class="status-pill <?= $pillClass ?>"><?= htmlspecialchars($cl['closure_type'] ?? 'Maintenance') ?></span>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Penalty collection</h3>
                                <p class="panel-sub">Monthly fines and violation trend</p>
                            </div>
                        </div>

                        <div class="penalty-collection-layout">
                            <div class="chart-box-sm">
                                <canvas id="penaltyCollectionChart"></canvas>
                            </div>

                            <?php if (!empty($penaltyCategories)): ?>
                            <ul class="penalty-breakdown-list">
                                <?php foreach ($penaltyCategories as $idx => $pc): ?>
                                <li>
                                    <span class="dot" style="background: <?= $catColors[$idx % count($catColors)] ?>;"></span>
                                    <span class="legend-name"><?= htmlspecialchars($pc['reason']) ?></span>
                                    <strong><?= (int)$pc['cnt'] ?></strong>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <script>
        window.LAB_ADMIN_CHARTS = {
            dailyLabels:   <?= json_encode($dailyBookingLabels) ?>,
            dailyData:     <?= json_encode($dailyBookingData) ?>,
            slotLabels:    <?= json_encode($timeSlotLabels) ?>,
            slotData:      <?= json_encode($timeSlotData) ?>,
            statusCounts:  <?= json_encode(array_values($bookingStatusCounts)) ?>,
            penaltyLabels: <?= json_encode($penaltyMonthLabels) ?>,
            penaltyData:   <?= json_encode($penaltyMonthData) ?>
        };
    </script>
    <script src="../shared/js/layout.js"></script>
    <script src="js/dashboard_lab_admin.js?v=1"></script>
</body>
</html>