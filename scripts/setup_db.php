<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Database Bootstrapper & Verification CLI Utility
 * 
 * Usage: php scripts/setup_db.php
 */

echo "==============================================================\n";
echo "🛡️  SMART HOME GUARDIAN: NIBM ET DATABASE SETUP & HEALTH CHECK\n";
echo "==============================================================\n\n";

$host = getenv('DB_HOST') ?: '127.0.0.1';
$port = getenv('DB_PORT') ?: '3306';
$dbName = getenv('DB_NAME') ?: 'smart_home_db';
$user = getenv('DB_USER') ?: 'root';
$pass = getenv('DB_PASS') !== false ? getenv('DB_PASS') : '';

echo "[1/4] Checking MySQL connectivity on {$host}:{$port}...\n";

try {
    $rootDsn = "mysql:host={$host};port={$port};charset=utf8mb4";
    $pdo = new PDO($rootDsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_TIMEOUT => 5
    ]);
    echo "  ✓ Successfully connected to MySQL server!\n\n";
} catch (PDOException $e) {
    echo "  ✕ FAILED TO CONNECT TO MYSQL!\n";
    echo "  Details: " . $e->getMessage() . "\n\n";
    echo "  👉 ACTION REQUIRED: Please open XAMPP Control Panel and click 'Start' next to MySQL.\n\n";
    exit(1);
}

echo "[2/4] Reading database schema file (database/schema.sql)...\n";
$schemaFile = dirname(__DIR__) . '/database/schema.sql';
if (!file_exists($schemaFile)) {
    echo "  ✕ Schema file not found at: {$schemaFile}\n";
    exit(1);
}

$sql = file_get_contents($schemaFile);
echo "  ✓ Schema file loaded (" . number_format(strlen($sql)) . " bytes)\n\n";

echo "[3/4] Executing schema queries and creating database '{$dbName}'...\n";
try {
    $pdo->exec($sql);
    echo "  ✓ Database '{$dbName}' and relational tables successfully created!\n\n";
} catch (PDOException $e) {
    echo "  ✕ Error executing SQL schema: " . $e->getMessage() . "\n";
    exit(1);
}

echo "[4/4] Verifying seeded data & relational tables...\n";
try {
    $appDsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
    $appPdo = new PDO($appDsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

    $userCount    = (int)$appPdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $homeCount    = (int)$appPdo->query("SELECT COUNT(*) FROM homes")->fetchColumn();
    $actuatorCount= (int)$appPdo->query("SELECT COUNT(*) FROM actuators")->fetchColumn();
    $sensorCount  = (int)$appPdo->query("SELECT COUNT(*) FROM sensor_data")->fetchColumn();
    $meterCount   = (int)$appPdo->query("SELECT COUNT(*) FROM meter_readings")->fetchColumn();
    $billCount    = (int)$appPdo->query("SELECT COUNT(*) FROM monthly_bills")->fetchColumn();
    $alertCount   = (int)$appPdo->query("SELECT COUNT(*) FROM alerts")->fetchColumn();
    $aiCount      = (int)$appPdo->query("SELECT COUNT(*) FROM ai_results")->fetchColumn();

    echo "  ✓ Users Provisioned:          {$userCount}\n";
    echo "  ✓ Homes Provisioned:          {$homeCount}\n";
    echo "  ✓ Actuators & Switches:       {$actuatorCount}\n";
    echo "  ✓ Sensor Telemetry Records:   {$sensorCount}\n";
    echo "  ✓ Meter Readings Logged:      {$meterCount}\n";
    echo "  ✓ Monthly Bills Generated:    {$billCount}\n";
    echo "  ✓ Alerts Ingested:            {$alertCount}\n";
    echo "  ✓ AI Results Logged:          {$aiCount}\n\n";

    echo "==============================================================\n";
    echo "🎉 NIBM COURSEWORK DATABASE SETUP COMPLETE & VERIFIED!\n";
    echo "==============================================================\n";
    echo "You can now open the app in your browser:\n";
    echo "👉 http://localhost/Smart_Home_Resource_&_Safety_Guardian/\n\n";
    echo "Login Credentials:\n";
    echo "  👤 Resident: user@smarthome.io  / User@123\n";
    echo "  🛡️ Admin:    admin@smarthome.io / Admin@123\n";
    echo "==============================================================\n";

} catch (PDOException $e) {
    echo "  ✕ Verification query failed: " . $e->getMessage() . "\n";
    exit(1);
}
