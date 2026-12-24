<?php
/**
 * ManageVenue/bookingnew.php - Student/Staff Lab Slot Booking (3-step card UI + workstation options + clash check)
 */
require_once __DIR__ . '/../shared/includes/auth.php';
requireAuth();

/* ---------- helpers ---------- */
function bnFetchAll(mysqli $conn, string $sql, string $types = '', array $params = []): array {
    $stmt = $conn->prepare($sql);
    if ($params) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function bnBookingCode(int $id): string {
    return 'BK-' . str_pad((string)$id, 3, '0', STR_PAD_LEFT);
}

function bnQrCode(int $id): string {
    return 'QR-' . bnBookingCode($id);
}

function bnCurrentUserId(): int {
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

function bnCurrentRole(): string {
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

function bnIsAdmin(): bool {
    return strcasecmp(bnCurrentRole(), 'Lab Administrator') === 0;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$currentUserId = bnCurrentUserId();
$isAdmin       = bnIsAdmin();

$pendingBadgeCount = 0;
if ($isAdmin) {
    $res = $conn->query("SELECT COUNT(*) AS cnt FROM booking WHERE status = 'Pending'");
    if ($res) {
        $pendingBadgeCount = (int)($res->fetch_assoc()['cnt'] ?? 0);
    }
}

$venues = bnFetchAll(
    $conn,
    "SELECT v.venue_id, v.lab_type, v.capacity, v.status, l.location_name, l.room_number
       FROM lab_venue v
       LEFT JOIN lab_location l ON l.location_id = v.location_id
   ORDER BY l.location_name ASC, v.venue_id ASC"
);

$slots = bnFetchAll(
    $conn,
    "SELECT slot_id, start_time, end_time
       FROM time_slot
   ORDER BY start_time ASC"
);

$workstations = bnFetchAll(
    $conn,
    "SELECT workstation_id, venue_id, workstation_code, status
       FROM workstation
   ORDER BY venue_id ASC, workstation_code ASC"
);

$purposeOptions = [
    'Group meeting',
    'Capstone / project work',
    'Sensor / hardware testing',
    'Network simulation',
    'Software development',
    'Exam / lab revision',
];

$editId = (int)($_GET['edit'] ?? 0);
$editingBooking = null;

if ($editId > 0) {
    $rows = bnFetchAll(
        $conn,
        "SELECT booking_id, user_id, venue_id, workstation_id, slot_id, booking_date, purpose, status, qr_code
           FROM booking
          WHERE booking_id = ?
          LIMIT 1",
        'i',
        [$editId]
    );
    if ($rows) {
        $row = $rows[0];
        if ($isAdmin || (int)$row['user_id'] === $currentUserId) {
            $editingBooking = $row;
        } else {
            $_SESSION['flash'] = ['type' => 'error', 'msg' => 'You do not have permission to edit that booking.'];
            header('Location: bookingmy.php');
            exit;
        }
    }
}

$defaultVenueId = $editingBooking
    ? (string)$editingBooking['venue_id']
    : (string)($_GET['venue'] ?? ($venues[0]['venue_id'] ?? ''));

$existingPurpose = $editingBooking ? (string)$editingBooking['purpose'] : '';
$parsedPurpose = $existingPurpose;
$parsedNotes   = '';
if (strpos($existingPurpose, ' — ') !== false) {
    [$parsedPurpose, $parsedNotes] = explode(' — ', $existingPurpose, 2);
}

$form = [
    'venue_id'       => $defaultVenueId,
    'workstation_id' => $editingBooking && $editingBooking['workstation_id'] !== null ? (string)$editingBooking['workstation_id'] : '',
    'booking_date'   => $editingBooking ? (string)$editingBooking['booking_date'] : date('Y-m-d'),
    'slot_id'        => $editingBooking ? (string)$editingBooking['slot_id'] : '',
    'purpose'        => in_array($parsedPurpose, $purposeOptions, true) ? $parsedPurpose : ($parsedPurpose !== '' ? $parsedPurpose : ''),
    'notes'          => $parsedNotes,
];

$errors = [];
$createdBooking = null;

function bnCheckAvailability(
    mysqli $conn,
    int $venueId,
    ?int $workstationId,
    int $slotId,
    string $bookingDate,
    bool $isAdmin,
    int $excludeBookingId = 0
): array {
    $venueRows = bnFetchAll($conn, "SELECT status FROM lab_venue WHERE venue_id = ? LIMIT 1", 'i', [$venueId]);
    if (!$venueRows) {
        return ['ok' => false, 'msg' => 'Selected lab venue does not exist.'];
    }
    $venueStatus = (string)$venueRows[0]['status'];
    if ($venueStatus === 'Closed') {
        return ['ok' => false, 'msg' => 'This lab venue is currently Closed.'];
    }
    if ($venueStatus === 'Maintenance' && !$isAdmin) {
        return ['ok' => false, 'msg' => 'This lab venue is under Maintenance and unavailable for booking.'];
    }

    $slotRows = bnFetchAll($conn, "SELECT start_time, end_time FROM time_slot WHERE slot_id = ? LIMIT 1", 'i', [$slotId]);
    if (!$slotRows) {
        return ['ok' => false, 'msg' => 'Invalid time slot selected.'];
    }
    $slotStart = $bookingDate . ' ' . $slotRows[0]['start_time'];
    $slotEnd   = $bookingDate . ' ' . $slotRows[0]['end_time'];

    $closures = bnFetchAll(
        $conn,
        "SELECT closure_type
           FROM venue_closure
          WHERE venue_id = ?
            AND start_datetime < ?
            AND end_datetime > ?
          LIMIT 1",
        'iss',
        [$venueId, $slotEnd, $slotStart]
    );
    if ($closures) {
        $type = $closures[0]['closure_type'] ?: 'Scheduled closure';
        return ['ok' => false, 'msg' => "Venue is closed during this slot ({$type})."];
    }

    if ($workstationId !== null) {
        $wsRows = bnFetchAll($conn, "SELECT venue_id, status FROM workstation WHERE workstation_id = ? LIMIT 1", 'i', [$workstationId]);
        if (!$wsRows || (int)$wsRows[0]['venue_id'] !== $venueId) {
            return ['ok' => false, 'msg' => 'Selected workstation does not belong to this venue.'];
        }
        if ($wsRows[0]['status'] !== 'Available' && !$isAdmin) {
            return ['ok' => false, 'msg' => 'Selected workstation is currently under Maintenance.'];
        }
    }

    $sql = "SELECT booking_id
              FROM booking
             WHERE venue_id = ?
               AND slot_id = ?
               AND booking_date = ?
               AND status <> 'Cancelled'";
    $types  = 'iis';
    $params = [$venueId, $slotId, $bookingDate];

    if ($excludeBookingId > 0) {
        $sql .= " AND booking_id <> ?";
        $types .= 'i';
        $params[] = $excludeBookingId;
    }
    if ($workstationId !== null) {
        $sql .= " AND (workstation_id IS NULL OR workstation_id = ?)";
        $types .= 'i';
        $params[] = $workstationId;
    }
    $sql .= " FOR UPDATE";

    $clashes = bnFetchAll($conn, $sql, $types, $params);
    if ($clashes) {
        $clashCode = bnBookingCode((int)$clashes[0]['booking_id']);
        return ['ok' => false, 'msg' => "Slot clash detected with booking {$clashCode}. Please pick another slot or workstation."];
    }

    return ['ok' => true, 'msg' => ''];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $errors['general'] = 'Invalid form token. Please refresh and try again.';
    } else {
        $form['venue_id']       = trim($_POST['venue_id'] ?? '');
        $form['workstation_id'] = trim($_POST['workstation_id'] ?? '');
        $form['booking_date']   = trim($_POST['booking_date'] ?? '');
        $form['slot_id']        = trim($_POST['slot_id'] ?? '');
        $form['purpose']        = trim($_POST['purpose'] ?? '');
        $form['notes']          = trim($_POST['notes'] ?? '');

        $venueId       = ctype_digit($form['venue_id']) ? (int)$form['venue_id'] : 0;
        $workstationId = ($form['workstation_id'] !== '' && ctype_digit($form['workstation_id'])) ? (int)$form['workstation_id'] : null;
        $slotId        = ctype_digit($form['slot_id']) ? (int)$form['slot_id'] : 0;
        $bookingDate   = $form['booking_date'];
        $purposeFinal  = $form['notes'] !== '' ? ($form['purpose'] . ' — ' . $form['notes']) : $form['purpose'];

        if ($venueId <= 0) $errors['venue_id'] = 'Please select a lab venue.';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $bookingDate)) {
            $errors['booking_date'] = 'Please choose a valid booking date.';
        } elseif (!$isAdmin && $bookingDate < date('Y-m-d')) {
            $errors['booking_date'] = 'Booking date cannot be in the past.';
        }
        if ($slotId <= 0) $errors['slot_id'] = 'Please select a time slot.';
        if ($form['purpose'] === '') $errors['purpose'] = 'Please select a booking purpose.';
        if (mb_strlen($purposeFinal) > 255) $errors['purpose'] = 'Purpose and notes must be 255 characters or fewer.';
        if ($currentUserId <= 0) $errors['general'] = 'Session user could not be identified. Please sign in again.';

        if (!$errors) {
            try {
                $conn->begin_transaction();
                $excludeId = $editingBooking ? (int)$editingBooking['booking_id'] : 0;
                $check = bnCheckAvailability($conn, $venueId, $workstationId, $slotId, $bookingDate, $isAdmin, $excludeId);

                if (!$check['ok']) {
                    $conn->rollback();
                    $errors['clash'] = $check['msg'];
                } else {
                    if ($editingBooking) {
                        $bookingId = (int)$editingBooking['booking_id'];
                        $qrCode    = $editingBooking['qr_code'] ?: bnQrCode($bookingId);
                        $stmt = $conn->prepare(
                            "UPDATE booking
                                SET venue_id = ?, workstation_id = ?, slot_id = ?, booking_date = ?, purpose = ?, qr_code = ?
                              WHERE booking_id = ?"
                        );
                        $stmt->bind_param('iiisssi', $venueId, $workstationId, $slotId, $bookingDate, $purposeFinal, $qrCode, $bookingId);
                        $stmt->execute();
                        $conn->commit();

                        $_SESSION['flash'] = ['type' => 'success', 'title' => 'Booking updated', 'msg' => bnBookingCode($bookingId) . ' updated.'];
                        header('Location: ' . ($isAdmin ? 'bookinglist.php' : 'bookingmy.php'));
                        exit;
                    } else {
                        $status = 'Pending';
                        $qrTmp  = 'PENDING';
                        $stmt = $conn->prepare(
                            "INSERT INTO booking (user_id, venue_id, workstation_id, slot_id, booking_date, purpose, status, qr_code, created_at)
                             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())"
                        );
                        $stmt->bind_param('iiiissss', $currentUserId, $venueId, $workstationId, $slotId, $bookingDate, $purposeFinal, $status, $qrTmp);
                        $stmt->execute();

                        $bookingId = (int)$conn->insert_id;
                        $qrCode    = bnQrCode($bookingId);
                        $upd = $conn->prepare("UPDATE booking SET qr_code = ? WHERE booking_id = ?");
                        $upd->bind_param('si', $qrCode, $bookingId);
                        $upd->execute();
                        $conn->commit();

                        $createdBooking = [
                            'code'         => bnBookingCode($bookingId),
                            'qr_code'      => $qrCode,
                            'booking_date' => $bookingDate,
                            'status'       => $status,
                        ];
                    }
                }
            } catch (Throwable $ex) {
                try { $conn->rollback(); } catch (Throwable $ignore) {}
                $errors['general'] = 'Could not save your booking request. Please try again.';
            }
        }
    }
}

$pageTitle = 'Book a lab';
include __DIR__ . '/../shared/includes/header.php';
?>
<link rel="stylesheet" href="venue.css">
<style>
  .bn-eyebrow { font-size: 11px; font-weight: 600; letter-spacing: .08em; color: #0f766e; text-transform: uppercase; margin-bottom: 4px; }
  .bn-layout { display: grid; grid-template-columns: minmax(0, 1fr) 320px; gap: 22px; align-items: start; }
  @media (max-width: 980px) { .bn-layout { grid-template-columns: 1fr; } }
  .bn-stack { display: flex; flex-direction: column; gap: 18px; }
  .bn-card { background: #fff; border: 1px solid #e5eceb; border-radius: 16px; padding: 22px 24px; box-shadow: 0 8px 24px rgba(15, 23, 42, .04); }
  .bn-step-head { display: flex; align-items: flex-start; gap: 14px; margin-bottom: 18px; }
  .bn-step-num { width: 32px; height: 32px; border-radius: 999px; background: #0f766e; color: #fff; font-weight: 600; font-size: 14px; display: grid; place-items: center; flex-shrink: 0; }
  .bn-step-title { margin: 0; font-size: 17px; font-weight: 600; color: #0f172a; }
  .bn-step-sub { margin: 2px 0 0; font-size: 13px; color: #64748b; }
  .bn-venue-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
  @media (max-width: 820px) { .bn-venue-grid { grid-template-columns: 1fr; } }
  .bn-venue-tile { position: relative; border: 1.5px solid #e2e8f0; border-radius: 14px; padding: 16px; background: #fff; cursor: pointer; text-align: left; transition: .15s ease; display: flex; flex-direction: column; gap: 8px; }
  .bn-venue-tile input { position: absolute; opacity: 0; pointer-events: none; }
  .bn-venue-tile.is-selected { border-color: #0f766e; background: #f4fbfa; box-shadow: 0 0 0 1px #0f766e; }
  .bn-venue-tile.is-disabled { opacity: .55; cursor: not-allowed; background: #f8fafc; }
  .bn-venue-icon { width: 36px; height: 36px; border-radius: 10px; background: #e6f4f1; color: #0f766e; display: grid; place-items: center; }
  .bn-venue-name { font-size: 14px; font-weight: 600; color: #0f172a; }
  .bn-venue-meta { font-size: 12px; color: #64748b; }
  .bn-venue-cap { font-size: 12px; font-weight: 600; color: #0f766e; margin-top: auto; }
  .bn-grid-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
  @media (max-width: 640px) { .bn-grid-2 { grid-template-columns: 1fr; } }
  .bn-field { display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px; }
  .bn-field:last-child { margin-bottom: 0; }
  .bn-field label { font-size: 12.5px; font-weight: 600; color: #334155; }
  .bn-field input, .bn-field select, .bn-field textarea { width: 100%; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 14px; color: #0f172a; background: #fff; }
  .bn-field textarea { min-height: 96px; resize: vertical; }
  .bn-ws-header { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 8px; }
  .bn-ws-hint { font-size: 12px; color: #64748b; }
  .bn-ws-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(132px, 1fr)); gap: 10px; }
  .bn-ws-chip { position: relative; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 10px 12px; background: #fff; cursor: pointer; display: flex; flex-direction: column; gap: 2px; transition: .15s ease; }
  .bn-ws-chip input { position: absolute; opacity: 0; pointer-events: none; }
  .bn-ws-chip.is-selected { border-color: #0f766e; background: #f4fbfa; box-shadow: 0 0 0 1px #0f766e; }
  .bn-ws-chip.is-maint { opacity: .6; background: #fef9e7; border-color: #fde68a; }
  .bn-ws-chip.is-locked { cursor: not-allowed; opacity: .45; }
  .bn-ws-code { font-size: 13px; font-weight: 600; color: #0f172a; }
  .bn-ws-state { font-size: 11px; color: #64748b; }
  .bn-summary { position: sticky; top: 84px; background: #fff; border: 1px solid #e5eceb; border-radius: 16px; padding: 22px; box-shadow: 0 8px 24px rgba(15, 23, 42, .05); }
  .bn-summary-kicker { font-size: 11px; font-weight: 600; letter-spacing: .08em; color: #64748b; text-transform: uppercase; }
  .bn-summary-venue { font-size: 18px; font-weight: 700; color: #0f172a; margin: 6px 0 14px; }
  .bn-summary-row { display: flex; flex-direction: column; gap: 2px; padding: 12px 0; border-top: 1px solid #f1f5f9; }
  .bn-summary-row span { font-size: 11.5px; color: #64748b; }
  .bn-summary-row strong { font-size: 13.5px; color: #0f172a; }
  .bn-notice { background: #fef9e7; border: 1px solid #fde68a; color: #78350f; border-radius: 12px; padding: 12px; font-size: 12px; line-height: 1.45; margin: 14px 0 16px; }
  .bn-submit { width: 100%; border: 0; border-radius: 12px; padding: 13px 16px; background: #eab308; color: #1e293b; font-weight: 600; font-size: 14px; cursor: pointer; }
  .bn-submit:hover { background: #ca8a04; color: #fff; }
  .bn-err { color: #b91c1c; font-size: 12px; }
</style>

<div class="bn-eyebrow">Student / Staff Portal</div>
<div class="venue-page-head">
  <div>
    <h1 class="venue-title"><?= $editingBooking ? 'Edit lab booking' : 'Book a lab' ?></h1>
    <p class="venue-subtitle">Choose an available venue and submit your reservation request.</p>
  </div>
</div>

<?php if (!empty($errors['general']) || !empty($errors['clash'])): ?>
  <div class="venue-banner venue-banner-error" role="alert">
    <div class="venue-banner-left">
      <div>
        <div class="venue-banner-title"><?= !empty($errors['clash']) ? 'Booking clash / unavailable' : 'Unable to submit' ?></div>
        <div class="venue-banner-msg"><?= e($errors['clash'] ?? $errors['general']) ?></div>
      </div>
    </div>
  </div>
<?php endif; ?>

<?php if ($createdBooking): ?>
  <section class="bn-card" style="margin-bottom: 18px;" aria-label="Booking QR reference">
    <h2 style="margin:0 0 6px; font-size:17px;">Reservation submitted — <?= e($createdBooking['code']) ?></h2>
    <p style="margin:0 0 10px; color:#475569;">Status: <strong><?= e($createdBooking['status']) ?></strong> &middot; QR Reference: <code id="bnQrText"><?= e($createdBooking['qr_code']) ?></code></p>
    <div id="bnQrCanvas" style="margin-bottom:12px;"></div>
    <a class="venue-btn-add" href="bookingmy.php">Go to My bookings</a>
  </section>
  <script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
  <script>
    (function () {
      const box = document.getElementById('bnQrCanvas');
      const val = document.getElementById('bnQrText')?.textContent?.trim();
      if (box && val && typeof QRCode !== 'undefined') new QRCode(box, { text: val, width: 140, height: 140 });
    })();
  </script>
<?php endif; ?>

<form method="post" action="bookingnew.php<?= $editingBooking ? '?edit=' . (int)$editingBooking['booking_id'] : '' ?>" class="bn-layout">
  <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

  <div class="bn-stack">
    <!-- Step 1 -->
    <section class="bn-card">
      <div class="bn-step-head">
        <div class="bn-step-num">1</div>
        <div>
          <h2 class="bn-step-title">Select a venue</h2>
          <p class="bn-step-sub">Choose the lab that best suits your activity.</p>
        </div>
      </div>

      <div class="bn-venue-grid" role="radiogroup" aria-label="Select a venue">
        <?php foreach ($venues as $v):
          $vid      = (int)$v['venue_id'];
          $vName    = $v['location_name'] ?: ('Venue #' . $vid);
          $vRoom    = $v['room_number'] ?: 'Campus Lab';
          $vType    = $v['lab_type'] ?: 'Computing lab';
          $vCap     = (int)$v['capacity'];
          $vStatus  = (string)$v['status'];
          $blocked  = ($vStatus === 'Closed') || ($vStatus === 'Maintenance' && !$isAdmin);
          $checked  = ((string)$vid === $form['venue_id']) && !$blocked;
        ?>
          <label
            class="bn-venue-tile <?= $checked ? 'is-selected' : '' ?> <?= $blocked ? 'is-disabled' : '' ?>"
            data-name="<?= e($vName) ?>"
            data-loc="<?= e($vRoom) ?>"
            data-cap="<?= $vCap ?> seats"
            data-status="<?= e($vStatus) ?>"
          >
            <input type="radio" name="venue_id" value="<?= $vid ?>" <?= $checked ? 'checked' : '' ?> <?= $blocked ? 'disabled' : '' ?>>
            <div class="bn-venue-icon" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M10 21v-4h4v4"/></svg>
            </div>
            <div class="bn-venue-name"><?= e($vName) ?></div>
            <div class="bn-venue-meta"><?= e($vRoom) ?> &middot; <?= e($vType) ?></div>
            <div class="bn-venue-cap"><?= $vCap ?> seats<?= $blocked ? ' (' . e($vStatus) . ')' : '' ?></div>
          </label>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($errors['venue_id'])): ?><div class="bn-err" style="margin-top:8px;"><?= e($errors['venue_id']) ?></div><?php endif; ?>
    </section>

    <!-- Step 2 -->
    <section class="bn-card">
      <div class="bn-step-head">
        <div class="bn-step-num">2</div>
        <div>
          <h2 class="bn-step-title">Date and time</h2>
          <p class="bn-step-sub">Select your preferred session and workstation.</p>
        </div>
      </div>

      <div class="bn-grid-2">
        <div class="bn-field">
          <label for="booking_date">Date</label>
          <input id="booking_date" type="date" name="booking_date" value="<?= e($form['booking_date']) ?>" <?= !$isAdmin ? 'min="' . e(date('Y-m-d')) . '"' : '' ?> required>
          <?php if (!empty($errors['booking_date'])): ?><span class="bn-err"><?= e($errors['booking_date']) ?></span><?php endif; ?>
        </div>

        <div class="bn-field">
          <label for="slot_id">Time slot</label>
          <select id="slot_id" name="slot_id" required>
            <option value="">Select a time</option>
            <?php foreach ($slots as $s):
              $sid = (int)$s['slot_id'];
              $label = substr($s['start_time'], 0, 5) . ' – ' . substr($s['end_time'], 0, 5);
            ?>
              <option value="<?= $sid ?>" data-label="<?= e($label) ?>" <?= (string)$sid === $form['slot_id'] ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (!empty($errors['slot_id'])): ?><span class="bn-err"><?= e($errors['slot_id']) ?></span><?php endif; ?>
        </div>
      </div>

      <div class="bn-field" style="margin-top: 8px;">
        <div class="bn-ws-header">
          <label style="margin:0;">Workstation option</label>
          <span class="bn-ws-hint" id="bnWsCount">Whole lab selected</span>
        </div>

        <div class="bn-ws-grid" role="radiogroup" aria-label="Workstation options">
          <label class="bn-ws-chip <?= $form['workstation_id'] === '' ? 'is-selected' : '' ?>" data-label="Whole lab">
            <input type="radio" name="workstation_id" value="" <?= $form['workstation_id'] === '' ? 'checked' : '' ?>>
            <span class="bn-ws-code">Whole lab</span>
            <span class="bn-ws-state">Full room</span>
          </label>

          <?php foreach ($workstations as $ws):
            $wsId     = (int)$ws['workstation_id'];
            $wsVenue  = (int)$ws['venue_id'];
            $wsCode   = (string)$ws['workstation_code'];
            $wsStatus = (string)$ws['status'];
            $isMaint  = ($wsStatus !== 'Available');
            $locked   = $isMaint && !$isAdmin;
            $selected = ((string)$wsId === $form['workstation_id']) && !$locked;
          ?>
            <label
              class="bn-ws-chip <?= $selected ? 'is-selected' : '' ?> <?= $isMaint ? 'is-maint' : '' ?> <?= $locked ? 'is-locked' : '' ?>"
              data-venue-id="<?= $wsVenue ?>"
              data-label="<?= e($wsCode) ?>"
            >
              <input type="radio" name="workstation_id" value="<?= $wsId ?>" <?= $selected ? 'checked' : '' ?> <?= $locked ? 'disabled' : '' ?>>
              <span class="bn-ws-code"><?= e($wsCode) ?></span>
              <span class="bn-ws-state"><?= e($wsStatus) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- Step 3 -->
    <section class="bn-card">
      <div class="bn-step-head">
        <div class="bn-step-num">3</div>
        <div>
          <h2 class="bn-step-title">Booking details</h2>
          <p class="bn-step-sub">Tell the administrator how you plan to use the lab.</p>
        </div>
      </div>

      <div class="bn-field">
        <label for="purpose">Purpose</label>
        <select id="purpose" name="purpose" required>
          <option value="">Select a purpose</option>
          <?php foreach ($purposeOptions as $opt): ?>
            <option value="<?= e($opt) ?>" <?= $form['purpose'] === $opt ? 'selected' : '' ?>><?= e($opt) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (!empty($errors['purpose'])): ?><span class="bn-err"><?= e($errors['purpose']) ?></span><?php endif; ?>
      </div>

      <div class="bn-field">
        <label for="notes">Additional notes <span style="font-weight:400; color:#94a3b8;">Optional</span></label>
        <textarea id="notes" name="notes" placeholder="Add any setup or accessibility requirements.."><?= e($form['notes']) ?></textarea>
      </div>
    </section>
  </div>

  <!-- Right summary rail -->
  <aside class="bn-summary" aria-label="Booking summary">
    <div class="bn-summary-kicker">Booking Summary</div>
    <div class="bn-summary-venue" id="sumVenue">Select a venue</div>

    <div class="bn-summary-row">
      <span>Location</span>
      <strong id="sumLocation">—</strong>
    </div>
    <div class="bn-summary-row">
      <span>Capacity</span>
      <strong id="sumCapacity">—</strong>
    </div>
    <div class="bn-summary-row">
      <span>Space</span>
      <strong id="sumSpace">Whole lab</strong>
    </div>
    <div class="bn-summary-row">
      <span>Date &amp; time</span>
      <strong id="sumSlot"><?= e($form['booking_date']) ?></strong>
    </div>

    <div class="bn-notice">
      Your booking requires administrator approval. Submit at least 24 hours before your session.
    </div>

    <button type="submit" class="bn-submit">
      <?= $editingBooking ? 'Save changes &rarr;' : 'Submit booking request &rarr;' ?>
    </button>
  </aside>
</form>

<script>
(function () {
  const venueTiles = Array.from(document.querySelectorAll('.bn-venue-tile'));
  const wsChips = Array.from(document.querySelectorAll('.bn-ws-chip'));
  const wholeLabChip = wsChips.find(c => c.querySelector('input')?.value === '');
  const dateInp = document.getElementById('booking_date');
  const slotSel = document.getElementById('slot_id');

  const sumVenue = document.getElementById('sumVenue');
  const sumLoc = document.getElementById('sumLocation');
  const sumCap = document.getElementById('sumCapacity');
  const sumSpace = document.getElementById('sumSpace');
  const sumSlot = document.getElementById('sumSlot');
  const wsCount = document.getElementById('bnWsCount');

  function syncWorkstations(venueId, resetIfHidden) {
    let visibleCount = 0;
    let activeChip = null;

    wsChips.forEach(chip => {
      const input = chip.querySelector('input');
      if (!input) return;
      if (input.value === '') {
        chip.style.display = '';
        if (input.checked) activeChip = chip;
        return;
      }
      const match = venueId !== '' && chip.dataset.venueId === venueId;
      chip.style.display = match ? '' : 'none';
      if (match) visibleCount++;
      if (!match && input.checked && resetIfHidden) {
        input.checked = false;
        if (wholeLabChip) {
          wholeLabChip.querySelector('input').checked = true;
          activeChip = wholeLabChip;
        }
      } else if (match && input.checked) {
        activeChip = chip;
      }
    });

    if (!activeChip && wholeLabChip) {
      wholeLabChip.querySelector('input').checked = true;
      activeChip = wholeLabChip;
    }

    wsChips.forEach(chip => chip.classList.toggle('is-selected', chip === activeChip));

    if (wsCount) {
      wsCount.textContent = visibleCount > 0
        ? `${visibleCount} workstation${visibleCount === 1 ? '' : 's'} in this lab`
        : 'No workstations configured (Whole lab only)';
    }
    if (sumSpace) {
      sumSpace.textContent = activeChip?.dataset.label || 'Whole lab';
    }
  }

  function syncSummary(resetWs) {
    const selected = venueTiles.find(t => t.querySelector('input')?.checked);
    const vid = selected ? selected.querySelector('input').value : '';

    venueTiles.forEach(t => t.classList.toggle('is-selected', t === selected));

    if (selected) {
      sumVenue.textContent = selected.dataset.name || 'Venue';
      sumLoc.textContent = selected.dataset.loc || '—';
      sumCap.textContent = selected.dataset.cap || '—';
    } else {
      sumVenue.textContent = 'Select a venue';
      sumLoc.textContent = '—';
      sumCap.textContent = '—';
    }

    syncWorkstations(vid, resetWs);

    const slotLabel = slotSel?.selectedOptions?.[0]?.dataset?.label || '';
    sumSlot.textContent = (dateInp?.value || '—') + (slotLabel ? ' · ' + slotLabel : '');
  }

  venueTiles.forEach(t => t.addEventListener('change', () => syncSummary(true)));
  wsChips.forEach(c => c.addEventListener('change', () => {
    const selected = venueTiles.find(t => t.querySelector('input')?.checked);
    syncWorkstations(selected ? selected.querySelector('input').value : '', false);
  }));
  dateInp?.addEventListener('change', () => syncSummary(false));
  slotSel?.addEventListener('change', () => syncSummary(false));
  syncSummary(false);
})();
</script>

<?php include __DIR__ . '/../shared/includes/footer.php'; ?>
