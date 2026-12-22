<?php
// Module 3/borrowing_summary.php (Student: Borrowing Summary & Analytics)
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once '../shared/includes/db.php';
require_once '../shared/includes/auth.php';

$user            = requireRole(['Student']);
$CURRENT_USER_ID = $user['user_id'];
$activePage      = 'borrowing_summary';
$pageCrumb       = 'Borrowing summary';

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

$range = $_GET['range'] ?? '6m';

$stmt = $pdo->prepare(
    "SELECT
        COUNT(*) AS total_borrowed,
        SUM(CASE WHEN b.status = 'Returned' AND (br.actual_return_at IS NULL OR br.actual_return_at <= b.expected_return_at) THEN 1 ELSE 0 END) AS returned_on_time,
        SUM(CASE WHEN b.status IN ('Pending', 'Confirmed', 'Borrowed') THEN 1 ELSE 0 END) AS currently_active,
        SUM(CASE WHEN b.status = 'Borrowed' AND TIMESTAMPDIFF(HOUR, NOW(), b.expected_return_at) <= 48 THEN 1 ELSE 0 END) AS due_within_48h,
        SUM(CASE WHEN b.status = 'Missing' OR (br.actual_return_at IS NOT NULL AND br.actual_return_at > b.expected_return_at) THEN 1 ELSE 0 END) AS late_returns,
        COALESCE(SUM(
            GREATEST(0, TIMESTAMPDIFF(HOUR, COALESCE(b.pickup_at, b.requested_at), COALESCE(br.actual_return_at, b.expected_return_at)))
        ), 0) AS total_hours
     FROM borrowing b
     LEFT JOIN borrowing_return br ON br.borrowing_id = b.borrowing_id
     WHERE b.user_id = :uid"
);
$stmt->execute([':uid' => $CURRENT_USER_ID]);
$kpi = $stmt->fetch() ?: [];

$totalBorrowed   = (int)($kpi['total_borrowed'] ?? 0);
$returnedOnTime  = (int)($kpi['returned_on_time'] ?? 0);
$currentlyActive = (int)($kpi['currently_active'] ?? 0);
$dueWithin48h    = (int)($kpi['due_within_48h'] ?? 0);
$lateReturns     = (int)($kpi['late_returns'] ?? 0);
$totalHours      = (int)($kpi['total_hours'] ?? 0);
$onTimeRate      = $totalBorrowed > 0 ? (int)round(($returnedOnTime / $totalBorrowed) * 100) : 100;

$monthsCount = ($range === '3m') ? 3 : 6;
$monthBuckets = [];
for ($i = $monthsCount - 1; $i >= 0; $i--) {
    $ts = strtotime("first day of -{$i} months");
    $ym = date('Y-m', $ts);
    $monthBuckets[$ym] = ['label' => date('M', $ts), 'count' => 0];
}

$mStmt = $pdo->prepare("SELECT DATE_FORMAT(requested_at, '%Y-%m') AS ym, COUNT(*) AS cnt FROM borrowing WHERE user_id = :uid GROUP BY ym");
$mStmt->execute([':uid' => $CURRENT_USER_ID]);
foreach ($mStmt->fetchAll() as $r) {
    if (isset($monthBuckets[$r['ym']])) $monthBuckets[$r['ym']]['count'] = (int)$r['cnt'];
}

$maxMonthVal = 1;
foreach ($monthBuckets as $b) {
    if ($b['count'] > $maxMonthVal) $maxMonthVal = $b['count'];
}

$catStmt = $pdo->prepare(
    "SELECT COALESCE(c.category_name, 'General') AS cat_name, COUNT(*) AS item_cnt
     FROM borrowing b
     JOIN equipment e ON b.equipment_id = e.equipment_id
     LEFT JOIN equipment_category c ON e.category_id = c.category_id
     WHERE b.user_id = :uid
     GROUP BY cat_name
     ORDER BY item_cnt DESC"
);
$catStmt->execute([':uid' => $CURRENT_USER_ID]);
$catRows = $catStmt->fetchAll();

$maxCatVal = 1;
foreach ($catRows as $cr) {
    if ((int)$cr['item_cnt'] > $maxCatVal) $maxCatVal = (int)$cr['item_cnt'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borrowing summary — MyFKLab</title>
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-shell">
    <?php include '../shared/includes/sidebar.php'; ?>
    <div class="main-wrapper">
        <?php include '../shared/includes/header.php'; ?>

        <main class="content-area">
            <div class="portal-eyebrow">STUDENT PORTAL</div>
            <h1 class="page-heading">Borrowing summary</h1>
            <p class="page-subtitle">A personal overview of your equipment borrowing activity (<?= $totalHours ?> hrs total).</p>

            <div class="kpi-grid">
                <div class="kpi-card"><div class="kpi-icon">📦</div><div><div class="kpi-label">Total borrowed</div><div class="kpi-num"><?= $totalBorrowed ?></div><div class="kpi-sub"><?= $totalHours ?> hrs logged</div></div></div>
                <div class="kpi-card"><div class="kpi-icon">✓</div><div><div class="kpi-label">Returned on time</div><div class="kpi-num"><?= $returnedOnTime ?></div><div class="kpi-sub"><?= $onTimeRate ?>% return rate</div></div></div>
                <div class="kpi-card"><div class="kpi-icon">🕒</div><div><div class="kpi-label">Currently active</div><div class="kpi-num"><?= $currentlyActive ?></div><div class="kpi-sub"><?= $dueWithin48h ?> due within 48h</div></div></div>
                <div class="kpi-card"><div class="kpi-icon">⚠️</div><div><div class="kpi-label">Late / missing</div><div class="kpi-num"><?= $lateReturns ?></div><div class="kpi-sub">Across all loans</div></div></div>
            </div>

            <div class="charts-grid">
                <section class="section-card" style="margin-bottom:0;">
                    <div class="chart-header-flex">
                        <div>
                            <div class="section-card-title">Borrowing activity</div>
                            <div class="section-card-sub" style="margin-bottom:0;">Equipment borrowed over recent months</div>
                        </div>
                        <form method="GET" action="borrowing_summary.php">
                            <select name="range" class="filter-select" onchange="this.form.submit()">
                                <option value="6m" <?= $range === '6m' ? 'selected' : '' ?>>Last 6 months</option>
                                <option value="3m" <?= $range === '3m' ? 'selected' : '' ?>>Last 3 months</option>
                            </select>
                        </form>
                    </div>
                    <div class="bar-chart-area">
                        <?php foreach ($monthBuckets as $bucket):
                            $heightPct = $bucket['count'] > 0 ? max(14, (int)round(($bucket['count'] / $maxMonthVal) * 100)) : 8;
                        ?>
                            <div class="bar-col">
                                <div class="bar-fill" style="height: <?= $heightPct ?>%;" title="<?= e($bucket['label']) ?>: <?= (int)$bucket['count'] ?>"></div>
                                <div class="bar-label"><?= e($bucket['label']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="bar-chart-spacer"></div>
                </section>

                <section class="section-card" style="margin-bottom:0;">
                    <div class="section-card-title">Equipment categories</div>
                    <div class="section-card-sub">Your most borrowed item types</div>
                    <?php if (empty($catRows)): ?>
                        <p class="section-card-sub" style="margin:0;">No category borrowing data yet.</p>
                    <?php else: ?>
                        <div class="cat-progress-list">
                            <?php foreach ($catRows as $cr):
                                $widthPct = max(12, (int)round(((int)$cr['item_cnt'] / $maxCatVal) * 100));
                            ?>
                                <div>
                                    <div class="cat-row-top">
                                        <span class="cat-name"><?= e($cr['cat_name']) ?></span>
                                        <span class="cat-count"><?= (int)$cr['item_cnt'] ?> items</span>
                                    </div>
                                    <div class="cat-track"><div class="cat-fill" style="width: <?= $widthPct ?>%;"></div></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <section class="performance-banner" style="margin-top:16px;">
                <div class="perf-left">
                    <div class="perf-icon">📊</div>
                    <div>
                        <div class="perf-tag">RETURN PERFORMANCE</div>
                        <div class="perf-title"><?= $onTimeRate >= 80 ? 'Excellent borrowing record' : 'Keep an eye on return dates' ?></div>
                        <div class="perf-desc">You returned <?= $returnedOnTime ?> of <?= max(1, $totalBorrowed) ?> items on time (<?= $totalHours ?> hrs borrowed).</div>
                    </div>
                </div>
                <div>
                    <div class="perf-rate"><?= $onTimeRate ?>%</div>
                    <div class="perf-rate-sub">On-time rate</div>
                </div>
            </section>
        </main>
    </div>
</div>
<script src="../shared/js/layout.js"></script>
<script src="app.js"></script>
</body>
</html>
