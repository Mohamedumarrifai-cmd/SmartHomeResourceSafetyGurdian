<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Module 2: User Registration & Auto-Provisioning Controller
 */

require_once __DIR__ . '/../includes/db.php';
initSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: ../register.php");
    exit;
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
    $_SESSION['reg_error'] = "Invalid or expired security token. Please try again.";
    header("Location: ../register.php");
    exit;
}

$name            = trim($_POST['name'] ?? '');
$email           = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$password        = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirm_password'] ?? '';
$homeName        = trim($_POST['home_name'] ?? '') ?: 'Smart Home Residence';
$location        = trim($_POST['location'] ?? '') ?: 'Colombo, Sri Lanka';

if (empty($name) || strlen($name) < 2) {
    $_SESSION['reg_error'] = "Please provide your full legal or preferred name.";
    header("Location: ../register.php");
    exit;
}

if (!$email) {
    $_SESSION['reg_error'] = "Please provide a valid email address.";
    header("Location: ../register.php");
    exit;
}

if (strlen($password) < 6) {
    $_SESSION['reg_error'] = "Password must be at least 6 characters long.";
    header("Location: ../register.php");
    exit;
}

if ($password !== $confirmPassword) {
    $_SESSION['reg_error'] = "Passwords do not match. Please re-enter.";
    header("Location: ../register.php");
    exit;
}

try {
    $pdo = getDBConnection();

    // Check existing email
    $checkStmt = $pdo->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
    $checkStmt->execute([$email]);
    if ($checkStmt->fetch()) {
        $_SESSION['reg_error'] = "An account with this email address already exists. Please sign in.";
        header("Location: ../register.php");
        exit;
    }

    $pdo->beginTransaction();

    // 1. Insert User
    $hash = password_hash($password, PASSWORD_BCRYPT);
    $uStmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'user')");
    $uStmt->execute([$name, $email, $hash]);
    $userId = (int)$pdo->lastInsertId();

    // 2. Insert Home
    $hStmt = $pdo->prepare("INSERT INTO homes (user_id, home_name, location) VALUES (?, ?, ?)");
    $hStmt->execute([$userId, $homeName, $location]);
    $homeId = (int)$pdo->lastInsertId();

    // 3. Provision Default Actuators
    $actStmt = $pdo->prepare("INSERT INTO actuators (home_id, control_name, control_type, state, last_action) VALUES (?, ?, ?, ?, ?)");
    $actuators = [
        ['Main Gas Solenoid Valve', 'gas_valve', 'OPEN', 'Calibrated and armed'],
        ['Main Water Supply Shutoff', 'water_valve', 'OPEN', 'Pressure baseline established'],
        ['Smart Grid Breaker Contactor', 'power_breaker', 'ON', 'Grid sync nominal'],
        ['Emergency Exhaust Ventilation', 'ventilation', 'OFF', 'Standby mode']
    ];
    foreach ($actuators as $act) {
        $actStmt->execute([$homeId, $act[0], $act[1], $act[2], $act[3]]);
    }

    // 4. Provision Initial IoT Sensor Readings
    $sensorStmt = $pdo->prepare("
        INSERT INTO sensor_data (home_id, door_status, motion, gas_level, smoke_level, temperature, water_flow, energy_usage, timestamp)
        VALUES (?, 'CLOSED', 0, 16.5, 9.8, 23.4, 2.1, 580.0, NOW())
    ");
    $sensorStmt->execute([$homeId]);

    // 5. Provision Initial Meter Readings
    $meterStmt = $pdo->prepare("
        INSERT INTO meter_readings (home_id, utility_type, previous_reading, current_reading, units_consumed, calculated_cost, reading_date)
        VALUES (?, ?, ?, ?, ?, ?, CURRENT_DATE)
    ");
    $meterStmt->execute([$homeId, 'ELECTRICITY', 1200.0, 1350.0, 150.0, 8250.0]);
    $meterStmt->execute([$homeId, 'WATER', 3500.0, 4100.0, 600.0, 2880.0]);
    $meterStmt->execute([$homeId, 'GAS', 150.0, 180.0, 30.0, 1350.0]);

    // 6. Provision Monthly Bill
    $billStmt = $pdo->prepare("
        INSERT INTO monthly_bills (home_id, billing_month, total_energy_kwh, total_water_liters, total_bill_lkr, bill_status)
        VALUES (?, DATE_FORMAT(NOW(), '%Y-%m'), 150.0, 6000.0, 12480.0, 'UNPAID')
    ");
    $billStmt->execute([$homeId]);

    // 7. Provision Welcome Safety Alert
    $alertStmt = $pdo->prepare("
        INSERT INTO alerts (home_id, alert_type, message, severity, status)
        VALUES (?, 'SYSTEM_INIT', 'AI Guardian autonomous telemetry sentinel initialized. Systems optimal.', 'LOW', 'RESOLVED')
    ");
    $alertStmt->execute([$homeId]);

    $pdo->commit();

    $_SESSION['auth_success'] = "Sanctuary account created successfully! Please sign in.";
    header("Location: ../login.php?registered=1");
    exit;

} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Registration DB Error: " . $e->getMessage());
    $_SESSION['reg_error'] = "Registration failed due to a database exception. Please try again.";
    header("Location: ../register.php");
    exit;
}

