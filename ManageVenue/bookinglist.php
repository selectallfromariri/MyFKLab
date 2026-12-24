<?php
/**
 * ManageVenue/bookinglist.php  -  "All bookings" (Lab Administrator)
 * auth.php loads db.php, which gives us $conn (mysqli) and e().
 */
require_once __DIR__ . '/../shared/includes/auth.php';
require_role(['Lab Administrator', 'System Administrator']);

/* ---------- helpers ---------- */
function bookingCode(int $id): string { return 'BK-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT); }

function fetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function runQuery(mysqli $conn, string $sql, string $types, array $params): void {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
}

if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ---------- handle actions: confirm / cancel / delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok  = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    $id  = (int)($_POST['booking_id'] ?? 0);
    $act = $_POST['action'] ?? '';

    if (!$ok || $id <= 0) {
        $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Invalid request. Please try again.'];
    } else {
        try {
            switch ($act) {
                case 'confirm':
                    runQuery($conn, "UPDATE booking SET status='Confirmed' WHERE booking_id=? AND status='Pending'", 'i', [$id]);
                    $_SESSION['flash'] = ['type' => 'success', 'msg' => bookingCode($id) . ' confirmed.'];
                    break;
                case 'cancel':
                    runQuery($conn, "UPDATE booking SET status='Cancelled' WHERE booking_id=? AND status IN ('Pending','Confirmed')", 'i', [$id]);
                    $_SESSION['flash'] = ['type' => 'success', 'msg' => bookingCode($id) . ' cancelled.'];
                    break;
                case 'delete':
                    $conn->begin_transaction();
                    runQuery($conn, "DELETE FROM check_in_record WHERE booking_id=?", 'i', [$id]);
                    runQuery($conn, "DELETE FROM booking WHERE booking_id=?", 'i', [$id]);
                    $conn->commit();
                    $_SESSION['flash'] = ['type' => 'success', 'msg' => bookingCode($id) . ' deleted.'];
                    break;
            }
        } catch (Throwable $ex) {
            try { $conn->rollback(); } catch (Throwable $ignore) {}
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'Could not update ' . bookingCode($id) . '.'];
        }
    }
    header('Location: bookinglist.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : ''));
    exit;
}

/* ---------- filters ---------- */
$q       = trim($_GET['q'] ?? '');
$date    = trim($_GET['date'] ?? '');
$venueId = (int)($_GET['venue'] ?? 0);
$status  = trim($_GET['status'] ?? '');

$validStatuses = ['Pending', 'Confirmed', 'Cancelled', 'Completed'];
if (!in_array($status, $validStatuses, true)) $status = '';
if ($date !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) $date = '';

/* ---------- summary cards ---------- */
$counts = array_fill_keys($validStatuses, 0);
foreach (fetchAll($conn, "SELECT status, COUNT(*) AS n FROM booking GROUP BY status") as $r) {
    $counts[$r['status']] = (int)$r['n'];
}
$total = array_sum($counts);
$pendingBadgeCount = $counts['Pending'];

/* ---------- venue dropdown ---------- */
$venues = fetchAll($conn,
    "SELECT v.venue_id, l.location_name
       FROM lab_venue v
       JOIN lab_location l ON l.location_id = v.location_id
   ORDER BY l.location_name");

/* ---------- bookings query ---------- */
$sql = "SELECT b.booking_id, b.booking_date, b.purpose, b.status, b.workstation_id,
               u.user_id, u.name AS user_name, sp.matric_number,
               l.location_name AS venue_name,
               ts.start_time, ts.end_time,
               w.workstation_code
          FROM booking b
          JOIN users u        ON u.user_id = b.user_id
          LEFT JOIN student_profile sp ON sp.user_id = u.user_id
          JOIN lab_venue v    ON v.venue_id = b.venue_id
          JOIN lab_location l ON l.location_id = v.location_id
          JOIN time_slot ts   ON ts.slot_id = b.slot_id
          LEFT JOIN workstation w ON w.workstation_id = b.workstation_id
         WHERE 1=1";
$types = '';
$params = [];

if ($q !== '') {
    $sql .= " AND (u.name LIKE ? OR sp.matric_number LIKE ? OR CAST(u.user_id AS CHAR) = ?)";
    $types .= 'sss';
    array_push($params, "%$q%", "%$q%", $q);
}
if ($date !== '')   { $sql .= " AND b.booking_date = ?"; $types .= 's'; $params[] = $date; }
if ($venueId > 0)   { $sql .= " AND b.venue_id = ?";     $types .= 'i'; $params[] = $venueId; }
if ($status !== '') { $sql .= " AND b.status = ?";       $types .= 's'; $params[] = $status; }

$sql .= " ORDER BY b.booking_date DESC, ts.start_time ASC, b.booking_id DESC";
$bookings = fetchAll($conn, $sql, $types, $params);

$statusClass = [
    'Confirmed' => 'badge-confirmed',
    'Pending'   => 'badge-pending',
    'Cancelled' => 'badge-cancelled',
    'Completed' => 'badge-completed',
];

$pageTitle  = 'All bookings';
$activePage = 'bookinglist';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>All bookings | MyFKLab</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/global.css?v=5">
    <link rel="stylesheet" href="../shared/css/layout.css?v=5">
    <link rel="stylesheet" href="venue.css?v=5">
</head>
<body>
<div class="app">

    <?php include __DIR__ . '/../shared/includes/sidebar.php'; ?>

    <div class="main">
        <?php include __DIR__ . '/../shared/includes/navbar.php'; ?>

        <main class="content">
            <h1 class="page-title">All bookings</h1>
            <p class="page-sub">Review, confirm and manage lab booking requests.</p>

            <?php if ($flash): ?>
                <div class="flash flash-<?= e($flash['type']) ?>" role="status"><?= e($flash['msg']) ?></div>
            <?php endif; ?>

            <!-- Summary cards -->
            <section class="stat-grid" aria-label="Booking summary">
                <div class="stat-card stat-teal">
                    <span class="stat-label">Total bookings</span>
                    <strong class="stat-value"><?= $total ?></strong>
                    <span class="stat-note">Across all venues</span>
                </div>
                <div class="stat-card stat-yellow">
                    <span class="stat-label">Pending</span>
                    <strong class="stat-value"><?= $counts['Pending'] ?></strong>
                    <span class="stat-note">Requires your attention</span>
                </div>
                <div class="stat-card stat-teal">
                    <span class="stat-label">Confirmed</span>
                    <strong class="stat-value"><?= $counts['Confirmed'] ?></strong>
                    <span class="stat-note">Approved reservations</span>
                </div>
                <div class="stat-card stat-red">
                    <span class="stat-label">Cancelled</span>
                    <strong class="stat-value"><?= $counts['Cancelled'] ?></strong>
                    <span class="stat-note">Cancelled requests</span>
                </div>
            </section>

            <!-- Filters -->
            <form class="filter-bar" method="get" action="bookinglist.php">
                <label class="search-box">
                    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search name or user ID" aria-label="Search name or user ID">
                </label>

                <input type="date" name="date" value="<?= e($date) ?>" aria-label="Booking date">

                <select name="venue" aria-label="Venue">
                    <option value="0">All venues</option>
                    <?php foreach ($venues as $v): ?>
                        <option value="<?= (int)$v['venue_id'] ?>" <?= $venueId === (int)$v['venue_id'] ? 'selected' : '' ?>>
                            <?= e($v['location_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="status" aria-label="Status">
                    <option value="">All statuses</option>
                    <?php foreach ($validStatuses as $s): ?>
                        <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
                    <?php endforeach; ?>
                </select>

                <button type="submit" class="btn btn-filter">Filter</button>
            </form>

            <!-- Table -->
            <section class="table-card">
                <header class="table-head">
                    <h2>Booking requests</h2>
                    <span><?= count($bookings) ?> result<?= count($bookings) === 1 ? '' : 's' ?></span>
                </header>

                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Booking ID</th>
                                <th>User</th>
                                <th>Venue</th>
                                <th>Date</th>
                                <th>Time slot</th>
                                <th>Purpose</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$bookings): ?>
                            <tr>
                                <td colspan="8" class="empty-row">
                                    No bookings match these filters. Try clearing the search or choosing another date.
                                </td>
                            </tr>
                        <?php endif; ?>

                        <?php foreach ($bookings as $b):
                            $code  = bookingCode((int)$b['booking_id']);
                            $slot  = date('H:i', strtotime($b['start_time'])) . ' – ' . date('H:i', strtotime($b['end_time']));
                            $dFmt  = date('d M Y', strtotime($b['booking_date']));
                            $st    = $b['status'];
                        ?>
                            <tr>
                                <td><strong><?= e($code) ?></strong></td>
                                <td>
                                    <span class="user-name"><?= e($b['user_name']) ?></span>
                                    <span class="user-id"><?= e($b['matric_number'] ?: ('ID ' . $b['user_id'])) ?></span>
                                </td>
                                <td><?= e($b['venue_name']) ?></td>
                                <td><?= e($dFmt) ?></td>
                                <td><?= e($slot) ?></td>
                                <td><?= e($b['purpose']) ?></td>
                                <td><span class="badge <?= e($statusClass[$st] ?? '') ?>"><?= e($st) ?></span></td>
                                <td>
                                    <div class="actions">
                                    <?php if ($st === 'Confirmed'): ?>
                                        <a class="btn btn-edit" href="bookingnew.php?edit=<?= (int)$b['booking_id'] ?>">
                                            <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/></svg>
                                            Edit
                                        </a>
                                        <form method="post" onsubmit="return confirm('Delete <?= e($code) ?>? This cannot be undone.');">
                                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <button type="submit" class="btn btn-delete">
                                                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M6 6l1 14h10l1-14"/></svg>
                                                Delete
                                            </button>
                                        </form>

                                    <?php elseif ($st === 'Pending'): ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                            <input type="hidden" name="action" value="confirm">
                                            <button type="submit" class="btn btn-confirm">
                                                <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>
                                                Confirm
                                            </button>
                                        </form>
                                        <form method="post" onsubmit="return confirm('Cancel <?= e($code) ?>?');">
                                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                                            <input type="hidden" name="booking_id" value="<?= (int)$b['booking_id'] ?>">
                                            <input type="hidden" name="action" value="cancel">
                                            <button type="submit" class="btn btn-cancel">Cancel</button>
                                        </form>

                                    <?php else: /* Cancelled, Completed */ ?>
                                        <button type="button" class="btn btn-view js-view-booking"
                                            data-code="<?= e($code) ?>"
                                            data-user="<?= e($b['user_name']) ?>"
                                            data-matric="<?= e($b['matric_number'] ?: '—') ?>"
                                            data-venue="<?= e($b['venue_name']) ?>"
                                            data-workstation="<?= e($b['workstation_code'] ?: 'Whole lab') ?>"
                                            data-date="<?= e($dFmt) ?>"
                                            data-slot="<?= e($slot) ?>"
                                            data-purpose="<?= e($b['purpose']) ?>"
                                            data-status="<?= e($st) ?>">View</button>
                                    <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</div>

<!-- View booking dialog -->
<dialog id="bookingDialog" class="dialog">
    <form method="dialog">
        <h3 id="dlgCode">Booking</h3>
        <dl class="dlg-list">
            <dt>User</dt><dd id="dlgUser"></dd>
            <dt>Matric no.</dt><dd id="dlgMatric"></dd>
            <dt>Venue</dt><dd id="dlgVenue"></dd>
            <dt>Workstation</dt><dd id="dlgWorkstation"></dd>
            <dt>Date</dt><dd id="dlgDate"></dd>
            <dt>Time slot</dt><dd id="dlgSlot"></dd>
            <dt>Purpose</dt><dd id="dlgPurpose"></dd>
            <dt>Status</dt><dd id="dlgStatus"></dd>
        </dl>
        <button class="btn btn-filter">Close</button>
    </form>
</dialog>

<script src="/MyFKLab/shared/js/layout.js?v=5"></script>
<script src="venue.js"></script>
</body>
</html>