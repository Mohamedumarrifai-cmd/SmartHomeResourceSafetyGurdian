<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Project: Smart Home Resource & Safety Guardian
 * Module 2: Robust PDO Database Connection & Session Utilities
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'smart_home_db');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
define('DB_CHARSET', 'utf8mb4');

class Database {
    private static ?PDO $instance = null;

    private function __construct() {}
    private function __clone() {}

    public static function getInstance(): PDO {
        if (self::$instance === null) {
            $dsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ];

            try {
                self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
            } catch (PDOException $e) {
                // If database does not exist, attempt auto-bootstrap
                if ($e->getCode() == 1049 || str_contains($e->getMessage(), 'Unknown database')) {
                    if (self::autoBootstrap()) {
                        self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
                        return self::$instance;
                    }
                }
                error_log("Database Connection Error: " . $e->getMessage());
                throw new PDOException("Database connection failed. Please ensure MySQL service is active.");
            }
        }
        return self::$instance;
    }

    private static function autoBootstrap(): bool {
        try {
            $rootDsn = "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";charset=" . DB_CHARSET;
            $rootPdo = new PDO($rootDsn, DB_USER, DB_PASS, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $schemaFile = dirname(__DIR__) . '/database/schema.sql';
            if (file_exists($schemaFile)) {
                $sql = file_get_contents($schemaFile);
                $rootPdo->exec($sql);
                return true;
            }
        } catch (Exception $ex) {
            error_log("Auto-bootstrap failed: " . $ex->getMessage());
        }
        return false;
    }
}

/**
 * Procedural helper returning singleton connection
 */
function getDBConnection(): PDO {
    return Database::getInstance();
}

/**
 * Initializes secure PHP session
 */
function initSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $cookieParams = [
            'lifetime' => 86400 * 7,
            'path'     => '/',
            'domain'   => '',
            'secure'   => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
            'httponly' => true,
            'samesite' => 'Lax'
        ];
        session_set_cookie_params($cookieParams);
        session_start();
    }
}

function isLoggedIn(): bool {
    initSession();
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

function requireAuth(): void {
    if (!isLoggedIn()) {
        header("Location: login.php?redirect=" . urlencode($_SERVER['REQUEST_URI'] ?? 'index.php'));
        exit;
    }
}

function requireAdmin(): void {
    requireAuth();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        header("Location: user_dashboard.php?error=unauthorized");
        exit;
    }
}

function getCurrentUser(): ?array {
    if (!isLoggedIn()) return null;
    $homeId = $_SESSION['home_id'] ?? null;
    $homeName = $_SESSION['home_name'] ?? 'Smart Villa Sanctuary';

    if (!$homeId) {
        try {
            $pdo = getDBConnection();
            $hStmt = $pdo->prepare("SELECT id, home_name FROM homes WHERE user_id = ? LIMIT 1");
            $hStmt->execute([(int)$_SESSION['user_id']]);
            $hRow = $hStmt->fetch();
            if ($hRow) {
                $homeId = (int)$hRow['id'];
                $homeName = $hRow['home_name'];
                $_SESSION['home_id'] = $homeId;
                $_SESSION['home_name'] = $homeName;
            } else {
                $homeId = 2;
            }
        } catch (Exception $e) {
            $homeId = 2;
        }
    }

    return [
        'id'        => (int)$_SESSION['user_id'],
        'name'      => $_SESSION['name'] ?? $_SESSION['full_name'] ?? 'Resident',
        'email'     => $_SESSION['email'] ?? '',
        'role'      => $_SESSION['role'] ?? 'user',
        'home_id'   => $homeId,
        'home_name' => $homeName
    ];
}

function generateCsrfToken(): string {
    initSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token): bool {
    initSession();
    if (empty($_SESSION['csrf_token']) || empty($token)) return false;
    return hash_equals($_SESSION['csrf_token'], $token);
}

function sanitize(?string $str): string {
    return htmlspecialchars(trim((string)$str), ENT_QUOTES, 'UTF-8');
}

function jsonResponse(array $data, int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * System Settings & Dynamic Tariff Helpers
 */
function getSystemSetting(string $key, ?string $default = null): ?string {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $val = $stmt->fetchColumn();
        return ($val !== false) ? (string)$val : $default;
    } catch (Exception $e) {
        return $default;
    }
}

function setSystemSetting(string $key, string $value): bool {
    try {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
        return $stmt->execute([$key, $value, $value]);
    } catch (Exception $e) {
        return false;
    }
}

function getTariffRates(): array {
    return [
        'ELECTRICITY' => (float)(getSystemSetting('tariff_electricity', '40.00')),
        'WATER'       => (float)(getSystemSetting('tariff_water', '12.00')),
        'GAS'         => (float)(getSystemSetting('tariff_gas', '45.00'))
    ];
}
