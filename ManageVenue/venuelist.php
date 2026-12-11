<?php
require_once '../shared/includes/auth.php';
require_role(['Lab Administrator']);

/* ---------- helpers ---------- */
function fetchVenues(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function runVenueQuery(mysqli $conn, string $sql, string $types, array $params): void {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ---------- handle delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok       = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    $venueId  = (int)($_POST['venue_id'] ?? 0);
    $action   = $_POST['action'] ?? '';

    if (!$ok || $venueId <= 0 || $action !== 'delete') {
        $_SESSION['flash'] = [
            'type'  => 'error',
            'title' => 'Invalid request',
            'msg'   => 'Could not process your request. Please try again.',
        ];
    } else {
        try {
            $conn->begin_transaction();
            // Clean up dependent records if present (workstation, venue_closure, booking)
            foreach (['workstation', 'venue_closure', 'booking'] as $tbl) {
                $chk = $conn->query("SHOW TABLES LIKE '{$tbl}'");
                if ($chk && $chk->num_rows > 0) {
                    runVenueQuery($conn, "DELETE FROM `{$tbl}` WHERE venue_id = ?", 'i', [$venueId]);
                }
            }
            runVenueQuery($conn, "DELETE FROM lab_venue WHERE venue_id = ?", 'i', [$venueId]);
            $conn->commit();

            $_SESSION['flash'] = [
                'type'  => 'success',
                'title' => 'Venue deleted',
                'msg'   => 'The lab venue has been removed.',
            ];
        } catch (Throwable $ex) {
            try { $conn->rollback(); } catch (Throwable $ignore) {}
            $_SESSION['flash'] = [
                'type'  => 'error',
                'title' => 'Delete failed',
                'msg'   => 'This venue could not be deleted because it is still referenced by existing records.',
            ];
        }
    }

    $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
    header('Location: venuelist.php' . $qs);
    exit;
}

/* ---------- pending booking badge for sidebar ---------- */
$pendingBadgeCount = 0;
$chkBooking = $conn->query("SHOW TABLES LIKE 'booking'");
if ($chkBooking && $chkBooking->num_rows > 0) {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM booking WHERE status = 'Pending'");
    if ($res) {
        $pendingBadgeCount = (int)($res->fetch_assoc()['cnt'] ?? 0);
    }
}

/* ---------- filters ---------- */
$q       = trim($_GET['q'] ?? '');
$labType = trim($_GET['lab_type'] ?? '');
$status  = trim($_GET['status'] ?? '');

$labTypes = array_column(
    fetchVenues($conn, "SELECT DISTINCT lab_type FROM lab_venue WHERE lab_type IS NOT NULL AND lab_type <> '' ORDER BY lab_type ASC"),
    'lab_type'
);

$validStatuses = ['Open', 'Maintenance', 'Closed'];
if (!in_array($status, $validStatuses, true)) {
    $status = '';
}

/* ---------- venues query ---------- */
$sql = "SELECT v.venue_id, v.location_id, v.lab_type, v.capacity, v.status,
               l.location_name, l.room_number
          FROM lab_venue v
          LEFT JOIN lab_location l ON l.location_id = v.location_id
         WHERE 1=1";
$types  = '';
$params = [];

if ($q !== '') {
    $sql .= " AND (l.location_name LIKE ? OR l.room_number LIKE ? OR v.lab_type LIKE ?)";
    $types .= 'sss';
    array_push($params, "%$q%", "%$q%", "%$q%");
}
if ($labType !== '') {
    $sql .= " AND v.lab_type = ?";
    $types .= 's';
    $params[] = $labType;
}
if ($status !== '') {
    $sql .= " AND v.status = ?";
    $types .= 's';
    $params[] = $status;
}

$sql .= " ORDER BY l.location_name ASC, v.venue_id ASC";
$venues = fetchVenues($conn, $sql, $types, $params);

$statusBadgeMap = [
    'Open'        => 'venue-badge-open',
    'Maintenance' => 'venue-badge-maintenance',
    'Closed'      => 'venue-badge-closed',
];

$pageTitle = 'Lab venues';
include '../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">

<div class="venue-page-head">
  <div>
    <h1 class="venue-title">Lab venues</h1>
    <p class="venue-subtitle">Manage computing labs, capacity and availability.</p>
  </div>
  <a class="venue-btn-add" href="venueform.php">
    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
      <line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>
    </svg>
    <span>Add venue</span>
  </a>
</div>

<?php if ($flash): ?>
  <div class="venue-banner venue-banner-<?= e($flash['type']) ?>" role="status" id="venueFlashBanner">
    <div class="venue-banner-left">
      <span class="venue-banner-icon" aria-hidden="true">
        <?php if ($flash['type'] === 'success'): ?>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="20 6 9 17 4 12"/>
          </svg>
        <?php else: ?>
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
        <?php endif; ?>
      </span>
      <div>
        <div class="venue-banner-title"><?= e($flash['title'] ?? 'Notification') ?></div>
        <div class="venue-banner-msg"><?= e($flash['msg']) ?></div>
      </div>
    </div>
    <button type="button" class="venue-banner-close" aria-label="Dismiss message" onclick="this.closest('.venue-banner').remove()">&times;</button>
  </div>
<?php endif; ?>

<!-- Filter bar -->
<form class="venue-filter-bar" method="get" action="venuelist.php">
  <label class="venue-search">
    <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
      <circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>
    </svg>
    <input type="text" name="q" value="<?= e($q) ?>" placeholder="Search by venue name" aria-label="Search by venue name">
  </label>

  <select name="lab_type" aria-label="Lab type">
    <option value="">All lab types</option>
    <?php foreach ($labTypes as $type): ?>
      <option value="<?= e($type) ?>" <?= $labType === $type ? 'selected' : '' ?>><?= e($type) ?></option>
    <?php endforeach; ?>
  </select>

  <select name="status" aria-label="Status">
    <option value="">All statuses</option>
    <?php foreach ($validStatuses as $st): ?>
      <option value="<?= e($st) ?>" <?= $status === $st ? 'selected' : '' ?>><?= e($st) ?></option>
    <?php endforeach; ?>
  </select>

  <button type="submit" class="venue-btn-filter">Filter</button>
</form>

<!-- Venues table card -->
<section class="venue-table-card" aria-label="All venues">
  <header class="venue-table-head">
    <h2>All venues</h2>
    <span><?= count($venues) ?> venue<?= count($venues) === 1 ? '' : 's' ?></span>
  </header>

  <div class="venue-table-scroll">
    <table class="venue-table">
      <thead>
        <tr>
          <th>Venue name</th>
          <th>Location</th>
          <th>Lab type</th>
          <th>Capacity</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$venues): ?>
          <tr>
            <td colspan="6" class="venue-empty-row">
              <strong>No venues yet</strong>
              <span>Add your first lab venue to get started.</span>
            </td>
          </tr>
        <?php endif; ?>

        <?php foreach ($venues as $v):
            $venueName = $v['location_name'] ?: ('Venue #' . (int)$v['venue_id']);
            $location  = $v['room_number'] ?: '—';
            $typeLabel = $v['lab_type'] ?: '—';
            $capLabel  = ((int)$v['capacity']) . ' seats';
            $stRaw     = $v['status'] ?: 'Open';
            $badgeCls  = $statusBadgeMap[$stRaw] ?? 'venue-badge-open';
        ?>
          <tr>
            <td><span class="venue-name-cell"><?= e($venueName) ?></span></td>
            <td><?= e($location) ?></td>
            <td><?= e($typeLabel) ?></td>
            <td><?= e($capLabel) ?></td>
            <td><span class="venue-badge <?= e($badgeCls) ?>"><?= e($stRaw) ?></span></td>
            <td>
              <div class="venue-actions">
                <a class="venue-act-edit" href="venueform.php?id=<?= (int)$v['venue_id'] ?>">
                  <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 013 3L7 19l-4 1 1-4z"/>
                  </svg>
                  <span>Edit</span>
                </a>
                <form method="post" onsubmit="return confirm('Delete <?= e($venueName) ?>? This cannot be undone.');">
                  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
                  <input type="hidden" name="venue_id" value="<?= (int)$v['venue_id'] ?>">
                  <input type="hidden" name="action" value="delete">
                  <button type="submit" class="venue-act-delete">
                    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/>
                    </svg>
                    <span>Delete</span>
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>

<?php include '../shared/includes/footer.php'; ?>