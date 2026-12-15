<?php
// Module1/student_dashboard.php
session_start();
require_once '../shared/includes/db.php';

$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_GET['ajax']) && $_GET['ajax'] === '1') ||
    (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

// 1. Check if user is logged in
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

// 2. Redirect non-students to the staff/admin dashboard
if (($_SESSION['role_name'] ?? '') !== 'Student') {
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'status'   => 'forbidden',
            'redirect' => 'dashboard.php'
        ]);
    } else {
        header('Location: dashboard.php');
    }
    exit();
}

// 3. Handle AJAX JSON data request from student_dashboard.js
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    $userId = (int)$_SESSION['user_id'];

    try {
        // Fetch student profile & academic program
        $stuStmt = $pdo->prepare("
            SELECT u.user_id, u.name, u.email, u.status,
                   sp.matric_number, sp.enrollment_status,
                   ap.program_name, ap.study_level
            FROM users u
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            LEFT JOIN academic_program ap ON sp.program_id = ap.program_id
            WHERE u.user_id = :uid
            LIMIT 1
        ");
        $stuStmt->execute([':uid' => $userId]);
        $student = $stuStmt->fetch(PDO::FETCH_ASSOC);

        // Fetch student verification document counts
        $docStmt = $pdo->prepare("
            SELECT 
                COUNT(*) AS total_docs,
                SUM(CASE WHEN review_status = 'Approved' THEN 1 ELSE 0 END) AS approved_docs,
                SUM(CASE WHEN review_status = 'Pending' THEN 1 ELSE 0 END) AS pending_docs
            FROM student_document
            WHERE user_id = :uid
        ");
        $docStmt->execute([':uid' => $userId]);
        $docStats = $docStmt->fetch(PDO::FETCH_ASSOC) ?: ['total_docs' => 0, 'approved_docs' => 0, 'pending_docs' => 0];

        echo json_encode([
            'status' => 'success',
            'user' => [
                'user_id'           => $userId,
                'name'              => $student['name'] ?? $_SESSION['name'],
                'email'             => $student['email'] ?? $_SESSION['email'],
                'role_name'         => 'Student',
                'matric_number'     => $student['matric_number'] ?? null,
                'program_name'      => $student['program_name'] ?? null,
                'study_level'       => $student['study_level'] ?? null,
                'enrollment_status' => $student['enrollment_status'] ?? 'Active'
            ],
            'documents' => [
                'total'    => (int)($docStats['total_docs'] ?? 0),
                'approved' => (int)($docStats['approved_docs'] ?? 0),
                'pending'  => (int)($docStats['pending_docs'] ?? 0)
            ]
        ]);
    } catch (PDOException $e) {
        echo json_encode([
            'status'  => 'error',
            'message' => 'Failed to load student dashboard data.'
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
    <title>Student Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/layout.css">
    <link rel="stylesheet" href="css/student_dashboard.css?v=3">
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

            <!-- Student Navigation -->
            <nav class="sidebar-nav" id="sidebarNav">
                <div class="nav-group-label">Overview</div>
                <a href="student_dashboard.php" class="nav-item active">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="3" width="7" height="7" rx="1"></rect>
                        <rect x="14" y="14" width="7" height="7" rx="1"></rect>
                        <rect x="3" y="14" width="7" height="7" rx="1"></rect>
                    </svg>
                    <span>Dashboard</span>
                </a>

                <div class="nav-group-label">Verification</div>
                <a href="student_documents.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                    </svg>
                    <span>Verification docs</span>
                </a>

                <div class="nav-group-label">Lab booking</div>
                <a href="../Module2/book_lab.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                        <path d="M9 22v-4h6v4"></path>
                    </svg>
                    <span>Book a lab</span>
                </a>
                <a href="../Module2/my_bookings.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                    <span>My bookings</span>
                </a>

                <div class="nav-group-label">Equipment loans</div>
                <a href="../Module3/borrow_equipment.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                        <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                        <line x1="12" y1="22.08" x2="12" y2="12"></line>
                    </svg>
                    <span>Borrow equipment</span>
                </a>
                <a href="../Module3/my_borrowing.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                    </svg>
                    <span>My borrowing</span>
                </a>
                <a href="../Module3/borrowing_summary.php" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="18" y1="20" x2="18" y2="10"></line>
                        <line x1="12" y1="20" x2="12" y2="4"></line>
                        <line x1="6" y1="20" x2="6" y2="14"></line>
                    </svg>
                    <span>Borrowing summary</span>
                </a>

                <div class="nav-group-label">Penalties</div>
                <a href="../ManagePenalty/penaltymy.html" class="nav-item">
                    <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                        <line x1="12" y1="9" x2="12" y2="13"></line>
                        <line x1="12" y1="17" x2="12.01" y2="17"></line>
                    </svg>
                    <span>My penalties</span>
                </a>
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
                            <span class="user-name" id="userName"><?= htmlspecialchars($_SESSION['name'] ?? 'Student') ?></span>
                            <span class="user-role-sub" id="userRole">Student</span>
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

            <!-- Student Workspace Content -->
            <main class="content-area">
                <!-- Teal Welcome Hero Banner -->
                <section class="student-hero">
                    <div class="student-hero-copy">
                        <span class="hero-date" id="studentHeroDate">TODAY</span>
                        <h1 id="studentWelcomeTitle">Welcome back</h1>
                        <p>Book a lab, manage your equipment loans and keep track of your faculty activities.</p>
                        <a href="../Module2/book_lab.php" class="btn-hero-gold">
                            <span>+</span>
                            <span>Book a lab</span>
                        </a>
                    </div>
                    <div class="student-hero-emblem" aria-hidden="true">
                        <svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                            <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                            <path d="M9 22v-4h6v4"></path>
                            <line x1="8" y1="6" x2="10" y2="6"></line>
                            <line x1="14" y1="6" x2="16" y2="6"></line>
                            <line x1="8" y1="10" x2="10" y2="10"></line>
                            <line x1="14" y1="10" x2="16" y2="10"></line>
                            <line x1="8" y1="14" x2="10" y2="14"></line>
                            <line x1="14" y1="14" x2="16" y2="14"></line>
                        </svg>
                    </div>
                </section>

                <!-- 3 Student Summary KPI Cards -->
                <section class="student-kpi-grid">
                    <div class="student-kpi-card">
                        <div class="kpi-icon-box teal">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </div>
                        <div class="student-kpi-info">
                            <span class="kpi-label">Upcoming bookings</span>
                            <strong class="kpi-value">1</strong>
                            <span class="kpi-meta">Next: Today, 10:00 AM</span>
                        </div>
                    </div>

                    <div class="student-kpi-card">
                        <div class="kpi-icon-box teal">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                <polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline>
                                <line x1="12" y1="22.08" x2="12" y2="12"></line>
                            </svg>
                        </div>
                        <div class="student-kpi-info">
                            <span class="kpi-label">Active equipment loans</span>
                            <strong class="kpi-value">0</strong>
                            <span class="kpi-meta">No items due this week</span>
                        </div>
                    </div>

                    <div class="student-kpi-card">
                        <div class="kpi-icon-box gold">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                                <line x1="12" y1="9" x2="12" y2="13"></line>
                                <line x1="12" y1="17" x2="12.01" y2="17"></line>
                            </svg>
                        </div>
                        <div class="student-kpi-info">
                            <span class="kpi-label">Outstanding penalties</span>
                            <strong class="kpi-value">0</strong>
                            <span class="kpi-meta">Your account is clear</span>
                        </div>
                    </div>
                </section>

                <!-- Bottom 2-Column Grid: Upcoming Booking + Quick Actions -->
                <section class="student-bottom-grid">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <span class="section-eyebrow">Your schedule</span>
                                <h3>Upcoming booking</h3>
                            </div>
                            <a href="../Module2/my_bookings.php" class="link-teal-arrow">View all &rsaquo;</a>
                        </div>

                        <div class="schedule-item-card">
                            <div class="date-tile">
                                <span class="date-day" id="schedDay">12</span>
                                <span class="date-month" id="schedMonth">DEC</span>
                            </div>
                            <div class="schedule-details">
                                <strong>Networking Lab</strong>
                                <span class="sched-room">Block A, Level 2</span>
                                <span class="sched-time">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                    <span>10:00 AM – 12:00 PM</span>
                                </span>
                            </div>
                            <span class="status-pill confirmed">Confirmed</span>
                        </div>

                        <div class="schedule-tip-banner">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"></circle>
                                <polyline points="12 6 12 12 16 14"></polyline>
                            </svg>
                            <span>Please arrive 10 minutes early and bring your student card.</span>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <span class="section-eyebrow">Shortcuts</span>
                                <h3>Quick actions</h3>
                            </div>
                        </div>

                        <div class="quick-actions-grid">
                            <a href="../Module2/book_lab.php" class="quick-action-tile">
                                <div class="qa-icon">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="4" y="2" width="16" height="20" rx="2"></rect>
                                        <path d="M9 22v-4h6v4"></path>
                                    </svg>
                                </div>
                                <strong>Book a lab</strong>
                                <span>Find an available venue</span>
                            </a>

                            <a href="../Module3/borrow_equipment.php" class="quick-action-tile">
                                <div class="qa-icon">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path>
                                    </svg>
                                </div>
                                <strong>Borrow equipment</strong>
                                <span>Browse available items</span>
                            </a>

                            <a href="../Module2/my_bookings.php" class="quick-action-tile">
                                <div class="qa-icon">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                        <line x1="16" y1="2" x2="16" y2="6"></line>
                                        <line x1="8" y1="2" x2="8" y2="6"></line>
                                        <line x1="3" y1="10" x2="21" y2="10"></line>
                                    </svg>
                                </div>
                                <strong>My bookings</strong>
                                <span>View your reservations</span>
                            </a>

                            <a href="profile.php" class="quick-action-tile">
                                <div class="qa-icon">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                        <circle cx="12" cy="7" r="4"></circle>
                                    </svg>
                                </div>
                                <strong>My profile</strong>
                                <span>Manage account details</span>
                            </a>
                        </div>
                    </div>
                </section>

                <!-- Role Privileges Banner (Required by Module 1 Spec) -->
                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Your active role privileges</h3>
                            <p class="panel-sub">Permissions assigned to your current account role</p>
                        </div>
                    </div>
                    <ul class="privilege-list">
                        <li>Manage personal profile, academic program &amp; emergency contacts</li>
                        <li>Upload Student ID card &amp; course enrollment verification</li>
                        <li>Book computing lab spaces &amp; borrow lab hardware</li>
                        <li>Track active loans, bookings &amp; penalty status</li>
                    </ul>
                </section>
            </main>
        </div>

        <!-- Floating Help Button -->
        <div class="help-widget">
            <div class="help-tooltip" id="helpTooltip" role="tooltip">
                <strong>MyFKLab Student Portal</strong>
                <p>Use the left navigation menu to manage your profile, upload verification documents, or book labs.</p>
            </div>
            <button type="button" class="help-fab" id="helpFab" aria-label="Dashboard help">?</button>
        </div>
    </div>

    <script src="js/student_dashboard.js?v=2"></script>
</body>
</html>