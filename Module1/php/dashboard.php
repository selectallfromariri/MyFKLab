<?php
// Module1/php/dashboard.php
session_start();
header('Content-Type: application/json');
require_once '../../shared/includes/db.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode([
        'status'   => 'unauthenticated',
        'redirect' => 'login.html'
    ]);
    exit();
}

try {
    // ---------------------------------------------------------
    // 1. SINGLE-TABLE QUERIES (KPI Summary Counts)
    // ---------------------------------------------------------
    $approvedUsers = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'Approved'")->fetchColumn();
    $pendingStudents = $pdo->query("SELECT COUNT(*) FROM users WHERE role_id = 1 AND status = 'Pending'")->fetchColumn();
    $totalEquipment = $pdo->query("SELECT COUNT(*) FROM equipment")->fetchColumn();
    $pendingEquipment = $pdo->query("SELECT COUNT(*) FROM equipment WHERE registration_status = 'Pending'")->fetchColumn();

    // ---------------------------------------------------------
    // 2. JOIN-TABLE QUERY A: Equipment count per category
    //    (equipment LEFT JOIN equipment_category)
    // ---------------------------------------------------------
    $catStmt = $pdo->query("
        SELECT c.category_name, COUNT(e.equipment_id) AS total
        FROM equipment_category c
        LEFT JOIN equipment e ON c.category_id = e.category_id
        GROUP BY c.category_id, c.category_name
        ORDER BY total DESC
    ");
    $equipmentByCategory = $catStmt->fetchAll();

    // ---------------------------------------------------------
    // 3. JOIN-TABLE QUERY B: Registered students per academic program
    //    (academic_program LEFT JOIN student_profile)
    // ---------------------------------------------------------
    $progStmt = $pdo->query("
        SELECT CONCAT(ap.study_level, ' - ', ap.program_name) AS program_label,
               COUNT(sp.student_profile_id) AS total
        FROM academic_program ap
        LEFT JOIN student_profile sp ON ap.program_id = sp.program_id
        GROUP BY ap.program_id, ap.study_level, ap.program_name
        ORDER BY total DESC
    ");
    $studentsByProgram = $progStmt->fetchAll();

    // ---------------------------------------------------------
    // 4. JOIN-TABLE QUERY C: Latest 5 Pending Students
    //    (users INNER JOIN student_profile INNER JOIN academic_program)
    // ---------------------------------------------------------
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

    // ---------------------------------------------------------
    // 5. JOIN-TABLE QUERY D: Latest 5 Pending Equipment
    //    (equipment INNER JOIN lab_location)
    // ---------------------------------------------------------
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
    if ($_SESSION['role_name'] === 'Student') {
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
?>