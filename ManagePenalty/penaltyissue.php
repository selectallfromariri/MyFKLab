<?php
// ManagePenalty/penaltyissue.php
// Unified Issue & Edit Penalty Page (Staff, Lab Admin, System Admin)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$isAjax = (
    $_SERVER['REQUEST_METHOD'] === 'POST' ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
);

if ($isAjax && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $user = requirePenaltyManagerJson();

    try {
        $students = $pdo->query("
            SELECT
                u.user_id,
                u.name,
                u.email,
                u.status,
                sp.matric_number,
                COALESCE((
                    SELECT SUM(v.demerit_points)
                    FROM penalty p
                    INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
                    WHERE p.student_id = u.user_id
                ), 0) AS current_points
            FROM users u
            INNER JOIN role r ON u.role_id = r.role_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            WHERE r.role_name = 'Student'
            ORDER BY u.name ASC
        ")->fetchAll();

        $violations = $pdo->query("
            SELECT violation_type_id, type_name, description, demerit_points
            FROM violation
            ORDER BY violation_type_id ASC
        ")->fetchAll();

        $borrowings = $pdo->query("
            SELECT
                b.borrowing_id,
                b.user_id AS student_id,
                b.status,
                b.expected_return_at,
                e.equipment_name,
                e.serial_number,
                u.name AS student_name,
                sp.matric_number
            FROM borrowing b
            INNER JOIN equipment e ON b.equipment_id = e.equipment_id
            INNER JOIN users u ON b.user_id = u.user_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            ORDER BY b.borrowing_id DESC
        ")->fetchAll();

        $loggedReturns = $pdo->query("
            SELECT
                b.borrowing_id,
                b.user_id AS student_id,
                stu.name AS student_name,
                sp.matric_number,
                e.equipment_name,
                b.expected_return_at,
                br.actual_return_at,
                br.return_condition,
                br.condition_notes,
                b.status AS borrowing_status
            FROM borrowing b
            INNER JOIN users stu ON b.user_id = stu.user_id
            LEFT JOIN student_profile sp ON stu.user_id = sp.user_id
            INNER JOIN equipment e ON b.equipment_id = e.equipment_id
            LEFT JOIN borrowing_return br ON b.borrowing_id = br.borrowing_id
            LEFT JOIN penalty p ON b.borrowing_id = p.borrowing_id
            WHERE p.penalty_id IS NULL
              AND (
                  br.return_condition IN ('Minor Damage', 'Severe Damage', 'Missing')
                  OR b.status = 'Missing'
                  OR (br.actual_return_at IS NOT NULL AND br.actual_return_at > b.expected_return_at)
                  OR (b.status = 'Borrowed' AND b.expected_return_at < NOW())
              )
            ORDER BY b.borrowing_id DESC
            LIMIT 15
        ")->fetchAll();

        $editPenalty = null;
        $editId = (int)($_GET['edit'] ?? 0);
        if ($editId > 0) {
            $stmt = $pdo->prepare("
                SELECT p.penalty_id, p.student_id, sp.matric_number, u.name AS student_name,
                       p.violation_type_id, p.borrowing_id, p.remarks, p.fine_amount, p.due_date, p.payment_status, p.qr_code
                FROM penalty p
                INNER JOIN users u ON p.student_id = u.user_id
                LEFT JOIN student_profile sp ON u.user_id = sp.user_id
                WHERE p.penalty_id = :pid
                LIMIT 1
            ");
            $stmt->execute([':pid' => $editId]);
            $editPenalty = $stmt->fetch() ?: null;
        }

        jsonResponse([
            'status'         => 'success',
            'user'           => $user,
            'students'       => $students,
            'violations'     => $violations,
            'borrowings'     => $borrowings,
            'logged_returns' => $loggedReturns,
            'penalty'        => $editPenalty,
        ]);
    } catch (PDOException $e) {
        jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty form options.'], 500);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requirePenaltyManagerJson();

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $penaltyId       = (int)($input['penalty_id'] ?? 0);
    $studentLookup   = trim((string)($input['student_lookup'] ?? ($input['student_id'] ?? '')));
    $violationTypeId = (int)($input['violation_type_id'] ?? 0);
    $borrowingIdRaw  = trim((string)($input['borrowing_id'] ?? ''));
    $borrowingId     = $borrowingIdRaw !== '' ? (int)$borrowingIdRaw : null;
    $fineAmount      = isset($input['fine_amount']) ? (float)$input['fine_amount'] : -1;
    $dueDate         = trim((string)($input['due_date'] ?? ''));
    $remarks         = trim((string)($input['remarks'] ?? ''));

    if ($studentLookup === '' || $violationTypeId <= 0 || $fineAmount < 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        jsonResponse(['status' => 'error', 'message' => 'Please complete all required penalty fields with valid values.'], 400);
    }

    try {
        $numericId = ctype_digit($studentLookup) ? (int)$studentLookup : 0;
        $stuStmt = $pdo->prepare("
            SELECT u.user_id, u.name, sp.matric_number
            FROM users u
            INNER JOIN role r ON u.role_id = r.role_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            WHERE r.role_name = 'Student'
              AND (u.user_id = :uid OR UPPER(sp.matric_number) = UPPER(:matric))
            LIMIT 1
        ");
        $stuStmt->execute([
            ':uid'    => $numericId,
            ':matric' => $studentLookup,
        ]);
        $studentRow = $stuStmt->fetch();

        if (!$studentRow) {
            jsonResponse([
                'status'     => 'error',
                'error_code' => 'E1_USER_NOT_FOUND',
                'message'    => 'User not found. Please enter a valid Student ID or Matric Number (e.g. CB25156).',
            ], 404);
        }
        $studentId = (int)$studentRow['user_id'];

        $vioCheck = $pdo->prepare('SELECT violation_type_id, type_name, demerit_points FROM violation WHERE violation_type_id = :vid LIMIT 1');
        $vioCheck->execute([':vid' => $violationTypeId]);
        if (!$vioCheck->fetch()) {
            jsonResponse(['status' => 'error', 'message' => 'Selected violation type is invalid.'], 400);
        }

        if ($borrowingId !== null) {
            $borCheck = $pdo->prepare('SELECT borrowing_id FROM borrowing WHERE borrowing_id = :bid LIMIT 1');
            $borCheck->execute([':bid' => $borrowingId]);
            if (!$borCheck->fetch()) {
                jsonResponse(['status' => 'error', 'message' => 'Selected borrowing record does not exist.'], 400);
            }
        }

        $pdo->beginTransaction();

        if ($penaltyId > 0) {
            $oldStmt = $pdo->prepare('SELECT student_id FROM penalty WHERE penalty_id = :pid LIMIT 1');
            $oldStmt->execute([':pid' => $penaltyId]);
            $oldRow = $oldStmt->fetch();
            if (!$oldRow) {
                $pdo->rollBack();
                jsonResponse(['status' => 'error', 'message' => 'Penalty record not found for update.'], 404);
            }
            $oldStudentId = (int)$oldRow['student_id'];

            $updStmt = $pdo->prepare("
                UPDATE penalty
                SET student_id = :sid,
                    violation_type_id = :vid,
                    borrowing_id = :bid,
                    remarks = :remarks,
                    fine_amount = :fine,
                    due_date = :due
                WHERE penalty_id = :pid
            ");
            $updStmt->execute([
                ':sid'     => $studentId,
                ':vid'     => $violationTypeId,
                ':bid'     => $borrowingId,
                ':remarks' => $remarks !== '' ? $remarks : null,
                ':fine'    => number_format($fineAmount, 2, '.', ''),
                ':due'     => $dueDate,
                ':pid'     => $penaltyId,
            ]);

            if ($oldStudentId !== $studentId) {
                syncStudentEnforcement($pdo, $oldStudentId);
            }
            $enforcement = syncStudentEnforcement($pdo, $studentId);
            $pdo->commit();

            jsonResponse([
                'status'      => 'success',
                'message'     => 'Penalty record updated successfully.',
                'penalty_id'  => $penaltyId,
                'enforcement' => $enforcement,
            ]);
        }

        $tempQr = 'TMP-' . bin2hex(random_bytes(8));
        $insStmt = $pdo->prepare("
            INSERT INTO penalty (student_id, issued_by, violation_type_id, borrowing_id, remarks, fine_amount, due_date, payment_status, qr_code)
            VALUES (:sid, :issued_by, :vid, :bid, :remarks, :fine, :due, 'Unpaid', :qr)
        ");
        $insStmt->execute([
            ':sid'       => $studentId,
            ':issued_by' => $user['user_id'],
            ':vid'       => $violationTypeId,
            ':bid'       => $borrowingId,
            ':remarks'   => $remarks !== '' ? $remarks : null,
            ':fine'      => number_format($fineAmount, 2, '.', ''),
            ':due'       => $dueDate,
            ':qr'        => $tempQr,
        ]);

        $newId = (int)$pdo->lastInsertId();
        $finalQr = 'FKLAB-PEN-' . str_pad((string)$newId, 5, '0', STR_PAD_LEFT);

        $qrUpd = $pdo->prepare('UPDATE penalty SET qr_code = :qr WHERE penalty_id = :pid');
        $qrUpd->execute([':qr' => $finalQr, ':pid' => $newId]);

        $enforcement = syncStudentEnforcement($pdo, $studentId);
        $pdo->commit();

        jsonResponse([
            'status'      => 'success',
            'message'     => "Penalty {$finalQr} issued successfully.",
            'penalty_id'  => $newId,
            'qr_code'     => $finalQr,
            'enforcement' => $enforcement,
        ], 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['status' => 'error', 'message' => 'Failed to save penalty record.'], 500);
    }
}

requireRole(['Lab Technical Staff', 'Lab Administrator', 'System Administrator']);
$activePage = 'penaltyissue';
$pageCrumb  = 'Issue penalty';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Issue Penalty | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="penaltyissue.css">
</head>
<body>
    <div class="app-layout">
        <?php include '../shared/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">NEW VIOLATION RECORD</span>
                        <h1 id="formPageTitle">Issue penalty</h1>
                        <p>Select a logged equipment return violation or enter student matric ID to issue a penalty notice and QR receipt.</p>
                    </div>
                    <div class="header-btn-group">
                        <a href="penaltylist.php" class="btn-secondary">&larr; Back to list</a>
                    </div>
                </div>

                <div class="alert-banner" id="alertBanner" role="alert"></div>
                <div class="alert-banner warning-banner" id="thresholdBanner" role="status" style="display:none;"></div>

                <section class="panel-card" id="loggedReturnsCard">
                    <div class="panel-header">
                        <div>
                            <h3>Logged violations &amp; inspected returns</h3>
                            <p class="panel-sub">Damaged, missing, or overdue equipment returns pending penalty issuance</p>
                        </div>
                        <span class="query-tag">Module 3 &rarr; 4</span>
                    </div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Borrowing</th>
                                    <th>Student</th>
                                    <th>Equipment</th>
                                    <th>Condition / Issue</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="loggedReturnsBody">
                                <tr><td colspan="5" class="empty-cell">Checking logged return violations...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <div class="issue-grid">
                    <section class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Penalty form</h3>
                                <p class="panel-sub">Enter Student ID or Matric No., violation type, fine amount, and due date</p>
                            </div>
                        </div>

                        <form id="penaltyForm" class="form-stack">
                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="studentLookup">Student ID or Matric No.</label>
                                    <input type="text" id="studentLookup" name="student_lookup" list="studentOptions" class="form-control" placeholder="Type Matric (e.g. CB25156) or User ID" required autocomplete="off">
                                    <datalist id="studentOptions"></datalist>
                                </div>

                                <div class="form-group">
                                    <label for="violation">Violation type</label>
                                    <select id="violation" name="violation_type_id" class="form-control" required>
                                        <option value="">Loading violations...</option>
                                    </select>
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="demeritPoints">Demerit points (from violation rule)</label>
                                    <input type="number" id="demeritPoints" name="demerit_points" class="form-control" value="10" readonly>
                                </div>

                                <div class="form-group">
                                    <label for="fineAmount">Fine amount (RM)</label>
                                    <input type="number" id="fineAmount" name="fine_amount" class="form-control" min="0" step="0.01" value="10.00" required>
                                </div>
                            </div>

                            <div class="form-grid-2">
                                <div class="form-group">
                                    <label for="borrowing">Linked borrowing record (optional)</label>
                                    <select id="borrowing" name="borrowing_id" class="form-control">
                                        <option value="">-- None (Lab Conduct Penalty) --</option>
                                    </select>
                                </div>

                                <div class="form-group">
                                    <label for="dueDate">Due date</label>
                                    <input type="date" id="dueDate" name="dueDate" class="form-control" required>
                                </div>
                            </div>

                            <div class="form-group">
                                <label for="remarks">Remarks / incident notes (optional)</label>
                                <textarea id="remarks" name="remarks" rows="3" class="form-control" placeholder="Describe the condition or context of the violation..."></textarea>
                            </div>

                            <div class="form-actions">
                                <a href="penaltylist.php" class="btn-secondary">Cancel</a>
                                <button type="submit" class="btn-gold" id="submitPenaltyBtn">Submit Penalty</button>
                            </div>
                        </form>
                    </section>

                    <aside class="panel-card guideline-card">
                        <div class="panel-header">
                            <div>
                                <h3>Standard tariff guide</h3>
                                <p class="panel-sub">Demerit points assigned by violation severity</p>
                            </div>
                        </div>

                        <div class="tariff-list"></div>

                        <div class="preview-box">
                            <span class="portal-eyebrow">LIVE SUMMARY &amp; POINTS PREVIEW</span>
                            <div class="preview-row">
                                <span>Student</span>
                                <strong id="previewStudent">&mdash;</strong>
                            </div>
                            <div class="preview-row">
                                <span>Violation</span>
                                <strong id="previewViolation">&mdash;</strong>
                            </div>
                            <div class="preview-row">
                                <span>Points added</span>
                                <strong id="previewPoints">10 pts</strong>
                            </div>
                            <div class="preview-row">
                                <span>Projected total</span>
                                <strong id="previewProjected">&mdash;</strong>
                            </div>
                            <div class="preview-row">
                                <span>Total fine</span>
                                <strong id="previewFine">RM 10.00</strong>
                            </div>
                        </div>
                    </aside>
                </div>
            </main>
        </div>

        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>Issue Penalty</strong>
                <p>Select a logged violation above or type a student's Matric No. to issue a penalty and enforce demerit thresholds.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Issue penalty help">?</button>
        </div>
    </div>

    <script src="../shared/js/layout.js?v=4"></script>
    <script src="penaltyissue.js?v=4"></script>
</body>
</html>
