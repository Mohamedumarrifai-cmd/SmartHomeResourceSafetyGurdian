<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 2: Secure PDO Database Connection & Session Utilities
 * 
 * Production-ready PDO connection handling with error catching,
 * automatic schema bootstrapping, CSRF protection, and session guards.
 */

// Strict error reporting for debugging, safe for production
error_reporting(E_ALL);
ini_set('display_errors', '0');

// Environment variables or local XAMPP defaults
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'smart_home_guardian');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

/**
 * Initializes and starts a secure PHP session if not already active.
 */
function initSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        // Secure cookie settings
        $cookieParams = [
            'lifetime' => 86400 * 7, // 7 days
            'path' => '/',
            'domain' => '',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            'httponly' => true,
            'samesite' => 'Lax'
        ];
        session_set_cookie_params($cookieParams);
        session_start();
    }
}

/**
 * Singleton database connection wrapper.
 * 
 * @return PDO
 * @throws PDOException
 */
function getDBConnection(): PDO {
    static $pdo = null;

    if ($pdo !== null) {
        return $pdo;
    }

    $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_PERSISTENT => false,
    ];

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        return $pdo;
    } catch (PDOException $e) {
        // Check if database simply does not exist yet (error 1049)
        if ($e->getCode() == 1049 || strpos($e->getMessage(), 'Unknown database') !== false) {
            if (autoBootstrapDatabase()) {
                $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
                return $pdo;
            }
        }
        
        // Re-throw with descriptive context
        throw new PDOException("Database connection failed: " . $e->getMessage(), (int)$e->getCode());
    }
}

/**
 * Automatically creates the database and imports schema.sql if the database is missing.
 * 
 * @return bool
 */
function autoBootstrapDatabase(): bool {
    try {
        $rootDsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=" . DB_CHARSET;
        $rootPdo = new PDO($rootDsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        
        $schemaPath = dirname(__DIR__) . '/database/schema.sql';
        if (!file_exists($schemaPath)) {
            return false;
        }

        $sql = file_get_contents($schemaPath);
        if ($sql) {
            $rootPdo->exec($sql);
            return true;
        }
    } catch (Exception $ex) {
        error_log("Auto-bootstrap failed: " . $ex->getMessage());
    }
    return false;
}

/**
 * Checks if current visitor has an authenticated session.
 * 
 * @return bool
 */
function isLoggedIn(): bool {
    initSession();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Enforces authentication. Redirects to login if unauthenticated.
 */
function requireAuth(): void {
    if (!isLoggedIn()) {
        header("Location: login.php?redirect=" . urlencode($_SERVER['REQUEST_URI'] ?? 'index.php'));
        exit;
    }
}

/**
 * Enforces admin authorization. Redirects if user is not an administrator.
 */
function requireAdmin(): void {
    requireAuth();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header("Location: user_dashboard.php?error=unauthorized");
        exit;
    }
}

/**
 * Returns current logged-in user profile from session or DB.
 * 
 * @return array|null
 */
function getCurrentUser(): ?array {
    if (!isLoggedIn()) {
        return null;
    }
    return [
        'id' => $_SESSION['user_id'] ?? null,
        'full_name' => $_SESSION['full_name'] ?? 'User',
        'email' => $_SESSION['email'] ?? '',
        'role' => $_SESSION['role'] ?? 'user',
        'home_name' => $_SESSION['home_name'] ?? 'Smart Villa 104'
    ];
}

/**
 * Generates and stores a CSRF token in session.
 * 
 * @return string
 */
function generateCsrfToken(): string {
    initSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validates a submitted CSRF token.
 * 
 * @param string|null $token
 * @return bool
 */
function verifyCsrfToken(?string $token): bool {
    initSession();
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Safe string sanitization helper for output.
 * 
 * @param string|null $str
 * @return string
 */
function sanitize(?string $str): string {
    return htmlspecialchars(trim((string)$str), ENT_QUOTES, 'UTF-8');
}

/**
 * Returns a standardized JSON response and terminates execution.
 * 
 * @param array $data
 * @param int $statusCode
 */
function jsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

