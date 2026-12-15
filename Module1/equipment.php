<?php
// Module1/equipment.php
session_start();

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

require_once '../shared/includes/db.php';

// 1. Check Authentication
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'unauthenticated',
            'redirect' => 'login.php'
        ]);
    } else {
        header('Location: login.php');
    }
    exit;
}

$userId = (int)$_SESSION['user_id'];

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

function seedDefaultEquipmentMeta(PDO $pdo): void {
    $catCount = (int)$pdo->query("SELECT COUNT(*) FROM equipment_category")->fetchColumn();
    if ($catCount === 0) {
        $pdo->exec("
            INSERT INTO equipment_category (category_name, description) VALUES
            ('Networking & Routers', 'Switches, routers, wireless access points, and network cables'),
            ('IoT & Embedded Kits', 'Arduino, Raspberry Pi, ESP32, sensors, and microcontroller kits'),
            ('Computing & Peripherals', 'Workstations, laptops, monitors, VR headsets, and peripherals'),
            ('Audio Visual & Presentation', 'Projectors, webcams, microphones, and conference hardware')
        ");
    }

    $locCount = (int)$pdo->query("SELECT COUNT(*) FROM lab_location")->fetchColumn();
    if ($locCount === 0) {
        $pdo->exec("
            INSERT INTO lab_location (location_name, room_number) VALUES
            ('Networking & Security Lab', 'FK-L01'),
            ('Software Engineering Lab', 'FK-L02'),
            ('IoT & Embedded Systems Lab', 'FK-L03'),
            ('Multimedia & Graphics Lab', 'FK-L04')
        ");
    }
}

function fetchAllEquipment(PDO $pdo): array {
    $stmt = $pdo->query("
        SELECT 
            e.equipment_id,
            e.category_id,
            e.location_id,
            e.owner_id,
            e.registered_by,
            e.approved_by,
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
        ORDER BY FIELD(e.registration_status, 'Pending', 'Approved', 'Rejected'), e.equipment_id DESC
    ");
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

try {
    $userStmt = $pdo->prepare("
        SELECT u.user_id, u.name, u.email, r.role_name
        FROM users u
        INNER JOIN role r ON u.role_id = r.role_id
        WHERE u.user_id = ?
        LIMIT 1
    ");
    $userStmt->execute([$userId]);
    $currentUser = $userStmt->fetch(PDO::FETCH_ASSOC);

    if (!$currentUser) {
        session_destroy();
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.php']);
        } else {
            header('Location: login.php');
        }
        exit;
    }

    if ($currentUser['role_name'] === 'Student') {
        if ($isAjax) {
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'forbidden', 'redirect' => 'student_dashboard.php']);
        } else {
            header('Location: student_dashboard.php');
        }
        exit;
    }

    seedDefaultEquipmentMeta($pdo);

    // 2. Handle AJAX JSON Requests
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $categories = $pdo->query("SELECT category_id, category_name, description FROM equipment_category ORDER BY category_name ASC")->fetchAll(PDO::FETCH_ASSOC);
            $locations  = $pdo->query("SELECT location_id, location_name, room_number FROM lab_location ORDER BY room_number ASC")->fetchAll(PDO::FETCH_ASSOC);
            $staff      = $pdo->query("
                SELECT u.user_id, u.name, r.role_name
                FROM users u
                INNER JOIN role r ON u.role_id = r.role_id
                WHERE r.role_name != 'Student' AND u.status = 'Approved'
                ORDER BY u.name ASC
            ")->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'status'     => 'success',
                'user'       => $currentUser,
                'equipment'  => fetchAllEquipment($pdo),
                'categories' => $categories,
                'locations'  => $locations,
                'staff'      => $staff
            ]);
            exit;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $input = json_decode(file_get_contents('php://input'), true);
            if (!is_array($input)) {
                $input = $_POST;
            }

            $action = $input['action'] ?? '';

            // 1. Register New Equipment
            if ($action === 'register_equipment') {
                $name       = trim($input['equipment_name'] ?? '');
                $model      = trim($input['model'] ?? '');
                $serial     = trim($input['serial_number'] ?? '');
                $categoryId = (int)($input['category_id'] ?? 0);
                $locationId = (int)($input['location_id'] ?? 0);
                $ownerId    = !empty($input['owner_id']) ? (int)$input['owner_id'] : null;

                if ($name === '' || $serial === '' || $categoryId <= 0 || $locationId <= 0) {
                    echo json_encode(['status' => 'error', 'message' => 'Equipment name, serial number, category, and location are required.']);
                    exit;
                }

                $dup = $pdo->prepare("SELECT equipment_id FROM equipment WHERE serial_number = ? LIMIT 1");
                $dup->execute([$serial]);
                if ($dup->fetch()) {
                    echo json_encode(['status' => 'error', 'message' => 'An equipment item with this serial number is already registered.']);
                    exit;
                }

                $ins = $pdo->prepare("
                    INSERT INTO equipment (
                        category_id, location_id, owner_id, registered_by,
                        equipment_name, model, serial_number, availability_status, registration_status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, 'Available', 'Pending')
                ");
                $ins->execute([
                    $categoryId,
                    $locationId,
                    $ownerId,
                    $userId,
                    $name,
                    $model !== '' ? $model : null,
                    $serial
                ]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => "Equipment '{$name}' registered (Pending approval for QR tag generation).",
                    'equipment' => fetchAllEquipment($pdo)
                ]);
                exit;
            }

            // 2. Approve Equipment & Generate Unique QR Code Tag
            if ($action === 'approve_equipment') {
                $eqId = (int)($input['equipment_id'] ?? 0);
                if ($eqId <= 0) {
                    echo json_encode(['status' => 'error', 'message' => 'Invalid equipment ID.']);
                    exit;
                }

                $uniqueQr = 'FKLAB-EQ-' . str_pad((string)$eqId, 4, '0', STR_PAD_LEFT) . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));

                $upd = $pdo->prepare("
                    UPDATE equipment
                    SET registration_status = 'Approved',
                        approved_by = ?,
                        approved_at = NOW(),
                        qr_code = ?
                    WHERE equipment_id = ?
                ");
                $upd->execute([$userId, $uniqueQr, $eqId]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => "Equipment approved and QR code tag ({$uniqueQr}) generated.",
                    'equipment' => fetchAllEquipment($pdo)
                ]);
                exit;
            }

            // 3. Reject Equipment Registration
            if ($action === 'reject_equipment') {
                $eqId = (int)($input['equipment_id'] ?? 0);
                if ($eqId <= 0) {
                    echo json_encode(['status' => 'error', 'message' => 'Invalid equipment ID.']);
                    exit;
                }

                $upd = $pdo->prepare("
                    UPDATE equipment
                    SET registration_status = 'Rejected',
                        approved_by = ?,
                        approved_at = NOW()
                    WHERE equipment_id = ?
                ");
                $upd->execute([$userId, $eqId]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => 'Equipment registration marked as Rejected.',
                    'equipment' => fetchAllEquipment($pdo)
                ]);
                exit;
            }

            // 4. Update Equipment
            if ($action === 'update_equipment') {
                $eqId         = (int)($input['equipment_id'] ?? 0);
                $name         = trim($input['equipment_name'] ?? '');
                $model        = trim($input['model'] ?? '');
                $serial       = trim($input['serial_number'] ?? '');
                $categoryId   = (int)($input['category_id'] ?? 0);
                $locationId   = (int)($input['location_id'] ?? 0);
                $availability = $input['availability_status'] ?? 'Available';
                $ownerId      = !empty($input['owner_id']) ? (int)$input['owner_id'] : null;

                if ($eqId <= 0 || $name === '' || $serial === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Equipment name and serial number are required.']);
                    exit;
                }

                $dup = $pdo->prepare("SELECT equipment_id FROM equipment WHERE serial_number = ? AND equipment_id != ? LIMIT 1");
                $dup->execute([$serial, $eqId]);
                if ($dup->fetch()) {
                    echo json_encode(['status' => 'error', 'message' => 'Another equipment item already uses this serial number.']);
                    exit;
                }

                $upd = $pdo->prepare("
                    UPDATE equipment
                    SET equipment_name = ?, model = ?, serial_number = ?,
                        category_id = ?, location_id = ?, availability_status = ?, owner_id = ?
                    WHERE equipment_id = ?
                ");
                $upd->execute([
                    $name,
                    $model !== '' ? $model : null,
                    $serial,
                    $categoryId,
                    $locationId,
                    $availability,
                    $ownerId,
                    $eqId
                ]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => 'Equipment details updated successfully.',
                    'equipment' => fetchAllEquipment($pdo)
                ]);
                exit;
            }

            // 5. Delete Equipment
            if ($action === 'delete_equipment') {
                $eqId = (int)($input['equipment_id'] ?? 0);
                if ($eqId <= 0) {
                    echo json_encode(['status' => 'error', 'message' => 'Invalid equipment ID.']);
                    exit;
                }

                $pdo->prepare("DELETE FROM equipment WHERE equipment_id = ?")->execute([$eqId]);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => 'Equipment item deleted permanently.',
                    'equipment' => fetchAllEquipment($pdo)
                ]);
                exit;
            }

            // 6. Quick Add Category
            if ($action === 'add_category') {
                $catName = trim($input['category_name'] ?? '');
                $catDesc = trim($input['description'] ?? '');

                if ($catName === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Category name is required.']);
                    exit;
                }

                $ins = $pdo->prepare("INSERT INTO equipment_category (category_name, description) VALUES (?, ?)");
                $ins->execute([$catName, $catDesc !== '' ? $catDesc : null]);

                $categories = $pdo->query("SELECT category_id, category_name, description FROM equipment_category ORDER BY category_name ASC")->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    'status'     => 'success',
                    'message'    => "Category '{$catName}' added successfully.",
                    'categories' => $categories
                ]);
                exit;
            }

            // 7. Quick Add Lab Location
            if ($action === 'add_location') {
                $locName = trim($input['location_name'] ?? '');
                $roomNum = trim($input['room_number'] ?? '');

                if ($locName === '' || $roomNum === '') {
                    echo json_encode(['status' => 'error', 'message' => 'Lab name and room number are required.']);
                    exit;
                }

                $ins = $pdo->prepare("INSERT INTO lab_location (location_name, room_number) VALUES (?, ?)");
                $ins->execute([$locName, $roomNum]);

                $locations = $pdo->query("SELECT location_id, location_name, room_number FROM lab_location ORDER BY room_number ASC")->fetchAll(PDO::FETCH_ASSOC);

                echo json_encode([
                    'status'    => 'success',
                    'message'   => "Lab location '{$roomNum} - {$locName}' added successfully.",
                    'locations' => $locations
                ]);
                exit;
            }

            echo json_encode(['status' => 'error', 'message' => 'Invalid request action.']);
            exit;
        }
    }
} catch (Exception $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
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
    <title>Lab Equipment &amp; QR Tags | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/equipment.css?v=2">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
</head>
<body>
    <div class="app-layout">
        <!-- Left Sticky Sidebar -->
        <aside class="sidebar">
            <div class="sidebar-brand">
                <img src="../shared/assets/umpsa-logo.png" alt="UMPSA Logo" class="brand-logo-img">
                <div>
                    <span class="brand-title">MyFKLab</span>
                    <span class="brand-sub">Faculty of Computing</span>
                </div>
            </div>
            <div class="brand-gold-bar"></div>

            <nav class="sidebar-nav" id="sidebarNav">
                <div class="nav-group-label">Overview</div>
                <a href="dashboard.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    <span>Dashboard</span>
                </a>

                <div class="nav-group-label" id="adminGroupLabel">Administration</div>
                <?php if (($currentUser['role_name'] ?? '') === 'System Administrator'): ?>
                <a href="user_management.php" class="nav-item" id="navUsersLink">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                        <circle cx="9" cy="7" r="4"></circle>
                        <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                        <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    </svg>
                    <span>Users</span>
                </a>
                <?php endif; ?>
                <a href="equipment.php" class="nav-item active">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Equipment</span>
                    <span class="nav-badge" id="sidebarPendingEqBadge" style="display:none;">0</span>
                </a>
            </nav>
        </aside>

        <!-- Main Wrapper -->
        <div class="main-wrapper">
            <header class="topbar">
                <span class="topbar-crumb">Lab equipment &amp; QR registration</span>

                <div class="user-menu-wrapper" id="userMenuWrapper">
                    <div class="user-profile-box">
                        <div class="user-text">
                            <span class="user-name" id="topUserName"><?= htmlspecialchars($currentUser['name'] ?? 'Loading...') ?></span>
                            <span class="user-role-sub" id="topUserRole"><?= htmlspecialchars($currentUser['role_name'] ?? 'FK Staff') ?></span>
                        </div>
                        <button type="button" class="user-avatar-btn" id="userAvatar" aria-haspopup="true" aria-expanded="false" title="Account menu">FK</button>
                    </div>

                    <div class="user-dropdown" id="userDropdown" role="menu">
                        <a href="profile.php" class="dropdown-item" role="menuitem">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Manage profile</span>
                        </a>
                        <div class="dropdown-divider"></div>
                        <button type="button" id="logoutBtn" class="dropdown-item danger" role="menuitem">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                <polyline points="16 17 21 12 16 7"></polyline>
                                <line x1="21" y1="12" x2="9" y2="12"></line>
                            </svg>
                            <span>Log out</span>
                        </button>
                    </div>
                </div>
            </header>

            <main class="content-area">
                <!-- Page Header -->
                <div class="page-header-row">
                    <div>
                        <span class="portal-eyebrow">INVENTORY &amp; QR TAGGING</span>
                        <h1>Lab equipment registration</h1>
                        <p>Register laboratory assets, approve technical verification, and generate scannable QR code tags.</p>
                    </div>
                    <div class="header-btn-group">
                        <button type="button" class="btn-secondary" id="openQuickMetaBtn">+ Category / Location</button>
                        <button type="button" class="btn-gold" id="openRegisterEqBtn">+ Register equipment</button>
                    </div>
                </div>

                <!-- Feedback Banner -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

                <!-- KPI Strip -->
                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total registered assets</span>
                        <strong class="kpi-value" id="statTotalEq">0</strong>
                        <span class="kpi-meta">All lab equipment items</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Pending approval</span>
                        <strong class="kpi-value" id="statPendingEq">0</strong>
                        <span class="kpi-meta">Awaiting technical staff review</span>
                    </div>
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Approved &amp; QR tagged</span>
                        <strong class="kpi-value" id="statApprovedEq">0</strong>
                        <span class="kpi-meta">Active QR codes generated</span>
                    </div>
                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Available for loan</span>
                        <strong class="kpi-value" id="statAvailableEq">0</strong>
                        <span class="kpi-meta">Ready for student borrowing</span>
                    </div>
                </section>

                <!-- Equipment Inventory Panel -->
                <section class="panel-card">
                    <div class="toolbar-row">
                        <div class="filter-tabs" id="regStatusTabs">
                            <button type="button" class="filter-tab active" data-filter="All">All equipment</button>
                            <button type="button" class="filter-tab" data-filter="Pending">Pending</button>
                            <button type="button" class="filter-tab" data-filter="Approved">Approved</button>
                            <button type="button" class="filter-tab" data-filter="Rejected">Rejected</button>
                        </div>

                        <div class="search-controls">
                            <select id="categoryFilterSelect" class="filter-select" aria-label="Filter by category">
                                <option value="All">All categories</option>
                            </select>
                            <input type="text" id="searchInput" class="search-input" placeholder="Search name, model, serial, or QR...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Equipment &amp; model</th>
                                    <th>Serial number</th>
                                    <th>Category &amp; location</th>
                                    <th>Availability</th>
                                    <th>Registration</th>
                                    <th>QR tag</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody id="equipmentTableBody">
                                <tr><td colspan="7" class="empty-cell">Loading equipment inventory...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </main>
        </div>

        <!-- =========================================================
             MODAL 1: REGISTER NEW EQUIPMENT
             ========================================================= -->
        <div class="modal-backdrop" id="registerEqModal" aria-hidden="true">
            <div class="modal-card modal-lg" role="dialog" aria-labelledby="registerEqTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="registerEqTitle">Register new lab equipment</h3>
                        <p class="modal-sub">Items start with Pending registration status until approved by Lab Technical Staff to generate a QR tag.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="registerEqModal">&times;</button>
                </div>

                <form id="registerEqForm">
                    <div class="form-stack">
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="regEqName">Equipment name</label>
                                <input type="text" id="regEqName" class="form-control" placeholder="e.g. Cisco Catalyst 2960 Switch" required>
                            </div>
                            <div class="form-group">
                                <label for="regEqModel">Model / specification</label>
                                <input type="text" id="regEqModel" class="form-control" placeholder="e.g. WS-C2960X-24TS-L" required>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="regSerial">Serial number (unique)</label>
                                <input type="text" id="regSerial" class="form-control" placeholder="e.g. FOC2145Z09K" required>
                            </div>
                            <div class="form-group">
                                <label for="regCategory">Equipment category</label>
                                <select id="regCategory" class="form-control" required></select>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="regLocation">Lab location &amp; room</label>
                                <select id="regLocation" class="form-control" required></select>
                            </div>
                            <div class="form-group">
                                <label for="regOwner">Custodian / owner (optional)</label>
                                <select id="regOwner" class="form-control">
                                    <option value="">-- Faculty of Computing (Default) --</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" data-close-modal="registerEqModal">Cancel</button>
                        <button type="submit" class="btn-teal" id="submitRegisterEqBtn">Register equipment</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- =========================================================
             MODAL 2: EDIT EQUIPMENT
             ========================================================= -->
        <div class="modal-backdrop" id="editEqModal" aria-hidden="true">
            <div class="modal-card modal-lg" role="dialog" aria-labelledby="editEqTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="editEqTitle">Edit equipment details</h3>
                        <p class="modal-sub">Update equipment specifications, assigned lab location, or availability status.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="editEqModal">&times;</button>
                </div>

                <form id="editEqForm">
                    <input type="hidden" id="editEqId">
                    <div class="form-stack">
                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="editEqName">Equipment name</label>
                                <input type="text" id="editEqName" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label for="editEqModel">Model / specification</label>
                                <input type="text" id="editEqModel" class="form-control" required>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="editSerial">Serial number</label>
                                <input type="text" id="editSerial" class="form-control" required>
                            </div>
                            <div class="form-group">
                                <label for="editCategory">Equipment category</label>
                                <select id="editCategory" class="form-control" required></select>
                            </div>
                        </div>

                        <div class="form-grid-2">
                            <div class="form-group">
                                <label for="editLocation">Lab location &amp; room</label>
                                <select id="editLocation" class="form-control" required></select>
                            </div>
                            <div class="form-group">
                                <label for="editAvailability">Availability status</label>
                                <select id="editAvailability" class="form-control" required>
                                    <option value="Available">Available</option>
                                    <option value="Borrowed">Borrowed</option>
                                    <option value="Maintenance">Maintenance</option>
                                    <option value="Damaged">Damaged</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="editOwner">Custodian / owner</label>
                            <select id="editOwner" class="form-control">
                                <option value="">-- Faculty of Computing (Default) --</option>
                            </select>
                        </div>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-secondary" data-close-modal="editEqModal">Cancel</button>
                        <button type="submit" class="btn-teal" id="submitEditEqBtn">Save changes</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- =========================================================
             MODAL 3: QR CODE TAG VIEW & PRINT
             ========================================================= -->
        <div class="modal-backdrop" id="qrModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="qrModalTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="qrModalTitle">Equipment QR asset tag</h3>
                        <p class="modal-sub">Scan this QR code to inspect specifications, owner/location, and live availability.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="qrModal">&times;</button>
                </div>

                <div class="qr-tag-card" id="printableQrCard">
                    <div class="qr-tag-header">
                        <strong>MyFKLab &bull; UMPSA</strong>
                        <span>Faculty of Computing</span>
                    </div>
                    <div id="qrCanvasContainer" class="qr-canvas-box"></div>
                    <div class="qr-code-label" id="qrCodeText">FKLAB-EQ-0001</div>
                    <div class="qr-eq-name" id="qrEqNameDisplay">Equipment Name</div>
                    <div class="qr-eq-meta" id="qrEqMetaDisplay">Location &bull; Serial</div>
                </div>

                <div class="modal-actions space-between">
                    <a href="#" id="openScanPageLink" target="_blank" class="btn-secondary">Open scan page</a>
                    <button type="button" class="btn-teal" id="printQrBtn">Print QR tag</button>
                </div>
            </div>
        </div>

        <!-- =========================================================
             MODAL 4: QUICK ADD CATEGORY OR LAB LOCATION
             ========================================================= -->
        <div class="modal-backdrop" id="quickMetaModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="quickMetaTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="quickMetaTitle">Add category or lab location</h3>
                        <p class="modal-sub">Create new equipment categories or UMPSA Faculty of Computing lab rooms.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="quickMetaModal">&times;</button>
                </div>

                <form id="addCategoryForm" class="meta-subform">
                    <h4>New equipment category</h4>
                    <div class="form-stack">
                        <div class="form-group">
                            <label for="newCatName">Category name</label>
                            <input type="text" id="newCatName" class="form-control" placeholder="e.g. Networking & Routers" required>
                        </div>
                        <div class="form-group">
                            <label for="newCatDesc">Description</label>
                            <input type="text" id="newCatDesc" class="form-control" placeholder="Switches, routers, access points, patch panels">
                        </div>
                        <button type="submit" class="btn-teal">Add category</button>
                    </div>
                </form>

                <hr class="modal-divider">

                <form id="addLocationForm" class="meta-subform">
                    <h4>New lab location</h4>
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="newLocName">Lab name</label>
                            <input type="text" id="newLocName" class="form-control" placeholder="e.g. Software Engineering Lab" required>
                        </div>
                        <div class="form-group">
                            <label for="newRoomNum">Room number</label>
                            <input type="text" id="newRoomNum" class="form-control" placeholder="e.g. FK-L04" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-gold" style="margin-top:12px;width:100%;">Add lab location</button>
                </form>
            </div>
        </div>
    </div>

    <script src="js/equipment.js?v=2"></script>
</body>
</html>