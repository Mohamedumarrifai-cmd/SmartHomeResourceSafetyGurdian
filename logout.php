<?php
/**
 * Smart Home Resource & Safety Guardian
 * Session Destruction Script
 */

require_once __DIR__ . '/includes/db.php';

initSession();

// Unset all session variables
$_SESSION = [];

// Destroy session cookie if set
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Destroy session
session_destroy();

// Redirect to login page
header("Location: login.php?msg=logged_out");
exit;

