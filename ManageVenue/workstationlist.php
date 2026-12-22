<?php
/**
 * ManageVenue/workstationlist.php - Single-file Lab Administrator Workstations management
 * Supports: Lab filter, live search, active check-in ("In use") detection, toggle Maintenance/Available,
 *           Add single/batch workstations, Edit workstation, and Delete workstation.
 */
require_once __DIR__ . '/../shared/includes/auth.php';
require_role(['Lab Administrator']);

/* ---------- helpers ---------- */
function wsFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function wsRun(mysqli $conn, string $sql, string $types, array $params): void {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
}

function wsIsInUse(mysqli $conn, int $wsId): bool {
    $rows = wsFetchAll(
        $conn,
        "SELECT b.booking_id
           FROM booking b
           JOIN check_in_record ci ON ci.booking_id = b.booking_id
          WHERE b.workstation_id = ?
            AND b.booking_date = CURDATE()
            AND b.status = 'Confirmed'
            AND ci.check_in_time IS NOT NULL
            AND ci.check_out_time IS NULL
          LIMIT 1",
        'i',
        [$wsId]
    );
    return !empty($rows);
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* Pending booking badge count for sidebar */
$pendingBadgeCount = 0;
$resBadge = $conn->query("SELECT COUNT(*) AS cnt FROM booking WHERE status = 'Pending'");
if ($resBadge) {
    $pendingBadgeCount = (int)($resBadge->fetch_assoc()['cnt'] ?? 0);
}

/* Venues list */
$venues = wsFetchAll(
    $conn,
    "SELECT v.venue_id, v.lab_type, v.capacity, v.status,
            l.location_name, l.room_number
       FROM lab_venue v
       LEFT JOIN lab_location l ON l.location_id = v.location_id
   ORDER BY l.location_name ASC, v.venue_id ASC"
);

$venueIds = array_map(fn($v) => (int)$v['venue_id'], $venues);
$selectedVenueId = (int)($_GET['venue_id'] ?? $_POST['venue_id'] ?? ($venues[0]['venue_id'] ?? 0));
if (!in_array($selectedVenueId, $venueIds, true) && $venues) {
    $selectedVenueId = (int)$venues[0]['venue_id'];
}
$searchQ = trim($_GET['q'] ?? '');

/* ---------- handle POST actions ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok     = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    $action = $_POST['action'] ?? '';

    if (!$ok || $selectedVenueId <= 0) {
        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid request', 'msg' => 'Please refresh and try again.'];
    } else {
        try {
            if ($action === 'set_status') {
                $wsId      = (int)($_POST['workstation_id'] ?? 0);
                $newStatus = $_POST['status'] ?? '';

                if ($wsId > 0 && in_array($newStatus, ['Available', 'Maintenance'], true)) {
                    if ($newStatus === 'Maintenance' && wsIsInUse($conn, $wsId)) {
                        $_SESSION['flash'] = [
                            'type'  => 'error',
                            'title' => 'Workstation in use',
                            'msg'   => 'This workstation has an active check-in session and cannot be marked for maintenance.',
                        ];
                    } else {
                        wsRun(
                            $conn,
                            "UPDATE workstation SET status = ? WHERE workstation_id = ? AND venue_id = ?",
                            'sii',
                            [$newStatus, $wsId, $selectedVenueId]
                        );
                        $_SESSION['flash'] = [
                            'type'  => 'success',
                            'title' => 'Status updated',
                            'msg'   => "Workstation updated to {$newStatus}.",
                        ];
                    }
                }
            } elseif ($action === 'save_single') {
                $wsId   = (int)($_POST['workstation_id'] ?? 0);
                $code   = strtoupper(trim($_POST['workstation_code'] ?? ''));
                $status = $_POST['status'] ?? 'Available';

                if ($code === '' || mb_strlen($code) > 30) {
                    $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid code', 'msg' => 'Enter a workstation code (1–30 characters).'];
                } elseif (!in_array($status, ['Available', 'Maintenance'], true)) {
                    $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid status', 'msg' => 'Choose Available or Maintenance.'];
                } elseif ($wsId > 0) {
                    if ($status === 'Maintenance' && wsIsInUse($conn, $wsId)) {
                        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Workstation in use', 'msg' => 'Cannot set an active workstation to Maintenance.'];
                    } else {
                        $dup = wsFetchAll(
                            $conn,
                            "SELECT workstation_id FROM workstation WHERE venue_id = ? AND workstation_code = ? AND workstation_id <> ? LIMIT 1",
                            'isi',
                            [$selectedVenueId, $code, $wsId]
                        );
                        if ($dup) {
                            $_SESSION['flash'] = ['type' => 'error', 'title' => 'Duplicate code', 'msg' => "{$code} already exists in this lab."];
                        } else {
                            wsRun(
                                $conn,
                                "UPDATE workstation SET workstation_code = ?, status = ? WHERE workstation_id = ? AND venue_id = ?",
                                'ssii',
                                [$code, $status, $wsId, $selectedVenueId]
                            );
                            $_SESSION['flash'] = ['type' => 'success', 'title' => 'Workstation updated', 'msg' => "{$code} has been saved."];
                        }
                    }
                } else {
                    $dup = wsFetchAll(
                        $conn,
                        "SELECT workstation_id FROM workstation WHERE venue_id = ? AND workstation_code = ? LIMIT 1",
                        'is',
                        [$selectedVenueId, $code]
                    );
                    if ($dup) {
                        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Duplicate code', 'msg' => "{$code} already exists in this lab."];
                    } else {
                        wsRun(
                            $conn,
                            "INSERT INTO workstation (venue_id, workstation_code, status) VALUES (?, ?, ?)",
                            'iss',
                            [$selectedVenueId, $code, $status]
                        );
                        $_SESSION['flash'] = ['type' => 'success', 'title' => 'Workstation added', 'msg' => "{$code} has been added."];
                    }
                }
            } elseif ($action === 'seed_batch') {
                $prefix = strtoupper(trim($_POST['prefix'] ?? 'PC-'));
                $count  = (int)($_POST['count'] ?? 10);
                $count  = max(1, min(60, $count));

                if ($prefix === '' || mb_strlen($prefix) > 12 || !preg_match('/^[A-Z0-9_-]+$/', $prefix)) {
                    $prefix = 'PC-';
                }

                $existingCodes = array_flip(array_column(
                    wsFetchAll($conn, "SELECT workstation_code FROM workstation WHERE venue_id = ?", 'i', [$selectedVenueId]),
                    'workstation_code'
                ));

                $conn->begin_transaction();
                $inserted = 0;
                $num = 1;
                while ($inserted < $count && $num <= 300) {
                    $code = $prefix . str_pad((string)$num, 2, '0', STR_PAD_LEFT);
                    if (!isset($existingCodes[$code])) {
                        wsRun(
                            $conn,
                            "INSERT INTO workstation (venue_id, workstation_code, status) VALUES (?, ?, 'Available')",
                            'iss',
                            [$selectedVenueId, $code]
                        );
                        $inserted++;
                    }
                    $num++;
                }
                $conn->commit();

                $_SESSION['flash'] = [
                    'type'  => 'success',
                    'title' => 'Workstations added',
                    'msg'   => "Added {$inserted} workstation(s) to this lab.",
                ];
            } elseif ($action === 'delete') {
                $wsId = (int)($_POST['workstation_id'] ?? 0);
                if ($wsId > 0) {
                    if (wsIsInUse($conn, $wsId)) {
                        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Workstation in use', 'msg' => 'Cannot delete a workstation with an active check-in.'];
                    } else {
                        $conn->begin_transaction();
                        wsRun($conn, "UPDATE booking SET workstation_id = NULL WHERE workstation_id = ?", 'i', [$wsId]);
                        wsRun($conn, "DELETE FROM workstation WHERE workstation_id = ? AND venue_id = ?", 'ii', [$wsId, $selectedVenueId]);
                        $conn->commit();
                        $_SESSION['flash'] = ['type' => 'success', 'title' => 'Workstation deleted', 'msg' => 'The workstation has been removed.'];
                    }
                }
            }
        } catch (Throwable $ex) {
            try { $conn->rollback(); } catch (Throwable $ignore) {}
            $_SESSION['flash'] = ['type' => 'error', 'title' => 'Update failed', 'msg' => 'Could not complete that workstation action.'];
        }
    }

    $redirect = 'workstationlist.php?venue_id=' . $selectedVenueId;
    if ($searchQ !== '') {
        $redirect .= '&q=' . urlencode($searchQ);
    }
    header('Location: ' . $redirect);
    exit;
}

/* Selected venue details */
$currentVenue = null;
foreach ($venues as $v) {
    if ((int)$v['venue_id'] === $selectedVenueId) {
        $currentVenue = $v;
        break;
    }
}

/* Workstations + active check-in detection for selected lab */
$sql = "SELECT w.workstation_id, w.venue_id, w.workstation_code, w.status,
               CASE
                 WHEN EXISTS (
                   SELECT 1
                     FROM booking b
                     JOIN check_in_record ci ON ci.booking_id = b.booking_id
                    WHERE b.workstation_id = w.workstation_id
                      AND b.booking_date = CURDATE()
                      AND b.status = 'Confirmed'
                      AND ci.check_in_time IS NOT NULL
                      AND ci.check_out_time IS NULL
                 ) THEN 'In use'
                 ELSE w.status
               END AS display_status
          FROM workstation w
         WHERE w.venue_id = ?";
$types  = 'i';
$params = [$selectedVenueId];

if ($searchQ !== '') {
    $sql .= " AND w.workstation_code LIKE ?";
    $types .= 's';
    $params[] = '%' . $searchQ . '%';
}
$sql .= " ORDER BY w.workstation_code ASC, w.workstation_id ASC";
$workstations = wsFetchAll($conn, $sql, $types, $params);

/* Lab-wide counts (unfiltered by search) */
$allLabWs = wsFetchAll(
    $conn,
    "SELECT w.status,
            CASE
              WHEN EXISTS (
                SELECT 1
                  FROM booking b
                  JOIN check_in_record ci ON ci.booking_id = b.booking_id
                 WHERE b.workstation_id = w.workstation_id
                   AND b.booking_date = CURDATE()
                   AND b.status = 'Confirmed'
                   AND ci.check_in_time IS NOT NULL
                   AND ci.check_out_time IS NULL
              ) THEN 'In use'
              ELSE w.status
            END AS display_status
       FROM workstation w
      WHERE w.venue_id = ?",
    'i',
    [$selectedVenueId]
);

$availCount = 0;
$maintCount = 0;
$inUseCount = 0;
foreach ($allLabWs as $row) {
    if ($row['display_status'] === 'In use') $inUseCount++;
    elseif ($row['display_status'] === 'Maintenance') $maintCount++;
    else $availCount++;
}

$pageTitle = 'Workstations';
include __DIR__ . '/../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">
<style>
  .ws-shell { background: #fff; border: 1px solid #e5eceb; border-radius: 16px; box-shadow: 0 8px 24px rgba(15, 23, 42, .04); overflow: hidden; }
  .ws-filters { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; padding: 20px 22px; background: #fff; }
  @media (max-width: 720px) { .ws-filters { grid-template-columns: 1fr; } }
  .ws-field label { display: block; font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 6px; }
  .ws-field select, .ws-field input { width: 100%; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 14px; color: #0f172a; background: #fff; }
  .ws-field select:focus, .ws-field input:focus { outline: none; border-color: #0f766e; box-shadow: 0 0 0 2px rgba(15, 118, 110, .14); }
  .ws-lab-banner { background: #f2fbf9; border-top: 1px solid #e2f1ee; border-bottom: 1px solid #e2f1ee; padding: 16px 22px; display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap; }
  .ws-lab-title { margin: 0; font-size: 16px; font-weight: 700; color: #0f172a; }
  .ws-lab-meta { font-size: 12.5px; color: #64748b; margin-top: 2px; }
  .ws-lab-stats { font-size: 12.5px; font-weight: 600; color: #0f766e; margin-top: 6px; }
  .ws-toolbar { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .ws-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 22px; border-bottom: 1px solid #f1f5f9; flex-wrap: wrap; }
  .ws-row:last-child { border-bottom: 0; }
  .ws-row-left { display: flex; align-items: center; gap: 12px; }
  .ws-row-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .ws-code { font-size: 14px; font-weight: 700; color: #0f172a; }
  .ws-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 11.5px; font-weight: 600; padding: 3px 10px; border-radius: 999px; }
  .ws-pill::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: currentColor; }
  .ws-pill-available { background: #dcfce7; color: #166534; }
  .ws-pill-maintenance { background: #fef3c7; color: #92400e; }
  .ws-pill-inuse { background: #dbeafe; color: #1d4ed8; }
  .ws-btn-primary { border: 0; background: #0f766e; color: #fff; border-radius: 9px; padding: 8px 14px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .ws-btn-maint { border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; border-radius: 9px; padding: 8px 14px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .ws-btn-maint:hover { border-color: #94a3b8; background: #f1f5f9; }
  .ws-btn-avail { border: 1px solid #fde68a; background: #fef9e7; color: #92400e; border-radius: 9px; padding: 8px 14px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .ws-btn-avail:hover { background: #fef3c7; }
  .ws-btn-del { border: 1px solid #fecaca; background: #fef2f2; color: #dc2626; border-radius: 9px; padding: 8px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .ws-empty { padding: 36px 22px; text-align: center; color: #64748b; }
  dialog.ws-dialog { border: 0; border-radius: 16px; padding: 24px; max-width: 440px; width: calc(100% - 32px); box-shadow: 0 24px 60px rgba(15, 23, 42, .22); }
  dialog.ws-dialog::backdrop { background: rgba(15, 23, 42, .45); }
  .ws-dlg-row { display: grid; grid-template-columns: 1fr 110px; gap: 12px; }
</style>

<div class="venue-page-head">
  <div>
    <h1 class="venue-title">Workstations</h1>
    <p class="venue-subtitle">Check PC availability and update maintenance status by lab.</p>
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

<section class="ws-shell" aria-label="Workstation availability">
  <form class="ws-filters" method="get" action="workstationlist.php" id="wsFilterForm">
    <div class="ws-field">
      <label for="venue_id">Lab</label>
      <select id="venue_id" name="venue_id" onchange="this.form.submit()">
        <?php foreach ($venues as $v):
          $vid = (int)$v['venue_id'];
          $vName = $v['location_name'] ?: ('Venue #' . $vid);
        ?>
          <option value="<?= $vid ?>" <?= $vid === $selectedVenueId ? 'selected' : '' ?>><?= e($vName) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="ws-field">
      <label for="q">Find a workstation</label>
      <input id="q" type="text" name="q" value="<?= e($searchQ) ?>" placeholder="e.g. PC-09">
    </div>
  </form>

  <?php if ($currentVenue): ?>
    <div class="ws-lab-banner">
      <div>
        <h2 class="ws-lab-title"><?= e($currentVenue['location_name'] ?: ('Venue #' . $selectedVenueId)) ?></h2>
        <div class="ws-lab-meta">
          <?= e($currentVenue['room_number'] ?: 'Campus Lab') ?> &middot; <?= (int)$currentVenue['capacity'] ?> PCs
        </div>
        <div class="ws-lab-stats">
          <?= $availCount ?> available &middot; <?= $maintCount ?> in maintenance<?= $inUseCount > 0 ? ' &middot; ' . $inUseCount . ' in use' : '' ?>
        </div>
      </div>

      <div class="ws-toolbar">
        <button type="button" class="ws-btn-primary" id="wsOpenAddBtn">+ Add workstation</button>
        <button type="button" class="ws-btn-maint" id="wsOpenBatchBtn">Batch add</button>
      </div>
    </div>
  <?php endif; ?>

  <?php if (!$workstations): ?>
    <div class="ws-empty">
      No workstations found for this lab<?= $searchQ !== '' ? ' matching "' . e($searchQ) . '"' : '' ?>. Click <strong>+ Add workstation</strong> or <strong>Batch add</strong> above.
    </div>
  <?php endif; ?>

  <?php foreach ($workstations as $ws):
    $wsId      = (int)$ws['workstation_id'];
    $code      = (string)$ws['workstation_code'];
    $rawStatus = (string)$ws['status'];
    $dispState = (string)$ws['display_status'];
    $pillClass = match ($dispState) {
        'In use'      => 'ws-pill-inuse',
        'Maintenance' => 'ws-pill-maintenance',
        default       => 'ws-pill-available',
    };
  ?>
    <div class="ws-row">
      <div class="ws-row-left">
        <span class="ws-code"><?= e($code) ?></span>
        <span class="ws-pill <?= $pillClass ?>"><?= e($dispState) ?></span>
      </div>

      <div class="ws-row-actions">
        <?php if ($dispState === 'Available'): ?>
          <form method="post" action="workstationlist.php?venue_id=<?= $selectedVenueId ?><?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="venue_id" value="<?= $selectedVenueId ?>">
            <input type="hidden" name="workstation_id" value="<?= $wsId ?>">
            <input type="hidden" name="action" value="set_status">
            <input type="hidden" name="status" value="Maintenance">
            <button type="submit" class="ws-btn-maint">Mark for maintenance</button>
          </form>
        <?php elseif ($dispState === 'Maintenance'): ?>
          <form method="post" action="workstationlist.php?venue_id=<?= $selectedVenueId ?><?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="venue_id" value="<?= $selectedVenueId ?>">
            <input type="hidden" name="workstation_id" value="<?= $wsId ?>">
            <input type="hidden" name="action" value="set_status">
            <input type="hidden" name="status" value="Available">
            <button type="submit" class="ws-btn-avail">Mark available</button>
          </form>
        <?php endif; ?>

        <button
          type="button"
          class="ws-btn-maint js-ws-edit"
          data-id="<?= $wsId ?>"
          data-code="<?= e($code) ?>"
          data-status="<?= e($rawStatus) ?>"
        >Edit</button>

        <?php if ($dispState !== 'In use'): ?>
          <form method="post" action="workstationlist.php?venue_id=<?= $selectedVenueId ?><?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>" onsubmit="return confirm('Delete <?= e($code) ?>?');">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="venue_id" value="<?= $selectedVenueId ?>">
            <input type="hidden" name="workstation_id" value="<?= $wsId ?>">
            <input type="hidden" name="action" value="delete">
            <button type="submit" class="ws-btn-del">Delete</button>
          </form>
        <?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?>
</section>

<!-- Single Add / Edit Dialog -->
<dialog id="wsSingleDialog" class="ws-dialog">
  <form method="post" action="workstationlist.php?venue_id=<?= $selectedVenueId ?><?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="venue_id" value="<?= $selectedVenueId ?>">
    <input type="hidden" name="action" value="save_single">
    <input type="hidden" name="workstation_id" id="wsEditId" value="0">

    <h3 id="wsSingleTitle" style="margin:0 0 14px;">Add workstation</h3>

    <div class="ws-field" style="margin-bottom:12px;">
      <label for="wsCodeInput">Workstation code</label>
      <input id="wsCodeInput" type="text" name="workstation_code" maxlength="30" placeholder="e.g. PC-01 or WS-A01" required>
    </div>

    <div class="ws-field" style="margin-bottom:18px;">
      <label for="wsStatusInput">Status</label>
      <select id="wsStatusInput" name="status">
        <option value="Available">Available</option>
        <option value="Maintenance">Maintenance</option>
      </select>
    </div>

    <div class="ws-toolbar" style="justify-content:flex-end;">
      <button type="button" class="ws-btn-maint" onclick="document.getElementById('wsSingleDialog').close()">Cancel</button>
      <button type="submit" class="ws-btn-primary">Save</button>
    </div>
  </form>
</dialog>

<!-- Batch Add Dialog -->
<dialog id="wsBatchDialog" class="ws-dialog">
  <form method="post" action="workstationlist.php?venue_id=<?= $selectedVenueId ?><?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="venue_id" value="<?= $selectedVenueId ?>">
    <input type="hidden" name="action" value="seed_batch">

    <h3 style="margin:0 0 14px;">Batch add workstations</h3>

    <div class="ws-dlg-row" style="margin-bottom:18px;">
      <div class="ws-field">
        <label for="wsPrefixInput">Code prefix</label>
        <input id="wsPrefixInput" type="text" name="prefix" maxlength="12" value="PC-" required>
      </div>
      <div class="ws-field">
        <label for="wsCountInput">Count</label>
        <input id="wsCountInput" type="number" name="count" min="1" max="60" value="10" required>
      </div>
    </div>

    <div class="ws-toolbar" style="justify-content:flex-end;">
      <button type="button" class="ws-btn-maint" onclick="document.getElementById('wsBatchDialog').close()">Cancel</button>
      <button type="submit" class="ws-btn-primary">Generate</button>
    </div>
  </form>
</dialog>

<script>
(function () {
  const qInput = document.getElementById('q');
  const filterForm = document.getElementById('wsFilterForm');
  if (qInput && filterForm) {
    let timer = null;
    qInput.addEventListener('input', () => {
      clearTimeout(timer);
      timer = setTimeout(() => filterForm.submit(), 300);
    });
  }

  const singleDlg = document.getElementById('wsSingleDialog');
  const batchDlg = document.getElementById('wsBatchDialog');
  const openAddBtn = document.getElementById('wsOpenAddBtn');
  const openBatchBtn = document.getElementById('wsOpenBatchBtn');

  openAddBtn?.addEventListener('click', () => {
    document.getElementById('wsSingleTitle').textContent = 'Add workstation';
    document.getElementById('wsEditId').value = '0';
    document.getElementById('wsCodeInput').value = '';
    document.getElementById('wsStatusInput').value = 'Available';
    singleDlg?.showModal();
  });

  openBatchBtn?.addEventListener('click', () => {
    batchDlg?.showModal();
  });

  document.querySelectorAll('.js-ws-edit').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('wsSingleTitle').textContent = 'Edit workstation';
      document.getElementById('wsEditId').value = btn.dataset.id || '0';
      document.getElementById('wsCodeInput').value = btn.dataset.code || '';
      document.getElementById('wsStatusInput').value = btn.dataset.status || 'Available';
      singleDlg?.showModal();
    });
  });
})();
</script>

<?php include __DIR__ . '/../shared/includes/footer.php'; ?>
