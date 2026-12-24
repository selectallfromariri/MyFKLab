<?php
/**
 * ManageVenue/bookingmy.php - Student/Staff "My bookings" (QR pass + check-in/out + cancel)
 */
require_once __DIR__ . '/../shared/includes/auth.php';
requireAuth();

/* ---------- helpers ---------- */
function bmFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function bmRun(mysqli $conn, string $sql, string $types, array $params): int {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    return $stmt->affected_rows;
}

function bmBookingCode(int $id): string {
    return 'BK-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
}

function bmCurrentUserId(): int {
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

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$currentUserId = bmCurrentUserId();
if ($currentUserId <= 0) {
    $_SESSION['flash'] = ['type' => 'error', 'title' => 'Session expired', 'msg' => 'Please sign in again to view your bookings.'];
    header('Location: ../login.php');
    exit;
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

/* ---------- POST actions: cancel / check-in / check-out ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ok        = hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '');
    $bookingId = (int)($_POST['booking_id'] ?? 0);
    $action    = $_POST['action'] ?? '';

    if (!$ok || $bookingId <= 0) {
        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Invalid request', 'msg' => 'Please refresh and try again.'];
    } else {
        try {
            $owned = bmFetchAll(
                $conn,
                "SELECT booking_id, status, qr_code FROM booking WHERE booking_id = ? AND user_id = ? LIMIT 1",
                'ii',
                [$bookingId, $currentUserId]
            );

            if (!$owned) {
                $_SESSION['flash'] = ['type' => 'error', 'title' => 'Not found', 'msg' => 'Booking was not found for your account.'];
            } else {
                $status = (string)$owned[0]['status'];
                $code   = bmBookingCode($bookingId);

                if ($action === 'cancel') {
                    if (in_array($status, ['Pending', 'Confirmed'], true)) {
                        bmRun($conn, "UPDATE booking SET status = 'Cancelled' WHERE booking_id = ? AND user_id = ?", 'ii', [$bookingId, $currentUserId]);
                        $_SESSION['flash'] = ['type' => 'success', 'title' => 'Booking cancelled', 'msg' => "{$code} has been cancelled."];
                    } else {
                        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Cannot cancel', 'msg' => "{$code} is already {$status}."];
                    }
                } elseif ($action === 'checkin') {
                    if ($status !== 'Confirmed') {
                        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Check-in unavailable', 'msg' => "Only Confirmed bookings can check in."];
                    } else {
                        $existing = bmFetchAll($conn, "SELECT checkin_id FROM check_in_record WHERE booking_id = ? LIMIT 1", 'i', [$bookingId]);
                        if (!$existing) {
                            bmRun($conn, "INSERT INTO check_in_record (booking_id, check_in_time) VALUES (?, NOW())", 'i', [$bookingId]);
                        }
                        $_SESSION['flash'] = ['type' => 'success', 'title' => 'Checked in', 'msg' => "Check-in recorded for {$code}."];
                    }
                } elseif ($action === 'checkout') {
                    $openRows = bmFetchAll(
                        $conn,
                        "SELECT checkin_id FROM check_in_record WHERE booking_id = ? AND check_out_time IS NULL ORDER BY checkin_id DESC LIMIT 1",
                        'i',
                        [$bookingId]
                    );
                    if (!$openRows) {
                        $_SESSION['flash'] = ['type' => 'error', 'title' => 'Check-out unavailable', 'msg' => "Please check in to {$code} before checking out."];
                    } else {
                        $conn->begin_transaction();
                        bmRun($conn, "UPDATE check_in_record SET check_out_time = NOW() WHERE checkin_id = ?", 'i', [(int)$openRows[0]['checkin_id']]);
                        bmRun($conn, "UPDATE booking SET status = 'Completed' WHERE booking_id = ? AND user_id = ?", 'ii', [$bookingId, $currentUserId]);
                        $conn->commit();
                        $_SESSION['flash'] = ['type' => 'success', 'title' => 'Session completed', 'msg' => "Check-out recorded and {$code} marked Completed."];
                    }
                }
            }
        } catch (Throwable $ex) {
            try { $conn->rollback(); } catch (Throwable $ignore) {}
            $_SESSION['flash'] = ['type' => 'error', 'title' => 'Action failed', 'msg' => 'Could not update your booking right now.'];
        }
    }

    $qs = !empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '';
    header('Location: bookingmy.php' . $qs);
    exit;
}

/* ---------- summary counts ---------- */
$counts = ['Pending' => 0, 'Confirmed' => 0, 'Completed' => 0, 'Cancelled' => 0];
foreach (bmFetchAll($conn, "SELECT status, COUNT(*) AS cnt FROM booking WHERE user_id = ? GROUP BY status", 'i', [$currentUserId]) as $r) {
    $st = (string)$r['status'];
    if (isset($counts[$st])) {
        $counts[$st] = (int)$r['cnt'];
    }
}
$totalCount = array_sum($counts);

/* ---------- filters ---------- */
$filterStatus = trim($_GET['status'] ?? '');
$validFilters = ['Pending', 'Confirmed', 'Completed'];
if (!in_array($filterStatus, $validFilters, true)) {
    $filterStatus = '';
}
$searchQ = trim($_GET['q'] ?? '');

$sql = "SELECT b.booking_id, b.booking_date, b.purpose, b.status, b.qr_code, b.created_at,
               l.location_name AS venue_name, l.room_number,
               ts.start_time, ts.end_time,
               w.workstation_code,
               ci.checkin_id, ci.check_in_time, ci.check_out_time
          FROM booking b
          JOIN lab_venue v        ON v.venue_id = b.venue_id
          LEFT JOIN lab_location l ON l.location_id = v.location_id
          JOIN time_slot ts       ON ts.slot_id = b.slot_id
          LEFT JOIN workstation w ON w.workstation_id = b.workstation_id
          LEFT JOIN check_in_record ci ON ci.checkin_id = (
              SELECT c2.checkin_id
                FROM check_in_record c2
               WHERE c2.booking_id = b.booking_id
               ORDER BY c2.checkin_id DESC
               LIMIT 1
          )
         WHERE b.user_id = ?";
$types  = 'i';
$params = [$currentUserId];

if ($filterStatus !== '') {
    $sql .= " AND b.status = ?";
    $types .= 's';
    $params[] = $filterStatus;
}
if ($searchQ !== '') {
    $sql .= " AND (l.location_name LIKE ? OR b.purpose LIKE ? OR b.qr_code LIKE ? OR CONCAT('BK-', LPAD(b.booking_id, 3, '0')) LIKE ?)";
    $types .= 'ssss';
    $like = '%' . $searchQ . '%';
    array_push($params, $like, $like, $like, $like);
}
$sql .= " ORDER BY b.booking_date DESC, ts.start_time DESC, b.booking_id DESC";
$bookings = bmFetchAll($conn, $sql, $types, $params);

$badgeMap = [
    'Confirmed' => 'bm-badge-confirmed',
    'Pending'   => 'bm-badge-pending',
    'Completed' => 'bm-badge-completed',
    'Cancelled' => 'bm-badge-cancelled',
];

$pageTitle = 'My bookings';
include __DIR__ . '/../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">
<style>
  .bm-eyebrow { font-size: 11px; font-weight: 600; letter-spacing: .08em; color: #0f766e; text-transform: uppercase; margin-bottom: 4px; }
  .bm-tabs { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-bottom: 20px; }
  @media (max-width: 900px) { .bm-tabs { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
  .bm-tab { background: #fff; border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; text-decoration: none; color: #64748b; transition: .15s ease; }
  .bm-tab:hover { border-color: #99f6e4; }
  .bm-tab.is-active { border-color: #0f766e; background: #f2fbf9; color: #0f766e; }
  .bm-tab-label { font-size: 13px; font-weight: 600; }
  .bm-tab-num { font-size: 24px; font-weight: 700; color: #0f172a; }
  .bm-card { background: #fff; border: 1px solid #e5eceb; border-radius: 16px; box-shadow: 0 8px 24px rgba(15, 23, 42, .04); overflow: hidden; }
  .bm-card-head { display: flex; align-items: center; justify-content: space-between; gap: 14px; padding: 18px 22px; border-bottom: 1px solid #f1f5f9; flex-wrap: wrap; }
  .bm-card-head h2 { margin: 0; font-size: 16px; font-weight: 600; color: #0f172a; }
  .bm-card-head small { display: block; color: #64748b; font-size: 12px; margin-top: 2px; }
  .bm-search { display: flex; align-items: center; gap: 8px; border: 1px solid #cbd5e1; border-radius: 10px; padding: 8px 12px; background: #fff; min-width: 240px; }
  .bm-search input { border: 0; outline: 0; font: inherit; font-size: 13px; width: 100%; color: #0f172a; }
  .bm-row { display: flex; align-items: center; justify-content: space-between; gap: 18px; padding: 18px 22px; border-bottom: 1px solid #f1f5f9; flex-wrap: wrap; }
  .bm-row:last-child { border-bottom: 0; }
  .bm-row-left { display: flex; align-items: flex-start; gap: 16px; min-width: 260px; flex: 1; }
  .bm-date-pill { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #0f766e; background: #eefaf7; border-radius: 8px; padding: 6px 10px; white-space: nowrap; }
  .bm-venue-line { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
  .bm-venue-name { font-size: 15px; font-weight: 600; color: #0f172a; }
  .bm-meta-line { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; font-size: 12.5px; color: #64748b; margin-top: 6px; }
  .bm-sub-line { font-size: 12px; color: #64748b; margin-top: 5px; }
  .bm-badge { font-size: 11.5px; font-weight: 600; padding: 3px 10px; border-radius: 999px; }
  .bm-badge-confirmed { background: #dcfce7; color: #166534; }
  .bm-badge-pending { background: #fef3c7; color: #92400e; }
  .bm-badge-completed { background: #dbeafe; color: #1e40af; }
  .bm-badge-cancelled { background: #fee2e2; color: #991b1b; }
  .bm-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
  .bm-btn-details { border: 1px solid #cbd5e1; background: #f8fafc; color: #0f172a; border-radius: 9px; padding: 7px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .bm-btn-cancel { border: 1px solid #fecaca; background: #fef2f2; color: #dc2626; border-radius: 9px; padding: 7px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .bm-btn-checkin { border: 0; background: #0f766e; color: #fff; border-radius: 9px; padding: 7px 12px; font-size: 12.5px; font-weight: 600; cursor: pointer; }
  .bm-btn-cta { background: #eab308; color: #1e293b; font-weight: 600; border-radius: 10px; padding: 10px 16px; text-decoration: none; font-size: 13.5px; }
  .bm-empty { padding: 36px 22px; text-align: center; color: #64748b; }
  dialog.bm-dialog { border: 0; border-radius: 16px; padding: 24px; max-width: 440px; width: calc(100% - 32px); box-shadow: 0 24px 60px rgba(15, 23, 42, .22); }
  dialog.bm-dialog::backdrop { background: rgba(15, 23, 42, .45); }
  .bm-dl { display: grid; grid-template-columns: 110px 1fr; gap: 8px 12px; margin: 14px 0 18px; font-size: 13.5px; }
  .bm-dl dt { color: #64748b; }
  .bm-dl dd { margin: 0; font-weight: 600; color: #0f172a; }
</style>

<div class="bm-eyebrow">Student / Staff Portal</div>
<div class="venue-page-head">
  <div>
    <h1 class="venue-title">My bookings</h1>
    <p class="venue-subtitle">Track your lab reservations and their approval status.</p>
  </div>
  <a class="bm-btn-cta" href="bookingnew.php">Book a lab</a>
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

<!-- Status summary tabs -->
<nav class="bm-tabs" aria-label="Booking status filters">
  <a class="bm-tab <?= $filterStatus === '' ? 'is-active' : '' ?>" href="bookingmy.php<?= $searchQ !== '' ? '?q=' . urlencode($searchQ) : '' ?>">
    <span class="bm-tab-label">All</span>
    <span class="bm-tab-num"><?= $totalCount ?></span>
  </a>
  <a class="bm-tab <?= $filterStatus === 'Pending' ? 'is-active' : '' ?>" href="bookingmy.php?status=Pending<?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
    <span class="bm-tab-label">Pending</span>
    <span class="bm-tab-num"><?= $counts['Pending'] ?></span>
  </a>
  <a class="bm-tab <?= $filterStatus === 'Confirmed' ? 'is-active' : '' ?>" href="bookingmy.php?status=Confirmed<?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
    <span class="bm-tab-label">Confirmed</span>
    <span class="bm-tab-num"><?= $counts['Confirmed'] ?></span>
  </a>
  <a class="bm-tab <?= $filterStatus === 'Completed' ? 'is-active' : '' ?>" href="bookingmy.php?status=Completed<?= $searchQ !== '' ? '&q=' . urlencode($searchQ) : '' ?>">
    <span class="bm-tab-label">Completed</span>
    <span class="bm-tab-num"><?= $counts['Completed'] ?></span>
  </a>
</nav>

<section class="bm-card">
  <header class="bm-card-head">
    <div>
      <h2>Booking history</h2>
      <small><?= count($bookings) ?> booking record<?= count($bookings) === 1 ? '' : 's' ?></small>
    </div>
    <form class="bm-search" method="get" action="bookingmy.php">
      <?php if ($filterStatus !== ''): ?>
        <input type="hidden" name="status" value="<?= e($filterStatus) ?>">
      <?php endif; ?>
      <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="#64748b" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
      <input type="text" name="q" value="<?= e($searchQ) ?>" placeholder="Search bookings" aria-label="Search bookings">
    </form>
  </header>

  <?php if (!$bookings): ?>
    <div class="bm-empty">No bookings found. <a href="bookingnew.php">Book a lab</a> to reserve a slot.</div>
  <?php endif; ?>

  <?php foreach ($bookings as $b):
    $id       = (int)$b['booking_id'];
    $code     = bmBookingCode($id);
    $status   = (string)$b['status'];
    $qrRef    = (string)($b['qr_code'] ?: ('QR-' . $code));
    $dateDisp = date('j M Y', strtotime((string)$b['booking_date']));
    $slotDisp = substr((string)$b['start_time'], 0, 5) . ' – ' . substr((string)$b['end_time'], 0, 5);
    $locDisp  = $b['room_number'] ?: 'Campus Lab';
    $spaceDisp = $b['workstation_code'] ?: 'Whole lab';
    $checkedIn = !empty($b['check_in_time']) && empty($b['check_out_time']);
  ?>
    <article class="bm-row">
      <div class="bm-row-left">
        <div class="bm-date-pill"><?= e($dateDisp) ?></div>
        <div>
          <div class="bm-venue-line">
            <span class="bm-venue-name"><?= e($b['venue_name'] ?: ('Venue #' . $id)) ?></span>
            <span class="bm-badge <?= e($badgeMap[$status] ?? 'bm-badge-pending') ?>"><?= e($status) ?></span>
          </div>
          <div class="bm-meta-line">
            <span><?= e($locDisp) ?></span>
            <span><?= e($slotDisp) ?></span>
            <span><?= e($spaceDisp) ?></span>
          </div>
          <div class="bm-sub-line"><?= e($code) ?> &middot; <?= e($b['purpose']) ?></div>
        </div>
      </div>

      <div class="bm-actions">
        <?php if ($status === 'Confirmed' && !$checkedIn): ?>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="booking_id" value="<?= $id ?>">
            <input type="hidden" name="action" value="checkin">
            <button type="submit" class="bm-btn-checkin">Check in</button>
          </form>
        <?php elseif ($status === 'Confirmed' && $checkedIn): ?>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="booking_id" value="<?= $id ?>">
            <input type="hidden" name="action" value="checkout">
            <button type="submit" class="bm-btn-checkin">Check out</button>
          </form>
        <?php endif; ?>

        <button
          type="button"
          class="bm-btn-details js-qr-details"
          data-code="<?= e($code) ?>"
          data-qr="<?= e($qrRef) ?>"
          data-venue="<?= e($b['venue_name'] ?: '') ?>"
          data-space="<?= e($spaceDisp) ?>"
          data-date="<?= e($dateDisp) ?>"
          data-slot="<?= e($slotDisp) ?>"
          data-status="<?= e($status) ?>"
          data-checkin="<?= e($b['check_in_time'] ?: 'Not yet') ?>"
          data-checkout="<?= e($b['check_out_time'] ?: 'Not yet') ?>"
        >View details</button>

        <?php if (in_array($status, ['Pending', 'Confirmed'], true)): ?>
          <form method="post" onsubmit="return confirm('Cancel <?= e($code) ?>?');">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
            <input type="hidden" name="booking_id" value="<?= $id ?>">
            <input type="hidden" name="action" value="cancel">
            <button type="submit" class="bm-btn-cancel">Cancel</button>
          </form>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?>
</section>

<dialog id="bookingDetailsDialog" class="bm-dialog">
  <form method="dialog">
    <h3 id="bmDlgTitle" style="margin:0 0 4px;">Booking pass</h3>
    <p id="bmDlgSub" style="margin:0 0 12px; color:#64748b; font-size:13px;"></p>

    <div id="bmQrBox" style="display:flex; justify-content:center; padding:12px; background:#f8fafc; border-radius:12px;"></div>
    <div style="text-align:center; margin-top:8px; font-size:12.5px;">QR Reference: <code id="bmDlgQr"></code></div>

    <dl class="bm-dl">
      <dt>Space</dt><dd id="bmDlgSpace"></dd>
      <dt>Date &amp; slot</dt><dd id="bmDlgSlot"></dd>
      <dt>Status</dt><dd id="bmDlgStatus"></dd>
      <dt>Check-in</dt><dd id="bmDlgIn"></dd>
      <dt>Check-out</dt><dd id="bmDlgOut"></dd>
    </dl>

    <button type="submit" class="venue-btn-add" style="width:100%;">Close</button>
  </form>
</dialog>

<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<script>
(function () {
  const dlg = document.getElementById('bookingDetailsDialog');
  const qrBox = document.getElementById('bmQrBox');
  if (!dlg || !qrBox) return;

  document.querySelectorAll('.js-qr-details').forEach(btn => {
    btn.addEventListener('click', () => {
      const d = btn.dataset;
      document.getElementById('bmDlgTitle').textContent = `${d.code} — ${d.venue}`;
      document.getElementById('bmDlgSub').textContent = 'Present this QR code at the lab door to verify check-in.';
      document.getElementById('bmDlgQr').textContent = d.qr;
      document.getElementById('bmDlgSpace').textContent = d.space;
      document.getElementById('bmDlgSlot').textContent = `${d.date} · ${d.slot}`;
      document.getElementById('bmDlgStatus').textContent = d.status;
      document.getElementById('bmDlgIn').textContent = d.checkin;
      document.getElementById('bmDlgOut').textContent = d.checkout;

      qrBox.innerHTML = '';
      if (typeof QRCode !== 'undefined') {
        new QRCode(qrBox, { text: d.qr, width: 156, height: 156 });
      }
      if (typeof dlg.showModal === 'function') dlg.showModal();
    });
  });
})();
</script>

<?php include __DIR__ . '/../shared/includes/footer.php'; ?>
