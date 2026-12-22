<?php
// module1/logout.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Unset all session variables
$_SESSION = [];

// Delete the session cookie in the browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

// Destroy the server-side session
session_destroy();

// Support both AJAX (fetch) requests and direct browser navigation
// Support both AJAX (fetch) requests and direct browser navigation
if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'   => 'success',
        'redirect' => '/MyFKLabCombine/module1/login.php'
    ]);
    exit();
}

header('Location: /MyFKLabCombine/module1/login.php');
exit();