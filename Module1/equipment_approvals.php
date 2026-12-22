<?php
// module1/equipment_approvals.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

$pageTitle  = 'Equipment Approvals';
$pageCrumb  = 'Equipment approvals';
$activePage = 'equipment_approvals';

$isAjax = (
    $_SERVER['REQUEST_METHOD'] === 'POST' ||
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if ($isAjax) {
    ini_set('display_errors', '0');
    ob_start();
}

// 1. Check Authentication & Role (Lab Administrator only)
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'unauthenticated',
            'redirect' => '/MyFKLabCombine/module1/login.php'
        ]);
    } else {
        header('Location: /MyFKLabCombine/module1/login.php');
    }
    exit;
}

if (($_SESSION['role_name'] ?? '') !== 'Lab Administrator') {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'forbidden',
            'redirect' => '/MyFKLabCombine/module1/dashboard_lab_admin.php'
        ]);
    } else {
        requireRole(['Lab Administrator']);
    }
    exit;
}

$adminId = (int)$_SESSION['user_id'];

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $host = defined('DB_HOST') ? DB_HOST : ($servername ?? ($host ?? 'localhost'));
    $db   = defined('DB_NAME') ? DB_NAME : ($dbname ?? ($database ?? 'myfklab'));
    $user = defined('DB_USER') ? DB_USER : ($username ?? ($user ?? 'root'));
    $pass = defined('DB_PASS') ? DB_PASS : ($password ?? ($pass ?? ''));

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
        ]);
    } catch (Exception $e) {
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
            exit;
        }
        die('Database connection failed.');
    }
}

function fetchEquipmentForApproval(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT 
            e.equipment_id,
            e.equipment_name,
            e.model,
            e.serial_number,
            e.availability_status,
            e.registration_status,
            e.qr_code,
            e.registered_at,
            e.approved_at,
            c.category_name,
            l.location_name,
            l.room_number,
            owner.name AS owner_name,
            reg.name AS registered_by_name,
            app.name AS approved_by_name
        FROM equipment e
        INNER JOIN equipment_category c ON e.category_id = c.category_id
        INNER JOIN lab_location l ON e.location_id = l.location_id
        LEFT JOIN users owner ON e.owner_id = owner.user_id
        LEFT JOIN users reg ON e.registered_by = reg.user_id
        LEFT JOIN users app ON e.approved_by = app.user_id
        ORDER BY FIELD(e.registration_status, 'Pending', 'Approved', 'Rejected'), e.registered_at DESC, e.equipment_id DESC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// 2. Handle AJAX JSON Requests
try {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            echo json_encode([
                'status'    => 'success',
                'equipment' => fetchEquipmentForApproval($pdo)
            ]);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!is_array($input)) {
                $input = $_POST;
            }

            $action = $input['action'] ?? '';
            $eqId   = (int)($input['equipment_id'] ?? 0);

            if ($eqId <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Invalid equipment ID.']);
                exit;
            }

            // Approve Equipment & Generate Unique QR Code Tag
            if ($action === 'approve_equipment') {
                $uniqueQr = 'FKLAB-EQ-' . str_pad((string)$eqId, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

                $upd = $pdo->prepare("
                    UPDATE equipment
                    SET registration_status = 'Approved',
                        approved_by = ?,
                        approved_at = NOW(),
                        qr_code = ?
                    WHERE equipment_id = ?
                ");
                $upd->execute([$adminId, $uniqueQr, $eqId]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => "Equipment approved and QR code tag ({$uniqueQr}) generated.",
                    'equipment' => fetchEquipmentForApproval($pdo)
                ]);
                exit;
            }

            // Reject Equipment Registration
            if ($action === 'reject_equipment') {
                $upd = $pdo->prepare("
                    UPDATE equipment
                    SET registration_status = 'Rejected',
                        approved_by = ?,
                        approved_at = NOW()
                    WHERE equipment_id = ?
                ");
                $upd->execute([$adminId, $eqId]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => 'Equipment registration has been rejected.',
                    'equipment' => fetchEquipmentForApproval($pdo)
                ]);
                exit;
            }

            echo json_encode(['status' => 'error', 'message' => 'Invalid request action.']);
            exit;
        }
    }
} catch (Exception $e) {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'  => 'error',
            'message' => 'Server error: ' . $e->getMessage()
        ]);
        exit;
    }
    die('Server error: ' . htmlspecialchars($e->getMessage()));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipment Approvals | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="css/equipment.css?v=3">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
    <div class="app-layout">
        <!-- Centralized Role-Based Sidebar -->
        <?php include '../shared/includes/sidebar.php'; ?>

        <!-- Main Wrapper -->
        <div class="main-wrapper">
            <!-- Centralized Top Header -->
            <?php include '../shared/includes/header.php'; ?>

            <main class="content-area">
                <!-- Page Header -->
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">LAB ADMINISTRATION</span>
                        <h1>Equipment registration approvals</h1>
                        <p>Review newly registered lab equipment submitted by Lab Technical Staff and approve items to generate QR code tags.</p>
                    </div>
                    <a href="equipment.php" class="btn-secondary">View full inventory &rarr;</a>
                </div>

                <!-- Feedback Banner -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <!-- KPI Strip -->
                <section class="kpi-grid">
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Pending approvals</span>
                        <strong class="kpi-value" id="statPending">0</strong>
                        <span class="kpi-meta">Waiting for your review</span>
                    </div>
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Approved &amp; tagged</span>
                        <strong class="kpi-value" id="statApproved">0</strong>
                        <span class="kpi-meta">Active QR tags generated</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Rejected</span>
                        <strong class="kpi-value" id="statRejected">0</strong>
                        <span class="kpi-meta">Declined registrations</span>
                    </div>
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total submissions</span>
                        <strong class="kpi-value" id="statTotal">0</strong>
                        <span class="kpi-meta">All equipment records</span>
                    </div>
                </section>

                <!-- Approval Queue Table -->
                <section class="panel-card">
                    <div class="toolbar-row">
                        <div class="filter-tabs" id="statusTabs">
                            <button type="button" class="filter-tab active" data-filter="Pending">Pending</button>
                            <button type="button" class="filter-tab" data-filter="Approved">Approved</button>
                            <button type="button" class="filter-tab" data-filter="Rejected">Rejected</button>
                            <button type="button" class="filter-tab" data-filter="All">All records</button>
                        </div>

                        <div class="search-controls">
                            <input type="text" id="searchInput" class="search-input" placeholder="Search name, serial, lab, or staff...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Equipment &amp; model</th>
                                    <th>Serial number</th>
                                    <th>Category &amp; location</th>
                                    <th>Registered by</th>
                                    <th>Status</th>
                                    <th>QR tag</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="approvalsTableBody">
                                <tr><td colspan="7" class="empty-cell">Loading equipment approval queue...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>

        <!-- MODAL 1: REVIEW EQUIPMENT DETAILS -->
        <div class="modal-backdrop" id="reviewEqModal" aria-hidden="true">
            <div class="modal-card modal-lg" role="dialog" aria-labelledby="reviewEqTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="reviewEqTitle">Review equipment registration</h3>
                        <p class="modal-sub">Verify the equipment specifications before approving and generating its QR code tag.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="reviewEqModal">&times;</button>
                </div>

                <div id="reviewDetailsGrid" class="form-grid-2" style="gap:12px; margin-bottom:10px;"></div>

                <div class="modal-actions space-between">
                    <button type="button" class="btn-secondary" data-close-modal="reviewEqModal">Close</button>
                    <div class="header-btn-group" id="modalDecisionBtns">
                        <button type="button" class="btn-xs btn-xs-red" id="btnModalReject" style="padding:9px 16px; font-size:0.83rem;">Reject</button>
                        <button type="button" class="btn-teal" id="btnModalApprove">Approve &amp; generate QR</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL 2: VIEW / PRINT QR CODE TAG -->
        <div class="modal-backdrop" id="qrModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="qrModalTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="qrModalTitle">Equipment QR Code Tag</h3>
                        <p class="modal-sub">Print and attach this tag to the approved equipment.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="qrModal">&times;</button>
                </div>

                <div class="qr-tag-card" id="printableQrCard">
                    <div class="qr-tag-header">
                        <strong>MyFKLab</strong>
                        <span>UMPSA Computing</span>
                    </div>
                    <div class="qr-canvas-box" id="qrCodeCanvas"></div>
                    <div class="qr-code-label" id="qrCodeText"></div>
                    <div class="qr-eq-name" id="qrEqName"></div>
                    <div class="qr-eq-meta" id="qrEqMeta"></div>
                </div>

                <div class="modal-actions">
                    <button type="button" class="btn-secondary" data-close-modal="qrModal">Close</button>
                    <button type="button" class="btn-teal" onclick="window.print()">Print QR tag</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../shared/js/layout.js"></script>
    <script src="js/equipment_approvals.js?v=1"></script>
</body>
</html>