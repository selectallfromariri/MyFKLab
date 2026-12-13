<?php
// module3/layout.php
function renderLayoutStart(string $pageTitle, string $activeNav, string $flashMessage = '', string $flashType = 'success'): void {
    global $CURRENT_USER_NAME, $CURRENT_USER_ROLE, $CURRENT_MATRIC_NO;
    $initials = getUserInitials($CURRENT_USER_NAME);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?= e($pageTitle) ?> — MyFKLab</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="style.css" />
</head>
<body>
<div class="app-shell">
  <!-- Left Sidebar -->
  <aside class="sidebar">
    <div class="sidebar-brand-top">
      <div class="brand-logo-box" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="#0c6466" stroke-width="2">
          <path d="M12 3v18M5 8l7-5 7 5M6 14h12M8 19h8"/>
        </svg>
      </div>
      <div>
        <div class="brand-title">MyFKLab</div>
        <div class="brand-subtitle">Faculty of Computing</div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section-label">Overview</div>
      <a class="nav-item" href="borrowing_summary.php">
        <span class="nav-ico">⊞</span><span>Dashboard</span>
      </a>

      <div class="nav-section-label">Account</div>
      <a class="nav-item" href="../module1/profile.php" onclick="return checkOptionalLink(event, 'User profile belongs to Module 1.')">
        <span class="nav-ico">👤</span><span>My profile</span>
      </a>

      <div class="nav-section-label">Lab booking</div>
      <a class="nav-item" href="../module2/book_lab.php" onclick="return checkOptionalLink(event, 'Lab booking belongs to Module 2.')">
        <span class="nav-ico">🏢</span><span>Book a lab</span>
      </a>
      <a class="nav-item" href="../module2/my_bookings.php" onclick="return checkOptionalLink(event, 'My bookings belongs to Module 2.')">
        <span class="nav-ico">📅</span><span>My bookings</span>
      </a>

      <div class="nav-section-label">Equipment loans</div>
      <a class="nav-item <?= $activeNav === 'borrow' ? 'active' : '' ?>" href="borrow_equipment.php">
        <span class="nav-ico">📦</span><span>Borrow equipment</span>
      </a>
      <a class="nav-item <?= $activeNav === 'my_borrowing' ? 'active' : '' ?>" href="my_borrowing.php">
        <span class="nav-ico">📋</span><span>My borrowing</span>
      </a>
      <a class="nav-item <?= $activeNav === 'summary' ? 'active' : '' ?>" href="borrowing_summary.php">
        <span class="nav-ico">📊</span><span>Borrowing summary</span>
      </a>

      <div class="nav-section-label">Penalties</div>
      <a class="nav-item" href="../module4/my_penalties.php" onclick="return checkOptionalLink(event, 'Penalties belong to Module 4.')">
        <span class="nav-ico">⚠️</span><span>My penalties</span>
      </a>
    </nav>

    <div class="sidebar-footer">
      <a class="logout-link" href="../module1/logout.php" onclick="return checkOptionalLink(event, 'Session logout is handled by Module 1.')">
        <span>⇥</span><span>Log out</span>
      </a>
    </div>
  </aside>

  <!-- Main Column -->
  <div class="main-wrapper">
    <header class="topbar">
      <div class="topbar-title"><?= e($pageTitle) ?></div>
      <div class="topbar-user">
        <div class="user-meta">
          <div class="user-name"><?= e($CURRENT_USER_NAME) ?></div>
          <div class="user-sub"><?= e($CURRENT_USER_ROLE) ?> · <?= e($CURRENT_MATRIC_NO) ?></div>
        </div>
        <div class="user-avatar"><?= e($initials) ?></div>
      </div>
    </header>

    <main class="content-area">
      <?php if ($flashMessage !== ''): ?>
        <div class="flash-banner flash-<?= e($flashType) ?>" role="alert">
          <span><?= e($flashMessage) ?></span>
          <button type="button" class="flash-close" onclick="this.parentElement.remove()">✕</button>
        </div>
      <?php endif; ?>
<?php
}

function renderLayoutEnd(): void {
?>
    </main>
  </div>
</div>
<script src="app.js"></script>
</body>
</html>
<?php
}