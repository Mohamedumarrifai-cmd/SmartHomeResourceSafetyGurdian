<?php
/**
 * Smart Home Resource & Safety Guardian
 * Standalone IoT Hardware Telemetry Edge Node Simulator
 * 
 * Simulates microcontrollers (ESP32, Raspberry Pi) streaming continuous live telemetry.
 * 
 * Usage: php scripts/iot_device_simulator.php [cycles]
 */

require_once dirname(__DIR__) . '/includes/db.php';

$cycles = isset($argv[1]) ? (int)$argv[1] : 20;

echo "==============================================================\n";
echo "📡 SMART HOME IOT HARDWARE EDGE NODE SIMULATOR\n";
echo "==============================================================\n";
echo "Simulating ESP32 telemetry feed for Resident #2 (Sarah Jenkins)...\n";
echo "Total telemetry cycles to broadcast: {$cycles}\n\n";

try {
    $pdo = getDBConnection();
} catch (Exception $e) {
    echo "✕ Database connection failed: " . $e->getMessage() . "\n";
    echo "👉 Please start MySQL from XAMPP Control Panel first.\n";
    exit(1);
}

// Find resident user
$user = $pdo->query("SELECT id, full_name, home_name FROM users WHERE role = 'user' ORDER BY id ASC LIMIT 1")->fetch();
if (!$user) {
    echo "✕ No resident user found. Please run: php scripts/setup_db.php\n";
    exit(1);
}

$userId = (int)$user['id'];
$sensors = $pdo->query("SELECT * FROM sensors WHERE user_id = {$userId}")->fetchAll();

if (empty($sensors)) {
    echo "✕ No sensors found for user {$userId}. Please seed the database.\n";
    exit(1);
}

echo "Active Probes Connected: " . count($sensors) . "\n";
echo "Press Ctrl+C at any time to stop.\n\n";

for ($i = 1; $i <= $cycles; $i++) {
    $time = date('H:i:s');
    echo "[Cycle {$i}/{$cycles} - {$time}]\n";

    foreach ($sensors as $sensor) {
        $val = 0.0;
        $status = 'normal';

        switch ($sensor['type']) {
            case 'power':
                $val = rand(450, 980) + (rand(0, 99) / 100);
                break;
            case 'water':
                $val = (rand(0, 10) > 4) ? (rand(1, 5) + (rand(0, 99) / 100)) : 0.0;
                break;
            case 'gas':
                $val = rand(14, 22) + (rand(0, 99) / 100);
                break;
            case 'smoke':
                $val = rand(8, 14) + (rand(0, 99) / 100);
                break;
            case 'temperature':
                $val = rand(22, 24) + (rand(0, 99) / 100);
                break;
        }

        // Update sensor
        $uStmt = $pdo->prepare("UPDATE sensors SET current_value = ?, status = ?, last_updated = NOW() WHERE id = ?");
        $uStmt->execute([$val, $status, $sensor['id']]);

        // Record history reading
        $rStmt = $pdo->prepare("INSERT INTO sensor_readings (sensor_id, user_id, reading_value, unit, status, recorded_at) VALUES (?, ?, ?, ?, ?, NOW())");
        $rStmt->execute([$sensor['id'], $userId, $val, $sensor['unit'], $status]);

        printf("  • %-26s : %7.2f %-5s [%s]\n", $sensor['name'], $val, $sensor['unit'], strtoupper($status));
    }

    echo "--------------------------------------------------------------\n";
    if ($i < $cycles) {
        sleep(2);
    }
}

echo "\n✓ Telemetry simulation stream completed successfully.\n";

