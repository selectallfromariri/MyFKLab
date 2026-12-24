<?php
// module1/dashboard_sys_admin.php
require_once '../shared/includes/auth.php';
require_once '../shared/includes/db.php';

// Strict role guard: only System Administrators may access this dashboard
requireRole(['System Administrator']);

$userId     = (int)$_SESSION['user_id'];
$pageTitle  = 'Dashboard';
$activePage = 'dashboard';

// Helper: Check if a table exists before querying
function tableExists(PDO $pdo, string $tableName): bool {
    static $cache = [];
    if (isset($cache[$tableName])) {
        return $cache[$tableName];
    }
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE :t");
        $stmt->execute([':t' => $tableName]);
        $cache[$tableName] = ($stmt->rowCount() > 0);
    } catch (PDOException $e) {
        $cache[$tableName] = false;
    }
    return $cache[$tableName];
}

// Helper: Generate initials for avatar badges
function getInitials(string $name): string {
    $cleaned = trim(preg_replace('/\(.*?\)/', '', $name));
    $parts = preg_split('/\s+/', $cleaned);
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }
    return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
}

// =========================================================
// FETCH LIVE SYSTEM ADMIN DATA (with safe defaults)
// =========================================================

$pendingVerifications = 0;
$totalUsers           = 0;
$approvedStudents     = 0;
$rejectedAccounts     = 0;

$pendingAccountsList  = [];
$usersByRole          = [];
$weeklyRegLabels      = [];
$weeklyRegData        = [];
$activeEnforcements   = [];

// Build last 8 weeks labels
for ($i = 7; $i >= 0; $i--) {
    $weeklyRegLabels[] = 'W' . (8 - $i);
    $weeklyRegData[]   = 0;
}

if (tableExists($pdo, 'users')) {
    try {
        // 1. KPI Counts
        $pendingVerifications = (int)$pdo->query("
            SELECT COUNT(*) FROM users WHERE status = 'Pending'
        ")->fetchColumn();

        $totalUsers = (int)$pdo->query("
            SELECT COUNT(*) FROM users
        ")->fetchColumn();

        $rejectedAccounts = (int)$pdo->query("
            SELECT COUNT(*) FROM users WHERE status = 'Rejected'
        ")->fetchColumn();

        if (tableExists($pdo, 'role')) {
            $approvedStudents = (int)$pdo->query("
                SELECT COUNT(*)
                FROM users u
                INNER JOIN role r ON u.role_id = r.role_id
                WHERE r.role_name = 'Student' AND u.status = 'Approved'
            ")->fetchColumn();

            // 2. Users by Role (Donut Chart)
            $roleStmt = $pdo->query("
                SELECT r.role_name, COUNT(u.user_id) AS total
                FROM role r
                LEFT JOIN users u ON r.role_id = u.role_id
                GROUP BY r.role_id, r.role_name
                ORDER BY total DESC
            ");
            $usersByRole = $roleStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // 3. Accounts Awaiting Verification Table
        $sqlPending = "
            SELECT u.user_id, u.name, u.created_at,
                   COALESCE(sp.matric_number, '—') AS matric_number,
                   COALESCE(ap.program_name, '—') AS program_name
            FROM users u
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            LEFT JOIN academic_program ap ON sp.program_id = ap.program_id
            WHERE u.status = 'Pending'
            ORDER BY u.created_at DESC
            LIMIT 5
        ";
        $pendingAccountsList = $pdo->query($sqlPending)->fetchAll(PDO::FETCH_ASSOC);

        // Attach submitted document names if student_document table exists
        if (!empty($pendingAccountsList) && tableExists($pdo, 'student_document')) {
            $docStmt = $pdo->prepare("
                SELECT document_type FROM student_document WHERE user_id = :uid
            ");
            foreach ($pendingAccountsList as &$acc) {
                $docStmt->execute([':uid' => $acc['user_id']]);
                $docs = $docStmt->fetchAll(PDO::FETCH_COLUMN);
                $acc['documents'] = !empty($docs) ? implode(', ', $docs) : 'None uploaded';
            }
            unset($acc);
        } else {
            foreach ($pendingAccountsList as &$acc) {
                $acc['documents'] = '—';
            }
            unset($acc);
        }

        // 4. New Registrations per Week (Last 8 Weeks)
        $wStmt = $pdo->query("
            SELECT YEARWEEK(created_at, 1) AS yw, COUNT(*) AS cnt
            FROM users
            WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)
            GROUP BY yw
            ORDER BY yw ASC
        ");
        $weekMap = $wStmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $weeklyRegLabels = [];
        $weeklyRegData   = [];
        for ($i = 7; $i >= 0; $i--) {
            $ts = strtotime("-{$i} weeks");
            $yw = date('oW', $ts);
            $weeklyRegLabels[] = 'W' . (8 - $i);
            $weeklyRegData[]   = (int)($weekMap[$yw] ?? 0);
        }
    } catch (PDOException $e) {
        // Keep safe defaults
    }
}

// 5. Active Enforcement (from penalty table if available)
if (tableExists($pdo, 'penalty')) {
    try {
        $enfStmt = $pdo->query("
            SELECT p.penalty_id, p.reason, p.issued_at,
                   COALESCE(u.name, 'Student') AS student_name,
                   COALESCE(sp.matric_number, '') AS matric_number
            FROM penalty p
            INNER JOIN users u ON p.user_id = u.user_id
            LEFT JOIN student_profile sp ON u.user_id = sp.user_id
            WHERE p.status IN ('Unpaid', 'Pending', 'Active')
            ORDER BY p.issued_at DESC
            LIMIT 4
        ");
        $activeEnforcements = $enfStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $activeEnforcements = [];
    }
}

$roleColors = ['#1e429f', '#0b8787', '#f4c44e', '#dc2626', '#6b7280'];
$totalRoleUsers = array_sum(array_column($usersByRole, 'total'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Admin Dashboard | MyFKLab - UMPSA Faculty of Computing</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/css/layout.css">
    <link rel="stylesheet" href="css/dashboard_sys_admin.css?v=1">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
    <div class="app-layout">
        <!-- Centralized Role-Based Sidebar -->
        <?php include '../shared/includes/sidebar.php'; ?>

        <!-- Main Content Area -->
        <div class="main-wrapper">
            <!-- Centralized Top Header -->
            <?php include '../shared/includes/header.php'; ?>

            <!-- System Admin Workspace Content -->
            <main class="content-area">
                <!-- 1. Page Header Row -->
                <section class="page-header-row">
                    <div>
                        <span class="page-eyebrow">SYSTEM ADMINISTRATION</span>
                        <h1 class="page-heading">Dashboard</h1>
                        <p class="page-subtitle">Manage account verification, users and active enforcement.</p>
                    </div>
                </section>

                <!-- 2. 4-Column KPI Row -->
                <section class="kpi-grid-4">
                    <div class="kpi-stat-card accent-gold">
                        <span class="kpi-label">Pending verifications</span>
                        <strong class="kpi-value"><?= $pendingVerifications ?></strong>
                        <span class="kpi-meta"><?= $pendingVerifications > 0 ? 'Accounts awaiting review' : 'All accounts reviewed' ?></span>
                    </div>

                    <div class="kpi-stat-card accent-teal">
                        <span class="kpi-label">Total users</span>
                        <strong class="kpi-value"><?= $totalUsers ?></strong>
                        <span class="kpi-meta">Across all system roles</span>
                    </div>

                    <div class="kpi-stat-card accent-blue">
                        <span class="kpi-label">Approved students</span>
                        <strong class="kpi-value"><?= $approvedStudents ?></strong>
                        <span class="kpi-meta">Verified student accounts</span>
                    </div>

                    <div class="kpi-stat-card accent-gray">
                        <span class="kpi-label">Rejected accounts</span>
                        <strong class="kpi-value"><?= $rejectedAccounts ?></strong>
                        <span class="kpi-meta">This academic year</span>
                    </div>
                </section>

                <!-- 3. Accounts Awaiting Verification Table -->
                <section class="panel-card">
                    <div class="panel-header">
                        <div>
                            <h3>Accounts awaiting verification</h3>
                            <p class="panel-sub">Review identity and programme documents</p>
                        </div>
                        <a href="document_verification.php" class="btn-view-all">View all</a>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>Matric number</th>
                                    <th>Programme</th>
                                    <th>Documents submitted</th>
                                    <th>Registered</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($pendingAccountsList)): ?>
                                    <tr>
                                        <td colspan="6" class="empty-cell">No accounts currently awaiting verification.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($pendingAccountsList as $acc): ?>
                                    <tr>
                                        <td><strong class="item-name"><?= htmlspecialchars($acc['name']) ?></strong></td>
                                        <td><?= htmlspecialchars($acc['matric_number']) ?></td>
                                        <td><?= htmlspecialchars($acc['program_name']) ?></td>
                                        <td><?= htmlspecialchars($acc['documents']) ?></td>
                                        <td><?= !empty($acc['created_at']) ? date('j M Y', strtotime($acc['created_at'])) : '—' ?></td>
                                        <td>
                                            <a href="document_verification.php?user_id=<?= (int)$acc['user_id'] ?>" class="btn-review-pill">Review</a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <!-- 4. 2-Column Charts Row -->
                <section class="charts-grid-admin">
                    <!-- Users by Role Donut -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Users by role</h3>
                                <p class="panel-sub"><?= $totalRoleUsers ?> total accounts</p>
                            </div>
                        </div>

                        <?php if ($totalRoleUsers === 0): ?>
                            <p class="empty-inline">No user role data available yet.</p>
                        <?php else: ?>
                            <div class="donut-layout-admin">
                                <div class="donut-wrapper-admin">
                                    <canvas id="usersRoleChart"></canvas>
                                    <div class="donut-center">
                                        <strong><?= $totalRoleUsers ?></strong>
                                        <span>Users</span>
                                    </div>
                                </div>
                                <ul class="donut-legend-admin">
                                    <?php foreach ($usersByRole as $idx => $r):
                                        $pct = round(($r['total'] / $totalRoleUsers) * 100);
                                        $color = $roleColors[$idx % count($roleColors)];
                                    ?>
                                    <li>
                                        <span class="dot" style="background: <?= $color ?>;"></span>
                                        <span class="legend-name"><?= htmlspecialchars($r['role_name']) ?></span>
                                        <strong><?= $pct ?>%</strong>
                                    </li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- New Registrations per Week Bar Chart -->
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>New registrations per week</h3>
                                <p class="panel-sub">Last 8 weeks</p>
                            </div>
                        </div>
                        <div class="chart-box-admin">
                            <canvas id="weeklyRegChart"></canvas>
                        </div>
                    </div>
                </section>

                <!-- 5. Bottom 2-Column Row: Active Enforcement + Quick Links -->
                <section class="bottom-grid-admin">
                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Active enforcement</h3>
                                <p class="panel-sub">Students with active penalties or temporarily revoked privileges</p>
                            </div>
                        </div>

                        <div class="enforcement-list">
                            <?php if (empty($activeEnforcements)): ?>
                                <p class="empty-inline-left">No active enforcement records at the moment.</p>
                            <?php else: ?>
                                <?php foreach ($activeEnforcements as $enf): ?>
                                <div class="enforcement-row">
                                    <div class="enf-avatar"><?= getInitials($enf['student_name']) ?></div>
                                    <div class="enf-info">
                                        <strong><?= htmlspecialchars($enf['student_name']) ?></strong>
                                        <span>
                                            <?= !empty($enf['matric_number']) ? htmlspecialchars($enf['matric_number']) . ' · ' : '' ?>
                                            <?= htmlspecialchars($enf['reason'] ?? 'Active penalty') ?>
                                        </span>
                                    </div>
                                    <div class="enf-date">
                                        <span class="enf-date-label">Issued</span>
                                        <strong><?= !empty($enf['issued_at']) ? date('j M Y', strtotime($enf['issued_at'])) : '—' ?></strong>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="panel-card">
                        <div class="panel-header">
                            <div>
                                <h3>Quick links</h3>
                                <p class="panel-sub">Common system actions</p>
                            </div>
                        </div>

                        <div class="quick-links-list">
                            <a href="user_management.php" class="quick-link-row">
                                <div>
                                    <strong>Manage users</strong>
                                    <span>View and edit accounts</span>
                                </div>
                                <span class="ql-arrow">&rarr;</span>
                            </a>

                            <a href="document_verification.php" class="quick-link-row">
                                <div>
                                    <strong>Verify accounts</strong>
                                    <span><?= $pendingVerifications ?> account<?= $pendingVerifications === 1 ? '' : 's' ?> awaiting review</span>
                                </div>
                                <span class="ql-arrow">&rarr;</span>
                            </a>

                            <a href="../ManagePenalty/penaltyissue.php" class="quick-link-row">
                                <div>
                                    <strong>Issue penalty</strong>
                                    <span>Create an enforcement record</span>
                                </div>
                                <span class="ql-arrow">&rarr;</span>
                            </a>
                        </div>
                    </div>
                </section>
            </main>
        </div>
    </div>

    <script>
        window.SYS_ADMIN_CHARTS = {
            roleLabels:   <?= json_encode(array_column($usersByRole, 'role_name')) ?>,
            roleCounts:   <?= json_encode(array_map('intval', array_column($usersByRole, 'total'))) ?>,
            roleColors:   <?= json_encode(array_slice($roleColors, 0, count($usersByRole))) ?>,
            weeklyLabels: <?= json_encode($weeklyRegLabels) ?>,
            weeklyData:   <?= json_encode($weeklyRegData) ?>
        };
    </script>
    <script src="../shared/js/layout.js"></script>
    <script src="js/dashboard_sys_admin.js?v=1"></script>
</body>
</html>