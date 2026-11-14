<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 2: User Creation Backend Script
 */

require_once __DIR__ . '/includes/db.php';

initSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: register.php");
    exit;
}

// 1. Verify CSRF Token
$token = $_POST['csrf_token'] ?? '';
if (!verifyCsrfToken($token)) {
    $_SESSION['reg_error'] = "Invalid or expired security token. Please try again.";
    header("Location: register.php");
    exit;
}

// 2. Extract and Validate Input
$fullName = trim($_POST['full_name'] ?? '');
$email = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
$homeName = trim($_POST['home_name'] ?? '') ?: 'Smart Residence';
$phone = trim($_POST['phone'] ?? '') ?: '+1 (555) 000-0000';

// Retain input for form refill in case of validation error
$_SESSION['reg_old'] = [
    'full_name' => $fullName,
    'email' => $email ? $email : trim($_POST['email'] ?? ''),
    'home_name' => $homeName,
    'phone' => $phone
];

if (empty($fullName) || strlen($fullName) < 2) {
    $_SESSION['reg_error'] = "Please provide your full legal or preferred name.";
    header("Location: register.php");
    exit;
}

if (!$email) {
    $_SESSION['reg_error'] = "Please provide a valid email address.";
    header("Location: register.php");
    exit;
}

if (strlen($password) < 6) {
    $_SESSION['reg_error'] = "Password must be at least 6 characters long.";
    header("Location: register.php");
    exit;
}

if ($password !== $confirmPassword) {
    $_SESSION['reg_error'] = "Passwords do not match. Please verify both entries.";
    header("Location: register.php");
    exit;
}

try {
    $pdo = getDBConnection();

    // 3. Check for Existing Email
    $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = :email LIMIT 1");
    $checkStmt->execute(['email' => $email]);
    if ($checkStmt->fetch()) {
        $_SESSION['reg_error'] = "An account with this email address already exists. Please sign in.";
        header("Location: register.php");
        exit;
    }

    // 4. Hash Password Securely with Bcrypt
    $hashedPassword = password_hash($password, PASSWORD_BCRYPT);

    $pdo->beginTransaction();

    // 5. Insert New User
    $insertStmt = $pdo->prepare("
        INSERT INTO users (full_name, email, password, role, phone, home_name, status, created_at)
        VALUES (:full_name, :email, :password, 'user', :phone, :home_name, 'active', NOW())
    ");
    $insertStmt->execute([
        'full_name' => $fullName,
        'email' => $email,
        'password' => $hashedPassword,
        'phone' => $phone,
        'home_name' => $homeName
    ]);
    $newUserId = (int)$pdo->lastInsertId();

    // 6. Automatically Provision Standard IoT Sensors for New Resident
    $sensorStmt = $pdo->prepare("
        INSERT INTO sensors (user_id, device_code, name, type, room, current_value, unit, threshold_warning, threshold_critical, status, last_updated)
        VALUES (:user_id, :code, :name, :type, :room, :val, :unit, :tw, :tc, 'normal', NOW())
    ");

    $defaultSensors = [
        ['code' => 'PWR-N-' . $newUserId, 'name' => 'Main Electrical Panel', 'type' => 'power', 'room' => 'Utility Panel', 'val' => 520.00, 'unit' => 'W', 'tw' => 3500.00, 'tc' => 4500.00],
        ['code' => 'WTR-N-' . $newUserId, 'name' => 'Smart Water Main Inflow', 'type' => 'water', 'room' => 'Basement Manifold', 'val' => 2.10, 'unit' => 'L/min', 'tw' => 15.00, 'tc' => 25.00],
        ['code' => 'GAS-N-' . $newUserId, 'name' => 'Kitchen Gas & LPG Sniffer', 'type' => 'gas', 'room' => 'Kitchen', 'val' => 14.50, 'unit' => 'ppm', 'tw' => 150.00, 'tc' => 300.00],
        ['code' => 'SMK-N-' . $newUserId, 'name' => 'Aerosol & Smoke Detector', 'type' => 'smoke', 'room' => 'Living Area', 'val' => 9.80, 'unit' => 'ppm', 'tw' => 40.00, 'tc' => 80.00],
        ['code' => 'TMP-N-' . $newUserId, 'name' => 'Central Thermal Sentinel', 'type' => 'temperature', 'room' => 'Interior Hall', 'val' => 22.80, 'unit' => '°C', 'tw' => 38.00, 'tc' => 55.00]
    ];

    foreach ($defaultSensors as $s) {
        $sensorStmt->execute([
            'user_id' => $newUserId,
            'code' => $s['code'],
            'name' => $s['name'],
            'type' => $s['type'],
            'room' => $s['room'],
            'val' => $s['val'],
            'unit' => $s['unit'],
            'tw' => $s['tw'],
            'tc' => $s['tc']
        ]);
        $sensorId = (int)$pdo->lastInsertId();

        // Add initial reading
        $readingStmt = $pdo->prepare("
            INSERT INTO sensor_readings (sensor_id, user_id, reading_value, unit, status, recorded_at)
            VALUES (?, ?, ?, ?, 'normal', NOW())
        ");
        $readingStmt->execute([$sensorId, $newUserId, $s['val'], $s['unit']]);
    }

    // 7. Provision Default Actuators
    $actuatorStmt = $pdo->prepare("
        INSERT INTO actuators (user_id, control_name, control_type, state, auto_mode, last_action, updated_at)
        VALUES (?, ?, ?, ?, 1, 'Auto-provisioned upon registration', NOW())
    ");

    $defaultActuators = [
        ['Main Gas Solenoid Valve', 'gas_valve', 'OPEN'],
        ['Main Water Supply Shutoff', 'water_valve', 'OPEN'],
        ['Smart Grid Breaker Contactor', 'power_breaker', 'ON'],
        ['Emergency Exhaust Ventilation', 'ventilation', 'OFF']
    ];

    foreach ($defaultActuators as $act) {
        $actuatorStmt->execute([$newUserId, $act[0], $act[1], $act[2]]);
    }

    // 8. Provision Welcome Alert
    $alertStmt = $pdo->prepare("
        INSERT INTO alerts (user_id, sensor_id, alert_type, severity, title, message, ai_recommendation, action_taken, status, created_at)
        VALUES (?, NULL, 'system_event', 'info', 'AI Guardian Armed & Calibrated', 'Welcome to your smart sanctuary. All safety probes and automatic valves are calibrated.', 'System running optimally. Real-time telemetry monitoring is active.', 'Auto-diagnostic complete', 'resolved', NOW())
    ");
    $alertStmt->execute([$newUserId]);

    $pdo->commit();

    // Clear registration sticky data
    unset($_SESSION['reg_old']);

    $_SESSION['auth_success'] = "Account created successfully! You can now log in with your credentials.";
    header("Location: login.php?registered=1");
    exit;

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Registration DB Error: " . $e->getMessage());
    $_SESSION['reg_error'] = "Registration failed due to a database error. Please try again.";
    header("Location: register.php");
    exit;
}

