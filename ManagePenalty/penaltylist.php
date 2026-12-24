<?php
// ManagePenalty/penaltylist.php
// Unified Penalty List & Delete Page (Students blocked; Staff & Admins manage)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = requirePenaltyManagerJson();

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $action = $input['action'] ?? '';
    $penaltyId = (int)($input['penalty_id'] ?? 0);

    if ($action === 'delete' && $penaltyId > 0) {
        try {
            $pdo->beginTransaction();

            $findStmt = $pdo->prepare('SELECT student_id FROM penalty WHERE penalty_id = :pid LIMIT 1');
            $findStmt->execute([':pid' => $penaltyId]);
            $row = $findStmt->fetch();

            if (!$row) {
                $pdo->rollBack();
                jsonResponse(['status' => 'error', 'message' => 'Penalty record not found.'], 404);
            }

            $studentId = (int)$row['student_id'];
            $delStmt = $pdo->prepare('DELETE FROM penalty WHERE penalty_id = :pid');
            $delStmt->execute([':pid' => $penaltyId]);

            syncStudentEnforcement($pdo, $studentId);
            $pdo->commit();

            jsonResponse(['status' => 'success', 'message' => 'Penalty record deleted successfully.']);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            jsonResponse(['status' => 'error', 'message' => 'Failed to delete penalty record.'], 500);
        }
    }

    jsonResponse(['status' => 'error', 'message' => 'Invalid action or penalty ID.'], 400);
}

$isAjax = (
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
);

if ($isAjax) {
    $user = requireStaffOrAdminJson();

    try {
        $violations = $pdo->query('SELECT violation_type_id, type_name, demerit_points FROM violation ORDER BY violation_type_id ASC')->fetchAll();

        $penalties = $pdo->query("
            SELECT
                p.penalty_id,
                p.student_id,
                p.violation_type_id,
                p.borrowing_id,
                p.remarks,
                p.fine_amount,
                p.issued_at,
                p.due_date,
                p.payment_status,
                p.paid_at,
                p.qr_code,
                CASE
                    WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 'Overdue'
                    ELSE p.payment_status
                END AS display_status,
                u.name AS student_name,
                u.email AS student_email,
                sp.matric_number,
                v.type_name AS violation_name,
                v.demerit_points,
                issuer.name AS issued_by_name,
                eq.equipment_name
            FROM penalty p
            INNER JOIN users u ON p.student_id = u.user_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
            INNER JOIN users issuer ON p.issued_by = issuer.user_id
            LEFT JOIN borrowing b ON p.borrowing_id = b.borrowing_id
            LEFT JOIN equipment eq ON b.equipment_id = eq.equipment_id
            ORDER BY p.issued_at DESC, p.penalty_id DESC
        ")->fetchAll();

        $total = count($penalties);
        $unpaid = 0;
        $overdue = 0;
        $paid = 0;

        foreach ($penalties as $p) {
            if ($p['display_status'] === 'Paid') {
                $paid++;
            } elseif ($p['display_status'] === 'Overdue') {
                $overdue++;
            } else {
                $unpaid++;
            }
        }

        jsonResponse([
            'status'     => 'success',
            'user'       => $user,
            'can_manage' => canManagePenalties($user['role_name']),
            'violations' => $violations,
            'kpis'       => [
                'total'   => $total,
                'unpaid'  => $unpaid,
                'overdue' => $overdue,
                'paid'    => $paid,
            ],
            'penalties'  => $penalties,
        ]);
    } catch (PDOException $e) {
        jsonResponse(['status' => 'error', 'message' => 'Failed to load penalty list.'], 500);
    }
}

requireRole(['Lab Technical Staff', 'Lab Administrator', 'System Administrator']);
$activePage = 'penaltylist';
$pageCrumb  = 'Penalty list & records';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Penalty List | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="penaltylist.css">
</head>
<body>
    <div class="app-layout">
        <?php include '../shared/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">PENALTY RECORDS &amp; SETTLEMENT</span>
                        <h1>Penalty list</h1>
                        <p>Search student violations, filter by payment status, and manage fine settlements or receipts.</p>
                    </div>
                    <div class="header-btn-group">
                        <a href="penaltyissue.php" class="btn-gold">+ Issue New Penalty</a>
                    </div>
                </div>

                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total records</span>
                        <strong class="kpi-value" id="statTotalPenalties">0</strong>
                        <span class="kpi-meta">All penalty cases</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Unpaid penalties</span>
                        <strong class="kpi-value" id="statUnpaidPenalties">0</strong>
                        <span class="kpi-meta">Pending student payment</span>
                    </div>
                    <div class="kpi-card accent-red">
                        <span class="kpi-label">Overdue cases</span>
                        <strong class="kpi-value" id="statOverduePenalties">0</strong>
                        <span class="kpi-meta">Past payment due date</span>
                    </div>
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Paid &amp; settled</span>
                        <strong class="kpi-value" id="statPaidPenalties">0</strong>
                        <span class="kpi-meta">Cleared penalty records</span>
                    </div>
                </section>

                <section class="panel-card">
                    <form id="penaltyFilterForm" class="toolbar-row">
                        <div class="filter-tabs" id="statusFilterTabs">
                            <button type="button" class="filter-tab active" data-filter="All">All</button>
                            <button type="button" class="filter-tab" data-filter="Unpaid">Unpaid</button>
                            <button type="button" class="filter-tab" data-filter="Overdue">Overdue</button>
                            <button type="button" class="filter-tab" data-filter="Paid">Paid</button>
                        </div>

                        <div class="search-controls">
                            <select id="violationFilter" name="violation" class="filter-select" aria-label="Filter by violation type">
                                <option value="All">All violation types</option>
                            </select>

                            <select id="paymentStatusFilter" name="payment_status" class="filter-select" aria-label="Filter by payment status">
                                <option value="All">All payment statuses</option>
                                <option value="Paid">Paid (Success)</option>
                                <option value="Unpaid">Unpaid (Pending)</option>
                                <option value="Overdue">Overdue (Fail)</option>
                            </select>

                            <input type="text" id="searchStudent" name="student" class="search-input" placeholder="Search student name, ID, or matric...">

                            <button type="submit" class="btn-teal">Filter</button>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Student name</th>
                                    <th>Violation</th>
                                    <th>Points</th>
                                    <th>Fine (RM)</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="penaltyTableBody">
                                <tr><td colspan="7" class="empty-cell">Loading penalty records...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>

        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>Penalty List</strong>
                <p>Filter penalties by status or violation type, inspect QR receipts via View, or click Issue New Penalty to log a new offence.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Penalty list help">?</button>
        </div>
    </div>

    <script src="../shared/js/layout.js?v=4"></script>
    <script src="penaltylist.js?v=4"></script>
</body>
</html>
