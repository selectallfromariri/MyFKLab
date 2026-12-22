<?php
// module3/config.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$DB_HOST = 'localhost';
$DB_USER = 'root';
$DB_PASS = '';
$DB_NAME = 'myfklab';

$conn = new mysqli($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME);
if ($conn->connect_error) {
    die('Database connection failed: ' . htmlspecialchars($conn->connect_error));
}
$conn->set_charset('utf8mb4');

// Fallback demo student session when testing Module 3 standalone in VS Code/XAMPP.
// Replace or remove once Module 1 sets $_SESSION['user_id'].
if (!isset($_SESSION['user_id'])) {
    $res = $conn->query("SELECT user_id, name FROM users ORDER BY user_id ASC LIMIT 1");
    if ($res && $row = $res->fetch_assoc()) {
        $_SESSION['user_id']   = (int)$row['user_id'];
        $_SESSION['user_name'] = $row['name'];
    } else {
        $_SESSION['user_id']   = 1;
        $_SESSION['user_name'] = 'Aina Rahman';
    }
    $_SESSION['user_role']   = 'Student';
    $_SESSION['matric_no']   = 'CB22115';
}

$CURRENT_USER_ID   = (int)$_SESSION['user_id'];
$CURRENT_USER_NAME = $_SESSION['user_name'] ?? 'Aina Rahman';
$CURRENT_USER_ROLE = $_SESSION['user_role'] ?? 'Student';
$CURRENT_MATRIC_NO = $_SESSION['matric_no'] ?? 'CB22115';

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