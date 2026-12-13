<?php
// Module1/php/forgot_password.php
header('Content-Type: application/json');
require_once '../../shared/includes/db.php';

// Handle POST: Account verification or password update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Step 1: Verify Email + Role Group exists in users table
    if ($action === 'verify') {
        $email      = trim($_POST['email'] ?? '');
        $role_group = trim($_POST['role_group'] ?? 'general');

        if (empty($email)) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Please enter your registered university email.'
            ]);
            exit();
        }

        try {
            if ($role_group === 'admin') {
                $roleFilter = "r.role_name IN ('System Administrator', 'Lab Administrator')";
            } else {
                $roleFilter = "r.role_name IN ('Student', 'Lab Technical Staff')";
            }

            $sql = "SELECT u.user_id, u.name, u.status 
                    FROM users u
                    INNER JOIN role r ON u.role_id = r.role_id
                    WHERE u.email = :email AND $roleFilter
                    LIMIT 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if (!$user) {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'No account found matching that email and role.'
                ]);
            } elseif ($user['status'] === 'Rejected') {
                echo json_encode([
                    'status'  => 'error',
                    'message' => 'This account was rejected and cannot reset its password.'
                ]);
            } else {
                echo json_encode([
                    'status'  => 'success',
                    'user_id' => $user['user_id'],
                    'name'    => $user['name']
                ]);
            }
        } catch (PDOException $e) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Database error while verifying account.'
            ]);
        }
        exit();
    }

    // Step 2: Update password in users table
    if ($action === 'reset') {
        $user_id          = trim($_POST['user_id'] ?? '');
        $new_password     = $_POST['new_password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';

        if (empty($user_id) || empty($new_password) || empty($confirm_password)) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Please fill in both password fields.'
            ]);
            exit();
        }

        if (strlen($new_password) < 6) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Password must be at least 6 characters long.'
            ]);
            exit();
        }

        if ($new_password !== $confirm_password) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Passwords do not match. Please try again.'
            ]);
            exit();
        }

        try {
            $hashedPassword = password_hash($new_password, PASSWORD_DEFAULT);

            $stmt = $pdo->prepare("UPDATE users SET password = :password WHERE user_id = :user_id");
            $stmt->execute([
                ':password' => $hashedPassword,
                ':user_id'  => $user_id
            ]);

            echo json_encode([
                'status'   => 'success',
                'message'  => 'Password updated successfully! Redirecting to login...',
                'redirect' => 'login.html'
            ]);
        } catch (PDOException $e) {
            echo json_encode([
                'status'  => 'error',
                'message' => 'Failed to update password. Please try again.'
            ]);
        }
        exit();
    }
}
?>