<?php
// Module1/dashboard.php
session_start();
require_once '../shared/includes/db.php';

$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'unauthenticated',
            'redirect' => 'login.php'
        ]);
    } else {
        header('Location: login.php');
    }
    exit();
}

// Redirect Students to their dedicated dashboard
if (($_SESSION['role_name'] ?? '') === 'Student' && !$isAjax) {
    header('Location: student_dashboard.php');
    exit();
}

// Handle AJAX JSON data request from dashboard.js
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    try {
        // 1. SINGLE-TABLE QUERIES (KPI Summary Counts)
        $approvedUsers    = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'Approved'")->fetchColumn();
        $pendingStudents  = $pdo->query("SELECT COUNT(*) FROM users WHERE role_id = 1 AND status = 'Pending'")->fetchColumn();
        $totalEquipment   = $pdo->query("SELECT COUNT(*) FROM equipment")->fetchColumn();
        $pendingEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE registration_status = 'Pending'")->fetchColumn();

        // 2. JOIN-TABLE QUERY A: Equipment count per category
        $catStmt = $pdo->query("
            SELECT c.category_name, COUNT(e.equipment_id) AS total
            FROM equipment_category c
            LEFT JOIN equipment e ON c.category_id = e.category_id
            GROUP BY c.category_id, c.category_name
            ORDER BY total DESC
        ");
        $equipmentByCategory = $catStmt->fetchAll();

        // 3. JOIN-TABLE QUERY B: Registered students per academic program
        $progStmt = $pdo->query("
            SELECT CONCAT(ap.study_level, ' - ', ap.program_name) AS program_label,
                   COUNT(sp.student_profile_id) AS total
            FROM academic_program ap
            LEFT JOIN student_profile sp ON ap.program_id = sp.program_id
            GROUP BY ap.program_id, ap.study_level, ap.program_name
            ORDER BY total DESC
        ");
        $studentsByProgram = $progStmt->fetchAll();

        // 4. JOIN-TABLE QUERY C: Latest 5 Pending Students
        $pendingStuStmt = $pdo->query("
            SELECT u.user_id, u.name, u.status, sp.matric_number, ap.program_name
            FROM users u
            INNER JOIN student_profile sp ON u.user_id = sp.user_id
            INNER JOIN academic_program ap ON sp.program_id = ap.program_id
            WHERE u.status = 'Pending'
            ORDER BY u.created_at DESC
            LIMIT 5
        ");
        $recentPendingStudents = $pendingStuStmt->fetchAll();

        // 5. JOIN-TABLE QUERY D: Latest 5 Pending Equipment
        $pendingEqStmt = $pdo->query("
            SELECT e.equipment_id, e.equipment_name, e.serial_number, e.registration_status,
                   CONCAT(l.location_name, ' (', l.room_number, ')') AS location_label
            FROM equipment e
            INNER JOIN lab_location l ON e.location_id = l.location_id
            WHERE e.registration_status = 'Pending'
            ORDER BY e.registered_at DESC
            LIMIT 5
        ");
        $recentPendingEquipment = $pendingEqStmt->fetchAll();

        $matricNumber = null;
        if (($_SESSION['role_name'] ?? '') === 'Student') {
            $stuStmt = $pdo->prepare("SELECT matric_number FROM student_profile WHERE user_id = :uid LIMIT 1");
            $stuStmt->execute([':uid' => $_SESSION['user_id']]);
            $matricNumber = $stuStmt->fetchColumn() ?: null;
        }

        echo json_encode([
            'status' => 'success',
            'user' => [
                'user_id'       => $_SESSION['user_id'],
                'name'          => $_SESSION['name'],
                'email'         => $_SESSION['email'],
                'role_name'     => $_SESSION['role_name'],
                'matric_number' => $matricNumber
            ],
            'kpis' => [
                'approved_users'    => (int)$approvedUsers,
                'pending_students'  => (int)$pendingStudents,
                'total_equipment'   => (int)$totalEquipment,
                'pending_equipment' => (int)$pendingEquipment
            ],
            'charts' => [
                'equipment_by_category' => $equipmentByCategory,
                'students_by_program'   => $studentsByProgram
            ],
            'tables' => [
                'pending_students'  => $recentPendingStudents,
                'pending_equipment' => $recentPendingEquipment
            ]
        ]);
    } catch (PDOException $e) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Failed to load dashboard statistics.'
        ]);
    }
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/dashboard.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="app-layout">
        <!-- Left Sidebar -->
        <aside class="sidebar">
            <!-- Top White Brand Header -->
            <div class="sidebar-brand">
                <img src="../shared/assets/umpsa-logo.png" alt="UMPSA Logo" class="brand-logo-img">
                <div>
                    <span class="brand-title">MyFKLab</span>
                    <span class="brand-sub">Faculty of Computing</span>
                </div>
            </div>
            <div class="brand-gold-bar"></div>

            <!-- Grouped Navigation -->
            <nav class="sidebar-nav" id="sidebarNav">
                <div class="nav-group-label">Overview</div>
                <a href="dashboard.php" class="nav-item active">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    <span>Dashboard</span>
                </a>

                <!-- Role-specific links populated by dashboard.js -->
                <div id="roleNavLinks"></div>
            </nav>
        </aside>

        <!-- Main Content Area -->
        <div class="main-wrapper">
            <!-- Top White Utility Header -->
            <header class="topbar">
                <span class="topbar-crumb">Dashboard</span>

                <div class="user-menu-wrapper" id="userMenuWrapper">
                    <div class="user-profile-box">
                        <div class="user-text">
                            <span class="user-name" id="userName"><?= htmlspecialchars($_SESSION['name'] ?? 'User') ?></span>
                            <span class="user-role-sub" id="userRole"><?= htmlspecialchars($_SESSION['role_name'] ?? 'Role') ?></span>
                        </div>
                        <button type="button" class="user-avatar-btn" id="userAvatar" aria-haspopup="true" aria-expanded="false" title="Account menu">FK</button>
                    </div>

                    <div class="user-dropdown" id="userDropdown" role="menu">
                        <a href="profile.php" class="dropdown-item" role="menuitem">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                            <span>Profile</span>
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

            <!-- Content Body -->
            <main class="content-area">
                <!-- Page Heading -->
                <div class="page-heading">
                    <h1 id="pageTitle">Dashboard</h1>
                    <p>An overview of lab activity, users, and equipment inventory.</p>
                </div>

                <!-- KPI Summary Cards (Single-Table SQL Queries) -->
                <section class="kpi-grid">
                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Approved users</span>
                        <strong class="kpi-value" id="kpiApprovedUsers">0</strong>
                        <span class="kpi-meta">Active accounts in system</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Pending students</span>
                        <strong class="kpi-value" id="kpiPendingStudents">0</strong>
                        <span class="kpi-meta">Requires your attention</span>
                    </div>

                    <div class="kpi-card accent-teal">
                        <span class="kpi-label">Total equipment</span>
                        <strong class="kpi-value" id="kpiTotalEquipment">0</strong>
                        <span class="kpi-meta">Registered lab assets</span>
                    </div>

                    <div class="kpi-card accent-gold">
                        <span class="kpi-label">Pending equipment</span>
                        <strong class="kpi-value" id="kpiPendingEquipment">0</strong>
                        <span class="kpi-meta">Awaiting staff QR approval</span>
                    </div>
                </section>

                <!-- Role Privileges Banner (Required by Module 1 Spec) -->
                <section class="panel-card privilege-card">
                    <div class="panel-header">
                        <div>
                            <h3>Your active role privileges</h3>
                            <p class="panel-sub">Permissions assigned to your current account role</p>
                        </div>
                    </div>
                    <ul class="privilege-list" id="privilegeList"></ul>
                </section>

                <!-- Graphical Reports Section (Join-Table SQL Queries) -->
                <section class="charts-grid">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Equipment distribution by category</h3>
                                <p class="panel-sub">Registered lab assets grouped by category</p>
                            </div>
                            <span class="query-tag">JOIN Query</span>
                        </div>
                        <div class="chart-box">
                            <canvas id="equipmentChart"></canvas>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Students by academic program</h3>
                                <p class="panel-sub">Enrolled student breakdown across programs</p>
                            </div>
                            <span class="query-tag">JOIN Query</span>
                        </div>
                        <div class="chart-box">
                            <canvas id="programChart"></canvas>
                        </div>
                    </div>
                </section>

                <!-- Recent Pending Items Tables -->
                <section class="tables-grid">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Pending student verifications</h3>
                                <p class="panel-sub">Newest registrations awaiting approval</p>
                            </div>
                            <a href="user_management.php" class="btn-soft-teal">Manage all</a>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Name</th>
                                        <th>Matric No.</th>
                                        <th>Program</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="pendingStudentsBody">
                                    <tr><td colspan="4" class="empty-cell">Loading records...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <h3>Pending equipment approvals</h3>
                            <a href="equipment.php" class="btn-soft-teal">Manage all</a>
                        </div>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Equipment</th>
                                        <th>Serial No.</th>
                                        <th>Location</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody id="pendingEquipmentBody">
                                    <tr><td colspan="4" class="empty-cell">Loading records...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </section>
            </main>
        </div>

        <!-- Floating Help Button -->
        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>MyFKLab Module 1</strong>
                <p>Use the left navigation menu to manage your profile, verify students, or register lab equipment.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Dashboard help">?</button>
        </div>
    </div>

    <script src="js/dashboard.js?v=2"></script>
</body>
</html>