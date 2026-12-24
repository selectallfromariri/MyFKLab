<?php
// shared/includes/header.php
// Unified MyFKLab Topbar Header (and optional full shell wrapper for ManageVenue pages)

$scriptFileNorm = str_replace('\\', '/', $_SERVER['SCRIPT_FILENAME'] ?? '');
$isManageVenueShell = !defined('MYFKLAB_SHELL_OPENED') && (strpos($scriptFileNorm, '/ManageVenue/') !== false);

if ($isManageVenueShell) {
    define('MYFKLAB_SHELL_OPENED', true);
    $scriptBase = basename($scriptFileNorm, '.php');
    if (!isset($activePage)) {
        $activePage = $scriptBase;
    }
    $pageCrumb = $pageTitle ?? ($pageCrumb ?? 'Lab Venue & Booking');
    $needsChartJs = ($scriptBase === 'bookingdboard');
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageCrumb) ?> | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="/MyFKLab/shared/css/global.css?v=5">
    <link rel="stylesheet" href="/MyFKLab/shared/css/layout.css?v=5">
    <?php if ($needsChartJs): ?>
        <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <?php endif; ?>
</head>
<body>
<div class="app-layout">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="main-wrapper">
<?php
}

$pageCrumb = $pageCrumb ?? ($pageTitle ?? 'Dashboard');
$userName  = $_SESSION['name'] ?? ($admin['name'] ?? 'User');
$userRole  = $_SESSION['role_name'] ?? ($admin['role_name'] ?? 'Account');

$cleaned = trim(preg_replace('/\(.*?\)/', '', $userName));
$parts   = preg_split('/\s+/', $cleaned);
if (!$parts || $parts[0] === '') {
    $initials = 'FK';
} elseif (count($parts) === 1) {
    $initials = strtoupper(substr($parts[0], 0, 2));
} else {
    $initials = strtoupper(substr($parts[0], 0, 1) . substr(end($parts), 0, 1));
}
?>
<header class="topbar">
    <span class="topbar-crumb"><?= htmlspecialchars($pageCrumb) ?></span>

    <div class="user-menu-wrapper" id="userMenuWrapper">
        <div class="user-profile-box">
            <div class="user-text">
                <span class="user-name" id="topUserName"><?= htmlspecialchars($userName) ?></span>
                <span class="user-role-sub" id="topUserRole"><?= htmlspecialchars($userRole) ?></span>
            </div>
            <button type="button" class="user-avatar-btn" id="userAvatar" aria-haspopup="true" aria-expanded="false" title="Account menu"><?= htmlspecialchars($initials) ?></button>
        </div>

        <div class="user-dropdown" id="userDropdown" role="menu">
            <a href="/MyFKLab/Module1/profile.php" class="dropdown-item" role="menuitem">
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
<?php if ($isManageVenueShell): ?>
        <main class="content-area content">
<?php endif; ?>
