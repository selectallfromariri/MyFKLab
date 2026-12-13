<?php
// Module1/php/register.php
header('Content-Type: application/json');
require_once '../../shared/includes/db.php';

// 1. GET: Fetch academic programs for the dropdown
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $stmt = $pdo->query("SELECT program_id, program_name, study_level FROM academic_program ORDER BY study_level ASC, program_name ASC");
        $programs = $stmt->fetchAll();
        echo json_encode(['status' => 'success', 'programs' => $programs]);
    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => 'Failed to load academic programs.']);
    }
    exit();
}

// 2. POST: Register new student into `users` and `student_profile`
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name            = trim($_POST['name'] ?? '');
    $matric_number   = strtoupper(trim($_POST['matric_number'] ?? ''));
    $phone_number    = trim($_POST['phone_number'] ?? '');
    $email           = trim($_POST['email'] ?? '');
    $program_id      = trim($_POST['program_id'] ?? '');
    $password        = $_POST['password'] ?? '';
    $confirm_pass    = $_POST['confirm_password'] ?? '';

    // Optional emergency contact fields (store NULL if left blank)
    $ec_name         = trim($_POST['emergency_contact_name'] ?? '');
    $ec_relationship = trim($_POST['emergency_contact_relationship'] ?? '');
    $ec_phone        = trim($_POST['emergency_contact_phone'] ?? '');

    $ec_name         = ($ec_name !== '') ? $ec_name : null;
    $ec_relationship = ($ec_relationship !== '') ? $ec_relationship : null;
    $ec_phone        = ($ec_phone !== '') ? $ec_phone : null;

    // Validate required fields (emergency contact fields excluded)
    if (
        empty($name) || empty($matric_number) || empty($phone_number) ||
        empty($email) || empty($program_id) || empty($password)
    ) {
        echo json_encode(['status' => 'error', 'message' => 'Please fill in all required fields.']);
        exit();
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['status' => 'error', 'message' => 'Please enter a valid email address.']);
        exit();
    }

    if (strlen($password) < 8) {
        echo json_encode(['status' => 'error', 'message' => 'Password must be at least 8 characters long.']);
        exit();
    }

    if ($password !== $confirm_pass) {
        echo json_encode(['status' => 'error', 'message' => 'Passwords do not match.']);
        exit();
    }

    try {
        // Check if email already exists in `users`
        $checkEmail = $pdo->prepare("SELECT user_id FROM users WHERE email = :email LIMIT 1");
        $checkEmail->execute([':email' => $email]);
        if ($checkEmail->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'This email address is already registered.']);
            exit();
        }

        // Check if matric number already exists in `student_profile`
        $checkMatric = $pdo->prepare("SELECT student_profile_id FROM student_profile WHERE matric_number = :matric LIMIT 1");
        $checkMatric->execute([':matric' => $matric_number]);
        if ($checkMatric->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'This matric number is already registered.']);
            exit();
        }

        // Get role_id for 'Student'
        $roleStmt = $pdo->prepare("SELECT role_id FROM role WHERE role_name = 'Student' LIMIT 1");
        $roleStmt->execute();
        $studentRole = $roleStmt->fetch();
        $studentRoleId = $studentRole ? $studentRole['role_id'] : 1;

        // Hash password securely
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Start Transaction to insert into `users` and `student_profile` atomically
        $pdo->beginTransaction();

        $insertUser = $pdo->prepare("
            INSERT INTO users (
                role_id, name, email, password, phone_number,
                emergency_contact_name, emergency_contact_relationship, emergency_contact_phone, status
            ) VALUES (
                :role_id, :name, :email, :password, :phone_number,
                :ec_name, :ec_relationship, :ec_phone, 'Pending'
            )
        ");
        $insertUser->execute([
            ':role_id'         => $studentRoleId,
            ':name'            => $name,
            ':email'           => $email,
            ':password'        => $hashedPassword,
            ':phone_number'    => $phone_number,
            ':ec_name'         => $ec_name,
            ':ec_relationship' => $ec_relationship,
            ':ec_phone'        => $ec_phone
        ]);

        $newUserId = $pdo->lastInsertId();

        $insertProfile = $pdo->prepare("
            INSERT INTO student_profile (
                user_id, program_id, matric_number, enrollment_status
            ) VALUES (
                :user_id, :program_id, :matric_number, 'Active'
            )
        ");
        $insertProfile->execute([
            ':user_id'       => $newUserId,
            ':program_id'    => $program_id,
            ':matric_number' => $matric_number
        ]);

        $pdo->commit();

        echo json_encode([
            'status'   => 'success',
            'message'  => 'Registration submitted! Please wait for System Administrator approval before logging in.',
            'redirect' => 'login.html'
        ]);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo json_encode([
            'status'  => 'error',
            'message' => 'Registration failed due to a database error. Please check your input lengths.'
        ]);
    }
    exit();
}
?>