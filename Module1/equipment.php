<?php
// module1/equipment.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

$pageTitle = 'Lab Equipment & QR Tags';
$pageCrumb = 'Equipment';

// Dynamic active sidebar key based on query parameters
$activePage = 'equipment';
if (isset($_GET['action']) && $_GET['action'] === 'register') {
    $activePage = 'equipment_register';
} elseif (isset($_GET['tab']) && $_GET['tab'] === 'approvals') {
    $activePage = 'equipment_approvals';
}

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

// 1. Check Authentication & Role (block Students)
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

$roleName = $_SESSION['role_name'] ?? '';
$allowedRoles = ['Lab Technical Staff', 'Lab Administrator', 'System Administrator'];

if (!in_array($roleName, $allowedRoles, true)) {
    if ($isAjax) {
        if (ob_get_length()) ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'forbidden',
            'redirect' => '/MyFKLabCombine/module1/dashboard_student.php'
        ]);
    } else {
        requireRole($allowedRoles);
    }
    exit;
}

$userId   = (int)$_SESSION['user_id'];
$canApprove = ($roleName === 'Lab Administrator');
$canRegister = ($roleName === 'Lab Technical Staff' || $roleName === 'System Administrator');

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
                'status'      => 'success',
                'role_name'   => $roleName,
                'can_approve' => $canApprove,
                'equipment'   => fetchAllEquipment($pdo),
                'categories'  => $categories,
                'locations'   => $locations,
                'staff'       => $staff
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
                    'message'   => "Equipment '{$name}' registered (Pending Lab Administrator approval for QR tag generation).",
                    'equipment' => fetchAllEquipment($pdo)
                ]);
                exit;
            }

            // 2. Approve Equipment & Generate Unique QR Code Tag (Lab Administrator only)
            if ($action === 'approve_equipment') {
                if (!$canApprove) {
                    echo json_encode(['status' => 'error', 'message' => 'Only Lab Administrators can approve equipment registrations.']);
                    exit;
                }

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

            // 3. Reject Equipment Registration (Lab Administrator only)
            if ($action === 'reject_equipment') {
                if (!$canApprove) {
                    echo json_encode(['status' => 'error', 'message' => 'Only Lab Administrators can reject equipment registrations.']);
                    exit;
                }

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
                        <span class="portal-eyebrow">INVENTORY &amp; QR TAGGING</span>
                        <h1>Lab equipment registration</h1>
                        <p>
                            <?php if ($canApprove): ?>
                                Review pending equipment registrations and approve them to generate scannable QR code tags.
                            <?php else: ?>
                                Register laboratory assets for Lab Administrator approval and view scannable QR code tags.
                            <?php endif; ?>
                        </p>
                    </div>
                    <?php if ($canRegister): ?>
                        <div class="header-btn-group">
                            <button type="button" class="btn-secondary" id="openQuickMetaBtn">+ Category / Location</button>
                            <button type="button" class="btn-gold" id="openRegisterEqBtn">+ Register equipment</button>
                        </div>
                    <?php endif; ?>
                </div>

                <!-- Feedback Banner -->
                <div class="alert-banner" id="alertBanner" role="alert"></div>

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

        <!-- MODAL 1: REGISTER NEW EQUIPMENT -->
        <div class="modal-backdrop" id="registerEqModal" aria-hidden="true">
            <div class="modal-card modal-lg" role="dialog" aria-labelledby="registerEqTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="registerEqTitle">Register new lab equipment</h3>
                        <p class="modal-sub">Items start with Pending status until approved by a Lab Administrator to generate a QR tag.</p>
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

        <!-- MODAL 2: EDIT EQUIPMENT -->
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
                                    <option value="Unavailable">Unavailable</option>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <label for="editOwner">Custodian / owner (optional)</label>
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

        <!-- MODAL 3: QUICK ADD CATEGORY / LOCATION -->
        <div class="modal-backdrop" id="quickMetaModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="quickMetaTitle">
                <div class="modal-header">
                    <div>
                        <h3 id="quickMetaTitle">Add category or lab location</h3>
                        <p class="modal-sub">Quickly expand equipment categories or UMPSA FK lab rooms.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="quickMetaModal">&times;</button>
                </div>

                <form id="addCategoryForm" class="form-stack" style="margin-bottom: 18px;">
                    <div class="form-group">
                        <label for="newCatName">New category name</label>
                        <input type="text" id="newCatName" class="form-control" placeholder="e.g. Robotics Kits" required>
                    </div>
                    <div class="form-group">
                        <label for="newCatDesc">Description (optional)</label>
                        <input type="text" id="newCatDesc" class="form-control" placeholder="Short description">
                    </div>
                    <button type="submit" class="btn-teal">Add category</button>
                </form>

                <hr style="border:none; border-top:1px solid #e5e7eb; margin: 16px 0;">

                <form id="addLocationForm" class="form-stack">
                    <div class="form-grid-2">
                        <div class="form-group">
                            <label for="newRoomNum">Room number</label>
                            <input type="text" id="newRoomNum" class="form-control" placeholder="e.g. FK-L05" required>
                        </div>
                        <div class="form-group">
                            <label for="newLocName">Lab name</label>
                            <input type="text" id="newLocName" class="form-control" placeholder="e.g. AI Lab" required>
                        </div>
                    </div>
                    <button type="submit" class="btn-teal">Add location</button>
                </form>
            </div>
        </div>

        <!-- MODAL 4: VIEW / PRINT QR CODE TAG -->
        <div class="modal-backdrop" id="qrModal" aria-hidden="true">
            <div class="modal-card" role="dialog" aria-labelledby="qrModalTitle" style="text-align:center;">
                <div class="modal-header">
                    <div style="text-align:left;">
                        <h3 id="qrModalTitle">Equipment QR Code Tag</h3>
                        <p class="modal-sub" id="qrModalSub">Scan to view equipment details and availability.</p>
                    </div>
                    <button type="button" class="btn-icon-close" data-close-modal="qrModal">&times;</button>
                </div>

                <div id="qrCodeCanvas" style="display:flex; justify-content:center; padding:16px 0;"></div>
                <p id="qrCodeText" style="font-weight:700; color:#0b6e6e; margin-bottom:16px;"></p>

                <div class="modal-actions" style="justify-content:center;">
                    <button type="button" class="btn-secondary" data-close-modal="qrModal">Close</button>
                    <button type="button" class="btn-teal" onclick="window.print()">Print QR tag</button>
                </div>
            </div>
        </div>
    </div>

    <script src="../shared/js/layout.js"></script>
    <script src="js/equipment.js?v=3"></script>
</body>
</html>