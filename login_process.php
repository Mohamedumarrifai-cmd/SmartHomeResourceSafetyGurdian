<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 2: Authentication Backend Script
 */

require_once __DIR__ . '/includes/db.php';

initSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}

// 1. Verify CSRF Token
$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    $_SESSION['auth_error'] = "Invalid or expired security token. Please try again.";
    header("Location: login.php");
    exit;
}

// 2. Extract and Validate Input
$email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$password = trim($_POST['password'] ?? '');

if (!$email || empty($password)) {
    $_SESSION['auth_error'] = "Please provide both a valid email and your password.";
    header("Location: login.php");
    exit;
}

try {
    $pdo = getDBConnection();

    // 3. Query User with Prepared Statement
    $stmt = $pdo->prepare("SELECT id, full_name, email, password, role, home_name, status FROM users WHERE email = :email LIMIT 1");
    $stmt->execute(['email' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        $_SESSION['auth_error'] = "Invalid credentials. Please verify your email and password.";
        header("Location: login.php");
        exit;
    }

    // 4. Verify Account Status
    if ($user['status'] !== 'active') {
        $_SESSION['auth_error'] = "Your account has been suspended. Please contact system administration.";
        header("Location: login.php");
        exit;
    }

    // 5. Verify Password
    if (!password_verify($password, $user['password'])) {
        $_SESSION['auth_error'] = "Invalid credentials. Please verify your email and password.";
        header("Location: login.php");
        exit;
    }

    // 6. Regenerate Session ID to Prevent Session Fixation
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['full_name'] = $user['full_name'];
    $_SESSION['email'] = $user['email'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['home_name'] = $user['home_name'] ?: 'Smart Villa';

    // 7. Route Based on Role
    $redirect = $_POST['redirect'] ?? '';
    if (!empty($redirect) && strpos($redirect, '://') === false && strpos($redirect, '//') !== 0) {
        header("Location: " . $redirect);
        exit;
    }

    if ($user['role'] === 'admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: user_dashboard.php");
    }
    exit;

} catch (PDOException $e) {
    error_log("Login DB Error: " . $e->getMessage());
    $_SESSION['auth_error'] = "System service is currently unavailable. Please verify MySQL service is running.";
    header("Location: login.php");
    exit;
}

