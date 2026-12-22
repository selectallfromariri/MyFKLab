<?php
// Module 3/staff_returns.php (Lab Technical Staff: QR Lookup, Return Inspection & History)
require_once 'config.php';
require_once 'layout.php';

if (!$IS_TECH_STAFF) {
    header('Location: my_borrowing.php');
    exit;
}

$flashMessage = '';
$flashType    = 'success';
$action       = $_POST['action'] ?? '';
$qrFilter     = trim($_GET['qr'] ?? '');
$focusQr      = isset($_GET['focus_qr']);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'mark_returned') {
    $borrowingId    = (int)($_POST['borrowing_id'] ?? 0);
    $actualReturnAt = trim($_POST['actual_return_at'] ?? '');
    $condition      = trim($_POST['return_condition'] ?? 'Good');
    $notes          = trim($_POST['condition_notes'] ?? '');

    $allowedCond = ['Good', 'Minor Damage', 'Severe Damage', 'Missing'];
    $actualSql   = $actualReturnAt !== ''
        ? parseLocalDatetimeToSql($actualReturnAt)
        : date('Y-m-d H:i:s');

    if ($borrowingId <= 0 || !in_array($condition, $allowedCond, true) || $actualSql === null) {
        $flashMessage = 'Please provide valid return inspection details.';
        $flashType    = 'error';
    } else {
        $conn->begin_transaction();
        try {
            $bLookup = $conn->prepare("SELECT user_id, equipment_id, expected_return_at FROM borrowing WHERE borrowing_id = ?");
            $bLookup->bind_param('i', $borrowingId);
            $bLookup->execute();
            $bRow = $bLookup->get_result()->fetch_assoc();
            $bLookup->close();

            if (!$bRow) {
                throw new RuntimeException('Borrowing record not found.');
            }
            $borrowerId  = (int)$bRow['user_id'];
            $equipmentId = (int)$bRow['equipment_id'];

            $ins = $conn->prepare(
                "INSERT INTO borrowing_return
                    (borrowing_id, actual_return_at, return_condition, condition_notes, inspected_by, inspected_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    actual_return_at = VALUES(actual_return_at),
                    return_condition = VALUES(return_condition),
                    condition_notes  = VALUES(condition_notes),
                    inspected_by     = VALUES(inspected_by),
                    inspected_at     = NOW()"
            );
            $ins->bind_param('isssi', $borrowingId, $actualSql, $condition, $notes, $CURRENT_USER_ID);
            $ins->execute();
            $ins->close();

            $statusAfter = ($condition === 'Missing') ? 'Missing' : 'Returned';
            $upd = $conn->prepare("UPDATE borrowing SET status = ? WHERE borrowing_id = ?");
            $upd->bind_param('si', $statusAfter, $borrowingId);
            $upd->execute();
            $upd->close();

            // Sync equipment availability status after return inspection
            if (columnExists($conn, 'equipment', 'availability_status')) {
                $equipAvail = match ($condition) {
                    'Missing'       => 'Unavailable',
                    'Severe Damage' => 'Maintenance',
                    default         => 'Available',
                };
                $eUpd = $conn->prepare("UPDATE equipment SET availability_status = ? WHERE equipment_id = ?");
                $eUpd->bind_param('si', $equipAvail, $equipmentId);
                $eUpd->execute();
                $eUpd->close();
            }

            $isLate = (strtotime($actualSql) > strtotime($bRow['expected_return_at']));
            $violationTypeName = null;
            $fineAmount = 0.00;

            if (in_array($condition, ['Minor Damage', 'Severe Damage', 'Missing'], true)) {
                $violationTypeName = 'Hardware Damage/Loss';
                $fineAmount = ($condition === 'Missing') ? 50.00 : (($condition === 'Severe Damage') ? 35.00 : 15.00);
            } elseif ($isLate) {
                $violationTypeName = 'Late Return';
                $fineAmount = 10.00;
            }

            $penaltyMsg = '';
            if ($violationTypeName !== null && tableExists($conn, 'penalty') && tableExists($conn, 'violation')) {
                $vStmt = $conn->prepare("SELECT violation_type_id FROM violation WHERE type_name = ? LIMIT 1");
                $vStmt->bind_param('s', $violationTypeName);
                $vStmt->execute();
                $vRow = $vStmt->get_result()->fetch_assoc();
                $vStmt->close();

                if ($vRow) {
                    $violationTypeId = (int)$vRow['violation_type_id'];
                    $dueDate = date('Y-m-d', strtotime('+14 days'));
                    $penaltyQr = 'PEN-' . $borrowingId . '-' . $borrowerId . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $remarkText = $notes !== '' ? $notes : "Auto-logged from return ({$condition})";

                    $pStmt = $conn->prepare(
                        "INSERT INTO penalty
                            (student_id, issued_by, violation_type_id, borrowing_id, remarks, fine_amount, issued_at, due_date, payment_status, qr_code)
                         VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, 'Unpaid', ?)"
                    );
                    $pStmt->bind_param('iiiisdss', $borrowerId, $CURRENT_USER_ID, $violationTypeId, $borrowingId, $remarkText, $fineAmount, $dueDate, $penaltyQr);
                    $pStmt->execute();
                    $pStmt->close();
                    $penaltyMsg = " Violation logged ({$violationTypeName}, RM " . number_format($fineAmount, 2) . ").";
                }
            }

            $conn->commit();
            $flashMessage = "Return inspected and marked as {$statusAfter} (Condition: {$condition}).{$penaltyMsg}";
        } catch (Throwable $ex) {
            $conn->rollback();
            $flashMessage = 'Error recording return: ' . $ex->getMessage();
            $flashType    = 'error';
        }
    }
}

$activeSql = "
    SELECT b.borrowing_id, b.requested_at, b.expected_return_at, b.pickup_at, b.qr_code, b.status,
           e.equipment_name, e.serial_number, u.name AS borrower_name
    FROM borrowing b
    JOIN equipment e ON b.equipment_id = e.equipment_id
    LEFT JOIN users u ON b.user_id = u.user_id
    WHERE b.status IN ('Confirmed', 'Borrowed', 'Pending')
";
$params = [];
$types  = '';

if ($qrFilter !== '') {
    $activeSql .= " AND (b.qr_code LIKE ? OR e.serial_number LIKE ?)";
    $likeQr = '%' . $qrFilter . '%';
    $params[] = $likeQr;
    $params[] = $likeQr;
    $types .= 'ss';
}
$activeSql .= " ORDER BY b.expected_return_at ASC";

$activeStmt = $conn->prepare($activeSql);
if ($types !== '') {
    $activeStmt->bind_param($types, ...$params);
}
$activeStmt->execute();
$activeLoans = $activeStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$activeStmt->close();

$histSql = "
    SELECT b.borrowing_id, b.requested_at, b.qr_code, b.status,
           e.equipment_name, e.serial_number, u.name AS borrower_name,
           br.actual_return_at, br.return_condition, br.condition_notes
    FROM borrowing b
    JOIN equipment e ON b.equipment_id = e.equipment_id
    LEFT JOIN users u ON b.user_id = u.user_id
    LEFT JOIN borrowing_return br ON br.borrowing_id = b.borrowing_id
    WHERE b.status IN ('Returned', 'Missing', 'Cancelled', 'Rejected')
    ORDER BY COALESCE(br.actual_return_at, b.requested_at) DESC
";
$histRes = $conn->query($histSql);
$historyRows = $histRes ? $histRes->fetch_all(MYSQLI_ASSOC) : [];

renderLayoutStart($focusQr ? 'Scan QR' : 'Returns and inspection', $focusQr ? 'scan_qr' : 'staff_returns', $flashMessage, $flashType);
?>

<div class="portal-eyebrow">LAB TECHNICAL STAFF PORTAL</div>
<h1 class="page-heading">Returns and inspection</h1>
<p class="page-subtitle">Scan or look up borrowing QR codes, record return timestamps, and inspect hardware condition.</p>

<form method="GET" action="staff_returns.php" class="filter-row">
  <div class="filter-controls">
    <div class="search-box-wrap">
      <span class="search-ico">🔍</span>
      <input
        type="text"
        name="qr"
        id="staffQrInput"
        class="search-input"
        placeholder="Scan or enter borrowing QR code (e.g. BRW-...) or serial number..."
        value="<?= e($qrFilter) ?>"
      />
    </div>
    <button type="submit" class="btn-outline-sm">Scan / Lookup QR</button>
    <?php if ($qrFilter !== ''): ?>
      <a href="staff_returns.php" class="btn-outline-sm" style="text-decoration:none;">Clear</a>
    <?php endif; ?>
  </div>
</form>

<?php if ($focusQr): ?>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      const inp = document.getElementById('staffQrInput');
      if (inp) inp.focus();
    });
  </script>
<?php endif; ?>

<section class="section-card">
  <div class="section-card-title">Pending return inspections</div>
  <div class="section-card-sub"><?= count($activeLoans) ?> items awaiting return or inspection</div>

  <?php if (empty($activeLoans)): ?>
    <p class="section-card-sub" style="margin:0;">No active loans match this lookup.</p>
  <?php else: ?>
    <?php foreach ($activeLoans as $loan):
      $dueFormatted = date('d M Y H:i', strtotime($loan['expected_return_at']));
    ?>
      <div class="loan-row">
        <div class="loan-left">
          <div class="equip-icon-box">📦</div>
          <div>
            <div style="font-size:13px; font-weight:600;"><?= e($loan['equipment_name']) ?></div>
            <div style="font-size:11px; color:#94a3b8;">
              <?= e($loan['serial_number']) ?>
              <?= !empty($loan['qr_code']) ? ' · ' . e($loan['qr_code']) : '' ?>
              <?= !empty($loan['borrower_name']) ? ' · ' . e($loan['borrower_name']) : '' ?>
            </div>
          </div>
        </div>

        <div class="loan-dates">
          <div>
            <div class="date-caption">Expected return</div>
            <div class="date-value"><?= e($dueFormatted) ?></div>
          </div>
        </div>

        <div class="loan-actions">
          <span class="status-pill pill-active">● <?= e($loan['status']) ?></span>

          <button
            type="button"
            class="btn-outline-sm"
            onclick="openQrModal(
              '<?= e(addslashes($loan['qr_code'] ?? '')) ?>',
              '<?= e(addslashes($loan['equipment_name'])) ?>',
              '<?= e(addslashes($loan['status'])) ?>',
              '<?= e(addslashes($dueFormatted)) ?>'
            )"
          >
            View QR
          </button>

          <button
            type="button"
            class="btn-outline-sm"
            onclick="openReturnModal(<?= (int)$loan['borrowing_id'] ?>, '<?= e(addslashes($loan['equipment_name'])) ?>')"
          >
            Inspect &amp; return
          </button>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<section class="section-card">
  <div class="section-card-title">Completed inspections &amp; history</div>
  <div class="section-card-sub">Recorded in <code>borrowing_return</code></div>

  <table class="history-table">
    <thead>
      <tr>
        <th>Equipment</th>
        <th>Borrower</th>
        <th>QR Reference</th>
        <th>Actual Return</th>
        <th>Condition</th>
        <th>Notes</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($historyRows)): ?>
        <tr>
          <td colspan="7" style="color:#64748b; text-align:center;">No completed return inspections yet.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($historyRows as $h): ?>
          <tr>
            <td>
              <div style="font-weight:600;"><?= e($h['equipment_name']) ?></div>
              <div style="font-size:10.5px; color:#94a3b8;"><?= e($h['serial_number']) ?></div>
            </td>
            <td><?= e($h['borrower_name'] ?: '—') ?></td>
            <td style="font-size:11px; color:#475569;"><?= e($h['qr_code'] ?: '—') ?></td>
            <td><?= $h['actual_return_at'] ? e(date('d M Y H:i', strtotime($h['actual_return_at']))) : '—' ?></td>
            <td><?= e($h['return_condition'] ?: '—') ?></td>
            <td><?= e($h['condition_notes'] ?: '—') ?></td>
            <td>
              <span class="status-pill <?= $h['status'] === 'Returned' ? 'pill-returned' : 'pill-muted' ?>">
                ● <?= e($h['status']) ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
  </table>
</section>

<!-- QR Modal -->
<div class="modal-backdrop" id="qrModal">
  <div class="modal-card">
    <div class="modal-header">
      <div class="modal-title">Borrowing QR Reference</div>
      <button type="button" class="flash-close" onclick="closeModal('qrModal')">✕</button>
    </div>
    <div class="qr-preview-box">
      <div id="qrEquipTitle" style="font-weight:700; font-size:13.5px; margin-bottom:10px;"></div>
      <div id="qrMatrixBox"></div>
      <div id="qrCodeText" class="qr-code-badge"></div>
      <div id="qrStatusText" style="font-size:11.5px; color:#475569; margin-top:10px;"></div>
      <div id="qrDueText" style="font-size:11.5px; color:#475569; margin-top:2px;"></div>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn-primary" onclick="closeModal('qrModal')">Done</button>
    </div>
  </div>
</div>

<!-- Return Inspection Modal -->
<div class="modal-backdrop" id="returnModal">
  <div class="modal-card">
    <div class="modal-header">
      <div class="modal-title">Record equipment return &amp; inspection</div>
      <button type="button" class="flash-close" onclick="closeModal('returnModal')">✕</button>
    </div>
    <form method="POST" action="staff_returns.php">
      <input type="hidden" name="action" value="mark_returned" />
      <input type="hidden" name="borrowing_id" id="returnBorrowingId" />

      <div class="form-group">
        <div class="form-label">Equipment</div>
        <div id="returnEquipLabel" style="font-weight:600; font-size:12.5px;"></div>
      </div>

      <div class="form-group">
        <label class="form-label" for="actualReturnInput">Actual return date &amp; time</label>
        <input type="datetime-local" name="actual_return_at" id="actualReturnInput" class="form-control" required />
      </div>

      <div class="form-group">
        <label class="form-label" for="returnConditionSelect">Return condition</label>
        <select name="return_condition" id="returnConditionSelect" class="form-control">
          <option value="Good">Good</option>
          <option value="Minor Damage">Minor Damage</option>
          <option value="Severe Damage">Severe Damage</option>
          <option value="Missing">Missing</option>
        </select>
      </div>

      <div class="form-group">
        <label class="form-label" for="conditionNotesInput">Condition notes</label>
        <input type="text" name="condition_notes" id="conditionNotesInput" class="form-control" placeholder="Optional inspection remarks..." />
      </div>

      <div class="rules-box">
        Late returns or damaged/missing conditions automatically log a violation and penalty record when configured in the database, and update equipment availability.
      </div>

      <div class="modal-actions">
        <button type="button" class="btn-outline-sm" onclick="closeModal('returnModal')">Cancel</button>
        <button type="submit" class="btn-primary">Save Inspection</button>
      </div>
    </form>
  </div>
</div>

<?php renderLayoutEnd(); ?>