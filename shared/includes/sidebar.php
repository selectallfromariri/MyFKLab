<?php
// shared/includes/sidebar.php
// Role-based sidebar for MyFKLab (Module1, ManageVenue, Module3, ManagePenalty)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_activeNavKey = $activePage ?? 'dashboard';
$_navRoleName  = $_SESSION['role_name'] ?? 'Student';

$_navIcons = [
    'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect>',
    'user'      => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle>',
    'calendar'  => '<rect x="3" y="4" width="18" height="18" rx="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line>',
    'box'       => '<path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line>',
    'alert'     => '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path><line x1="12" y1="9" x2="12" y2="13"></line><line x1="12" y1="17" x2="12.01" y2="17"></line>',
    'users'     => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path>',
    'doc'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><path d="M9 15l2 2 4-4"></path>',
    'plus'      => '<circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line>',
    'qr'        => '<rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect><path d="M14 14h3v3h-3zM18 18h3v3h-3zM18 14h3M14 18v3"></path>',
    'check'     => '<path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>',
    'list'      => '<line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line>',
    'chart'     => '<line x1="18" y1="20" x2="18" y2="10"></line><line x1="12" y1="20" x2="12" y2="4"></line><line x1="6" y1="20" x2="6" y2="14"></line>',
    'pin'       => '<path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle>',
    'monitor'   => '<rect x="2" y="3" width="20" height="14" rx="2"></rect><line x1="8" y1="21" x2="16" y2="21"></line><line x1="12" y1="17" x2="12" y2="21"></line>',
    'slash'     => '<circle cx="12" cy="12" r="10"></circle><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"></line>',
    'logout'    => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line>',
];

$_navByRole = [
    'Student' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLab/Module1/dashboard_student.php', 'icon' => 'dashboard'],
        ],
        'Account' => [
            ['key' => 'documents', 'label' => 'Verification documents', 'href' => '/MyFKLab/Module1/student_documents.php', 'icon' => 'doc'],
        ],
        'Lab & Bookings' => [
            ['key' => 'bookingnew', 'label' => 'Book a lab',  'href' => '/MyFKLab/ManageVenue/bookingnew.php', 'icon' => 'plus'],
            ['key' => 'bookingmy',  'label' => 'My bookings', 'href' => '/MyFKLab/ManageVenue/bookingmy.php', 'icon' => 'calendar'],
        ],
        'Equipment' => [
            ['key' => 'borrow_equipment',  'label' => 'Browse equipment',  'href' => '/MyFKLab/Module3/borrow_equipment.php', 'icon' => 'box'],
            ['key' => 'my_borrowing',      'label' => 'My borrowings',     'href' => '/MyFKLab/Module3/my_borrowing.php', 'icon' => 'list'],
            ['key' => 'borrowing_summary', 'label' => 'Borrowing summary', 'href' => '/MyFKLab/Module3/borrowing_summary.php', 'icon' => 'chart'],
        ],
        'Penalties' => [
            ['key' => 'penaltymy', 'label' => 'My penalties', 'href' => '/MyFKLab/ManagePenalty/penaltymy.php', 'icon' => 'alert'],
        ],
    ],

    'Lab Technical Staff' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLab/Module1/dashboard_lab_tech.php', 'icon' => 'dashboard'],
        ],
        'Verification' => [
            ['key' => 'verification', 'label' => 'Verification queue', 'href' => '/MyFKLab/Module1/document_verification.php', 'icon' => 'doc', 'badge_id' => 'sidebarPendingDocsBadge'],
        ],
        'Equipment' => [
            ['key' => 'equipment', 'label' => 'Equipment', 'href' => '/MyFKLab/Module1/equipment.php', 'icon' => 'box'],
        ],
        'Equipment loans' => [
            ['key' => 'borrowing_requests', 'label' => 'Borrowing requests',     'href' => '/MyFKLab/Module3/staff_requests.php', 'icon' => 'list'],
            ['key' => 'scan_qr',            'label' => 'Scan QR',                'href' => '/MyFKLab/Module3/staff_returns.php#qrLookup', 'icon' => 'qr'],
            ['key' => 'returns_inspection', 'label' => 'Returns and inspection', 'href' => '/MyFKLab/Module3/staff_returns.php', 'icon' => 'check'],
            ['key' => 'borrowing_list',     'label' => 'Borrowing list',         'href' => '/MyFKLab/Module3/staff_requests.php?view=all', 'icon' => 'box'],
        ],
        'Penalties' => [
            ['key' => 'penaltydboard', 'label' => 'Penalty dashboard', 'href' => '/MyFKLab/ManagePenalty/penaltydboard.php', 'icon' => 'chart'],
            ['key' => 'penaltylist',   'label' => 'Penalty list',      'href' => '/MyFKLab/ManagePenalty/penaltylist.php', 'icon' => 'list'],
            ['key' => 'penaltyissue',  'label' => 'Issue penalty',     'href' => '/MyFKLab/ManagePenalty/penaltyissue.php', 'icon' => 'plus'],
        ],
    ],

    'Lab Administrator' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLab/Module1/dashboard_lab_admin.php', 'icon' => 'dashboard'],
        ],
        'Equipment' => [
            ['key' => 'equipment',           'label' => 'Equipment list',      'href' => '/MyFKLab/Module1/equipment.php', 'icon' => 'box'],
            ['key' => 'equipment_approvals', 'label' => 'Equipment approvals', 'href' => '/MyFKLab/Module1/equipment_approvals.php', 'icon' => 'check', 'badge_id' => 'sidebarPendingEquipBadge'],
        ],
        'Lab booking' => [
            ['key' => 'venuelist',       'label' => 'Lab venues',   'href' => '/MyFKLab/ManageVenue/venuelist.php', 'icon' => 'pin'],
            ['key' => 'workstationlist', 'label' => 'Workstations', 'href' => '/MyFKLab/ManageVenue/workstationlist.php', 'icon' => 'monitor'],
            ['key' => 'closurelist',     'label' => 'Closures',     'href' => '/MyFKLab/ManageVenue/closurelist.php', 'icon' => 'slash'],
            ['key' => 'bookinglist',     'label' => 'All bookings', 'href' => '/MyFKLab/ManageVenue/bookinglist.php', 'icon' => 'calendar', 'badge_id' => 'sidebarPendingBookingsBadge'],
        ],
        'Penalties' => [
            ['key' => 'penaltydboard', 'label' => 'Penalty dashboard', 'href' => '/MyFKLab/ManagePenalty/penaltydboard.php', 'icon' => 'chart'],
            ['key' => 'penaltylist',   'label' => 'Penalty list',      'href' => '/MyFKLab/ManagePenalty/penaltylist.php', 'icon' => 'list'],
            ['key' => 'penaltyissue',  'label' => 'Issue penalty',     'href' => '/MyFKLab/ManagePenalty/penaltyissue.php', 'icon' => 'plus'],
        ],
    ],

    'System Administrator' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLab/Module1/dashboard_sys_admin.php', 'icon' => 'dashboard'],
        ],
        'Account' => [
            ['key' => 'users', 'label' => 'Users', 'href' => '/MyFKLab/Module1/user_management.php', 'icon' => 'users', 'badge_id' => 'sidebarPendingBadge'],
        ],
        'Equipment' => [
            ['key' => 'equipment', 'label' => 'Equipment list', 'href' => '/MyFKLab/Module1/equipment.php', 'icon' => 'box'],
        ],
        'Penalties' => [
            ['key' => 'penaltydboard', 'label' => 'Penalty dashboard', 'href' => '/MyFKLab/ManagePenalty/penaltydboard.php', 'icon' => 'chart'],
            ['key' => 'penaltylist',   'label' => 'Penalty list',      'href' => '/MyFKLab/ManagePenalty/penaltylist.php', 'icon' => 'list'],
            ['key' => 'penaltyissue',  'label' => 'Issue penalty',     'href' => '/MyFKLab/ManagePenalty/penaltyissue.php', 'icon' => 'plus'],
        ],
    ],
];

$_menuGroups = $_navByRole[$_navRoleName] ?? $_navByRole['Student'];
?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <img src="/MyFKLab/shared/assets/umpsa-logo.png" alt="UMPSA Logo" class="brand-logo-img">
        <div>
            <span class="brand-title">MyFKLab</span>
            <span class="brand-sub">Faculty of Computing</span>
        </div>
    </div>
    <div class="brand-gold-bar"></div>

    <nav class="sidebar-nav" id="sidebarNav">
        <?php foreach ($_menuGroups as $_groupLabel => $_navItems): ?>
            <div class="nav-group-label"><?= htmlspecialchars($_groupLabel) ?></div>
            <?php foreach ($_navItems as $_navItem): ?>
                <a href="<?= htmlspecialchars($_navItem['href']) ?>"
                   class="nav-item <?= $_activeNavKey === $_navItem['key'] ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <?= $_navIcons[$_navItem['icon']] ?? $_navIcons['dashboard'] ?>
                    </svg>
                    <span><?= htmlspecialchars($_navItem['label']) ?></span>
                    <?php if (!empty($_navItem['badge_id'])): ?>
                        <span class="nav-badge" id="<?= htmlspecialchars($_navItem['badge_id']) ?>" style="display:none;">0</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="/MyFKLab/Module1/logout.php" class="nav-item logout-link" onclick="return confirm('Are you sure you want to log out?');">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <?= $_navIcons['logout'] ?>
            </svg>
            <span>Log out</span>
        </a>
    </div>
</aside>
