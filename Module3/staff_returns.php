<?php
// Module 3/staff_returns.php (Lab Technical Staff: QR Lookup, Returns & Condition Inspection)
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once '../shared/includes/db.php';
require_once '../shared/includes/auth.php';

$staff         = requireRole(['Lab Technical Staff', 'Lab Administrator', 'System Administrator']);
$currentUserId = $staff['user_id'];
$activePage    = 'returns_inspection';
$pageCrumb     = 'Returns and inspection';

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
$qrFilter     = trim($_GET['qr'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'mark_returned') {
    $borrowingId    = (int)($_POST['borrowing_id'] ?? 0);
    $actualReturnAt = trim($_POST['actual_return_at'] ?? '');
    $condition      = trim($_POST['return_condition'] ?? 'Good');
    $notes          = trim($_POST['condition_notes'] ?? '');
    $allowedCond    = ['Good', 'Minor Damage', 'Severe Damage', 'Missing'];
    $actualSql      = $actualReturnAt !== '' ? parseLocalDatetimeToSql($actualReturnAt) : date('Y-m-d H:i:s');

    if ($borrowingId <= 0 || !in_array($condition, $allowedCond, true) || $actualSql === null) {
        $flashMessage = 'Please provide valid return inspection details.';
        $flashType    = 'error';
    } else {
        try {
            $pdo->beginTransaction();

            $bStmt = $pdo->prepare("SELECT user_id, equipment_id, expected_return_at FROM borrowing WHERE borrowing_id = :id");
            $bStmt->execute([':id' => $borrowingId]);
            $bRow = $bStmt->fetch();
            if (!$bRow) throw new RuntimeException('Borrowing record not found.');

            $borrowerId  = (int)$bRow['user_id'];
            $equipmentId = (int)$bRow['equipment_id'];

            $ins = $pdo->prepare(
                "INSERT INTO borrowing_return
                    (borrowing_id, actual_return_at, return_condition, condition_notes, inspected_by, inspected_at)
                 VALUES (:bid, :act, :cond, :notes, :staff, NOW())
                 ON DUPLICATE KEY UPDATE
                    actual_return_at = VALUES(actual_return_at),
                    return_condition = VALUES(return_condition),
                    condition_notes  = VALUES(condition_notes),
                    inspected_by     = VALUES(inspected_by),
                    inspected_at     = NOW()"
            );
            $ins->execute([
                ':bid'   => $borrowingId,
                ':act'   => $actualSql,
                ':cond'  => $condition,
                ':notes' => $notes,
                ':staff' => $currentUserId,
            ]);

            $statusAfter = ($condition === 'Missing') ? 'Missing' : 'Returned';
            $pdo->prepare("UPDATE borrowing SET status = :st WHERE borrowing_id = :id")
                ->execute([':st' => $statusAfter, ':id' => $borrowingId]);

            $equipAvail = match ($condition) {
                'Missing'       => 'Unavailable',
                'Severe Damage' => 'Maintenance',
                default         => 'Available',
            };
            $pdo->prepare("UPDATE equipment SET availability_status = :av WHERE equipment_id = :eid")
                ->execute([':av' => $equipAvail, ':eid' => $equipmentId]);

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
            if ($violationTypeName !== null) {
                $vStmt = $pdo->prepare("SELECT violation_type_id FROM violation WHERE type_name = :tn LIMIT 1");
                $vStmt->execute([':tn' => $violationTypeName]);
                $vTypeId = $vStmt->fetchColumn();
                if ($vTypeId) {
                    $dueDate   = date('Y-m-d', strtotime('+14 days'));
                    $penaltyQr = 'PEN-' . $borrowingId . '-' . $borrowerId . '-' . strtoupper(bin2hex(random_bytes(3)));
                    $remark    = $notes !== '' ? $notes : "Auto-logged from return ({$condition})";
                    $pIns = $pdo->prepare(
                        "INSERT INTO penalty
                            (student_id, issued_by, violation_type_id, borrowing_id, remarks, fine_amount, issued_at, due_date, payment_status, qr_code)
                         VALUES (:sid, :iid, :vid, :bid, :rem, :fine, NOW(), :due, 'Unpaid', :qr)"
                    );
                    $pIns->execute([
                        ':sid'  => $borrowerId,
                        ':iid'  => $currentUserId,
                        ':vid'  => (int)$vTypeId,
                        ':bid'  => $borrowingId,
                        ':rem'  => $remark,
                        ':fine' => $fineAmount,
                        ':due'  => $dueDate,
                        ':qr'   => $penaltyQr,
                    ]);
                    syncStudentEnforcement($pdo, $borrowerId);
                    $penaltyMsg = " Violation logged ({$violationTypeName}, RM " . number_format($fineAmount, 2) . ").";
                }
            }

            $pdo->commit();
            $flashMessage = "Return inspected and marked as {$statusAfter} (Condition: {$condition}).{$penaltyMsg}";
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $flashMessage = 'Error recording return: ' . $ex->getMessage();
            $flashType    = 'error';
        }
    }
}

$sql = "
    SELECT b.borrowing_id, b.expected_return_at, b.qr_code, b.status,
           e.equipment_name, e.serial_number, u.name AS borrower_name
    FROM borrowing b
    JOIN equipment e ON b.equipment_id = e.equipment_id
    LEFT JOIN users u ON b.user_id = u.user_id
    WHERE b.status IN ('Confirmed', 'Borrowed', 'Pending')
";
$params = [];
if ($qrFilter !== '') {
    $sql .= " AND (b.qr_code LIKE :q1 OR e.serial_number LIKE :q2)";
    $like = '%' . $qrFilter . '%';
    $params[':q1'] = $params[':q2'] = $like;
}
$sql .= " ORDER BY b.expected_return_at ASC";
$activeStmt = $pdo->prepare($sql);
$activeStmt->execute($params);
$activeLoans = $activeStmt->fetchAll();

$historyRows = $pdo->query(
    "SELECT b.borrowing_id, b.qr_code, b.status, e.equipment_name, e.serial_number, u.name AS borrower_name,
            br.actual_return_at, br.return_condition, br.condition_notes
     FROM borrowing b
     JOIN equipment e ON b.equipment_id = e.equipment_id
     LEFT JOIN users u ON b.user_id = u.user_id
     LEFT JOIN borrowing_return br ON br.borrowing_id = b.borrowing_id
     WHERE b.status IN ('Returned', 'Missing')
     ORDER BY COALESCE(br.actual_return_at, b.requested_at) DESC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Returns and inspection — MyFKLab</title>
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
            <h1 class="page-heading">Returns and inspection</h1>
            <p class="page-subtitle">Look up borrowing QR codes, record return timestamps, and inspect hardware condition.</p>

            <form method="GET" action="staff_returns.php" class="filter-row">
                <div class="filter-controls">
                    <div class="search-box-wrap">
                        <span class="search-ico">🔍</span>
                        <input type="text" name="qr" class="search-input" placeholder="Enter QR code (BRW-...) or serial number..." value="<?= e($qrFilter) ?>" />
                    </div>
                    <button type="submit" class="btn-primary">Lookup</button>
                    <?php if ($qrFilter !== ''): ?><a href="staff_returns.php" class="btn-outline-sm" style="text-decoration:none;">Clear</a><?php endif; ?>
                </div>
            </form>

            <section class="section-card">
                <div class="section-card-title">Pending return inspections</div>
                <div class="section-card-sub"><?= count($activeLoans) ?> items awaiting return</div>
                <table class="history-table">
                    <thead>
                        <tr><th>Equipment</th><th>Borrower</th><th>QR Code</th><th>Expected Return</th><th>Status</th><th>Action</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($activeLoans)): ?>
                            <tr><td colspan="6" style="color:#64748b; text-align:center;">No active loans match this lookup.</td></tr>
                        <?php else: foreach ($activeLoans as $loan): ?>
                            <tr>
                                <td><div style="font-weight:600;"><?= e($loan['equipment_name']) ?></div><div style="font-size:10.5px; color:#94a3b8;"><?= e($loan['serial_number']) ?></div></td>
                                <td><?= e($loan['borrower_name'] ?: '—') ?></td>
                                <td style="font-size:11px; color:#475569;"><?= e($loan['qr_code'] ?: '—') ?></td>
                                <td><?= e(date('d M Y H:i', strtotime($loan['expected_return_at']))) ?></td>
                                <td><span class="status-pill pill-active">● <?= e($loan['status']) ?></span></td>
                                <td><button type="button" class="btn-outline-sm" onclick="openReturnModal(<?= (int)$loan['borrowing_id'] ?>, '<?= e(addslashes($loan['equipment_name'])) ?>')">Inspect &amp; return</button></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </section>

            <section class="section-card">
                <div class="section-card-title">Completed inspections</div>
                <div class="section-card-sub">Recorded in borrowing_return</div>
                <table class="history-table">
                    <thead>
                        <tr><th>Equipment</th><th>Borrower</th><th>QR Code</th><th>Actual Return</th><th>Condition</th><th>Notes</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        <?php if (empty($historyRows)): ?>
                            <tr><td colspan="7" style="color:#64748b; text-align:center;">No completed return inspections yet.</td></tr>
                        <?php else: foreach ($historyRows as $h): ?>
                            <tr>
                                <td><div style="font-weight:600;"><?= e($h['equipment_name']) ?></div><div style="font-size:10.5px; color:#94a3b8;"><?= e($h['serial_number']) ?></div></td>
                                <td><?= e($h['borrower_name'] ?: '—') ?></td>
                                <td style="font-size:11px; color:#475569;"><?= e($h['qr_code'] ?: '—') ?></td>
                                <td><?= $h['actual_return_at'] ? e(date('d M Y H:i', strtotime($h['actual_return_at']))) : '—' ?></td>
                                <td><?= e($h['return_condition'] ?: '—') ?></td>
                                <td><?= e($h['condition_notes'] ?: '—') ?></td>
                                <td><span class="status-pill <?= $h['status'] === 'Returned' ? 'pill-returned' : 'pill-muted' ?>">● <?= e($h['status']) ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </section>
        </main>
    </div>
</div>

<div class="modal-backdrop" id="returnModal">
    <div class="modal-card">
        <div class="modal-header"><div class="modal-title">Record return &amp; inspection</div><button type="button" class="flash-close" onclick="closeModal('returnModal')">✕</button></div>
        <form method="POST" action="staff_returns.php">
            <input type="hidden" name="action" value="mark_returned" />
            <input type="hidden" name="borrowing_id" id="returnBorrowingId" />
            <div class="form-group"><div class="form-label">Equipment</div><div id="returnEquipLabel" style="font-weight:600; font-size:12.5px;"></div></div>
            <div class="form-group"><label class="form-label" for="actualReturnInput">Actual return date &amp; time</label><input type="datetime-local" name="actual_return_at" id="actualReturnInput" class="form-control" required /></div>
            <div class="form-group"><label class="form-label" for="returnConditionSelect">Return condition</label><select name="return_condition" id="returnConditionSelect" class="form-control"><option value="Good">Good</option><option value="Minor Damage">Minor Damage</option><option value="Severe Damage">Severe Damage</option><option value="Missing">Missing</option></select></div>
            <div class="form-group"><label class="form-label" for="conditionNotesInput">Condition notes</label><input type="text" name="condition_notes" id="conditionNotesInput" class="form-control" placeholder="Optional inspection remarks..." /></div>
            <div class="modal-actions">
                <button type="button" class="btn-outline-sm" onclick="closeModal('returnModal')">Cancel</button>
                <button type="submit" class="btn-primary">Save Inspection</button>
            </div>
        </form>
    </div>
</div>

<script src="../shared/js/layout.js"></script>
<script src="app.js"></script>
</body>
</html>
