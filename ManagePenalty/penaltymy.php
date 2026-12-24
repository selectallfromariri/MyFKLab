<?php
// ManagePenalty/penaltymy.php
// Unified Student My Penalties Page (returns only the authenticated student's penalties & enforcement privileges)

require_once __DIR__ . '/../shared/includes/db.php';
require_once __DIR__ . '/../shared/includes/auth.php';

$isAjax = (
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
);

if ($isAjax) {
    $user = requireAuthJson();
    if (isStaffOrAdmin($user['role_name'])) {
        jsonResponse([
            'status'   => 'forbidden',
            'message'  => 'Access denied. My Penalties is only for student accounts.',
            'redirect' => 'penaltydboard.php',
        ], 403);
    }
    $user = enrichUserMatric($pdo, $user);

    try {
        $studentId = $user['user_id'];

        $stmt = $pdo->prepare("
            SELECT
                p.penalty_id,
                p.qr_code,
                p.fine_amount,
                p.issued_at,
                p.due_date,
                p.payment_status,
                p.paid_at,
                CASE
                    WHEN p.payment_status = 'Unpaid' AND p.due_date < CURDATE() THEN 'Overdue'
                    ELSE p.payment_status
                END AS display_status,
                u.name AS student_name,
                sp.matric_number,
                v.type_name AS violation_name,
                v.demerit_points
            FROM penalty p
            INNER JOIN users u ON p.student_id = u.user_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            INNER JOIN violation v ON p.violation_type_id = v.violation_type_id
            WHERE p.student_id = :sid
            ORDER BY p.issued_at DESC, p.penalty_id DESC
        ");
        $stmt->execute([':sid' => $studentId]);
        $penalties = $stmt->fetchAll();

        $totalPoints = 0;
        $outstandingFine = 0.0;
        foreach ($penalties as $p) {
            $totalPoints += (int)$p['demerit_points'];
            if ($p['payment_status'] === 'Unpaid') {
                $outstandingFine += (float)$p['fine_amount'];
            }
        }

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
            'status'    => 'success',
            'user'      => $user,
            'is_staff'  => false,
            'summary'   => [
                'total_points'     => $totalPoints,
                'enforcement_type' => $activeEnf['enforcement_type'] ?? 'Clear (No enforcement)',
                'end_date'         => $activeEnf ? ($activeEnf['end_date'] ?? 'Entire study duration') : '—',
                'revoke_borrowing' => $activeEnf ? (int)$activeEnf['revoke_borrowing'] : 0,
                'revoke_booking'   => $activeEnf ? (int)$activeEnf['revoke_booking'] : 0,
                'outstanding_fine' => $outstandingFine,
            ],
            'penalties' => $penalties,
        ]);
    } catch (PDOException $e) {
        jsonResponse(['status' => 'error', 'message' => 'Failed to load your penalties.'], 500);
    }
}

requireRole(['Student']);
$activePage = 'penaltymy';
$pageCrumb  = 'My penalties';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Penalties | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="penaltymy.css">
</head>
<body>
    <div class="app-layout">
        <?php include '../shared/includes/sidebar.php'; ?>

        <div class="main-wrapper">
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">STUDENT PENALTY &amp; DEMERIT SUMMARY</span>
                        <h1>My penalties</h1>
                        <p>Check your accumulated demerit points, active lab restrictions, and penalty settlement receipts.</p>
                    </div>
                </div>

                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total demerit points</span>
                        <strong class="kpi-value" id="myTotalPoints">0 pts</strong>
                        <span class="kpi-meta">Current semester total</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Current enforcement</span>
                        <strong class="kpi-value enforcement-value" id="myEnforcement">—</strong>
                        <span class="kpi-meta">Based on accumulated points</span>
                    </div>

                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">End date</span>
                        <strong class="kpi-value" id="myEndDate">—</strong>
                        <span class="kpi-meta">Restriction lift date</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Outstanding fine</span>
                        <strong class="kpi-value" id="myOutstandingFine">RM 0.00</strong>
                        <span class="kpi-meta">Settle at FK Lab Counter</span>
                    </div>
                </section>

                <section class="panel-card" id="privilegeStatusCard" style="display:none;">
                    <div class="panel-header" style="margin-bottom:10px;">
                        <div>
                            <h3>Account privilege status</h3>
                            <p class="panel-sub">Lab booking and equipment borrowing access based on your demerit points</p>
                        </div>
                    </div>
                    <div class="table-actions">
                        <span class="status-pill clear" id="borrowPrivPill">Hardware borrowing: Allowed</span>
                        <span class="status-pill clear" id="bookingPrivPill">Lab room booking: Allowed</span>
                    </div>
                </section>

                <section class="panel-card">
                    <div class="toolbar-row">
                        <div class="filter-tabs" id="myFilterTabs">
                            <button type="button" class="filter-tab active" data-filter="All">All records</button>
                            <button type="button" class="filter-tab" data-filter="Unpaid">Unpaid</button>
                            <button type="button" class="filter-tab" data-filter="Paid">Paid</button>
                        </div>

                        <div class="search-controls">
                            <input type="text" id="mySearchInput" class="search-input" placeholder="Search penalty ID or violation...">
                        </div>
                    </div>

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
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody id="myPenaltiesBody">
                                <tr>
                                    <td colspan="7" class="empty-cell">Loading your penalty records...</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>

        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>My Penalties</strong>
                <p>Click View on any record to open your QR penalty receipt and check settlement instructions.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="My penalties help">?</button>
        </div>
    </div>

    <script src="../shared/js/layout.js?v=4"></script>
    <script src="penaltymy.js?v=4"></script>
</body>
</html>
