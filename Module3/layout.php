<?php
// Module 3/layout.php
function renderLayoutStart(string $pageTitle, string $activeNav, string $flashMessage = '', string $flashType = 'success'): void {
    global $CURRENT_USER_NAME, $CURRENT_USER_ROLE, $CURRENT_MATRIC_NO, $IS_TECH_STAFF;
    $initials = getUserInitials($CURRENT_USER_NAME);
    $logoPath = file_exists(__DIR__ . '/../shared/assets/umpsa-logo.png')
        ? '../shared/assets/umpsa-logo.png'
        : '';

    $selfPage = basename($_SERVER['PHP_SELF'] ?? 'borrow_equipment.php');
    $sep = str_contains($selfPage, '?') ? '&' : '?';
    $switchTarget = $IS_TECH_STAFF ? 'student' : 'staff';
    $switchLabel  = $IS_TECH_STAFF ? 'Switch to Student' : 'Switch to Tech Staff';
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
        <?php if ($logoPath !== ''): ?>
          <img src="<?= e($logoPath) ?>" alt="UMPSA logo" style="width:26px; height:26px; object-fit:contain;" />
        <?php else: ?>
          <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="#0c6466" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M12 3v18M5 8l7-5 7 5M6 14h12M8 19h8"/>
          </svg>
        <?php endif; ?>
      </div>
      <div>
        <div class="brand-title">MyFKLab</div>
        <div class="brand-subtitle">Faculty of Computing</div>
      </div>
    </div>

    <?php if ($IS_TECH_STAFF): ?>
      <!-- Lab Technical Staff Sidebar -->
      <nav class="sidebar-nav">
        <div class="nav-section-label">Overview</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Staff Dashboard belongs to technician overview.')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
            <rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>
          </svg>
          <span>Dashboard</span>
        </a>

        <div class="nav-section-label">Account</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('User profile belongs to Module 1 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/>
          </svg>
          <span>My profile</span>
        </a>

        <div class="nav-section-label">Equipment</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Equipment list belongs to equipment catalog management.')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M16.5 9.4 7.55 4.21"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
          </svg>
          <span>Equipment list</span>
        </a>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Register equipment belongs to equipment catalog management.')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>
          </svg>
          <span>Register equipment</span>
        </a>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Equipment approvals belong to equipment catalog management.')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 12l2 2 4-4"/><rect x="3" y="4" width="18" height="16" rx="2"/>
          </svg>
          <span>Equipment approvals</span>
        </a>

        <div class="nav-section-label">Equipment loans</div>
        <a class="nav-item <?= $activeNav === 'staff_requests' ? 'active' : '' ?>" href="staff_requests.php">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
            <rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 12h6M9 16h6"/>
          </svg>
          <span>Borrowing requests</span>
        </a>
        <a class="nav-item <?= $activeNav === 'scan_qr' ? 'active' : '' ?>" href="staff_returns.php?focus_qr=1">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><path d="M14 14h3v3h-3zM17 17h4v4h-4z"/>
          </svg>
          <span>Scan QR</span>
        </a>
        <a class="nav-item <?= $activeNav === 'staff_returns' ? 'active' : '' ?>" href="staff_returns.php">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>
          </svg>
          <span>Returns and inspection</span>
        </a>
        <a class="nav-item <?= $activeNav === 'staff_list' ? 'active' : '' ?>" href="staff_requests.php?view=all">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>
          </svg>
          <span>Borrowing list</span>
        </a>

        <div class="nav-section-label">Penalties</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Penalty list belongs to Module 4 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
            <path d="M12 9v4M12 17h.01"/>
          </svg>
          <span>Penalty list</span>
        </a>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Issue penalty belongs to Module 4 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <circle cx="12" cy="12" r="9"/><path d="M12 8v8M8 12h8"/>
          </svg>
          <span>Issue penalty</span>
        </a>
      </nav>
    <?php else: ?>
      <!-- Student Sidebar -->
      <nav class="sidebar-nav">
        <div class="nav-section-label">Overview</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Main Dashboard belongs to Module 1 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>
            <rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>
          </svg>
          <span>Dashboard</span>
        </a>

        <div class="nav-section-label">Account</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('User profile belongs to Module 1 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M20 21a8 8 0 0 0-16 0"/><circle cx="12" cy="7" r="4"/>
          </svg>
          <span>My profile</span>
        </a>

        <div class="nav-section-label">Lab booking</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Lab booking belongs to Module 2 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 21h18"/><path d="M5 21V7l8-4v18"/><path d="M19 21V11l-6-4"/>
          </svg>
          <span>Book a lab</span>
        </a>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('My bookings belongs to Module 2 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
          </svg>
          <span>My bookings</span>
        </a>

        <div class="nav-section-label">Equipment loans</div>
        <a class="nav-item <?= $activeNav === 'borrow' ? 'active' : '' ?>" href="borrow_equipment.php">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M16.5 9.4 7.55 4.21"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
            <path d="M3.27 6.96 12 12.01l8.73-5.05M12 22.08V12"/>
          </svg>
          <span>Browse equipment</span>
        </a>
        <a class="nav-item <?= $activeNav === 'my_borrowing' ? 'active' : '' ?>" href="my_borrowing.php">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/>
            <rect x="8" y="2" width="8" height="4" rx="1"/><path d="M9 12h6M9 16h6"/>
          </svg>
          <span>My borrowings</span>
        </a>
        <a class="nav-item <?= $activeNav === 'summary' ? 'active' : '' ?>" href="borrowing_summary.php">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/>
          </svg>
          <span>Borrowing summary</span>
        </a>

        <div class="nav-section-label">Penalties</div>
        <a class="nav-item" href="#" onclick="return showStandaloneNote('Penalties belong to Module 4 (presented separately).')">
          <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/>
            <path d="M12 9v4M12 17h.01"/>
          </svg>
          <span>My penalties</span>
        </a>
      </nav>
    <?php endif; ?>

    <div class="sidebar-footer">
      <a class="logout-link" href="#" onclick="return showStandaloneNote('Standalone Module 3 demo mode active.')">
        <svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>
        </svg>
        <span>Log out</span>
      </a>
    </div>
  </aside>

  <!-- Main Column -->
  <div class="main-wrapper">
    <header class="topbar">
      <div class="topbar-title"><?= e($pageTitle) ?></div>
      <div class="topbar-user">
        <a href="<?= e($selfPage . $sep . 'switch_role=' . $switchTarget) ?>" class="btn-outline-sm" style="text-decoration:none;">
          <?= e($switchLabel) ?>
        </a>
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