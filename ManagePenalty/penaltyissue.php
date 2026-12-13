<?php
// ManagePenalty/penaltyissue.php
// Admin / Staff Issue & Edit Penalty API (Students are strictly blocked)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$user = requireStaffOrAdminJson();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $students = $pdo->query("
            SELECT u.user_id, u.name, u.email, u.status, sp.matric_number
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

        $editPenalty = null;
        $editId = (int)($_GET['edit'] ?? 0);
        if ($editId > 0) {
            $stmt = $pdo->prepare("
                SELECT penalty_id, student_id, violation_type_id, borrowing_id, remarks, fine_amount, due_date, payment_status, qr_code
                FROM penalty
                WHERE penalty_id = :pid
                LIMIT 1
            ");
            $stmt->execute([':pid' => $editId]);
            $editPenalty = $stmt->fetch() ?: null;
        }

        jsonResponse([
            'status'     => 'success',
            'user'       => $user,
            'students'   => $students,
            'violations' => $violations,
            'borrowings' => $borrowings,
            'penalty'    => $editPenalty,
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
    $studentId       = (int)($input['student_id'] ?? 0);
    $violationTypeId = (int)($input['violation_type_id'] ?? 0);
    $borrowingIdRaw  = trim((string)($input['borrowing_id'] ?? ''));
    $borrowingId     = $borrowingIdRaw !== '' ? (int)$borrowingIdRaw : null;
    $fineAmount      = isset($input['fine_amount']) ? (float)$input['fine_amount'] : -1;
    $dueDate         = trim((string)($input['due_date'] ?? ''));
    $remarks         = trim((string)($input['remarks'] ?? ''));

    if ($studentId <= 0 || $violationTypeId <= 0 || $fineAmount < 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        jsonResponse(['status' => 'error', 'message' => 'Please complete all required penalty fields with valid values.'], 400);
    }

    try {
        // Verify student exists and has Student role
        $stuCheck = $pdo->prepare("
            SELECT u.user_id
            FROM users u
            INNER JOIN role r ON u.role_id = r.role_id
            WHERE u.user_id = :sid AND r.role_name = 'Student'
            LIMIT 1
        ");
        $stuCheck->execute([':sid' => $studentId]);
        if (!$stuCheck->fetch()) {
            jsonResponse(['status' => 'error', 'message' => 'Selected student account was not found.'], 400);
        }

        // Verify violation type exists
        $vioCheck = $pdo->prepare('SELECT violation_type_id FROM violation WHERE violation_type_id = :vid LIMIT 1');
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
            syncStudentEnforcement($pdo, $studentId);
            $pdo->commit();

            jsonResponse([
                'status'     => 'success',
                'message'    => 'Penalty record updated successfully.',
                'penalty_id' => $penaltyId,
            ]);
        }

        // Insert new penalty with temporary unique qr_code, then update to FKLAB-PEN-00001 format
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

        syncStudentEnforcement($pdo, $studentId);
        $pdo->commit();

        jsonResponse([
            'status'     => 'success',
            'message'    => "Penalty {$finalQr} issued successfully.",
            'penalty_id' => $newId,
            'qr_code'    => $finalQr,
        ], 201);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        jsonResponse(['status' => 'error', 'message' => 'Failed to save penalty record.'], 500);
    }
}
