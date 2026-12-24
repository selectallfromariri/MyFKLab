<?php
// ManagePenalty/penaltydetails.php
// Unified Penalty Details & QR Receipt Page (Students: read-only & own penalties only; Staff/Admin: full control)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requireAuthJson();
    $canManage = canManagePenalties($user['role_name']);

    if (!$canManage) {
        jsonResponse([
            'status'  => 'forbidden',
            'message' => 'Access denied. Only administrators or lab staff can update or delete penalties.'
        ], 403);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';
    $penaltyId = (int)($input['penalty_id'] ?? 0);

    if ($penaltyId <= 0) {
        jsonResponse(['status' => 'error', 'message' => 'Invalid penalty ID.'], 400);
    }

    try {
        if ($action === 'mark_paid') {
            $stmt = $pdo->prepare("
                UPDATE penalty
                SET payment_status = 'Paid', paid_at = NOW()
                WHERE penalty_id = :pid
            ");
            $stmt->execute([':pid' => $penaltyId]);
            jsonResponse(['status' => 'success', 'message' => 'Penalty marked as Paid.']);
        }

        if ($action === 'delete') {
            $pdo->beginTransaction();
            $findStmt = $pdo->prepare('SELECT student_id FROM penalty WHERE penalty_id = :pid LIMIT 1');
            $findStmt->execute([':pid' => $penaltyId]);
            $row = $findStmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                jsonResponse(['status' => 'error', 'message' => 'Penalty record not found.'], 404);
            }

            $delStmt = $pdo->prepare('DELETE FROM penalty WHERE penalty_id = :pid');
            $delStmt->execute([':pid' => $penaltyId]);

            syncStudentEnforcement($pdo, (int)$row['student_id']);
            $pdo->commit();

            jsonResponse(['status' => 'success', 'message' => 'Penalty deleted successfully.', 'redirect' => 'penaltylist.php']);
        }

        jsonResponse(['status' => 'error', 'message' => 'Unsupported action.'], 400);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['status' => 'error', 'message' => 'Database error while updating penalty.'], 500);
    }
}

$isAjax = (
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
);

if ($isAjax) {
    $user = requireAuthJson();
    $user = enrichUserMatric($pdo, $user);
    $canManage = canManagePenalties($user['role_name']);

    try {
        $penaltyId = (int)($_GET['id'] ?? 0);
        $qrParam   = trim((string)($_GET['qr'] ?? ''));

        $baseSql = "
            SELECT
                p.penalty_id,
                p.student_id,
                p.issued_by,
                p.violation_type_id,
                p.borrowing_id,
                p.remarks,
                p.fine_amount,
                DATE_FORMAT(p.issued_at, '%Y-%m-%d %H:%i') AS issued_at_label,
                p.due_date,
                p.payment_status,
                p.paid_at,
                p.qr_code,
                CASE
                    WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 'Overdue'
                    ELSE p.payment_status
                END AS display_status,
                stu.name AS student_name,
                stu.email AS student_email,
                sp.matric_number,
                issuer.name AS issued_by_name,
                issuer_role.role_name AS issued_by_role,
                v.type_name AS violation_name,
                v.description AS violation_description,
                v.demerit_points,
                eq.equipment_name,
                eq.serial_number
            FROM penalty p
            INNER JOIN users stu ON p.student_id = stu.user_id
            LEFT JOIN student_profile sp ON stu.user_id = sp.user_id
            INNER JOIN users issuer ON p.issued_by = issuer.user_id
            INNER JOIN role issuer_role ON issuer.role_id = issuer_role.role_id
            INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
            LEFT JOIN borrowing b ON p.borrowing_id = b.borrowing_id
            LEFT JOIN equipment eq ON b.equipment_id = eq.equipment_id
        ";

        if ($penaltyId > 0) {
            $stmt = $pdo->prepare($baseSql . ' WHERE p.penalty_id = :pid LIMIT 1');
            $stmt->execute([':pid' => $penaltyId]);
        } elseif ($qrParam !== '') {
            $stmt = $pdo->prepare($baseSql . ' WHERE p.qr_code = :qr LIMIT 1');
            $stmt->execute([':qr' => $qrParam]);
        } elseif ($user['role_name'] === 'Student') {
            $stmt = $pdo->prepare($baseSql . ' WHERE p.student_id = :sid ORDER BY p.issued_at DESC, p.penalty_id DESC LIMIT 1');
            $stmt->execute([':sid' => $user['user_id']]);
        } else {
            $stmt = $pdo->query($baseSql . ' ORDER BY p.issued_at DESC, p.penalty_id DESC LIMIT 1');
        }

        $penalty = $stmt->fetch();

        if (!$penalty) {
            jsonResponse([
                'status'      => 'empty',
                'message'     => 'No penalty record found.',
                'user'        => $user,
                'permissions' => [
                    'can_edit'      => $canManage,
                    'can_delete'    => $canManage,
                    'can_mark_paid' => $canManage,
                ],
            ]);
        }

        if ($user['role_name'] === 'Student' && (int)$penalty['student_id'] !== $user['user_id']) {
            jsonResponse([
                'status'   => 'forbidden',
                'message'  => 'Access denied. You can only view your own penalty records.',
                'redirect' => 'penaltymy.php',
            ], 403);
        }

        $studentId = (int)$penalty['student_id'];

        $ptsStmt = $pdo->prepare("
            SELECT COALESCE(SUM(v.demerit_points), 0) AS total_points
            FROM penalty p
            INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
            WHERE p.student_id = :sid
        ");
        $ptsStmt->execute([':sid' => $studentId]);
        $totalPoints = (int)$ptsStmt->fetchColumn();

        $enfStmt = $pdo->prepare("
            SELECT se.start_date, se.end_date, e.enforcement_type, e.revoke_borrowing, e.revoke_booking
            FROM student_enforcement se
            INNER JOIN enforcement e ON se.rule_id = e.rule_id
            WHERE se.student_id = :sid AND se.status = 1
            ORDER BY se.enforcement_id DESC
            LIMIT 1
        ");
        $enfStmt->execute([':sid' => $studentId]);
        $activeEnf = $enfStmt->fetch() ?: null;

        jsonResponse([
            'status'      => 'success',
            'user'        => $user,
            'permissions' => [
                'can_edit'      => $canManage,
                'can_delete'    => $canManage,
                'can_mark_paid' => $canManage,
            ],
            'penalty'     => $penalty,
            'summary'     => [
                'total_points'     => $totalPoints,
                'enforcement_type' => $activeEnf['enforcement_type'] ?? 'No active enforcement',
                'end_date'         => $activeEnf ? ($activeEnf['end_date'] ?? 'Entire study duration') : '—',
            ],
        ]);
    } catch (PDOException $e) {
        jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty details.'], 500);
    }
}

$authUser   = requireAuth();
$activePage = ($authUser['role_name'] === 'Student') ? 'penaltymy' : 'penaltylist';
$pageCrumb  = 'Penalty details & QR receipt';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penalty Details &amp; Receipt | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="penaltydetails.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
    <div class="app-layout">
        <?php include '../shared/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">PENALTY RECORD &amp; VERIFICATION</span>
                        <h1 id="detailHeading">Penalty details</h1>
                        <p>Review demerit enforcement status, fine breakdown, and print the official QR penalty receipt.</p>
                    </div>
                    <div class="header-btn-group">
                        <a href="<?= $authUser['role_name'] === 'Student' ? 'penaltymy.php' : 'penaltylist.php' ?>" class="btn-secondary" id="backToListBtn">&larr; Back to list</a>
                        <button type="button" class="btn-teal" id="markPaidBtn" style="display:none;">Mark as Paid</button>
                        <a href="penaltyissue.php" class="btn-gold" id="editPenaltyLink" style="display:none;">Edit Penalty</a>
                        <button type="button" class="btn-danger-soft" id="deletePenaltyBtn" style="display:none;">Delete Penalty</button>
                    </div>
                </div>

                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <section class="kpi-grid-3">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total demerit points</span>
                        <strong class="kpi-value" id="detailTotalPoints">0 pts</strong>
                        <span class="kpi-meta">Cumulative student demerit score</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Current enforcement</span>
                        <strong class="kpi-value enforcement-text" id="detailEnforcement">—</strong>
                        <span class="kpi-meta">Active disciplinary action</span>
                    </div>

                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">End date</span>
                        <strong class="kpi-value" id="detailEndDate">—</strong>
                        <span class="kpi-meta">Enforcement expiration date</span>
                    </div>
                </section>

                <div class="details-grid">
                    <section class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Penalty breakdown</h3>
                                <p class="panel-sub">Official violation and fine settlement record</p>
                            </div>
                            <span class="status-pill unpaid" id="detailStatusPill">Loading</span>
                        </div>

                        <div class="detail-info-grid">
                            <div class="detail-field">
                                <span class="detail-label">Penalty ID</span>
                                <strong class="serial-badge" id="detailId">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Student name &amp; matric</span>
                                <strong id="detailStudent">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Violation type</span>
                                <strong id="detailViolation">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Borrowed equipment</span>
                                <strong id="detailBorrowing">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Demerit points added</span>
                                <strong id="detailPoints">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Fine amount</span>
                                <strong id="detailFine">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Issued at</span>
                                <strong id="detailIssuedAt">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Payment due date</span>
                                <strong id="detailDueDate">—</strong>
                            </div>
                            <div class="detail-field">
                                <span class="detail-label">Issued by</span>
                                <strong id="detailIssuer">—</strong>
                            </div>
                        </div>

                        <div class="remarks-box">
                            <span class="detail-label">Remarks</span>
                            <p id="detailRemarks">Loading remarks...</p>
                        </div>
                    </section>

                    <aside class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>QR penalty receipt</h3>
                                <p class="panel-sub">Scan to verify violation, fine amount &amp; payment due date</p>
                            </div>
                        </div>

                        <div class="qr-tag-card" id="printableQrReceipt">
                            <div class="qr-tag-header">
                                <strong>MyFKLab &bull; UMPSA</strong>
                                <span>Penalty Receipt</span>
                            </div>
                            <div id="qrReceiptCanvas" class="qr-canvas-box"></div>
                            <div class="qr-code-label" id="qrReceiptCode">—</div>
                            <div class="qr-eq-name" id="qrStudentDisplay">Loading...</div>
                            <div class="qr-eq-meta" id="qrViolationDisplay">—</div>
                            <div class="qr-eq-meta" id="qrMetaDisplay">—</div>
                        </div>

                        <div class="receipt-actions">
                            <button type="button" class="btn-teal" id="printReceiptBtn" style="width:100%;">Print receipt</button>
                        </div>
                    </aside>
                </div>
            </main>
        </div>

        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>Penalty Details</strong>
                <p>Verify the student's demerit summary, mark settled fines as paid, or print the QR penalty receipt for record keeping.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Penalty details help">?</button>
        </div>
    </div>

    <script src="../shared/js/layout.js?v=4"></script>
    <script src="penaltydetails.js?v=4"></script>
</body>
</html>
