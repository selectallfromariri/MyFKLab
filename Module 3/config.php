<?php
// Module 3/config.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Kuala_Lumpur');

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'myfklab';

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($conn->connect_error) {
    die('Database connection failed: ' . htmlspecialchars($conn->connect_error));
}
$conn->set_charset('utf8mb4');

// Role switcher for presentation
if (isset($_GET['switch_role'])) {
    if ($_GET['switch_role'] === 'staff') {
        $_SESSION['user_role'] = 'Lab Technical Staff';
        $_SESSION['user_name'] = 'Hafiz Salleh';
        $_SESSION['matric_no'] = 'STF-014';
    } else {
        $res = $conn->query("SELECT user_id, name FROM users ORDER BY user_id ASC LIMIT 1");
        if ($res && $row = $res->fetch_assoc()) {
            $_SESSION['user_id']   = (int)$row['user_id'];
            $_SESSION['user_name'] = $row['name'];
        } else {
            $_SESSION['user_id']   = 1;
            $_SESSION['user_name'] = 'Aina Rahman';
        }
        $_SESSION['user_role'] = 'Student';
        $_SESSION['matric_no'] = 'CB22115';
    }
}

if (!isset($_SESSION['user_id'])) {
    $res = $conn->query("SELECT user_id, name FROM users ORDER BY user_id ASC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $_SESSION['user_id']   = (int)$row['user_id'];
        $_SESSION['user_name'] = $row['name'];
    } else {
        $_SESSION['user_id']   = 1;
        $_SESSION['user_name'] = 'Aina Rahman';
    }
    $_SESSION['user_role'] = 'Student';
    $_SESSION['matric_no'] = 'CB22115';
}

$CURRENT_USER_ID   = (int)$_SESSION['user_id'];
$CURRENT_USER_NAME = $_SESSION['user_name'] ?? 'Aina Rahman';
$CURRENT_USER_ROLE = $_SESSION['user_role'] ?? 'Student';
$CURRENT_MATRIC_NO = $_SESSION['matric_no'] ?? 'CB22115';
$IS_TECH_STAFF     = ($CURRENT_USER_ROLE === 'Lab Technical Staff');

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function generateBorrowQr(int $equipmentId, int $userId): string {
    return 'BRW-' . $equipmentId . '-' . $userId . '-' . strtoupper(bin2hex(random_bytes(3)));
}

function getUserInitials(string $name): string {
    $parts = preg_split('/\s+/', trim($name));
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        if ($p !== '') {
            $initials .= strtoupper(mb_substr($p, 0, 1));
        }
    }
    return $initials ?: 'AR';
}

function parseLocalDatetimeToSql(string $input): ?string {
    $input = trim($input);
    if ($input === '') {
        return null;
    }
    $normalized = str_replace('T', ' ', $input);
    if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $normalized)) {
        $normalized .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $normalized);
    if (!$dt || $dt->format('Y-m-d H:i:s') !== $normalized) {
        return null;
    }
    return $normalized;
}

function tableExists(mysqli $conn, string $tableName): bool {
    $stmt = $conn->prepare(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('s', $tableName);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}

function columnExists(mysqli $conn, string $tableName, string $columnName): bool {
    $stmt = $conn->prepare(
        "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ? LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('ss', $tableName, $columnName);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}