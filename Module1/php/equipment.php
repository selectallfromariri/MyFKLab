<?php
// Module1/php/equipment.php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once '../../shared/includes/db.php';

if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'status' => 'unauthenticated',
        'redirect' => 'login.html'
    ]);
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
        echo json_encode(['status' => 'error', 'message' => 'Database connection failed.']);
        exit;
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
        echo json_encode(['status' => 'unauthenticated', 'redirect' => 'login.html']);
        exit;
    }

    if ($currentUser['role_name'] === 'Student') {
        echo json_encode(['status' => 'forbidden', 'redirect' => 'student_dashboard.html']);
        exit;
    }

    seedDefaultEquipmentMeta($pdo);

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

        // 3. Update Equipment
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

        // 4. Delete Equipment
        if ($action === 'delete_equipment') {
            $eqId = (int)($input['equipment_id'] ?? 0);
            $pdo->prepare("DELETE FROM equipment WHERE equipment_id = ?")->execute([$eqId]);

            echo json_encode([
                'status'    => 'success',
                'message'   => 'Equipment record deleted.',
                'equipment' => fetchAllEquipment($pdo)
            ]);
            exit;
        }

        // 5. Quick Add Category
        if ($action === 'add_category') {
            $catName = trim($input['category_name'] ?? '');
            $desc    = trim($input['description'] ?? '');
            if ($catName === '') {
                echo json_encode(['status' => 'error', 'message' => 'Category name is required.']);
                exit;
            }
            $pdo->prepare("INSERT INTO equipment_category (category_name, description) VALUES (?, ?)")->execute([$catName, $desc]);
            $categories = $pdo->query("SELECT category_id, category_name, description FROM equipment_category ORDER BY category_name ASC")->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'status'     => 'success',
                'message'    => "Category '{$catName}' added.",
                'categories' => $categories
            ]);
            exit;
        }

        // 6. Quick Add Lab Location
        if ($action === 'add_location') {
            $locName = trim($input['location_name'] ?? '');
            $roomNum = trim($input['room_number'] ?? '');
            if ($locName === '' || $roomNum === '') {
                echo json_encode(['status' => 'error', 'message' => 'Lab name and room number are required.']);
                exit;
            }
            $pdo->prepare("INSERT INTO lab_location (location_name, room_number) VALUES (?, ?)")->execute([$locName, $roomNum]);
            $locations = $pdo->query("SELECT location_id, location_name, room_number FROM lab_location ORDER BY room_number ASC")->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'status'    => 'success',
                'message'   => "Lab location '{$locName} ({$roomNum})' added.",
                'locations' => $locations
            ]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Invalid request action.']);
        exit;
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]);
    exit;
}