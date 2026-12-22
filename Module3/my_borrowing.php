<?php
// Module 3/my_borrowing.php (Student: Active Loans, Edit/Cancel Pending Requests, QR Reference & History)
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once '../shared/includes/db.php';
require_once '../shared/includes/auth.php';

$user            = requireRole(['Student']);
$CURRENT_USER_ID = $user['user_id'];
$activePage      = 'my_borrowing';
$pageCrumb       = 'My borrowings';

function e(string $v): string { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); }

function parseLocalDatetimeToSql(string $input): ?string {
    $norm = str_replace('T', ' ', trim($input));
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $norm)) $norm .= ':00';
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $norm);
    return ($dt && $dt->format('Y-m-d H:i:s') === $norm) ? $norm : null;
}

$flashMessage = '';
$flashType    = 'success';
$action       = $_POST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_borrowing') {
    $borrowingId = (int)($_POST['borrowing_id'] ?? 0);
    $newStatus   = trim($_POST['status'] ?? 'Pending');
    $expectedSql = parseLocalDatetimeToSql($_POST['expected_return_at'] ?? '');

    if ($borrowingId <= 0 || $expectedSql === null || !in_array($newStatus, ['Pending', 'Cancelled'], true)) {
        $flashMessage = 'Please provide a valid expected return date/time and status.';
        $flashType    = 'error';
    } elseif ($newStatus === 'Pending' && strtotime($expectedSql) <= time()) {
        $flashMessage = 'Expected return date/time must be in the future.';
        $flashType    = 'error';
    } else {
        $stmt = $pdo->prepare(
            "UPDATE borrowing SET expected_return_at = :exp, status = :st
             WHERE borrowing_id = :bid AND user_id = :uid AND status = 'Pending'"
        );
        $stmt->execute([
            ':exp' => $expectedSql,
            ':st'  => $newStatus,
            ':bid' => $borrowingId,
            ':uid' => $CURRENT_USER_ID,
        ]);
        if ($stmt->rowCount() > 0) {
            $flashMessage = 'Pending borrowing request updated.';
        } else {
            $flashMessage = 'Only Pending requests can be edited or cancelled by a student.';
            $flashType    = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_borrowing') {
    $borrowingId = (int)($_POST['borrowing_id'] ?? 0);
    if ($borrowingId > 0) {
        $stmt = $pdo->prepare(
            "DELETE FROM borrowing
             WHERE borrowing_id = :bid AND user_id = :uid AND status IN ('Pending', 'Cancelled')"
        );
        $stmt->execute([':bid' => $borrowingId, ':uid' => $CURRENT_USER_ID]);
        if ($stmt->rowCount() > 0) {
            $flashMessage = 'Borrowing request removed.';
        } else {
            $flashMessage = 'Only Pending or Cancelled requests can be deleted.';
            $flashType    = 'error';
        }
    }
}

$activeStmt = $pdo->prepare(
    "SELECT b.borrowing_id, b.equipment_id, b.requested_at, b.expected_return_at, b.qr_code, b.status,
            e.equipment_name, e.serial_number
     FROM borrowing b
     JOIN equipment e ON b.equipment_id = e.equipment_id
     WHERE b.user_id = :uid AND b.status IN ('Pending', 'Confirmed', 'Borrowed')
     ORDER BY b.expected_return_at ASC"
);
$activeStmt->execute([':uid' => $CURRENT_USER_ID]);
$activeLoans = $activeStmt->fetchAll();

$dueSoonItems = [];
$nowTs = time();
foreach ($activeLoans as $loan) {
    $dueTs = strtotime($loan['expected_return_at']);
    if ($loan['status'] === 'Borrowed' && $dueTs !== false && ($dueTs - $nowTs) <= 48 * 3600) {
        $dueSoonItems[] = $loan;
    }
}

$histStmt = $pdo->prepare(
    "SELECT b.borrowing_id, b.requested_at, b.qr_code, b.status,
            e.equipment_name, e.serial_number,
            br.actual_return_at, br.return_condition
     FROM borrowing b
     JOIN equipment e ON b.equipment_id = e.equipment_id
     LEFT JOIN borrowing_return br ON br.borrowing_id = b.borrowing_id
     WHERE b.user_id = :uid AND b.status IN ('Returned', 'Cancelled', 'Missing', 'Rejected')
     ORDER BY COALESCE(br.actual_return_at, b.requested_at) DESC"
);
$histStmt->execute([':uid' => $CURRENT_USER_ID]);
$historyRows = $histStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My borrowings — MyFKLab</title>
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<div class="app-shell">
    <?php include '../shared/includes/sidebar.php'; ?>
    <div class="main-wrapper">
        <?php include '../shared/includes/header.php'; ?>

        <main class="content-area">
            <?php if ($flashMessage !== ''): ?>
                <div class="flash-banner <?= $flashType === 'error' ? 'flash-error' : 'flash-success' ?>">
                    <span><?= e($flashMessage) ?></span>
                    <button type="button" class="flash-close" onclick="this.parentElement.remove()">✕</button>
                </div>
            <?php endif; ?>

            <div class="portal-eyebrow">STUDENT PORTAL</div>
            <h1 class="page-heading">My borrowings</h1>
            <p class="page-subtitle">Track technician approval status, view your QR code, and review returns.</p>

            <?php if (!empty($dueSoonItems)): $firstDue = $dueSoonItems[0]; ?>
                <div class="due-alert-box">
                    <span style="font-size:16px;">⚠️</span>
                    <div>
                        <div class="due-alert-title"><?= count($dueSoonItems) === 1 ? 'One item is due soon' : count($dueSoonItems) . ' items are due soon' ?></div>
                        <div class="due-alert-sub">Return your <?= e($firstDue['equipment_name']) ?> by <?= e(date('d M Y', strtotime($firstDue['expected_return_at']))) ?> to avoid a penalty.</div>
                    </div>
                </div>
            <?php endif; ?>

            <section class="section-card">
                <div class="section-card-title">Active loans &amp; requests</div>
                <div class="section-card-sub"><?= count($activeLoans) ?> items in your active list</div>

                <?php if (empty($activeLoans)): ?>
                    <p class="section-card-sub" style="margin:0;">You have no active equipment loans or pending requests.</p>
                <?php else: foreach ($activeLoans as $loan):
                    $dueTs = strtotime($loan['expected_return_at']);
                    $isDueSoon = ($loan['status'] === 'Borrowed' && $dueTs !== false && ($dueTs - $nowTs) <= 48 * 3600);
                    $isoExpected = date('Y-m-d\TH:i', strtotime($loan['expected_return_at']));
                    $dueFormatted = date('d M Y H:i', strtotime($loan['expected_return_at']));
                ?>
                    <div class="loan-row">
                        <div class="loan-left">
                            <div class="equip-icon-box">📦</div>
                            <div>
                                <div style="font-size:13px; font-weight:600;"><?= e($loan['equipment_name']) ?></div>
                                <div style="font-size:11px; color:#94a3b8;"><?= e($loan['serial_number']) ?><?= !empty($loan['qr_code']) ? ' · ' . e($loan['qr_code']) : '' ?></div>
                            </div>
                        </div>
                        <div class="loan-dates">
                            <div><div class="date-caption">Requested</div><div class="date-value"><?= e(date('d M Y', strtotime($loan['requested_at']))) ?></div></div>
                            <div><div class="date-caption">Return by</div><div class="date-value"><?= e(date('d M Y', strtotime($loan['expected_return_at']))) ?></div></div>
                        </div>
                        <div class="loan-actions">
                            <span class="status-pill <?= ($isDueSoon || $loan['status'] === 'Pending') ? 'pill-due' : 'pill-active' ?>">● <?= $isDueSoon ? 'Due soon' : e($loan['status']) ?></span>
                            <button type="button" class="btn-outline-sm" onclick="openQrModal('<?= e(addslashes($loan['qr_code'] ?? '')) ?>', '<?= e(addslashes($loan['equipment_name'])) ?>', '<?= e(addslashes($loan['status'])) ?>', '<?= e(addslashes($dueFormatted)) ?>')">View QR</button>
                            <?php if ($loan['status'] === 'Pending'): ?>
                                <button type="button" class="btn-outline-sm" onclick="openEditBorrowModal(<?= (int)$loan['borrowing_id'] ?>, '<?= e(addslashes($loan['equipment_name'])) ?>', '<?= e($isoExpected) ?>', '<?= e($loan['status']) ?>')">Edit / Cancel</button>
                                <form method="POST" action="my_borrowing.php" style="display:inline;" onsubmit="return confirm('Delete this pending request?');">
                                    <input type="hidden" name="action" value="delete_borrowing" />
                                    <input type="hidden" name="borrowing_id" value="<?= (int)$loan['borrowing_id'] ?>" />
                                    <button type="submit" class="btn-danger-sm">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
            </section>

            <section class="section-card">
                <div class="section-card-title">Borrowing history</div>
                <div class="section-card-sub">Returned, rejected, cancelled, or missing records</div>
                <table class="history-table">
                    <thead>
                        <tr><th>Equipment</th><th>QR Reference</th><th>Requested</th><th>Returned</th><th>Condition</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historyRows)): ?>
                            <tr><td colspan="6" style="color:#64748b; text-align:center;">No past borrowing history yet.</td></tr>
                        <?php else: foreach ($historyRows as $h): ?>
                            <tr>
                                <td><div style="font-weight:600;"><?= e($h['equipment_name']) ?></div><div style="font-size:10.5px; color:#94a3b8;"><?= e($h['serial_number']) ?></div></td>
                                <td style="font-size:11px; color:#475569;"><?= e($h['qr_code'] ?: '—') ?></td>
                                <td><?= e(date('d M Y', strtotime($h['requested_at']))) ?></td>
                                <td><?= $h['actual_return_at'] ? e(date('d M Y', strtotime($h['actual_return_at']))) : '—' ?></td>
                                <td><?= e($h['return_condition'] ?: '—') ?></td>
                                <td><span class="status-pill <?= $h['status'] === 'Returned' ? 'pill-returned' : 'pill-muted' ?>">● <?= e($h['status']) ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </div>
</div>

<div class="modal-backdrop" id="qrModal">
    <div class="modal-card">
        <div class="modal-header"><div class="modal-title">Borrowing QR Reference</div><button type="button" class="flash-close" onclick="closeModal('qrModal')">✕</button></div>
        <div class="qr-preview-box">
            <div id="qrEquipTitle" style="font-weight:700; font-size:13.5px; margin-bottom:10px;"></div>
            <div id="qrMatrixBox"></div>
            <div id="qrCodeText" class="qr-code-badge"></div>
            <div id="qrStatusText" style="font-size:11.5px; color:#475569; margin-top:10px;"></div>
            <div id="qrDueText" style="font-size:11.5px; color:#475569; margin-top:2px;"></div>
        </div>
        <div class="modal-actions">
            <button type="button" class="btn-outline-sm" onclick="window.print()">Print</button>
            <button type="button" class="btn-primary" onclick="closeModal('qrModal')">Done</button>
        </div>
    </div>
</div>

<div class="modal-backdrop" id="editBorrowModal">
    <div class="modal-card">
        <div class="modal-header"><div class="modal-title">Edit / Cancel pending request</div><button type="button" class="flash-close" onclick="closeModal('editBorrowModal')">✕</button></div>
        <form method="POST" action="my_borrowing.php">
            <input type="hidden" name="action" value="update_borrowing" />
            <input type="hidden" name="borrowing_id" id="editBorrowingId" />
            <div class="form-group"><div class="form-label">Equipment</div><div id="editEquipLabel" style="font-weight:600; font-size:12.5px;"></div></div>
            <div class="form-group"><label class="form-label" for="editExpectedReturn">Expected return date &amp; time</label><input type="datetime-local" name="expected_return_at" id="editExpectedReturn" class="form-control" required /></div>
            <div class="form-group"><label class="form-label" for="editStatusSelect">Request status</label><select name="status" id="editStatusSelect" class="form-control"><option value="Pending">Pending</option><option value="Cancelled">Cancelled</option></select></div>
            <div class="modal-actions">
                <button type="button" class="btn-outline-sm" onclick="closeModal('editBorrowModal')">Cancel</button>
                <button type="submit" class="btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script src="../shared/js/layout.js"></script>
<script src="app.js"></script>
</body>
</html>
