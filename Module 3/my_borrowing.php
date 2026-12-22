<?php
// module3/my_borrowing.php
require_once 'config.php';
require_once 'layout.php';

$flashMessage = '';
$flashType    = 'success';

$action = $_POST['action'] ?? '';

// UPDATE: Edit expected return date or status of a borrowing record
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_borrowing') {
    $borrowingId      = (int)($_POST['borrowing_id'] ?? 0);
    $expectedReturnAt = trim($_POST['expected_return_at'] ?? '');
    $newStatus        = trim($_POST['status'] ?? 'Pending');

    $allowedStatuses = ['Pending', 'Confirmed', 'Borrowed', 'Cancelled'];
    if ($borrowingId > 0 && $expectedReturnAt !== '' && in_array($newStatus, $allowedStatuses, true)) {
        $expectedSql = str_replace('T', ' ', $expectedReturnAt) . ':00';
        $stmt = $conn->prepare(
            "UPDATE borrowing SET expected_return_at = ?, status = ?
             WHERE borrowing_id = ? AND user_id = ?"
        );
        $stmt->bind_param('ssii', $expectedSql, $newStatus, $borrowingId, $CURRENT_USER_ID);
        if ($stmt->execute()) {
            $flashMessage = 'Borrowing record updated.';
        } else {
            $flashMessage = 'Could not update record: ' . $conn->error;
            $flashType    = 'error';
        }
        $stmt->close();
    }
}

// MARK RETURNED: Record return inspection in borrowing_return & update borrowing
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'mark_returned') {
    $borrowingId    = (int)($_POST['borrowing_id'] ?? 0);
    $actualReturnAt = trim($_POST['actual_return_at'] ?? '');
    $condition      = trim($_POST['return_condition'] ?? 'Good');
    $notes          = trim($_POST['condition_notes'] ?? '');

    $allowedCond = ['Good', 'Minor Damage', 'Severe Damage', 'Missing'];
    if ($borrowingId > 0 && in_array($condition, $allowedCond, true)) {
        $actualSql = $actualReturnAt !== ''
            ? str_replace('T', ' ', $actualReturnAt) . ':00'
            : date('Y-m-d H:i:s');

        $conn->begin_transaction();
        try {
            $ins = $conn->prepare(
                "INSERT INTO borrowing_return
                    (borrowing_id, actual_return_at, return_condition, condition_notes, inspected_by, inspected_at)
                 VALUES (?, ?, ?, ?, ?, NOW())
                 ON DUPLICATE KEY UPDATE
                    actual_return_at = VALUES(actual_return_at),
                    return_condition = VALUES(return_condition),
                    condition_notes  = VALUES(condition_notes),
                    inspected_at     = NOW()"
            );
            $ins->bind_param('isssi', $borrowingId, $actualSql, $condition, $notes, $CURRENT_USER_ID);
            $ins->execute();
            $ins->close();

            $statusAfter = ($condition === 'Missing') ? 'Missing' : 'Returned';
            $upd = $conn->prepare("UPDATE borrowing SET status = ? WHERE borrowing_id = ? AND user_id = ?");
            $upd->bind_param('sii', $statusAfter, $borrowingId, $CURRENT_USER_ID);
            $upd->execute();
            $upd->close();

            $conn->commit();
            $flashMessage = "Equipment marked as {$statusAfter} (Condition: {$condition}).";
        } catch (Throwable $ex) {
            $conn->rollback();
            $flashMessage = 'Error recording return: ' . $ex->getMessage();
            $flashType    = 'error';
        }
    }
}

// DELETE: Remove a borrowing record
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_borrowing') {
    $borrowingId = (int)($_POST['borrowing_id'] ?? 0);
    if ($borrowingId > 0) {
        $stmt = $conn->prepare("DELETE FROM borrowing WHERE borrowing_id = ? AND user_id = ?");
        $stmt->bind_param('ii', $borrowingId, $CURRENT_USER_ID);
        if ($stmt->execute()) {
            $flashMessage = 'Borrowing record deleted.';
        } else {
            $flashMessage = 'Failed to delete record: ' . $conn->error;
            $flashType    = 'error';
        }
        $stmt->close();
    }
}

// Fetch active loans
$activeStmt = $conn->prepare(
    "SELECT b.borrowing_id, b.equipment_id, b.requested_at, b.expected_return_at, b.status,
            e.equipment_name, e.serial_number
     FROM borrowing b
     JOIN equipment e ON b.equipment_id = e.equipment_id
     WHERE b.user_id = ? AND b.status IN ('Pending', 'Confirmed', 'Borrowed')
     ORDER BY b.expected_return_at ASC"
);
$activeStmt->bind_param('i', $CURRENT_USER_ID);
$activeStmt->execute();
$activeLoans = $activeStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$activeStmt->close();

// Find items due within 48 hours for due-soon banner
$dueSoonItems = [];
$nowTs = time();
foreach ($activeLoans as $loan) {
    $dueTs = strtotime($loan['expected_return_at']);
    if ($dueTs !== false && ($dueTs - $nowTs) <= 48 * 3600) {
        $dueSoonItems[] = $loan;
    }
}

// Fetch borrowing history (returned / cancelled / missing)
$histStmt = $conn->prepare(
    "SELECT b.borrowing_id, b.requested_at, b.status,
            e.equipment_name, e.serial_number,
            br.actual_return_at, br.return_condition
     FROM borrowing b
     JOIN equipment e ON b.equipment_id = e.equipment_id
     LEFT JOIN borrowing_return br ON br.borrowing_id = b.borrowing_id
     WHERE b.user_id = ? AND b.status IN ('Returned', 'Cancelled', 'Missing', 'Rejected')
     ORDER BY COALESCE(br.actual_return_at, b.requested_at) DESC"
);
$histStmt->bind_param('i', $CURRENT_USER_ID);
$histStmt->execute();
$historyRows = $histStmt->get_result()->fetch_all(MYSQLI_ASSOC);
$histStmt->close();

renderLayoutStart('My borrowing', 'my_borrowing', $flashMessage, $flashType);
?>

<div class="portal-eyebrow">STUDENT / STAFF PORTAL</div>
<h1 class="page-heading">My borrowing</h1>
<p class="page-subtitle">Manage active equipment loans and review previous returns.</p>

<?php if (!empty($dueSoonItems)):
  $firstDue = $dueSoonItems[0];
?>
  <div class="due-alert-box">
    <span style="font-size:16px;">⚠️</span>
    <div>
      <div class="due-alert-title">
        <?= count($dueSoonItems) === 1 ? 'One item is due soon' : count($dueSoonItems) . ' items are due soon' ?>
      </div>
      <div class="due-alert-sub">
        Return your <?= e($firstDue['equipment_name']) ?> by <?= e(date('d M Y', strtotime($firstDue['expected_return_at']))) ?> to avoid a penalty.
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Active Loans Card -->
<section class="section-card">
  <div class="section-card-title">Active loans</div>
  <div class="section-card-sub"><?= count($activeLoans) ?> items currently borrowed</div>

  <?php if (empty($activeLoans)): ?>
    <p class="section-card-sub" style="margin:0;">You have no active equipment loans.</p>
  <?php else: ?>
    <?php foreach ($activeLoans as $loan):
      $dueTs = strtotime($loan['expected_return_at']);
      $isDueSoon = ($dueTs !== false && ($dueTs - $nowTs) <= 48 * 3600);
      $isoExpected = date('Y-m-d\TH:i', strtotime($loan['expected_return_at']));
    ?>
      <div class="loan-row">
        <div class="loan-left">
          <div class="equip-icon-box">📦</div>
          <div>
            <div style="font-size:13px; font-weight:600;"><?= e($loan['equipment_name']) ?></div>
            <div style="font-size:11px; color:#94a3b8;"><?= e($loan['serial_number']) ?></div>
          </div>
        </div>

        <div class="loan-dates">
          <div>
            <div class="date-caption">Borrowed on</div>
            <div class="date-value"><?= e(date('d M Y', strtotime($loan['requested_at']))) ?></div>
          </div>
          <div>
            <div class="date-caption">Return by</div>
            <div class="date-value"><?= e(date('d M Y', strtotime($loan['expected_return_at']))) ?></div>
          </div>
        </div>

        <div class="loan-actions">
          <?php if ($isDueSoon): ?>
            <span class="status-pill pill-due">● Due soon</span>
          <?php else: ?>
            <span class="status-pill pill-active">● Active</span>
          <?php endif; ?>

          <button
            type="button"
            class="btn-outline-sm"
            onclick="openReturnModal(<?= (int)$loan['borrowing_id'] ?>, '<?= e(addslashes($loan['equipment_name'])) ?>')"
          >
            Mark returned
          </button>

          <button
            type="button"
            class="btn-outline-sm"
            onclick="openEditBorrowModal(
              <?= (int)$loan['borrowing_id'] ?>,
              '<?= e(addslashes($loan['equipment_name'])) ?>',
              '<?= e($isoExpected) ?>',
              '<?= e($loan['status']) ?>'
            )"
          >
            Edit
          </button>

          <form method="POST" action="my_borrowing.php" style="display:inline;" onsubmit="return confirm('Delete this borrowing record?');">
            <input type="hidden" name="action" value="delete_borrowing" />
            <input type="hidden" name="borrowing_id" value="<?= (int)$loan['borrowing_id'] ?>" />
            <button type="submit" class="btn-danger-sm">Delete</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<!-- Borrowing History Table -->
<section class="section-card">
  <div class="section-card-title">Borrowing history</div>
  <div class="section-card-sub">Recently returned equipment</div>

  <table class="history-table">
    <thead>
      <tr>
        <th>Equipment</th>
        <th>Borrowed</th>
        <th>Returned</th>
        <th>Condition</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($historyRows)): ?>
        <tr>
          <td colspan="5" style="color:#64748b; text-align:center;">No past borrowing history yet.</td>
        </tr>
      <?php else: ?>
        <?php foreach ($historyRows as $h): ?>
          <tr>
            <td>
              <div style="font-weight:600;"><?= e($h['equipment_name']) ?></div>
              <div style="font-size:10.5px; color:#94a3b8;"><?= e($h['serial_number']) ?></div>
            </td>
            <td><?= e(date('d M Y', strtotime($h['requested_at']))) ?></td>
            <td><?= $h['actual_return_at'] ? e(date('d M Y', strtotime($h['actual_return_at']))) : '—' ?></td>
            <td><?= e($h['return_condition'] ?: '—') ?></td>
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

<!-- Mark Returned Modal -->
<div class="modal-backdrop" id="returnModal">
  <div class="modal-card">
    <div class="modal-header">
      <div class="modal-title">Record equipment return</div>
      <button type="button" class="flash-close" onclick="closeModal('returnModal')">✕</button>
    </div>
    <form method="POST" action="my_borrowing.php">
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

      <div class="modal-actions">
        <button type="button" class="btn-outline-sm" onclick="closeModal('returnModal')">Cancel</button>
        <button type="submit" class="btn-primary">Confirm Return</button>
      </div>
    </form>
  </div>
</div>

<!-- Edit Borrowing Modal -->
<div class="modal-backdrop" id="editBorrowModal">
  <div class="modal-card">
    <div class="modal-header">
      <div class="modal-title">Edit borrowing record</div>
      <button type="button" class="flash-close" onclick="closeModal('editBorrowModal')">✕</button>
    </div>
    <form method="POST" action="my_borrowing.php">
      <input type="hidden" name="action" value="update_borrowing" />
      <input type="hidden" name="borrowing_id" id="editBorrowingId" />

      <div class="form-group">
        <div class="form-label">Equipment</div>
        <div id="editEquipLabel" style="font-weight:600; font-size:12.5px;"></div>
      </div>

      <div class="form-group">
        <label class="form-label" for="editExpectedReturn">Expected return date &amp; time</label>
        <input type="datetime-local" name="expected_return_at" id="editExpectedReturn" class="form-control" required />
      </div>

      <div class="form-group">
        <label class="form-label" for="editStatusSelect">Status</label>
        <select name="status" id="editStatusSelect" class="form-control">
          <option value="Pending">Pending</option>
          <option value="Confirmed">Confirmed</option>
          <option value="Borrowed">Borrowed</option>
          <option value="Cancelled">Cancelled</option>
        </select>
      </div>

      <div class="modal-actions">
        <button type="button" class="btn-outline-sm" onclick="closeModal('editBorrowModal')">Cancel</button>
        <button type="submit" class="btn-primary">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<?php renderLayoutEnd(); ?>