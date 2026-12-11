<?php
/* MyFKLab - navbar.php */

$userName = $_SESSION['name'] ?? '';
$userRole = $_SESSION['role'] ?? '';
$first    = function_exists('mb_substr') ? mb_substr($userName, 0, 1) : substr($userName, 0, 1);
$initial  = $userName !== '' ? strtoupper($first) : '?';
?>
    <header class="topbar">
      <button type="button" class="menu-btn" id="menuBtn" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
      </button>
      <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
      <div class="user-chip">
        <div class="user-meta">
          <div class="user-name"><?= e($userName) ?></div>
          <div class="user-role"><?= e($userRole) ?></div>
        </div>
        <div class="avatar" aria-hidden="true"><?= e($initial) ?></div>
      </div>
    </header>