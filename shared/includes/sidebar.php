<?php
/* MyFKLab - sidebar.php */

$role = $_SESSION['role'] ?? '';

$STUDENT = 'Student';
$TECH    = 'Lab Technical Staff';
$LABADM  = 'Lab Administrator';
$SYSADM  = 'System Administrator';

$pendingBadge = isset($pendingBadgeCount) ? (int)$pendingBadgeCount : 0;

$icons = [
    'grid'     => '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/>',
    'user'     => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
    'users'    => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
    'lab'      => '<path d="M3 21h18M5 21V7l7-4 7 4v14M9 9h1M14 9h1M9 13h1M14 13h1M10 21v-4h4v4"/>',
    'monitor'  => '<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>',
    'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'list'     => '<path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/>',
    'closed'   => '<circle cx="12" cy="12" r="10"/><path d="M15 9l-6 6M9 9l6 6"/>',
    'box'      => '<path d="M21 8l-9-5-9 5v8l9 5 9-5zM3 8l9 5 9-5M12 13v8"/>',
    'alert'    => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/>',
    'plus'     => '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
    'chart'    => '<path d="M18 20V10M12 20V4M6 20v-6"/>',
    'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
];

$menu = [
    'Overview' => [
        ['label' => 'Dashboard', 'href' => '../ManageVenue/bookingdboard.php', 'icon' => 'grid', 'roles' => [$LABADM]],
    ],
    'Account' => [
        ['label' => 'My profile', 'href' => '../ManageLogin/profile.php',       'icon' => 'user',  'roles' => [$STUDENT]],
        ['label' => 'Users',      'href' => '../ManageLogin/userlist.php',      'icon' => 'users', 'roles' => [$LABADM, $SYSADM]],
        ['label' => 'Equipment',  'href' => '../ManageLogin/equipmentlist.php', 'icon' => 'box',   'roles' => [$LABADM, $TECH, $SYSADM]],
    ],
    'Lab booking' => [
        ['label' => 'Book a lab',   'href' => '../ManageVenue/bookingnew.php',      'icon' => 'calendar', 'roles' => [$STUDENT, $TECH, $SYSADM]],
        ['label' => 'My bookings',  'href' => '../ManageVenue/bookingmy.php',       'icon' => 'list',     'roles' => [$STUDENT, $TECH, $SYSADM]],
        ['label' => 'Lab venues',   'href' => '../ManageVenue/venuelist.php',       'icon' => 'lab',      'roles' => [$LABADM], 'also' => ['venueform.php']],
        ['label' => 'Workstations', 'href' => '../ManageVenue/workstationlist.php', 'icon' => 'monitor',  'roles' => [$LABADM], 'also' => ['workstationform.php']],
        ['label' => 'Closures',     'href' => '../ManageVenue/closurelist.php',     'icon' => 'calendar', 'roles' => [$LABADM], 'also' => ['closureform.php']],
        ['label' => 'All bookings', 'href' => '../ManageVenue/bookinglist.php',     'icon' => 'list',     'roles' => [$LABADM, $SYSADM], 'badge' => $pendingBadge > 0 ? $pendingBadge : null],
    ],
    'Equipment loans' => [
        ['label' => 'Borrow equipment', 'href' => '../ManageBorrowing/borrowingnew.php',  'icon' => 'box',  'roles' => [$STUDENT]],
        ['label' => 'My borrowing',     'href' => '../ManageBorrowing/borrowingmy.php',   'icon' => 'list', 'roles' => [$STUDENT]],
        ['label' => 'Borrowing list',   'href' => '../ManageBorrowing/borrowinglist.php', 'icon' => 'list', 'roles' => [$LABADM, $TECH, $SYSADM]],
    ],
    'Penalties' => [
        ['label' => 'My penalties',  'href' => '../ManagePenalty/penaltymy.php',    'icon' => 'alert', 'roles' => [$STUDENT]],
        ['label' => 'Penalty list',  'href' => '../ManagePenalty/penaltylist.php',  'icon' => 'alert', 'roles' => [$TECH, $LABADM, $SYSADM], 'also' => ['penaltydetails.php']],
        ['label' => 'Issue penalty', 'href' => '../ManagePenalty/penaltyissue.php', 'icon' => 'plus',  'roles' => [$LABADM, $TECH, $SYSADM]],
    ],
];

$currentFolder = basename(dirname($_SERVER['SCRIPT_NAME']));
$currentFile   = basename($_SERVER['SCRIPT_NAME']);

$isActive = function (array $item) use ($currentFolder, $currentFile): bool {
    $folder = basename(dirname($item['href']));
    if ($folder !== $currentFolder) {
        return false;
    }
    $files = array_merge([basename($item['href'])], $item['also'] ?? []);
    return in_array($currentFile, $files, true);
};
?>
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
  <a class="sidebar-brand" href="../index.php">
    <img src="../shared/assets/ump-logo.png" alt="UMPSA logo">
    <span>
      <span class="brand-name">MyFKLab</span><br>
      <span class="brand-sub">Faculty of Computing</span>
    </span>
  </a>

  <nav class="sidebar-nav">
    <?php foreach ($menu as $groupTitle => $items): ?>
      <?php
      $visible = array_filter($items, fn($i) => $i['roles'] === [] || in_array($role, $i['roles'], true));
      if (!$visible) {
          continue;
      }
      ?>
      <div class="nav-group">
        <p class="nav-group-title"><?= e($groupTitle) ?></p>
        <?php foreach ($visible as $item): ?>
          <?php $active = $isActive($item); ?>
          <a class="nav-link<?= $active ? ' active' : '' ?>" href="<?= e($item['href']) ?>"<?= $active ? ' aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons[$item['icon']] ?></svg>
            <span><?= e($item['label']) ?></span>
            <?php if (!empty($item['badge'])): ?>
              <span class="nav-badge"><?= (int)$item['badge'] ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-footer">
    <a class="sidebar-logout" href="../ManageLogin/logout.php">
      <svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons['logout'] ?></svg>
      <span>Log out</span>
    </a>
  </div>
</aside>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>