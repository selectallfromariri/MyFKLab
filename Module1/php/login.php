<?php
// Module1/php/login.php
session_start();
header('Content-Type: application/json');
require_once '../../shared/includes/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (isset($_SESSION['user_id'])) {
        $redirectPage = (($_SESSION['role_name'] ?? '') === 'Student') ? 'student_dashboard.html' : 'dashboard.html';
        echo json_encode(['status' => 'authenticated', 'redirect' => $redirectPage]);
        exit();
    }

    echo json_encode(['status' => 'unauthenticated']);
    exit();
}

// 2. Handle POST request: Authenticate user login by email, password & selected tab group
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email      = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';
    $role_group = trim($_POST['role_group'] ?? 'general');

    if (empty($email) || empty($password)) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Please enter your university email and password.'
        ]);
        exit();
    }

    try {
        if ($role_group === 'admin') {
            $roleFilter = "r.role_name IN ('System Administrator', 'Lab Administrator')";
        } else {
            $roleFilter = "r.role_name IN ('Student', 'Lab Technical Staff')";
        }

        $sql = "SELECT u.user_id, u.role_id, u.name, u.email, u.password, u.status, r.role_name 
                FROM users u
                INNER JOIN role r ON u.role_id = r.role_id
                WHERE u.email = :email AND $roleFilter
                LIMIT 1";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([':email' => $email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            if ($user['status'] === 'Pending') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Your account is still pending verification by the System Administrator.'
                ]);
            } elseif ($user['status'] === 'Rejected') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'Your account registration was rejected. Please contact the FK Lab Admin.'
                ]);
            } elseif ($user['status'] === 'Approved') {
                session_regenerate_id(true);

                $_SESSION['user_id']   = $user['user_id'];
                $_SESSION['name']      = $user['name'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['role_id']   = $user['role_id'];
                $_SESSION['role_name'] = $user['role_name'];

                $redirectPage = ($user['role_name'] === 'Student') ? 'student_dashboard.html' : 'dashboard.html';

                echo json_encode([
                    'status'   => 'success',
                    'redirect' => $redirectPage
                ]);
            }
        } else {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Invalid email, password, or selected role.'
            ]);
        }
    } catch (PDOException $e) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Database error occurred. Please try again.'
        ]);
    }
    exit();
}
?>