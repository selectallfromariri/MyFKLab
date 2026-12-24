<?php
/**
 * ManageVenue/closurelist.php - Single-file Lab Closures (List + Calendar + Create/Edit Modal + Delete)
 */
require_once __DIR__ . '/../shared/includes/auth.php';
requireAuth();

/* ---------- helpers ---------- */
function clFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function clRun(mysqli $conn, string $sql, string $types, array $params): void {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
}

function clCurrentUserId(): int {
    foreach (['user_id', 'uid', 'id'] as $key) {
        if (!empty($_SESSION[$key])) {
            return (int)$_SESSION[$key];
        }
    }
    if (!empty($_SESSION['user']['user_id'])) {
        return (int)$_SESSION['user']['user_id'];
    }
    return 0;
}

function clCurrentRole(): string {
    foreach (['role', 'role_name', 'user_role'] as $key) {
        if (!empty($_SESSION[$key]) && is_string($_SESSION[$key])) {
            return $_SESSION[$key];
        }
    }
    if (!empty($_SESSION['user']['role'])) {
        return (string)$_SESSION['user']['role'];
    }
    return '';
}

function clToInputDt(?string $mysqlDt, string $fallback): string {
    if (!$mysqlDt) {
        return $fallback;
    }
    $ts = strtotime($mysqlDt);
    return $ts ? date('Y-m-d\TH:i', $ts) : $fallback;
}

$isAdmin       = strcasecmp(clCurrentRole(), 'Lab Administrator') === 0;
$currentUserId = clCurrentUserId();

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$pendingBadgeCount = 0;
if ($isAdmin) {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM booking WHERE status = 'Pending'");
    if ($res) {
        $pendingBadgeCount = (int)($res->fetch_assoc()['cnt'] ?? 0);
    }
}

$venues = clFetchAll(
    $conn,
    "SELECT v.venue_id, v.status,
            COALESCE(l.location_name, CONCAT('Venue #', v.venue_id)) AS venue_name,
            l.room_number
       FROM lab_venue v
       LEFT JOIN lab_location l ON l.location_id = v.location_id
   ORDER BY venue_name ASC"
);
$venueIds = array_map(fn($v) => (int)$v['venue_id'], $venues);

$closureTypeOptions = [
    'Faculty event',
    'Building maintenance',
    'Hardware/software updates',
];

/* ---------- Filter & calendar month ---------- */
$filter = trim($_GET['filter'] ?? 'upcoming');
if (!in_array($filter, ['upcoming', 'active', 'past', 'all'], true)) {
    $filter = 'upcoming';
}

$calMonth = trim($_GET['month'] ?? date('Y-m'));
if (!preg_match('/^\d{4}-\d{2}$/', $calMonth)) {
    $calMonth = date('Y-m');
}
$calFirstTs = strtotime($calMonth . '-01');
if (!$calFirstTs) {
    $calFirstTs = strtotime(date('Y-m-01'));
    $calMonth = date('Y-m', $calFirstTs);
}
$calDaysInMon = (int)date('t', $calFirstTs);
$calStartDow  = (int)date('N', $calFirstTs);
$prevMonth    = date('Y-m', strtotime('-1 month', $calFirstTs));
$nextMonth    = date('Y-m', strtotime('+1 month', $calFirstTs));

$formErrors = [];
$reopenModal = false;
$modalForm = [
    'closure_id'     => 0,
    'venue_id'       => (string)($venues[0]['venue_id'] ?? ''),
    'closure_type'   => 'Faculty event',
    'start_datetime' => date('Y-m-d\T08:00'),
    'end_datetime'   => date('Y-m-d\T18:00'),
    'description'    => '',
    'close_venue'    => false,
];

/* ---------- Admin POST actions: save (create/edit) & delete ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isAdmin) {
    $ok     = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    $action = $_POST['action'] ?? '';

    if (!$ok) {
        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid request', 'msg' => 'Security token mismatch. Please try again.'];
    } elseif ($action === 'delete') {
        $closureId = (int)($_POST['closure_id'] ?? 0);
        if ($closureId <= 0) {
            $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid request', 'msg' => 'Could not identify the closure.'];
        } else {
            try {
                clRun($conn, "DELETE FROM venue_closure WHERE closure_id = ?", 'i', [$closureId]);
                $_SESSION['flash'] = ['type' => 'success', 'title' => 'Closure deleted', 'msg' => 'The scheduled closure has been removed.'];
            } catch (Throwable $ex) {
                $_SESSION['flash'] = ['type' => 'error', 'title' => 'Delete failed', 'msg' => 'Could not remove the closure.'];
            }
        }
        $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
        header('Location: closurelist.php' . $qs);
        exit;
    } elseif ($action === 'save_closure') {
        $closureId = (int)($_POST['closure_id'] ?? 0);
        $isEdit    = $closureId > 0;

        $modalForm['closure_id']     = $closureId;
        $modalForm['venue_id']       = trim($_POST['venue_id'] ?? '');
        $modalForm['closure_type']   = trim($_POST['closure_type'] ?? '');
        $modalForm['start_datetime'] = trim($_POST['start_datetime'] ?? '');
        $modalForm['end_datetime']   = trim($_POST['end_datetime'] ?? '');
        $modalForm['description']    = trim($_POST['description'] ?? '');
        $modalForm['close_venue']    = !empty($_POST['close_venue']);

        $venueId = ctype_digit($modalForm['venue_id']) ? (int)$modalForm['venue_id'] : 0;
        if ($venueId <= 0 || !in_array($venueId, $venueIds, true)) {
            $formErrors[] = 'Please select a valid lab venue.';
        }
        if ($modalForm['closure_type'] === '' || !in_array($modalForm['closure_type'], $closureTypeOptions, true)) {
            $formErrors[] = 'Please select a closure type.';
        }
        $startTs = strtotime($modalForm['start_datetime']);
        $endTs   = strtotime($modalForm['end_datetime']);
        if (!$startTs || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $modalForm['start_datetime'])) {
            $formErrors[] = 'Please enter a valid start date and time.';
        }
        if (!$endTs || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $modalForm['end_datetime'])) {
            $formErrors[] = 'Please enter a valid end date and time.';
        }
        if ($startTs && $endTs && $endTs <= $startTs) {
            $formErrors[] = 'End date/time must be later than start date/time.';
        }
        if (mb_strlen($modalForm['description']) > 255) {
            $formErrors[] = 'Description must be 255 characters or fewer.';
        }

        if (!$formErrors) {
            $startSql = date('Y-m-d H:i:s', $startTs);
            $endSql   = date('Y-m-d H:i:s', $endTs);

            $overlapSql = "SELECT closure_id
                             FROM venue_closure
                            WHERE venue_id = ?
                              AND start_datetime < ?
                              AND end_datetime > ?";
            $overlapTypes  = 'iss';
            $overlapParams = [$venueId, $endSql, $startSql];
            if ($isEdit) {
                $overlapSql .= " AND closure_id <> ?";
                $overlapTypes .= 'i';
                $overlapParams[] = $closureId;
            }
            $overlapSql .= " LIMIT 1";

            if (clFetchAll($conn, $overlapSql, $overlapTypes, $overlapParams)) {
                $formErrors[] = 'Another closure already overlaps this date and time range for the selected lab.';
            }
        }

        if (!$formErrors) {
            $startSql = date('Y-m-d H:i:s', $startTs);
            $endSql   = date('Y-m-d H:i:s', $endTs);

            try {
                $conn->begin_transaction();

                if ($isEdit) {
                    clRun(
                        $conn,
                        "UPDATE venue_closure
                            SET venue_id = ?, start_datetime = ?, end_datetime = ?, closure_type = ?, description = ?
                          WHERE closure_id = ?",
                        'issssi',
                        [$venueId, $startSql, $endSql, $modalForm['closure_type'], $modalForm['description'], $closureId]
                    );
                    $msg = 'Lab closure updated.';
                } else {
                    $createdBy = $currentUserId > 0 ? $currentUserId : null;
                    $stmt = $conn->prepare(
                        "INSERT INTO venue_closure (venue_id, created_by, start_datetime, end_datetime, closure_type, description)
                         VALUES (?, ?, ?, ?, ?, ?)"
                    );
                    $stmt->bind_param('iissss', $venueId, $createdBy, $startSql, $endSql, $modalForm['closure_type'], $modalForm['description']);
                    $stmt->execute();
                    $msg = 'Lab closure scheduled.';
                }

                if ($modalForm['close_venue']) {
                    clRun($conn, "UPDATE lab_venue SET status = 'Closed' WHERE venue_id = ?", 'i', [$venueId]);
                    $msg .= ' Venue status set to Closed.';
                }

                $conn->commit();
                $_SESSION['flash'] = ['type' => 'success', 'title' => 'Saved', 'msg' => $msg];

                $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
                header('Location: closurelist.php' . $qs);
                exit;
            } catch (Throwable $ex) {
                try { $conn->rollback(); } catch (Throwable $ignore) {}
                $formErrors[] = 'Could not save the lab closure. Please try again.';
            }
        }

        if ($formErrors) {
            $reopenModal = true;
        }
    }
}

/* ---------- Calendar closed days ---------- */
$calStartSql = date('Y-m-d 00:00:00', $calFirstTs);
$calEndSql   = date('Y-m-t 23:59:59', $calFirstTs);
$closedDays  = [];
foreach (clFetchAll(
    $conn,
    "SELECT start_datetime, end_datetime
       FROM venue_closure
      WHERE start_datetime <= ?
        AND end_datetime >= ?",
    'ss',
    [$calEndSql, $calStartSql]
) as $row) {
    $sDay = max(1, (int)date('j', max($calFirstTs, strtotime((string)$row['start_datetime']))));
    $eTs  = min(strtotime(date('Y-m-t 23:59:59', $calFirstTs)), strtotime((string)$row['end_datetime']));
    $eDay = max($sDay, (int)date('j', $eTs));
    for ($d = $sDay; $d <= $eDay; $d++) {
        $closedDays[$d] = true;
    }
}

/* ---------- Closures list query ---------- */
$sql = "SELECT vc.closure_id, vc.venue_id, vc.start_datetime, vc.end_datetime,
               vc.closure_type, vc.description,
               COALESCE(l.location_name, CONCAT('Venue #', vc.venue_id)) AS venue_name,
               CASE
                 WHEN vc.start_datetime <= NOW() AND vc.end_datetime >= NOW() THEN 'Active'
                 WHEN vc.start_datetime > NOW() THEN 'Scheduled'
                 ELSE 'Ended'
               END AS state_label,
               (
                 SELECT COUNT(*)
                   FROM booking b
                  WHERE b.venue_id = vc.venue_id
                    AND b.status IN ('Pending', 'Confirmed')
                    AND b.booking_date BETWEEN DATE(vc.start_datetime) AND DATE(vc.end_datetime)
               ) AS affected_bookings
          FROM venue_closure vc
          JOIN lab_venue v ON v.venue_id = vc.venue_id
          LEFT JOIN lab_location l ON l.location_id = v.location_id
         WHERE 1=1";

if ($filter === 'upcoming') {
    $sql .= " AND vc.end_datetime >= NOW()";
} elseif ($filter === 'active') {
    $sql .= " AND vc.start_datetime <= NOW() AND vc.end_datetime >= NOW()";
} elseif ($filter === 'past') {
    $sql .= " AND vc.end_datetime < NOW()";
}

$sql .= ($filter === 'past')
    ? " ORDER BY vc.end_datetime DESC, vc.closure_id DESC"
    : " ORDER BY vc.start_datetime ASC, vc.closure_id ASC";

$closures = clFetchAll($conn, $sql);

$headingMap = [
    'upcoming' => 'Upcoming closures',
    'active'   => 'Active closures',
    'past'     => 'Past closures',
    'all'      => 'All closures',
];

$pageTitle = 'Closures';
include __DIR__ . '/../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">
<style>
  .cl-eyebrow { font-size: 11px; font-weight: 600; letter-spacing: .08em; color: #0f766e; text-transform: uppercase; margin-bottom: 4px; }
  .cl-cta { background: #eab308; color: #1e293b; font-weight: 600; border-radius: 10px; padding: 10px 18px; border: 0; font-size: 13.5px; display: inline-flex; align-items: center; gap: 6px; cursor: pointer; }
  .cl-cta:hover { background: #ca8a04; color: #fff; }
  .cl-grid { display: grid; grid-template-columns: minmax(0, 1fr) 300px; gap: 20px; align-items: start; }
  @media (max-width: 1020px) { .cl-grid { grid-template-columns: 1fr; } }
  .cl-card { background: #fff; border: 1px solid #e5eceb; border-radius: 16px; box-shadow: 0 8px 24px rgba(15, 23, 42, .04); overflow: hidden; }
  .cl-card-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 18px 22px; border-bottom: 1px solid #f1f5f9; }
  .cl-card-head h2 { margin: 0; font-size: 16px; font-weight: 700; color: #0f172a; }
  .cl-card-head small { display: block; font-size: 12px; color: #64748b; margin-top: 2px; }
  .cl-select { border: 1px solid #cbd5e1; border-radius: 10px; padding: 8px 12px; font: inherit; font-size: 13px; color: #0f172a; background: #fff; }
  .cl-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 20px 22px; border-bottom: 1px solid #f1f5f9; }
  .cl-row:last-child { border-bottom: 0; }
  .cl-row-left { display: flex; align-items: flex-start; gap: 16px; min-width: 0; }
  .cl-date-col { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #0f766e; min-width: 112px; padding-top: 2px; }
  .cl-title-row { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .cl-venue { font-size: 15px; font-weight: 700; color: #0f172a; }
  .cl-pill { font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 999px; background: #fef3c7; color: #92400e; }
  .cl-pill-active { background: #fee2e2; color: #991b1b; }
  .cl-pill-ended { background: #e2e8f0; color: #475569; }
  .cl-desc { font-size: 13px; color: #475569; margin-top: 4px; }
  .cl-sub { font-size: 11.5px; color: #64748b; margin-top: 6px; }
  .cl-actions { display: flex; align-items: center; gap: 8px; flex-shrink: 0; }
  .cl-edit-btn { border: 1px solid #99f6e4; background: #f0fdfa; color: #0f766e; border-radius: 9px; padding: 7px 13px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .cl-del-btn { border: 1px solid #fecaca; background: #fef2f2; color: #dc2626; border-radius: 9px; padding: 7px 10px; font-size: 12px; font-weight: 600; cursor: pointer; }
  .cl-empty { padding: 38px 22px; text-align: center; color: #64748b; }

  .cl-cal { background: #fff; border: 1px solid #e5eceb; border-radius: 16px; padding: 20px; box-shadow: 0 8px 24px rgba(15, 23, 42, .04); }
  .cl-cal-top { display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px; }
  .cl-cal-title { margin: 0; font-size: 15.5px; font-weight: 700; color: #0f172a; }
  .cl-cal-nav { display: flex; gap: 4px; }
  .cl-cal-nav a { width: 26px; height: 26px; border-radius: 8px; border: 1px solid #e2e8f0; color: #334155; text-decoration: none; display: grid; place-items: center; font-size: 13px; }
  .cl-cal-sub { font-size: 12px; color: #64748b; margin-bottom: 14px; }
  .cl-cal-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 4px; text-align: center; }
  .cl-cal-dow { font-size: 10px; font-weight: 600; color: #94a3b8; padding-bottom: 6px; text-transform: uppercase; }
  .cl-cal-day { height: 32px; border-radius: 8px; display: grid; place-items: center; font-size: 12px; color: #334155; }
  .cl-cal-day.is-muted { color: #cbd5e1; }
  .cl-cal-day.is-closed { background: #fef08a; color: #854d0e; font-weight: 700; }
  .cl-cal-legend { display: flex; align-items: center; gap: 8px; margin-top: 14px; font-size: 11.5px; color: #64748b; }
  .cl-cal-swatch { width: 10px; height: 10px; border-radius: 3px; background: #fde047; display: inline-block; }

  dialog.cl-dialog { border: 0; border-radius: 16px; padding: 24px; max-width: 560px; width: calc(100% - 32px); box-shadow: 0 24px 60px rgba(15, 23, 42, .24); }
  dialog.cl-dialog::backdrop { background: rgba(15, 23, 42, .45); }
  .cl-dlg-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
  @media (max-width: 560px) { .cl-dlg-grid { grid-template-columns: 1fr; } }
  .cl-field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 14px; }
  .cl-field label { font-size: 12.5px; font-weight: 600; color: #334155; }
  .cl-field input, .cl-field select, .cl-field textarea { border: 1px solid #cbd5e1; border-radius: 10px; padding: 9px 12px; font: inherit; font-size: 13.5px; color: #0f172a; background: #fff; }
  .cl-field textarea { min-height: 84px; resize: vertical; }
  .cl-check { display: flex; align-items: center; gap: 8px; font-size: 13px; color: #334155; margin-bottom: 16px; cursor: pointer; }
  .cl-dlg-errs { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; border-radius: 10px; padding: 10px 12px; font-size: 12.5px; margin-bottom: 14px; }
  .cl-dlg-foot { display: flex; justify-content: flex-end; gap: 8px; }
  .cl-btn-save { border: 0; background: #0f766e; color: #fff; border-radius: 10px; padding: 9px 16px; font-size: 13.5px; font-weight: 600; cursor: pointer; }
  .cl-btn-cancel { border: 1px solid #cbd5e1; background: #f8fafc; color: #334155; border-radius: 10px; padding: 9px 14px; font-size: 13.5px; font-weight: 600; cursor: pointer; }
</style>

<div class="cl-eyebrow"><?= $isAdmin ? 'Administration' : 'Student / Staff Portal' ?></div>
<div class="venue-page-head">
  <div>
    <h1 class="venue-title">Closures</h1>
    <p class="venue-subtitle">
      <?= $isAdmin ? 'Schedule venue closures and communicate booking disruptions.' : 'View scheduled lab maintenance, events, and closures.' ?>
    </p>
  </div>
  <?php if ($isAdmin): ?>
    <button type="button" class="cl-cta" id="clOpenAddBtn">+ Schedule closure</button>
  <?php endif; ?>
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

<div class="cl-grid">
  <section class="cl-card" aria-label="Closures list">
    <header class="cl-card-head">
      <div>
        <h2><?= e($headingMap[$filter] ?? 'Upcoming closures') ?></h2>
        <small><?= count($closures) ?> scheduled event<?= count($closures) === 1 ? '' : 's' ?></small>
      </div>

      <form method="get" action="closurelist.php">
        <input type="hidden" name="month" value="<?= e($calMonth) ?>">
        <select name="filter" class="cl-select" aria-label="Filter closures" onchange="this.form.submit()">
          <option value="upcoming" <?= $filter === 'upcoming' ? 'selected' : '' ?>>Upcoming</option>
          <option value="active" <?= $filter === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="past" <?= $filter === 'past' ? 'selected' : '' ?>>Past</option>
          <option value="all" <?= $filter === 'all' ? 'selected' : '' ?>>All</option>
        </select>
      </form>
    </header>

    <?php if (!$closures): ?>
      <div class="cl-empty">No closures in this view.</div>
    <?php endif; ?>

    <?php foreach ($closures as $c):
      $cid       = (int)$c['closure_id'];
      $startTs   = strtotime((string)$c['start_datetime']);
      $endTs     = strtotime((string)$c['end_datetime']);
      $sameDay   = date('Y-m-d', $startTs) === date('Y-m-d', $endTs);
      $dateLabel = $sameDay ? date('j M Y', $startTs) : (date('j', $startTs) . '–' . date('j M Y', $endTs));
      $daysSpan  = max(1, (int)ceil(($endTs - $startTs) / 86400));
      $dayText   = $daysSpan === 1 ? 'Full day' : ($daysSpan . ' days');
      $affCount  = (int)$c['affected_bookings'];
      $affText   = $affCount === 0 ? 'No bookings' : ($affCount . ' booking' . ($affCount === 1 ? '' : 's') . ' affected');
      $state     = (string)$c['state_label'];
      $pillClass = $state === 'Active' ? 'cl-pill cl-pill-active' : ($state === 'Ended' ? 'cl-pill cl-pill-ended' : 'cl-pill');
    ?>
      <article class="cl-row">
        <div class="cl-row-left">
          <div class="cl-date-col">
            <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
              <rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
            </svg>
            <span><?= e($dateLabel) ?></span>
          </div>

          <div>
            <div class="cl-title-row">
              <span class="cl-venue"><?= e($c['venue_name']) ?></span>
              <span class="<?= $pillClass ?>"><?= e($state) ?></span>
            </div>
            <div class="cl-desc"><?= e($c['description'] ?: ($c['closure_type'] ?: 'Scheduled closure')) ?></div>
            <div class="cl-sub"><?= e($dayText) ?> &middot; <?= e($affText) ?></div>
          </div>
        </div>

        <?php if ($isAdmin): ?>
          <div class="cl-actions">
            <button
              type="button"
              class="cl-edit-btn js-cl-edit"
              data-id="<?= $cid ?>"
              data-venue="<?= (int)$c['venue_id'] ?>"
              data-type="<?= e((string)($c['closure_type'] ?: 'Faculty event')) ?>"
              data-start="<?= e(clToInputDt((string)$c['start_datetime'], date('Y-m-d\T08:00'))) ?>"
              data-end="<?= e(clToInputDt((string)$c['end_datetime'], date('Y-m-d\T18:00'))) ?>"
              data-desc="<?= e((string)($c['description'] ?? '')) ?>"
            >Edit</button>

            <form method="post" action="closurelist.php?filter=<?= urlencode($filter) ?>&month=<?= urlencode($calMonth) ?>" onsubmit="return confirm('Delete this closure?');">
              <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
              <input type="hidden" name="closure_id" value="<?= $cid ?>">
              <input type="hidden" name="action" value="delete">
              <button type="submit" class="cl-del-btn">Delete</button>
            </form>
          </div>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
  </section>

  <!-- Right calendar widget -->
  <aside class="cl-cal" aria-label="Closure calendar">
    <div class="cl-cal-top">
      <h2 class="cl-cal-title"><?= e(date('F Y', $calFirstTs)) ?></h2>
      <div class="cl-cal-nav">
        <a href="closurelist.php?filter=<?= urlencode($filter) ?>&month=<?= urlencode($prevMonth) ?>" aria-label="Previous month">&lsaquo;</a>
        <a href="closurelist.php?filter=<?= urlencode($filter) ?>&month=<?= urlencode($nextMonth) ?>" aria-label="Next month">&rsaquo;</a>
      </div>
    </div>
    <div class="cl-cal-sub">Closure calendar</div>

    <div class="cl-cal-grid">
      <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow): ?>
        <div class="cl-cal-dow"><?= $dow ?></div>
      <?php endforeach; ?>

      <?php for ($i = 1; $i < $calStartDow; $i++): ?>
        <div class="cl-cal-day is-muted">&middot;</div>
      <?php endfor; ?>

      <?php for ($d = 1; $d <= $calDaysInMon; $d++): ?>
        <div class="cl-cal-day <?= isset($closedDays[$d]) ? 'is-closed' : '' ?>"><?= $d ?></div>
      <?php endfor; ?>
    </div>

    <div class="cl-cal-legend">
      <span class="cl-cal-swatch"></span>
      <span>Scheduled venue closure</span>
    </div>
  </aside>
</div>

<?php if ($isAdmin): ?>
<dialog id="closureDialog" class="cl-dialog">
  <form method="post" action="closurelist.php?filter=<?= urlencode($filter) ?>&month=<?= urlencode($calMonth) ?>">
    <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
    <input type="hidden" name="action" value="save_closure">
    <input type="hidden" name="closure_id" id="clIdInput" value="<?= (int)$modalForm['closure_id'] ?>">

    <h3 id="clDialogTitle" style="margin:0 0 14px;">
      <?= (int)$modalForm['closure_id'] > 0 ? 'Edit lab closure' : 'Schedule lab closure' ?>
    </h3>

    <?php if ($formErrors): ?>
      <div class="cl-dlg-errs" role="alert">
        <?php foreach ($formErrors as $err): ?>
          <div><?= e($err) ?></div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <div class="cl-dlg-grid">
      <div class="cl-field">
        <label for="clVenueInput">Lab venue</label>
        <select id="clVenueInput" name="venue_id" required>
          <?php foreach ($venues as $v):
            $vid = (int)$v['venue_id'];
            $label = $v['venue_name'] . ($v['room_number'] ? ' (' . $v['room_number'] . ')' : '');
          ?>
            <option value="<?= $vid ?>" <?= (string)$vid === $modalForm['venue_id'] ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="cl-field">
        <label for="clTypeInput">Closure type</label>
        <select id="clTypeInput" name="closure_type" required>
          <?php foreach ($closureTypeOptions as $ct): ?>
            <option value="<?= e($ct) ?>" <?= $modalForm['closure_type'] === $ct ? 'selected' : '' ?>><?= e($ct) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>

    <div class="cl-dlg-grid">
      <div class="cl-field">
        <label for="clStartInput">Start date &amp; time</label>
        <input id="clStartInput" type="datetime-local" name="start_datetime" value="<?= e($modalForm['start_datetime']) ?>" required>
      </div>

      <div class="cl-field">
        <label for="clEndInput">End date &amp; time</label>
        <input id="clEndInput" type="datetime-local" name="end_datetime" value="<?= e($modalForm['end_datetime']) ?>" required>
      </div>
    </div>

    <div class="cl-field">
      <label for="clDescInput">Description / notes</label>
      <textarea id="clDescInput" name="description" maxlength="255" placeholder="e.g., Network infrastructure upgrade, equipment maintenance..."><?= e($modalForm['description']) ?></textarea>
    </div>

    <label class="cl-check">
      <input type="checkbox" id="clCloseVenueInput" name="close_venue" value="1" <?= $modalForm['close_venue'] ? 'checked' : '' ?>>
      <span>Also mark this lab venue as <strong>Closed</strong></span>
    </label>

    <div class="cl-dlg-foot">
      <button type="button" class="cl-btn-cancel" id="clCloseDlgBtn">Cancel</button>
      <button type="submit" class="cl-btn-save">Save closure</button>
    </div>
  </form>
</dialog>

<script>
(function () {
  const dlg = document.getElementById('closureDialog');
  const openBtn = document.getElementById('clOpenAddBtn');
  const closeBtn = document.getElementById('clCloseDlgBtn');
  if (!dlg) return;

  openBtn?.addEventListener('click', () => {
    document.getElementById('clDialogTitle').textContent = 'Schedule lab closure';
    document.getElementById('clIdInput').value = '0';
    document.getElementById('clTypeInput').value = 'Faculty event';
    document.getElementById('clDescInput').value = '';
    document.getElementById('clCloseVenueInput').checked = false;
    dlg.showModal();
  });

  closeBtn?.addEventListener('click', () => dlg.close());

  document.querySelectorAll('.js-cl-edit').forEach(btn => {
    btn.addEventListener('click', () => {
      document.getElementById('clDialogTitle').textContent = 'Edit lab closure';
      document.getElementById('clIdInput').value = btn.dataset.id || '0';
      document.getElementById('clVenueInput').value = btn.dataset.venue || '';
      document.getElementById('clTypeInput').value = btn.dataset.type || 'Faculty event';
      document.getElementById('clStartInput').value = btn.dataset.start || '';
      document.getElementById('clEndInput').value = btn.dataset.end || '';
      document.getElementById('clDescInput').value = btn.dataset.desc || '';
      document.getElementById('clCloseVenueInput').checked = false;
      dlg.showModal();
    });
  });

  <?php if ($reopenModal): ?>
  if (typeof dlg.showModal === 'function') dlg.showModal();
  <?php endif; ?>
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../shared/includes/footer.php'; ?>
