<?php
// shared/includes/sidebar.php
// Role-based sidebar for MyFKLab (module1, module2, module3, module4)

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$activePage = $activePage ?? 'dashboard';
$roleName   = $_SESSION['role_name'] ?? 'Student';

// Shared SVG icons
$icons = [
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

// Navigation menus per role (preserving your actual module filenames)
$navByRole = [
    'Student' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLabCombine/module1/dashboard_student.php', 'icon' => 'dashboard'],
        ],
        'Account' => [
            ['key' => 'documents', 'label' => 'Verification documents', 'href' => '/MyFKLabCombine/module1/student_documents.php', 'icon' => 'doc'],
        ],
        'Lab & Bookings' => [
            ['key' => 'bookingnew', 'label' => 'Book a lab',  'href' => '/MyFKLabCombine/module2/bookingnew.php', 'icon' => 'plus'],
            ['key' => 'bookingmy',  'label' => 'My Bookings', 'href' => '/MyFKLabCombine/module2/bookingmy.php', 'icon' => 'calendar'],
        ],
        'Equipment' => [
            ['key' => 'borrow_equipment', 'label' => 'Browse equipment', 'href' => '/MyFKLabCombine/module3/borrow_equipment.php', 'icon' => 'box'],
            ['key' => 'my_borrowing',     'label' => 'My Borrowings',    'href' => '/MyFKLabCombine/module3/my_borrowing.php', 'icon' => 'list'],
        ],
        'Penalties' => [
            ['key' => 'penaltymy', 'label' => 'My Penalties',           'href' => '/MyFKLabCombine/module4/penaltymy.php', 'icon' => 'alert'],
        ]
    ],

    'Lab Technical Staff' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLabCombine/module1/dashboard_lab_tech.php', 'icon' => 'dashboard'],
        ],
        'Verification' => [
            ['key' => 'verification', 'label' => 'Verification queue', 'href' => '/MyFKLabCombine/module1/document_verification.php', 'icon' => 'doc', 'badge_id' => 'sidebarPendingDocsBadge'],
        ],
        'Equipment' => [
            ['key' => 'equipment',          'label' => 'Equipment',     'href' => '/MyFKLabCombine/module1/equipment.php', 'icon' => 'box'],
        ],
        'Equipment loans' => [
            ['key' => 'borrowing_requests', 'label' => 'Borrowing requests',     'href' => '/MyFKLabCombine/module3/borrowing_summary.php', 'icon' => 'list'],
            ['key' => 'scan_qr',            'label' => 'Scan QR',                'href' => '/MyFKLabCombine/module3/scan_qr.php', 'icon' => 'qr'],
            ['key' => 'returns_inspection', 'label' => 'Returns and inspection', 'href' => '/MyFKLabCombine/module3/returns.php', 'icon' => 'check'],
            ['key' => 'borrowing_list',     'label' => 'Borrowing list',         'href' => '/MyFKLabCombine/module3/borrowing_list.php', 'icon' => 'box'],
        ],
        'Penalties' => [
            ['key' => 'penaltylist',  'label' => 'Penalty list',  'href' => '/MyFKLabCombine/module4/penaltylist.php', 'icon' => 'list'],
            ['key' => 'penaltyissue', 'label' => 'Issue penalty', 'href' => '/MyFKLabCombine/module4/penaltyissue.php', 'icon' => 'alert'],
        ],
    ],

    'Lab Administrator' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLabCombine/module1/dashboard_lab_admin.php', 'icon' => 'dashboard'],
        ],
        'Equipment' => [
            ['key' => 'equipment',           'label' => 'Equipment list',      'href' => '/MyFKLabCombine/module1/equipment.php', 'icon' => 'box'],
            ['key' => 'equipment_approvals', 'label' => 'Equipment approvals', 'href' => '/MyFKLabCombine/module1/equipment_approvals.php', 'icon' => 'check', 'badge_id' => 'sidebarPendingEquipBadge'],
        ],
        'Lab booking' => [
            ['key' => 'venuelist',       'label' => 'Lab venues',   'href' => '/MyFKLabCombine/module2/venuelist.php', 'icon' => 'pin'],
            ['key' => 'workstationlist', 'label' => 'Workstations', 'href' => '/MyFKLabCombine/module2/workstationlist.php', 'icon' => 'monitor'],
            ['key' => 'closurelist',     'label' => 'Closures',     'href' => '/MyFKLabCombine/module2/closurelist.php', 'icon' => 'slash'],
            ['key' => 'bookinglist',     'label' => 'All bookings', 'href' => '/MyFKLabCombine/module2/bookinglist.php', 'icon' => 'calendar', 'badge_id' => 'sidebarPendingBookingsBadge'],
        ],
        'Reports' => [
            ['key' => 'penaltydboard', 'label' => 'Penalty statistics', 'href' => '/MyFKLabCombine/module4/penaltydboard.php', 'icon' => 'chart'],
        ],
    ],

    'System Administrator' => [
        'Overview' => [
            ['key' => 'dashboard', 'label' => 'Dashboard', 'href' => '/MyFKLabCombine/module1/dashboard_sys_admin.php', 'icon' => 'dashboard'],
        ],
        'Account' => [
            ['key' => 'users',   'label' => 'Users',      'href' => '/MyFKLabCombine/module1/user_management.php', 'icon' => 'users', 'badge_id' => 'sidebarPendingBadge'],
        ],
        'Equipment' => [
            ['key' => 'equipment', 'label' => 'Equipment list', 'href' => '/MyFKLabCombine/module1/equipment.php', 'icon' => 'box'],
        ],
        'Penalties' => [
            ['key' => 'penaltylist',  'label' => 'Penalty list',  'href' => '/MyFKLabCombine/module4/penaltylist.php', 'icon' => 'list'],
            ['key' => 'penaltyissue', 'label' => 'Issue penalty', 'href' => '/MyFKLabCombine/module4/penaltyissue.php', 'icon' => 'alert'],
        ],
    ],
];

// Fallback to Student menu if role isn't matched
$menuGroups = $navByRole[$roleName] ?? $navByRole['Student'];
?>
<aside class="sidebar">
    <div class="sidebar-brand">
        <img src="/MyFKLabCombine/shared/assets/umpsa-logo.png" alt="UMPSA Logo" class="brand-logo-img">
        <div>
            <span class="brand-title">MyFKLab</span>
            <span class="brand-sub">Faculty of Computing</span>
        </div>
    </div>
    <div class="brand-gold-bar"></div>

    <nav class="sidebar-nav" id="sidebarNav">
        <?php foreach ($menuGroups as $groupLabel => $items): ?>
            <div class="nav-group-label"><?= htmlspecialchars($groupLabel) ?></div>
            <?php foreach ($items as $item): ?>
                <a href="<?= htmlspecialchars($item['href']) ?>"
                   class="nav-item <?= $activePage === $item['key'] ? 'active' : '' ?>">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <?= $icons[$item['icon']] ?? $icons['dashboard'] ?>
                    </svg>
                    <span><?= htmlspecialchars($item['label']) ?></span>
                    <?php if (!empty($item['badge_id'])): ?>
                        <span class="nav-badge" id="<?= htmlspecialchars($item['badge_id']) ?>" style="display:none;">0</span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>

    <div class="sidebar-footer">
        <a href="/MyFKLabCombine/module1/logout.php" class="nav-item logout-link" onclick="return confirm('Are you sure you want to log out?');">
            <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <?= $icons['logout'] ?>
            </svg>
            <span>Log out</span>
        </a>
    </div>
</aside>