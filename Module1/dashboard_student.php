<?php
// module1/dashboard_student.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

// Strict role guard: only Students may access this dashboard
requireRole(['Student']);

$userId = (int)$_SESSION['user_id'];
$pageTitle = 'Dashboard';
$activePage = 'dashboard';

// Helper: Check if a table exists in the current database (prevents crashes if Module 2/3/4 tables aren't imported yet)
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
// FETCH REAL STUDENT DATA FROM DATABASE
// =========================================================

// 1. Student Profile
$stuStmt = $pdo->prepare("
    SELECT u.user_id, u.name, u.email, u.status,
           sp.matric_number, sp.enrollment_status,
           ap.program_name, ap.study_level
    FROM users u
    LEFT JOIN student_profile sp ON u.user_id = sp.user_id
    LEFT JOIN academic_program ap ON sp.program_id = ap.program_id
    WHERE u.user_id = :uid
    LIMIT 1
");
$stuStmt->execute([':uid' => $userId]);
$student = $stuStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$studentName      = $student['name'] ?? $_SESSION['name'] ?? 'Student';
$studentFirstName = explode(' ', trim($studentName))[0] ?: 'Student';
$matricNumber     = $student['matric_number'] ?? null;

// 2. Verification Documents (Module 1)
$docStats = ['total_docs' => 0, 'approved_docs' => 0, 'pending_docs' => 0];
if (tableExists($pdo, 'student_document')) {
    $docStmt = $pdo->prepare("
        SELECT 
            COUNT(*) AS total_docs,
            SUM(CASE WHEN review_status = 'Approved' THEN 1 ELSE 0 END) AS approved_docs,
            SUM(CASE WHEN review_status = 'Pending' THEN 1 ELSE 0 END) AS pending_docs
        FROM student_document
        WHERE user_id = :uid
    ");
    $docStmt->execute([':uid' => $userId]);
    $docStats = $docStmt->fetch(PDO::FETCH_ASSOC) ?: $docStats;
}

// 3. Active Borrowed Items & Borrowing KPIs (Module 3)
//    Adjust table/column names below if your Module 3 schema differs.
$activeBorrowings   = [];
$dueSoonCount       = 0;
$dueSoonItem        = null;
$totalHoursBorrowed = 0;
$hoursPerMonth      = ['labels' => [], 'data' => []];
$categoryCounts     = [];

// Build last 6 months labels (e.g., Jul, Aug, Sep, Oct, Nov, Dec)
for ($i = 5; $i >= 0; $i--) {
    $mKey = date('Y-m', strtotime("-{$i} months"));
    $hoursPerMonth['labels'][] = date('M', strtotime("-{$i} months"));
    $hoursPerMonth['data'][$mKey] = 0;
}

if (tableExists($pdo, 'borrowing') && tableExists($pdo, 'equipment')) {
    try {
        // Active borrowed items
        $bStmt = $pdo->prepare("
            SELECT b.borrowing_id, b.borrow_date, b.due_date, b.status,
                   e.equipment_name, e.serial_number,
                   COALESCE(c.category_name, 'Other') AS category_name
            FROM borrowing b
            INNER JOIN equipment e ON b.equipment_id = e.equipment_id
            LEFT JOIN equipment_category c ON e.category_id = c.category_id
            WHERE b.user_id = :uid AND b.status IN ('Active', 'Borrowed', 'Approved', 'Overdue')
            ORDER BY b.due_date ASC
        ");
        $bStmt->execute([':uid' => $userId]);
        $activeBorrowings = $bStmt->fetchAll(PDO::FETCH_ASSOC);

        $now = new DateTime();
        foreach ($activeBorrowings as &$item) {
            if (!empty($item['due_date'])) {
                $due = new DateTime($item['due_date']);
                $diffSeconds = $due->getTimestamp() - $now->getTimestamp();
                $item['is_overdue'] = ($diffSeconds < 0);
                $item['is_due_soon'] = ($diffSeconds >= 0 && $diffSeconds <= 48 * 3600);

                if ($item['is_due_soon'] || $item['is_overdue']) {
                    $dueSoonCount++;
                    if ($dueSoonItem === null) {
                        $dueSoonItem = $item;
                    }
                }

                $absDiff = abs($diffSeconds);
                $days  = floor($absDiff / 86400);
                $hours = floor(($absDiff % 86400) / 3600);
                if ($item['is_overdue']) {
                    $item['time_remaining'] = "Overdue by {$days}d {$hours}h";
                } else {
                    $item['time_remaining'] = ($days > 0 ? "{$days} day" . ($days > 1 ? 's' : '') . " " : '') . "{$hours} hour" . ($hours != 1 ? 's' : '');
                }
            } else {
                $item['is_overdue'] = false;
                $item['is_due_soon'] = false;
                $item['time_remaining'] = '—';
            }
        }
        unset($item);

        // Total hours borrowed (all borrowings by this student)
        $hStmt = $pdo->prepare("
            SELECT borrow_date, COALESCE(return_date, due_date, NOW()) AS end_date
            FROM borrowing
            WHERE user_id = :uid
        ");
        $hStmt->execute([':uid' => $userId]);
        $allBorrowings = $hStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($allBorrowings as $row) {
            if (empty($row['borrow_date'])) continue;
            $start = strtotime($row['borrow_date']);
            $end   = strtotime($row['end_date']);
            $hrs   = max(0, round(($end - $start) / 3600));
            $totalHoursBorrowed += $hrs;

            $mKey = date('Y-m', $start);
            if (isset($hoursPerMonth['data'][$mKey])) {
                $hoursPerMonth['data'][$mKey] += $hrs;
            }
        }

        // Borrowings by category
        $cStmt = $pdo->prepare("
            SELECT COALESCE(c.category_name, 'Other') AS category_name, COUNT(*) AS total
            FROM borrowing b
            INNER JOIN equipment e ON b.equipment_id = e.equipment_id
            LEFT JOIN equipment_category c ON e.category_id = c.category_id
            WHERE b.user_id = :uid
            GROUP BY c.category_name
            ORDER BY total DESC
        ");
        $cStmt->execute([':uid' => $userId]);
        $categoryCounts = $cStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // Keep empty defaults if column names differ
    }
}

$totalBorrowingsCount = array_sum(array_column($categoryCounts, 'total'));

// 4. Upcoming Lab Bookings (Module 2)
//    Adjust table/column names below if your Module 2 schema differs.
$upcomingBookings = [];
if (tableExists($pdo, 'lab_booking')) {
    try {
        $bkStmt = $pdo->prepare("
            SELECT lb.booking_id, lb.booking_date, lb.start_time, lb.end_time, lb.status,
                   COALESCE(l.location_name, 'Computing Lab') AS location_name,
                   COALESCE(l.room_number, '') AS room_number
            FROM lab_booking lb
            LEFT JOIN lab_location l ON lb.location_id = l.location_id
            WHERE lb.user_id = :uid AND lb.booking_date >= CURDATE()
              AND lb.status IN ('Confirmed', 'Approved', 'Pending')
            ORDER BY lb.booking_date ASC, lb.start_time ASC
            LIMIT 4
        ");
        $bkStmt->execute([':uid' => $userId]);
        $upcomingBookings = $bkStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $upcomingBookings = [];
    }
}

// 5. Penalties & Demerit Points (Module 4)
//    Adjust table/column names below if your Module 4 schema differs.
$demeritPoints    = 0;
$outstandingFine  = 0.00;
$latestPenalty    = null;

if (tableExists($pdo, 'penalty')) {
    try {
        $pStmt = $pdo->prepare("
            SELECT 
                COALESCE(SUM(CASE WHEN status IN ('Unpaid', 'Pending', 'Active') THEN amount ELSE 0 END), 0) AS unpaid_amount,
                COALESCE(SUM(demerit_points), 0) AS total_demerit
            FROM penalty
            WHERE user_id = :uid
        ");
        $pStmt->execute([':uid' => $userId]);
        $pSummary = $pStmt->fetch(PDO::FETCH_ASSOC);
        $outstandingFine = (float)($pSummary['unpaid_amount'] ?? 0);
        $demeritPoints   = (int)($pSummary['total_demerit'] ?? 0);

        $lpStmt = $pdo->prepare("
            SELECT reason, amount, issued_at
            FROM penalty
            WHERE user_id = :uid AND status IN ('Unpaid', 'Pending', 'Active')
            ORDER BY issued_at DESC
            LIMIT 1
        ");
        $lpStmt->execute([':uid' => $userId]);
        $latestPenalty = $lpStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    } catch (PDOException $e) {
        // Keep defaults if column names differ
    }
}

// =========================================================
// HANDLE AJAX JSON REQUEST (used by dashboard_student.js)
// =========================================================
$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status' => 'success',
        'user' => [
            'user_id'           => $userId,
            'name'              => $studentName,
            'email'             => $student['email'] ?? $_SESSION['email'] ?? '',
            'role_name'         => 'Student',
            'matric_number'     => $matricNumber,
            'program_name'      => $student['program_name'] ?? null,
            'study_level'       => $student['study_level'] ?? null,
            'enrollment_status' => $student['enrollment_status'] ?? 'Active'
        ],
        'documents' => [
            'total'    => (int)($docStats['total_docs'] ?? 0),
            'approved' => (int)($docStats['approved_docs'] ?? 0),
            'pending'  => (int)($docStats['pending_docs'] ?? 0)
        ]
    ]);
    exit();
}

$donutColors = ['#1d4ed8', '#0b8787', '#f4c44e', '#dc2626', '#6b7280'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="css/dashboard_student.css?v=4">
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

            <!-- Student Workspace Content -->
            <main class="content-area">
                <!-- 1. Original Teal Welcome Hero Banner -->
                <section class="student-hero">
                    <div class="student-hero-copy">
                        <span class="hero-date" id="studentHeroDate"><?= strtoupper(date('l, j F Y')) ?></span>
                        <h1 id="studentWelcomeTitle">Welcome back, <?= htmlspecialchars($studentFirstName) ?></h1>
                        <p>Book a lab, manage your equipment loans and keep track of your faculty activities.</p>
                    </div>
                    <div class="student-hero-emblem" aria-hidden="true">
                        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                            <path d="M9 22v-4h6v4"></path>
                            <line x1="8" y1="6" x2="10" y2="6"></line>
                            <line x1="14" y1="6" x2="16" y2="6"></line>
                            <line x1="8" y1="10" x2="10" y2="10"></line>
                            <line x1="14" y1="10" x2="16" y2="10"></line>
                            <line x1="8" y1="14" x2="10" y2="14"></line>
                            <line x1="14" y1="14" x2="16" y2="14"></line>
                        </svg>
                    </div>
                </section>

                <!-- 2. Due-Soon Alert Banner (only shown when an item is due soon or overdue) -->
                <?php if ($dueSoonItem): ?>
                <section class="due-alert-banner">
                    <div class="due-alert-left">
                        <div class="due-alert-icon">!</div>
                        <div>
                            <strong>
                                <?= htmlspecialchars($dueSoonItem['equipment_name']) ?>
                                <?= $dueSoonItem['is_overdue'] ? 'is overdue' : 'is due soon' ?>
                                (<?= date('j M Y, g:i A', strtotime($dueSoonItem['due_date'])) ?>)
                            </strong>
                            <span>Return it to the equipment counter <?= $dueSoonItem['is_overdue'] ? 'immediately' : 'before the deadline' ?> to avoid a penalty.</span>
                        </div>
                    </div>
                    <a href="../module3/my_borrowing.php" class="btn-alert-outline">View borrowing</a>
                </section>
                <?php endif; ?>

                <!-- 3. 4-Column KPI Row -->
                <section class="kpi-grid-4">
                    <div class="kpi-stat-card accent-teal">
                        <span class="kpi-label">Active borrowings</span>
                        <strong class="kpi-value"><?= count($activeBorrowings) ?></strong>
                        <span class="kpi-meta"><?= count($activeBorrowings) > 0 ? 'Equipment currently with you' : 'No active equipment loans' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-gold">
                        <span class="kpi-label">Due within 48 hours</span>
                        <strong class="kpi-value"><?= $dueSoonCount ?></strong>
                        <span class="kpi-meta"><?= $dueSoonCount > 0 ? 'Requires your attention' : 'All loans on schedule' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-blue">
                        <span class="kpi-label">Total hours borrowed</span>
                        <strong class="kpi-value"><?= $totalHoursBorrowed ?> h</strong>
                        <span class="kpi-meta">This academic semester</span>
                    </div>

                    <div class="kpi-stat-card accent-amber">
                        <div class="kpi-top-row">
                            <span class="kpi-label">Demerit points</span>
                            <?php if ($demeritPoints >= 20): ?>
                                <span class="status-pill warning">Critical</span>
                            <?php elseif ($demeritPoints > 0): ?>
                                <span class="status-pill warning">Warning</span>
                            <?php else: ?>
                                <span class="status-pill active">Clear</span>
                            <?php endif; ?>
                        </div>
                        <strong class="kpi-value"><?= $demeritPoints ?></strong>
                        <span class="kpi-meta">30 points limits borrowing</span>
                    </div>
                </section>

                <!-- 4. Active Borrowed Items Table -->
                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Active borrowed items</h3>
                            <p class="panel-sub">Equipment currently checked out to your account</p>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th>Borrowed on</th>
                                    <th>Due date</th>
                                    <th>Time remaining</th>
                                    <th>Status</th>
                                    <th>QR code</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($activeBorrowings)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: #6b7280; padding: 28px 14px;">
                                        No active borrowed items right now. <a href="../module3/borrow_equipment.php" style="color: #0b6e6e; font-weight: 600; text-decoration: none;">Browse equipment</a>
                                    </td>
                                </tr>
                                <?php else: ?>
                                    <?php foreach ($activeBorrowings as $item): ?>
                                    <tr>
                                        <td>
                                            <strong class="item-name"><?= htmlspecialchars($item['equipment_name']) ?></strong>
                                            <span class="item-code"><?= htmlspecialchars($item['serial_number'] ?? '') ?></span>
                                        </td>
                                        <td><?= !empty($item['borrow_date']) ? date('j M Y', strtotime($item['borrow_date'])) : '—' ?></td>
                                        <td><?= !empty($item['due_date']) ? date('j M Y, g:i A', strtotime($item['due_date'])) : '—' ?></td>
                                        <td>
                                            <?php if ($item['is_due_soon'] || $item['is_overdue']): ?>
                                                <span class="time-urgent"><?= htmlspecialchars($item['time_remaining']) ?></span>
                                            <?php else: ?>
                                                <?= htmlspecialchars($item['time_remaining']) ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <?php if ($item['is_overdue']): ?>
                                                <span class="status-pill warning">Overdue</span>
                                            <?php elseif ($item['is_due_soon']): ?>
                                                <span class="status-pill warning">Due soon</span>
                                            <?php else: ?>
                                                <span class="status-pill active">Active</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><a href="../module3/my_borrowing.php" class="btn-qr-pill">View QR</a></td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 5. 2-Column Charts Row -->
                <section class="charts-grid-2">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Hours borrowed per month</h3>
                                <p class="panel-sub">Last 6 months</p>
                            </div>
                        </div>
                        <div class="chart-box">
                            <canvas id="hoursBarChart"></canvas>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Borrowings by category</h3>
                                <p class="panel-sub">Current academic semester</p>
                            </div>
                        </div>
                        <div class="donut-layout">
                            <?php if ($totalBorrowingsCount === 0): ?>
                                <p style="color: #6b7280; font-size: 0.85rem; padding: 24px 0;">No borrowing history recorded yet.</p>
                            <?php else: ?>
                                <div class="donut-wrapper">
                                    <canvas id="categoryDonutChart"></canvas>
                                    <div class="donut-center">
                                        <strong><?= $totalBorrowingsCount ?></strong>
                                        <span>Borrowings</span>
                                    </div>
                                </div>
                                <ul class="donut-legend">
                                    <?php foreach ($categoryCounts as $idx => $cat): 
                                        $pct = round(($cat['total'] / $totalBorrowingsCount) * 100);
                                        $color = $donutColors[$idx % count($donutColors)];
                                    ?>
                                    <li>
                                        <span class="legend-dot" style="background: <?= $color ?>;"></span>
                                        <span class="legend-name"><?= htmlspecialchars($cat['category_name']) ?></span>
                                        <strong><?= $pct ?>%</strong>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- 6. Bottom 2-Column Row: Upcoming Bookings + Penalties -->
                <section class="bottom-grid-2">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Upcoming lab bookings</h3>
                                <p class="panel-sub">Next confirmed reservations</p>
                            </div>
                            <a href="../ManageVenue/bookingnew.php" class="btn-gold-sm"> + Book a lab</a>
                        </div>

                        <div class="booking-list">
                            <?php if (empty($upcomingBookings)): ?>
                                <p style="color: #6b7280; font-size: 0.85rem; padding: 14px 0;">You have no upcoming lab bookings.</p>
                            <?php else: ?>
                                <?php foreach ($upcomingBookings as $bk): 
                                    $bDate = strtotime($bk['booking_date']);
                                    $statusClass = (strtolower($bk['status']) === 'pending') ? 'warning' : 'confirmed';
                                ?>
                                <div class="booking-row">
                                    <div class="date-tile">
                                        <span class="date-day"><?= date('d', $bDate) ?></span>
                                        <span class="date-month"><?= strtoupper(date('M', $bDate)) ?></span>
                                    </div>
                                    <div class="booking-info">
                                        <strong><?= htmlspecialchars($bk['location_name']) ?></strong>
                                        <span>
                                            <?= htmlspecialchars($bk['start_time']) ?> – <?= htmlspecialchars($bk['end_time']) ?>
                                            <?= !empty($bk['room_number']) ? ' · ' . htmlspecialchars($bk['room_number']) : '' ?>
                                        </span>
                                    </div>
                                    <span class="status-pill <?= $statusClass ?>"><?= htmlspecialchars($bk['status']) ?></span>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="panel-card penalty-card">
                        <div class="panel-header">
                            <div>
                                <h3>Penalties</h3>
                                <p class="panel-sub">Account standing</p>
                            </div>
                        </div>

                        <div class="penalty-body">
                            <span class="penalty-label">Outstanding fine</span>
                            <strong class="penalty-amount" style="<?= $outstandingFine <= 0 ? 'color:#0b6e6e;' : '' ?>">
                                RM <?= number_format($outstandingFine, 2) ?>
                            </strong>
                            <?php if ($latestPenalty): ?>
                                <span class="penalty-note">
                                    <?= htmlspecialchars($latestPenalty['reason'] ?? 'Equipment penalty') ?>
                                    <?= !empty($latestPenalty['issued_at']) ? ' issued on ' . date('j F Y', strtotime($latestPenalty['issued_at'])) : '' ?>
                                </span>
                            <?php else: ?>
                                <span class="penalty-note">No outstanding penalties. Your account is clear.</span>
                            <?php endif; ?>
                        </div>

                        <a href="../ManagePenalty/penaltymy.php" class="penalty-link">View penalty details</a>
                    </div>
                </section>
            </main>
        </div>

        <!-- Floating Help Button -->
        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>MyFKLab Student Portal</strong>
                <p>Use the left navigation menu to manage your profile, upload verification documents, or book labs.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Dashboard help">?</button>
        </div>
    </div>

    <script src="../shared/js/layout.js"></script>
    <script src="js/dashboard_student.js?v=4"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const barLabels = <?= json_encode($hoursPerMonth['labels']) ?>;
            const barData   = <?= json_encode(array_values($hoursPerMonth['data'])) ?>;

            const barCtx = document.getElementById('hoursBarChart');
            if (barCtx) {
                new Chart(barCtx, {
                    type: 'bar',
                    data: {
                        labels: barLabels,
                        datasets: [{
                            label: 'Hours',
                            data: barData,
                            backgroundColor: '#1e429f',
                            borderRadius: 6,
                            barThickness: 28
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: { legend: { display: false } },
                        scales: {
                            x: { grid: { display: false }, border: { display: false } },
                            y: { display: false, beginAtZero: true }
                        }
                    }
                });
            }

            const catLabels = <?= json_encode(array_column($categoryCounts, 'category_name')) ?>;
            const catData   = <?= json_encode(array_map('intval', array_column($categoryCounts, 'total'))) ?>;
            const donutCtx  = document.getElementById('categoryDonutChart');

            if (donutCtx && catData.length > 0) {
                new Chart(donutCtx, {
                    type: 'doughnut',
                    data: {
                        labels: catLabels,
                        datasets: [{
                            data: catData,
                            backgroundColor: <?= json_encode($donutColors) ?>.slice(0, catData.length),
                            borderWidth: 0,
                            hoverOffset: 4
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        cutout: '70%',
                        plugins: { legend: { display: false } }
                    }
                });
            }
        });
    </script>
</body>
</html>