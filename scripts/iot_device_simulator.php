<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Standalone IoT Hardware Telemetry Edge Node Simulator
 * 
 * Simulates microcontrollers (ESP32, Raspberry Pi) streaming continuous live telemetry.
 * 
 * Usage: php scripts/iot_device_simulator.php [cycles]
 */

require_once dirname(__DIR__) . '/includes/db.php';

$cycles = isset($argv[1]) ? (int)$argv[1] : 20;

echo "==============================================================\n";
echo "📡 SMART HOME IOT HARDWARE EDGE NODE SIMULATOR (smart_home_db)\n";
echo "==============================================================\n";
echo "Simulating ESP32 telemetry feed for Resident Home #2...\n";
echo "Total telemetry cycles to broadcast: {$cycles}\n\n";

try {
    $pdo = getDBConnection();
} catch (Exception $e) {
    echo "✕ Database connection failed: " . $e->getMessage() . "\n";
    echo "👉 Please start MySQL from XAMPP Control Panel first.\n";
    exit(1);
}

// Find Home 2 or first resident home
$home = $pdo->query("SELECT id, home_name FROM homes WHERE id = 2 LIMIT 1")->fetch();
if (!$home) {
    $home = $pdo->query("SELECT id, home_name FROM homes ORDER BY id ASC LIMIT 1")->fetch();
}

if (!$home) {
    echo "✕ No registered home found. Please run: php scripts/setup_db.php\n";
    exit(1);
}

$homeId = (int)$home['id'];
echo "Connected to Sanctuary: {$home['home_name']} (ID: {$homeId})\n";
echo "Press Ctrl+C at any time to terminate stream.\n\n";

for ($i = 1; $i <= $cycles; $i++) {
    $time = date('H:i:s');
    echo "[Cycle {$i}/{$cycles} - {$time}]\n";

    $energy = rand(500, 920) + (rand(0, 99) / 100);
    $water  = (rand(0, 10) > 4) ? (rand(1, 4) + (rand(0, 99) / 100)) : 0.0;
    $gas    = rand(15, 23) + (rand(0, 99) / 100);
    $smoke  = rand(8, 14) + (rand(0, 99) / 100);
    $temp   = rand(22, 25) + (rand(0, 99) / 100);
    $motion = rand(0, 10) > 7 ? 1 : 0;
    $door   = $motion ? 'OPEN' : 'CLOSED';

    $stmt = $pdo->prepare("
        INSERT INTO sensor_data (home_id, door_status, motion, gas_level, smoke_level, temperature, water_flow, energy_usage, timestamp)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$homeId, $door, $motion, $gas, $smoke, $temp, $water, $energy]);

    printf("  • %-20s : %7.1f W     [NOMINAL]\n", "Grid Electrical Load", $energy);
    printf("  • %-20s : %7.1f L/min [NOMINAL]\n", "Water Flow Rate", $water);
    printf("  • %-20s : %7.1f ppm   [SAFE]\n", "Kitchen Gas Sniffer", $gas);
    printf("  • %-20s : %7.1f ppm   [CLEAR]\n", "Smoke & Aerosols", $smoke);
    printf("  • %-20s : %7.1f °C    [CALIBRATED]\n", "Ambient Thermal", $temp);

    echo "--------------------------------------------------------------\n";
    if ($i < $cycles) {
        sleep(2);
    }
}

echo "\n✓ Telemetry simulation stream completed successfully.\n";
