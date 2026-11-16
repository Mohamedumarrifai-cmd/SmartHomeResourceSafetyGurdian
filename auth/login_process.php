<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Module 2: Authentication Backend - Login Controller
 */

require_once __DIR__ . '/../includes/db.php';
initSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../login.php");
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $_SESSION['auth_error'] = "Invalid or expired security token. Please try again.";
    header("Location: ../login.php");
    exit;
}

$email    = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$password = trim($_POST['password'] ?? '');

if (!$email || empty($password)) {
    $_SESSION['auth_error'] = "Please provide both your registered email and password.";
    header("Location: ../login.php");
    exit;
}

try {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("SELECT id, name, email, password, role FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password'])) {
        $_SESSION['auth_error'] = "Invalid email address or password.";
        header("Location: ../login.php");
        exit;
    }

    // Prevent session fixation
    session_regenerate_id(true);

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['name']    = $user['name'];
    $_SESSION['email']   = $user['email'];
    $_SESSION['role']    = $user['role'];

    // Retrieve or provision associated home
    $hStmt = $pdo->prepare("SELECT id, home_name FROM homes WHERE user_id = ? ORDER BY id ASC LIMIT 1");
    $hStmt->execute([$user['id']]);
    $home = $hStmt->fetch();

    if ($home) {
        $_SESSION['home_id']   = (int)$home['id'];
        $_SESSION['home_name'] = $home['home_name'];
    } else {
        // Create default home for user if none exists
        $insHome = $pdo->prepare("INSERT INTO homes (user_id, home_name, location) VALUES (?, ?, 'Colombo, Sri Lanka')");
        $insHome->execute([$user['id'], $user['name'] . "'s Sanctuary"]);
        $_SESSION['home_id']   = (int)$pdo->lastInsertId();
        $_SESSION['home_name'] = $user['name'] . "'s Sanctuary";
    }

    if ($user['role'] === 'admin') {
        header("Location: ../admin_dashboard.php");
    } else {
        header("Location: ../user_dashboard.php");
    }
    exit;

} catch (PDOException $e) {
    error_log("Login DB Error: " . $e->getMessage());
    $_SESSION['auth_error'] = "Authentication service unavailable. Please ensure MySQL is running.";
    header("Location: ../login.php");
    exit;
}

