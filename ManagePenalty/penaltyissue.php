<?php
// ManagePenalty/penaltyissue.php
// Lab Technical Staff & System Administrator Issue / Edit Penalty API

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$user = requirePenaltyManagerJson();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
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

        // Logged violations from Module 3 (damaged/missing/late returns without a penalty yet)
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
        // Exception Flow E1: Resolve Student by numeric user_id OR Matric Number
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

        // Verify violation type exists
        $vioCheck = $pdo->prepare('SELECT violation_type_id, type_name, demerit_points FROM violation WHERE violation_type_id = :vid LIMIT 1');
        $vioCheck->execute([':vid' => $violationTypeId]);
        if (!$vioCheck->fetch()) {
            jsonResponse(['status' => 'error', 'message' => 'Selected violation type is invalid.'], 400);
        }

        // Verify borrowing_id if supplied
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

        // Insert new penalty with unique QR receipt code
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
