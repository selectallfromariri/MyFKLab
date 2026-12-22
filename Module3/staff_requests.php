<?php
// Module 3/staff_requests.php (Lab Technical Staff: Approve/Reject Requests, Confirm Pickup & CRUD)
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once '../shared/includes/db.php';
require_once '../shared/includes/auth.php';

requireRole(['Lab Technical Staff', 'Lab Administrator', 'System Administrator']);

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
$viewMode     = $_GET['view'] ?? 'requests';
$statusFilter = $_GET['status'] ?? 'ALL';
if (!in_array($statusFilter, ['ALL', 'Pending', 'Confirmed', 'Borrowed'], true)) {
    $statusFilter = 'ALL';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'approve_request') {
    $bid = (int)($_POST['borrowing_id'] ?? 0);
    if ($bid > 0) {
        $stmt = $pdo->prepare("UPDATE borrowing SET status = 'Confirmed' WHERE borrowing_id = :id AND status = 'Pending'");
        $stmt->execute([':id' => $bid]);
        $flashMessage = $stmt->rowCount() > 0 ? 'Borrowing request approved (Status: Confirmed).' : 'Could not approve request.';
        $flashType    = $stmt->rowCount() > 0 ? 'success' : 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'reject_request') {
    $bid = (int)($_POST['borrowing_id'] ?? 0);
    if ($bid > 0) {
        $stmt = $pdo->prepare("UPDATE borrowing SET status = 'Rejected' WHERE borrowing_id = :id AND status = 'Pending'");
        $stmt->execute([':id' => $bid]);
        $flashMessage = $stmt->rowCount() > 0 ? 'Borrowing request rejected.' : 'Could not reject request.';
        $flashType    = $stmt->rowCount() > 0 ? 'success' : 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'confirm_pickup') {
    $bid = (int)($_POST['borrowing_id'] ?? 0);
    if ($bid > 0) {
        $stmt = $pdo->prepare(
            "UPDATE borrowing SET status = 'Borrowed', pickup_at = COALESCE(pickup_at, NOW())
             WHERE borrowing_id = :id AND status IN ('Pending', 'Confirmed')"
        );
        $stmt->execute([':id' => $bid]);
        $flashMessage = $stmt->rowCount() > 0 ? 'Pickup confirmed; loan status is now Borrowed.' : 'Could not confirm pickup.';
        $flashType    = $stmt->rowCount() > 0 ? 'success' : 'error';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'update_borrowing') {
    $bid         = (int)($_POST['borrowing_id'] ?? 0);
    $newStatus   = trim($_POST['status'] ?? 'Pending');
    $expectedSql = parseLocalDatetimeToSql($_POST['expected_return_at'] ?? '');

    if ($bid <= 0 || $expectedSql === null || !in_array($newStatus, ['Pending', 'Confirmed', 'Borrowed', 'Cancelled'], true)) {
        $flashMessage = 'Please provide a valid return date/time and status.';
        $flashType    = 'error';
    } elseif ($newStatus !== 'Cancelled' && strtotime($expectedSql) <= time()) {
        $flashMessage = 'Expected return date/time must be in the future.';
        $flashType    = 'error';
    } else {
        $stmt = $pdo->prepare("UPDATE borrowing SET expected_return_at = :exp, status = :st WHERE borrowing_id = :id");
        $stmt->execute([':exp' => $expectedSql, ':st' => $newStatus, ':id' => $bid]);
        $flashMessage = 'Borrowing record updated.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'delete_borrowing') {
    $bid = (int)($_POST['borrowing_id'] ?? 0);
    if ($bid > 0) {
        $stmt = $pdo->prepare("DELETE FROM borrowing WHERE borrowing_id = :id");
        $stmt->execute([':id' => $bid]);
        $flashMessage = 'Borrowing record deleted.';
    }
}

$counts = ['ALL' => 0, 'Pending' => 0, 'Confirmed' => 0, 'Borrowed' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) AS cnt FROM borrowing WHERE status IN ('Pending', 'Confirmed', 'Borrowed') GROUP BY status") as $cRow) {
    if (isset($counts[$cRow['status']])) {
        $counts[$cRow['status']] = (int)$cRow['cnt'];
        $counts['ALL'] += (int)$cRow['cnt'];
    }
}

$sql = "
    SELECT b.borrowing_id, b.user_id, b.equipment_id, b.requested_at, b.expected_return_at, b.pickup_at, b.qr_code, b.status,
           e.equipment_name, e.serial_number, u.name AS borrower_name
    FROM borrowing b
    JOIN equipment e ON b.equipment_id = e.equipment_id
    LEFT JOIN users u ON b.user_id = u.user_id
    WHERE b.status IN ('Pending', 'Confirmed', 'Borrowed')
";
$params = [];
if ($statusFilter !== 'ALL') {
    $sql .= " AND b.status = :st";
    $params[':st'] = $statusFilter;
}
$sql .= " ORDER BY FIELD(b.status, 'Pending', 'Confirmed', 'Borrowed'), b.expected_return_at ASC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle  = ($viewMode === 'all') ? 'Borrowing list' : 'Borrowing requests';
$activePage = ($viewMode === 'all') ? 'borrowing_list' : 'borrowing_requests';
$pageCrumb  = $pageTitle;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — MyFKLab</title>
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

            <div class="portal-eyebrow">LAB TECHNICAL STAFF PORTAL</div>
            <h1 class="page-heading"><?= e($pageTitle) ?></h1>
            <p class="page-subtitle">Approve or reject student borrowing requests and confirm counter pickups.</p>

            <div class="tab-pills">
                <?php foreach ($counts as $k => $v):
                    $label = $k === 'ALL' ? "All Active ({$v})" : "{$k} ({$v})";
                    $href  = 'staff_requests.php?' . ($viewMode === 'all' ? 'view=all&' : '') . 'status=' . urlencode($k);
                ?>
                    <a href="<?= e($href) ?>" class="tab-pill <?= $statusFilter === $k ? 'active' : '' ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </div>

            <section class="section-card">
                <div class="section-card-title"><?= e($pageTitle) ?></div>
                <div class="section-card-sub"><?= count($rows) ?> matching records</div>

                <?php if (empty($rows)): ?>
                    <p class="section-card-sub" style="margin:0;">No borrowing requests or active loans in this filter.</p>
                <?php else: foreach ($rows as $row):
                    $isoExpected = date('Y-m-d\TH:i', strtotime($row['expected_return_at']));
                    $dueFormatted = date('d M Y H:i', strtotime($row['expected_return_at']));
                ?>
                    <div class="loan-row">
                        <div class="loan-left">
                            <div class="equip-icon-box">📦</div>
                            <div>
                                <div style="font-size:13px; font-weight:600;"><?= e($row['equipment_name']) ?></div>
                                <div style="font-size:11px; color:#94a3b8;"><?= e($row['serial_number']) ?><?= !empty($row['qr_code']) ? ' · ' . e($row['qr_code']) : '' ?><?= !empty($row['borrower_name']) ? ' · ' . e($row['borrower_name']) : '' ?></div>
                            </div>
                        </div>
                        <div class="loan-dates">
                            <div><div class="date-caption">Requested</div><div class="date-value"><?= e(date('d M Y', strtotime($row['requested_at']))) ?></div></div>
                            <div><div class="date-caption">Return by</div><div class="date-value"><?= e(date('d M Y', strtotime($row['expected_return_at']))) ?></div></div>
                        </div>
                        <div class="loan-actions">
                            <span class="status-pill <?= $row['status'] === 'Pending' ? 'pill-due' : 'pill-active' ?>">● <?= e($row['status']) ?></span>
                            <button type="button" class="btn-outline-sm" onclick="openQrModal('<?= e(addslashes($row['qr_code'] ?? '')) ?>', '<?= e(addslashes($row['equipment_name'])) ?>', '<?= e(addslashes($row['status'])) ?>', '<?= e(addslashes($dueFormatted)) ?>')">View QR</button>
                            <?php if ($row['status'] === 'Pending'): ?>
                                <form method="POST" action="staff_requests.php" style="display:inline;"><input type="hidden" name="action" value="approve_request" /><input type="hidden" name="borrowing_id" value="<?= (int)$row['borrowing_id'] ?>" /><button type="submit" class="btn-outline-sm">Approve</button></form>
                                <form method="POST" action="staff_requests.php" style="display:inline;"><input type="hidden" name="action" value="reject_request" /><input type="hidden" name="borrowing_id" value="<?= (int)$row['borrowing_id'] ?>" /><button type="submit" class="btn-danger-sm">Reject</button></form>
                            <?php endif; ?>
                            <?php if ($row['status'] === 'Pending' || $row['status'] === 'Confirmed'): ?>
                                <form method="POST" action="staff_requests.php" style="display:inline;"><input type="hidden" name="action" value="confirm_pickup" /><input type="hidden" name="borrowing_id" value="<?= (int)$row['borrowing_id'] ?>" /><button type="submit" class="btn-outline-sm">Confirm pickup</button></form>
                            <?php endif; ?>
                            <button type="button" class="btn-outline-sm" onclick="openEditBorrowModal(<?= (int)$row['borrowing_id'] ?>, '<?= e(addslashes($row['equipment_name'])) ?>', '<?= e($isoExpected) ?>', '<?= e($row['status']) ?>')">Edit</button>
                            <form method="POST" action="staff_requests.php" style="display:inline;" onsubmit="return confirm('Delete this borrowing record?');">
                                <input type="hidden" name="action" value="delete_borrowing" /><input type="hidden" name="borrowing_id" value="<?= (int)$row['borrowing_id'] ?>" /><button type="submit" class="btn-danger-sm">Delete</button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; endif; ?>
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
        <div class="modal-actions"><button type="button" class="btn-primary" onclick="closeModal('qrModal')">Done</button></div>
    </div>
</div>

<div class="modal-backdrop" id="editBorrowModal">
    <div class="modal-card">
        <div class="modal-header"><div class="modal-title">Edit borrowing record</div><button type="button" class="flash-close" onclick="closeModal('editBorrowModal')">✕</button></div>
        <form method="POST" action="staff_requests.php">
            <input type="hidden" name="action" value="update_borrowing" />
            <input type="hidden" name="borrowing_id" id="editBorrowingId" />
            <div class="form-group"><div class="form-label">Equipment</div><div id="editEquipLabel" style="font-weight:600; font-size:12.5px;"></div></div>
            <div class="form-group"><label class="form-label" for="editExpectedReturn">Expected return date &amp; time</label><input type="datetime-local" name="expected_return_at" id="editExpectedReturn" class="form-control" required /></div>
            <div class="form-group"><label class="form-label" for="editStatusSelect">Status</label><select name="status" id="editStatusSelect" class="form-control"><option value="Pending">Pending</option><option value="Confirmed">Confirmed</option><option value="Borrowed">Borrowed</option><option value="Cancelled">Cancelled</option></select></div>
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
