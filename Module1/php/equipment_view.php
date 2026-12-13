<?php
// Module1/php/equipment_view.php
header('Content-Type: application/json; charset=utf-8');
require_once '../../shared/includes/db.php';

if (!isset($pdo) || !($pdo instanceof PDO)) {
    $host = defined('DB_HOST') ? DB_HOST : ($servername ?? ($host ?? 'localhost'));
    $db   = defined('DB_NAME') ? DB_NAME : ($dbname ?? ($database ?? 'myfklab'));
    $user = defined('DB_USER') ? DB_USER : ($username ?? ($user ?? 'root'));
    $pass = defined('DB_PASS') ? DB_PASS : ($password ?? ($pass ?? ''));

    $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
}

$code = trim($_GET['code'] ?? '');
if ($code === '') {
    echo json_encode(['status' => 'error', 'message' => 'No QR code provided.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT 
        e.equipment_id,
        e.equipment_name,
        e.model,
        e.serial_number,
        e.availability_status,
        e.registration_status,
        e.qr_code,
        e.approved_at,
        c.category_name,
        c.description AS category_description,
        l.location_name,
        l.room_number,
        owner.name AS owner_name,
        owner.email AS owner_email
    FROM equipment e
    INNER JOIN equipment_category c ON e.category_id = c.category_id
    INNER JOIN lab_location l ON e.location_id = l.location_id
    LEFT JOIN users owner ON e.owner_id = owner.user_id
    WHERE e.qr_code = ? AND e.registration_status = 'Approved'
    LIMIT 1
");
$stmt->execute([$code]);
$item = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$item) {
    echo json_encode(['status' => 'error', 'message' => 'Equipment QR tag not found or not yet approved.']);
    exit;
}

echo json_encode([
    'status' => 'success',
    'equipment' => $item
]);