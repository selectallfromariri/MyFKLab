<?php
/**
 * ManageVenue/bookingdboard.php - Lab Administrator Dashboard
 * Collaborates with Module 2 & Module 3 metrics with Chart.js visualizations.
 */
require_once __DIR__ . '/../shared/includes/auth.php';
require_role(['Lab Administrator']);

/* ---------- helpers ---------- */
function dbFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function dbRun(mysqli $conn, string $sql, string $types, array $params): void {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
}

function dbTableExists(mysqli $conn, string $table): bool {
    if (!preg_match('/^[A-Za-z0-9_]+$/', $table)) {
        return false;
    }
    $escaped = $conn->real_escape_string($table);
    $res = $conn->query("SHOW TABLES LIKE '{$escaped}'");
    return $res instanceof mysqli_result && $res->num_rows > 0;
}

function dbBookingCode(int $id): string {
    return 'BK-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ---------- inline confirm / cancel for pending requests ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok        = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $action    = $_POST['action'] ?? '';

    if (!$ok || $bookingId <= 0) {
        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid request', 'msg' => 'Please refresh and try again.'];
    } else {
        try {
            if ($action === 'confirm') {
                dbRun($conn, "UPDATE booking SET status = 'Confirmed' WHERE booking_id = ? AND status = 'Pending'", 'i', [$bookingId]);
                $_SESSION['flash'] = ['type' => 'success', 'title' => 'Confirmed', 'msg' => dbBookingCode($bookingId) . ' confirmed.'];
            } elseif ($action === 'cancel') {
                dbRun($conn, "UPDATE booking SET status = 'Cancelled' WHERE booking_id = ? AND status IN ('Pending','Confirmed')", 'i', [$bookingId]);
                $_SESSION['flash'] = ['type' => 'success', 'title' => 'Cancelled', 'msg' => dbBookingCode($bookingId) . ' cancelled.'];
            }
        } catch (Throwable $ex) {
            $_SESSION['flash'] = ['type' => 'error', 'title' => 'Update failed', 'msg' => 'Could not update ' . dbBookingCode($bookingId) . '.'];
        }
    }
    header('Location: bookingdboard.php');
    exit;
}

/* ---------- KPI metrics ---------- */
$bookingsToday = (int)(dbFetchAll($conn, "SELECT COUNT(*) AS n FROM booking WHERE booking_date = CURDATE() AND status <> 'Cancelled'")[0]['n'] ?? 0);
$pendingCount  = (int)(dbFetchAll($conn, "SELECT COUNT(*) AS n FROM booking WHERE status = 'Pending'")[0]['n'] ?? 0);
$pendingBadgeCount = $pendingCount;

$venueStats = dbFetchAll(
    $conn,
    "SELECT
        COUNT(*) AS total_labs,
        SUM(CASE WHEN status = 'Open' THEN 1 ELSE 0 END) AS open_labs,
        SUM(CASE WHEN status = 'Closed' THEN 1 ELSE 0 END) AS closed_labs
       FROM lab_venue"
)[0] ?? ['total_labs' => 0, 'open_labs' => 0, 'closed_labs' => 0];

$totalLabs = (int)$venueStats['total_labs'];
$openLabs  = (int)$venueStats['open_labs'];

$upcomingClosureCount = (int)(dbFetchAll(
    $conn,
    "SELECT COUNT(*) AS n FROM venue_closure WHERE end_datetime >= NOW()"
)[0]['n'] ?? 0);

$maintWsStats = dbFetchAll(
    $conn,
    "SELECT COUNT(*) AS maint_pcs, COUNT(DISTINCT venue_id) AS affected_venues
       FROM workstation
      WHERE status = 'Maintenance'"
)[0] ?? ['maint_pcs' => 0, 'affected_venues' => 0];

/* ---------- Chart 1: Bookings per day (last 7 days) ---------- */
$dayLabels = [];
$daySeries = [];
$dayMap = [];
for ($i = 6; $i >= 0; $i--) {
    $ts = strtotime("-{$i} days");
    $key = date('Y-m-d', $ts);
    $dayLabels[] = date('D', $ts);
    $dayMap[$key] = 0;
}
foreach (dbFetchAll(
    $conn,
    "SELECT booking_date, COUNT(*) AS n
       FROM booking
      WHERE booking_date BETWEEN DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND CURDATE()
        AND status <> 'Cancelled'
      GROUP BY booking_date"
) as $r) {
    $d = (string)$r['booking_date'];
    if (isset($dayMap[$d])) {
        $dayMap[$d] = (int)$r['n'];
    }
}
$daySeries = array_values($dayMap);

/* ---------- Chart 2: Most booked labs (current month) ---------- */
$labRows = dbFetchAll(
    $conn,
    "SELECT COALESCE(l.location_name, CONCAT('Venue #', v.venue_id)) AS lab_name,
            COUNT(b.booking_id) AS total_bookings
       FROM lab_venue v
       LEFT JOIN lab_location l ON l.location_id = v.location_id
       LEFT JOIN booking b
         ON b.venue_id = v.venue_id
        AND YEAR(b.booking_date) = YEAR(CURDATE())
        AND MONTH(b.booking_date) = MONTH(CURDATE())
        AND b.status <> 'Cancelled'
      GROUP BY v.venue_id, l.location_name
      ORDER BY total_bookings DESC, lab_name ASC
      LIMIT 4"
);
$labLabels = array_column($labRows, 'lab_name');
$labCounts = array_map(fn($r) => (int)$r['total_bookings'], $labRows);
$labMax    = max(1, $labCounts ? max($labCounts) : 1);

/* ---------- Chart 3: Busiest time slots ---------- */
$slotRows = dbFetchAll(
    $conn,
    "SELECT ts.slot_id, ts.start_time, ts.end_time, COUNT(b.booking_id) AS n
       FROM time_slot ts
       LEFT JOIN booking b ON b.slot_id = ts.slot_id AND b.status <> 'Cancelled'
      GROUP BY ts.slot_id, ts.start_time, ts.end_time
      ORDER BY ts.start_time ASC"
);
$slotLabels = array_map(
    fn($r) => substr((string)$r['start_time'], 0, 5) . '–' . substr((string)$r['end_time'], 0, 5),
    $slotRows
);
$slotCounts = array_map(fn($r) => (int)$r['n'], $slotRows);

/* ---------- Chart 4: Booking status (current month) ---------- */
$statusCounts = ['Pending' => 0, 'Confirmed' => 0, 'Cancelled' => 0, 'Completed' => 0];
foreach (dbFetchAll(
    $conn,
    "SELECT status, COUNT(*) AS n
       FROM booking
      WHERE YEAR(booking_date) = YEAR(CURDATE())
        AND MONTH(booking_date) = MONTH(CURDATE())
      GROUP BY status"
) as $r) {
    $st = (string)$r['status'];
    if (isset($statusCounts[$st])) {
        $statusCounts[$st] = (int)$r['n'];
    }
}
$statusTotal = array_sum($statusCounts);
$statusPct = [];
foreach ($statusCounts as $k => $v) {
    $statusPct[$k] = $statusTotal > 0 ? (int)round(($v / $statusTotal) * 100) : 0;
}

/* ---------- Pending booking requests table ---------- */
$pendingRequests = dbFetchAll(
    $conn,
    "SELECT b.booking_id, b.booking_date,
            u.name AS user_name, sp.matric_number,
            COALESCE(l.location_name, CONCAT('Venue #', b.venue_id)) AS venue_name,
            ts.start_time, ts.end_time
       FROM booking b
       JOIN users u ON u.user_id = b.user_id
       LEFT JOIN student_profile sp ON sp.user_id = u.user_id
       JOIN lab_venue v ON v.venue_id = b.venue_id
       LEFT JOIN lab_location l ON l.location_id = v.location_id
       JOIN time_slot ts ON ts.slot_id = b.slot_id
      WHERE b.status = 'Pending'
      ORDER BY b.booking_date ASC, ts.start_time ASC
      LIMIT 5"
);

/* ---------- Upcoming closures ---------- */
$upcomingClosures = dbFetchAll(
    $conn,
    "SELECT vc.closure_id, vc.start_datetime, vc.end_datetime, vc.closure_type, vc.description,
            COALESCE(l.location_name, CONCAT('Venue #', vc.venue_id)) AS venue_name
       FROM venue_closure vc
       JOIN lab_venue v ON v.venue_id = vc.venue_id
       LEFT JOIN lab_location l ON l.location_id = v.location_id
      WHERE vc.end_datetime >= NOW()
      ORDER BY vc.start_datetime ASC
      LIMIT 4"
);

/* ---------- Module 3 Penalty collection (safe optional query) ---------- */
$penaltyMonths = ['Aug', 'Sep', 'Oct', 'Nov', 'Dec', 'Jan'];
$penaltySeries = [0, 0, 0, 0, 0, 0];
$penaltyBreakdown = [
    ['label' => 'Late return', 'count' => 0, 'color' => '#1e3a8a'],
    ['label' => 'Minor lab policy breach', 'count' => 0, 'color' => '#0f766e'],
    ['label' => 'Hardware damage / loss', 'count' => 0, 'color' => '#b91c1c'],
];
$hasPenaltyTable = dbTableExists($conn, 'penalty');
if ($hasPenaltyTable) {
    try {
        $colsRes = $conn->query("SHOW COLUMNS FROM `penalty`");
        $cols = [];
        if ($colsRes instanceof mysqli_result) {
            while ($colRow = $colsRes->fetch_assoc()) {
                $cols[] = $colRow['Field'];
            }
        }
        $amtCol  = in_array('amount', $cols, true) ? 'amount' : (in_array('fine_amount', $cols, true) ? 'fine_amount' : null);
        $dateCol = in_array('created_at', $cols, true) ? 'created_at' : (in_array('issued_at', $cols, true) ? 'issued_at' : null);
        if ($amtCol && $dateCol) {
            $monthIndex = [];
            $penaltyMonths = [];
            $penaltySeries = [];
            for ($i = 5; $i >= 0; $i--) {
                $ts = strtotime("-{$i} months");
                $ym = date('Y-m', $ts);
                $monthIndex[$ym] = count($penaltyMonths);
                $penaltyMonths[] = date('M', $ts);
                $penaltySeries[] = 0.0;
            }
            foreach (dbFetchAll(
                $conn,
                "SELECT DATE_FORMAT(`{$dateCol}`, '%Y-%m') AS ym, COALESCE(SUM(`{$amtCol}`), 0) AS total
                   FROM `penalty`
                  WHERE `{$dateCol}` >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                  GROUP BY ym"
            ) as $r) {
                if (isset($monthIndex[$r['ym']])) {
                    $penaltySeries[$monthIndex[$r['ym']]] = (float)$r['total'];
                }
            }
        }
    } catch (Throwable $ignore) {
        $hasPenaltyTable = false;
    }
}

$pageTitle = 'Dashboard';
include __DIR__ . '/../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">
<style>
  .db-eyebrow { font-size: 11px; font-weight: 600; letter-spacing: .08em; color: #0f766e; text-transform: uppercase; margin-bottom: 4px; }
  .db-kpis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
  @media (max-width: 1080px) { .db-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  @media (max-width: 560px) { .db-kpis { grid-template-columns: 1fr; } }
  .db-kpi { background: #fff; border: 1px solid #e5eceb; border-radius: 14px; padding: 18px 20px; box-shadow: 0 6px 20px rgba(15, 23, 42, .04); border-top: 3px solid #0f766e; }
  .db-kpi-warn { border-top-color: #eab308; }
  .db-kpi-label { font-size: 12px; font-weight: 600; color: #64748b; }
  .db-kpi-val { font-size: 28px; font-weight: 700; color: #0f172a; margin: 6px 0 2px; }
  .db-kpi-sub { font-size: 11.5px; color: #64748b; }
  .db-charts-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 16px; margin-bottom: 18px; }
  @media (max-width: 1200px) { .db-charts-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  @media (max-width: 640px) { .db-charts-4 { grid-template-columns: 1fr; } }
  .db-card { background: #fff; border: 1px solid #e5eceb; border-radius: 16px; padding: 20px; box-shadow: 0 6px 20px rgba(15, 23, 42, .04); }
  .db-card-title { margin: 0; font-size: 14.5px; font-weight: 700; color: #0f172a; }
  .db-card-sub { margin: 2px 0 14px; font-size: 11.5px; color: #64748b; }
  .db-bar-list { display: flex; flex-direction: column; gap: 12px; margin-top: 6px; }
  .db-bar-meta { display: flex; justify-content: space-between; font-size: 12px; color: #334155; margin-bottom: 4px; }
  .db-bar-track { height: 8px; background: #e2e8f0; border-radius: 999px; overflow: hidden; }
  .db-bar-fill { height: 100%; background: #0f766e; border-radius: 999px; }
  .db-donut-wrap { display: grid; grid-template-columns: 132px 1fr; gap: 12px; align-items: center; }
  .db-donut-center { position: relative; width: 132px; height: 132px; }
  .db-donut-label { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; pointer-events: none; }
  .db-donut-label strong { font-size: 20px; color: #0f172a; line-height: 1.1; }
  .db-donut-label span { font-size: 10.5px; color: #64748b; }
  .db-legend { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 7px; font-size: 11.5px; }
  .db-legend li { display: flex; align-items: center; justify-content: space-between; gap: 6px; color: #334155; }
  .db-dot { width: 8px; height: 8px; border-radius: 50%; display: inline-block; margin-right: 6px; }
  .db-bottom { display: grid; grid-template-columns: 1fr 1.35fr; gap: 16px; margin-top: 18px; }
  @media (max-width: 980px) { .db-bottom { grid-template-columns: 1fr; } }
  .db-closure-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px solid #f1f5f9; }
  .db-closure-item:last-child { border-bottom: 0; }
  .db-closure-pill { font-size: 11px; font-weight: 600; padding: 3px 10px; border-radius: 999px; background: #fef9c3; color: #854d0e; white-space: nowrap; }
  .db-penalty-layout { display: grid; grid-template-columns: 1fr 190px; gap: 16px; align-items: center; }
  @media (max-width: 680px) { .db-penalty-layout { grid-template-columns: 1fr; } }
  .db-actions { display: flex; gap: 6px; }
  .db-btn-confirm { border: 1px solid #99f6e4; background: #f0fdfa; color: #0f766e; border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
  .db-btn-cancel { border: 1px solid #fecaca; background: #fef2f2; color: #dc2626; border-radius: 8px; padding: 5px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
</style>

<div class="db-eyebrow">Lab Administration</div>
<div class="venue-page-head">
  <div>
    <h1 class="venue-title">Dashboard</h1>
    <p class="venue-subtitle">Monitor bookings, lab usage and upcoming closures.</p>
  </div>
</div>

<?php if ($flash): ?>
  <div class="venue-banner venue-banner-<?= e($flash['type']) ?>" role="status">
    <div class="venue-banner-left">
      <div>
        <div class="venue-banner-title"><?= e($flash['title'] ?? 'Update') ?></div>
        <div class="venue-banner-msg"><?= e($flash['msg']) ?></div>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- KPI row -->
<section class="db-kpis" aria-label="Key metrics">
  <div class="db-kpi">
    <div class="db-kpi-label">Bookings today</div>
    <div class="db-kpi-val"><?= $bookingsToday ?></div>
    <div class="db-kpi-sub">Across <?= $openLabs ?> active labs</div>
  </div>
  <div class="db-kpi db-kpi-warn">
    <div class="db-kpi-label">Pending bookings</div>
    <div class="db-kpi-val"><?= $pendingCount ?></div>
    <div class="db-kpi-sub">Awaiting confirmation</div>
  </div>
  <div class="db-kpi">
    <div class="db-kpi-label">Labs open</div>
    <div class="db-kpi-val"><?= $openLabs ?> of <?= $totalLabs ?></div>
    <div class="db-kpi-sub"><?= $upcomingClosureCount ?> scheduled closure<?= $upcomingClosureCount === 1 ? '' : 's' ?></div>
  </div>
  <div class="db-kpi">
    <div class="db-kpi-label">Workstations in maintenance</div>
    <div class="db-kpi-val"><?= (int)$maintWsStats['maint_pcs'] ?></div>
    <div class="db-kpi-sub">Across <?= (int)$maintWsStats['affected_venues'] ?> venue<?= (int)$maintWsStats['affected_venues'] === 1 ? '' : 's' ?></div>
  </div>
</section>

<!-- 4 chart cards -->
<section class="db-charts-4" aria-label="Booking analytics">
  <div class="db-card">
    <h2 class="db-card-title">Bookings per day</h2>
    <p class="db-card-sub">Last 7 days</p>
    <div style="height:170px;"><canvas id="chartBookingsDay"></canvas></div>
  </div>

  <div class="db-card">
    <h2 class="db-card-title">Most booked labs</h2>
    <p class="db-card-sub">Bookings this month</p>
    <div class="db-bar-list">
      <?php if (!$labRows): ?>
        <div class="db-card-sub">No lab booking data yet.</div>
      <?php endif; ?>
      <?php foreach ($labRows as $lr):
        $cnt = (int)$lr['total_bookings'];
        $pct = (int)round(($cnt / $labMax) * 100);
      ?>
        <div>
          <div class="db-bar-meta">
            <span><?= e($lr['lab_name']) ?></span>
            <strong><?= $cnt ?></strong>
          </div>
          <div class="db-bar-track"><div class="db-bar-fill" style="width:<?= $pct ?>%;"></div></div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="db-card">
    <h2 class="db-card-title">Busiest time slots</h2>
    <p class="db-card-sub">Total bookings by slot</p>
    <div style="height:170px;"><canvas id="chartBusiestSlots"></canvas></div>
  </div>

  <div class="db-card">
    <h2 class="db-card-title">Booking status</h2>
    <p class="db-card-sub">Current month</p>
    <div class="db-donut-wrap">
      <div class="db-donut-center">
        <canvas id="chartStatusDonut"></canvas>
        <div class="db-donut-label">
          <strong><?= $statusTotal ?></strong>
          <span>bookings</span>
        </div>
      </div>
      <ul class="db-legend">
        <li><span><i class="db-dot" style="background:#eab308;"></i>Pending</span><strong><?= $statusPct['Pending'] ?>%</strong></li>
        <li><span><i class="db-dot" style="background:#0f766e;"></i>Confirmed</span><strong><?= $statusPct['Confirmed'] ?>%</strong></li>
        <li><span><i class="db-dot" style="background:#b91c1c;"></i>Cancelled</span><strong><?= $statusPct['Cancelled'] ?>%</strong></li>
        <li><span><i class="db-dot" style="background:#1e3a8a;"></i>Completed</span><strong><?= $statusPct['Completed'] ?>%</strong></li>
      </ul>
    </div>
  </div>
</section>

<!-- Pending booking requests -->
<section class="venue-table-card" aria-label="Pending booking requests">
  <header class="venue-table-head">
    <div>
      <h2 style="margin:0;">Pending booking requests</h2>
      <span style="font-size:12px; color:#64748b;">Requests requiring administrator action</span>
    </div>
    <a href="bookinglist.php?status=Pending" style="font-size:12.5px; font-weight:600; color:#0f766e; text-decoration:none;">View all</a>
  </header>
  <div class="venue-table-scroll">
    <table class="venue-table">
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
      <tbody>
        <?php if (!$pendingRequests): ?>
          <tr><td colspan="6" class="venue-empty-row">No pending booking requests right now.</td></tr>
        <?php endif; ?>
        <?php foreach ($pendingRequests as $pr):
          $bid  = (int)$pr['booking_id'];
          $code = dbBookingCode($bid);
          $slot = substr((string)$pr['start_time'], 0, 5) . '–' . substr((string)$pr['end_time'], 0, 5);
        ?>
          <tr>
            <td><strong><?= e($code) ?></strong></td>
            <td>
              <div style="font-weight:600; color:#0f172a;"><?= e($pr['user_name']) ?></div>
              <div style="font-size:11.5px; color:#64748b;"><?= e($pr['matric_number'] ?: ('ID ' . $bid)) ?></div>
            </td>
            <td><?= e($pr['venue_name']) ?></td>
            <td><?= e(date('j M Y', strtotime((string)$pr['booking_date']))) ?></td>
            <td><?= e($slot) ?></td>
            <td>
              <div class="db-actions">
                <form method="post">
                  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                  <input type="hidden" name="booking_id" value="<?= $bid ?>">
                  <input type="hidden" name="action" value="confirm">
                  <button type="submit" class="db-btn-confirm">Confirm</button>
                </form>
                <form method="post">
                  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                  <input type="hidden" name="booking_id" value="<?= $bid ?>">
                  <input type="hidden" name="action" value="cancel">
                  <button type="submit" class="db-btn-cancel">Cancel</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<!-- Bottom split: Upcoming closures & Penalty collection -->
<section class="db-bottom">
  <div class="db-card">
    <h2 class="db-card-title">Upcoming closures</h2>
    <p class="db-card-sub">Scheduled lab unavailability</p>
    <?php if (!$upcomingClosures): ?>
      <div class="db-card-sub" style="padding:18px 0;">No upcoming lab closures scheduled.</div>
    <?php endif; ?>
    <?php foreach ($upcomingClosures as $uc): ?>
      <div class="db-closure-item">
        <div>
          <div style="font-weight:600; font-size:13.5px; color:#0f172a;"><?= e($uc['venue_name']) ?></div>
          <div style="font-size:12px; color:#64748b;">
            <?= e(date('j M', strtotime((string)$uc['start_datetime']))) ?> – <?= e(date('j M Y', strtotime((string)$uc['end_datetime']))) ?>
            <?= $uc['description'] ? ' · ' . e($uc['description']) : '' ?>
          </div>
        </div>
        <span class="db-closure-pill"><?= e($uc['closure_type'] ?: 'Scheduled') ?></span>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="db-card">
    <h2 class="db-card-title">Penalty collection</h2>
    <p class="db-card-sub">Monthly fines and violation trend<?= !$hasPenaltyTable ? ' (awaiting Module 3 penalty table)' : '' ?></p>
    <div class="db-penalty-layout">
      <div style="height:175px;"><canvas id="chartPenalties"></canvas></div>
      <ul class="db-legend">
        <?php foreach ($penaltyBreakdown as $pb): ?>
          <li>
            <span><i class="db-dot" style="background:<?= e($pb['color']) ?>;"></i><?= e($pb['label']) ?></span>
            <strong><?= (int)$pb['count'] ?></strong>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function () {
  if (typeof Chart === 'undefined') return;

  const baseOpts = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { display: false } },
    scales: {
      x: { grid: { display: false }, ticks: { font: { size: 10 }, color: '#64748b' } },
      y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 }, color: '#64748b' }, grid: { color: '#f1f5f9' } }
    }
  };

  new Chart(document.getElementById('chartBookingsDay'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($dayLabels) ?>,
      datasets: [{ data: <?= json_encode($daySeries) ?>, backgroundColor: '#1e3a8a', borderRadius: 6, barPercentage: 0.55 }]
    },
    options: baseOpts
  });

  new Chart(document.getElementById('chartBusiestSlots'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($slotLabels) ?>,
      datasets: [{ data: <?= json_encode($slotCounts) ?>, backgroundColor: '#eab308', borderRadius: 6, barPercentage: 0.55 }]
    },
    options: baseOpts
  });

  new Chart(document.getElementById('chartStatusDonut'), {
    type: 'doughnut',
    data: {
      labels: ['Pending', 'Confirmed', 'Cancelled', 'Completed'],
      datasets: [{
        data: [
          <?= (int)$statusCounts['Pending'] ?>,
          <?= (int)$statusCounts['Confirmed'] ?>,
          <?= (int)$statusCounts['Cancelled'] ?>,
          <?= (int)$statusCounts['Completed'] ?>
        ],
        backgroundColor: ['#eab308', '#0f766e', '#b91c1c', '#1e3a8a'],
        borderWidth: 0
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '70%',
      plugins: { legend: { display: false } }
    }
  });

  new Chart(document.getElementById('chartPenalties'), {
    type: 'bar',
    data: {
      labels: <?= json_encode($penaltyMonths) ?>,
      datasets: [{ data: <?= json_encode($penaltySeries) ?>, backgroundColor: '#eab308', borderRadius: 6, barPercentage: 0.45 }]
    },
    options: baseOpts
  });
})();
</script>

<?php include __DIR__ . '/../shared/includes/footer.php'; ?>
