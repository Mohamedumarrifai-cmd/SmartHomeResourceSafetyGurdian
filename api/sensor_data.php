<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Module 2: REST API for IoT Sensor Ingestion & Autonomous AI Guardian Engine
 */

require_once __DIR__ . '/../includes/db.php';
initSession();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$pdo = getDBConnection();

// Identify User and Home
$userId = $_SESSION['user_id'] ?? null;
if (isset($_GET['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $userId = (int)$_GET['user_id'];
}

// Fallback to default resident user if unauthenticated for external IoT device testing
if (!$userId) {
    $rawInput = file_get_contents('php://input');
    $inputData = json_decode($rawInput, true) ?? [];
    if (!empty($inputData['user_id'])) {
        $userId = (int)$inputData['user_id'];
    } else {
        $userCheck = $pdo->query("SELECT id FROM users WHERE role = 'user' ORDER BY id ASC LIMIT 1")->fetch();
        if ($userCheck) {
            $userId = (int)$userCheck['id'];
        }
    }
}

if (!$userId) {
    jsonResponse(['status' => 'error', 'message' => 'Unauthenticated request.'], 401);
}

// Find Home ID
$homeStmt = $pdo->prepare("SELECT id, home_name, location FROM homes WHERE user_id = ? LIMIT 1");
$homeStmt->execute([$userId]);
$home = $homeStmt->fetch();

if (!$home) {
    $insHome = $pdo->prepare("INSERT INTO homes (user_id, home_name, location) VALUES (?, 'Resident Sanctuary', 'Colombo, Sri Lanka')");
    $insHome->execute([$userId]);
    $homeId = (int)$pdo->lastInsertId();
    $home = ['id' => $homeId, 'home_name' => 'Resident Sanctuary', 'location' => 'Colombo, Sri Lanka'];
} else {
    $homeId = (int)$home['id'];
}

// Routing based on Action parameter
$action = $_GET['action'] ?? $_POST['action'] ?? '';
if (empty($action) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $postBody = json_decode(file_get_contents('php://input'), true);
    if (!empty($postBody['action'])) {
        $action = $postBody['action'];
    }
}

switch ($action) {
    case 'telemetry':
        handleGetTelemetry($pdo, $userId, $homeId, $home);
        break;

    case 'simulate':
        handleSimulateScenario($pdo, $homeId);
        break;

    case 'toggle_actuator':
        handleToggleActuator($pdo, $homeId);
        break;

    case 'resolve_alert':
        handleResolveAlert($pdo, $homeId);
        break;

    case 'iot_ingest':
        handleIoTIngest($pdo, $homeId);
        break;

    default:
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            handleGetTelemetry($pdo, $userId, $homeId, $home);
        } else {
            jsonResponse([
                'status' => 'error',
                'message' => 'Invalid or missing API action parameter.',
                'available_actions' => ['telemetry', 'simulate', 'toggle_actuator', 'resolve_alert', 'iot_ingest']
            ], 400);
        }
        break;
}

/**
 * Returns latest telemetry, actuator states, active alerts, AI recommendations, and chart series.
 */
function handleGetTelemetry(PDO $pdo, int $userId, int $homeId, array $home): void {
    // 1. Fetch User Profile
    $uStmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE id = ?");
    $uStmt->execute([$userId]);
    $user = $uStmt->fetch();

    // 2. Fetch Latest Sensor Data
    $sStmt = $pdo->prepare("SELECT * FROM sensor_data WHERE home_id = ? ORDER BY timestamp DESC LIMIT 1");
    $sStmt->execute([$homeId]);
    $latestSensor = $sStmt->fetch();

    if (!$latestSensor) {
        $ins = $pdo->prepare("INSERT INTO sensor_data (home_id, gas_level, smoke_level, temperature, water_flow, energy_usage) VALUES (?, 17.5, 10.2, 23.4, 2.5, 620.0)");
        $ins->execute([$homeId]);
        $latestSensor = [
            'door_status' => 'CLOSED',
            'motion' => 0,
            'gas_level' => 17.5,
            'smoke_level' => 10.2,
            'temperature' => 23.4,
            'water_flow' => 2.5,
            'energy_usage' => 620.0,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    // 3. Fetch Actuators
    $actStmt = $pdo->prepare("SELECT * FROM actuators WHERE home_id = ? ORDER BY id ASC");
    $actStmt->execute([$homeId]);
    $actuators = $actStmt->fetchAll();

    if (empty($actuators)) {
        // Auto-provision if missing
        $initAct = $pdo->prepare("INSERT INTO actuators (home_id, control_name, control_type, state, last_action) VALUES (?, ?, ?, ?, 'System online')");
        $defaults = [
            ['Main Gas Solenoid Valve', 'gas_valve', 'OPEN'],
            ['Main Water Supply Shutoff', 'water_valve', 'OPEN'],
            ['Smart Grid Breaker Contactor', 'power_breaker', 'ON'],
            ['Emergency Exhaust Ventilation', 'ventilation', 'OFF']
        ];
        foreach ($defaults as $d) {
            $initAct->execute([$homeId, $d[0], $d[1], $d[2]]);
        }
        $actStmt->execute([$homeId]);
        $actuators = $actStmt->fetchAll();
    }

    // 4. Fetch Unread Alerts
    $alertStmt = $pdo->prepare("SELECT * FROM alerts WHERE home_id = ? AND status = 'UNREAD' ORDER BY FIELD(severity, 'CRITICAL', 'HIGH', 'MEDIUM', 'LOW'), timestamp DESC");
    $alertStmt->execute([$homeId]);
    $activeAlerts = $alertStmt->fetchAll();

    // 5. Fetch Resolved Alerts (Recent 5)
    $resStmt = $pdo->prepare("SELECT * FROM alerts WHERE home_id = ? AND status = 'RESOLVED' ORDER BY timestamp DESC LIMIT 5");
    $resStmt->execute([$homeId]);
    $resolvedAlerts = $resStmt->fetchAll();

    // 6. Fetch Latest AI Results
    $aiStmt = $pdo->prepare("SELECT * FROM ai_results WHERE home_id = ? ORDER BY timestamp DESC LIMIT 1");
    $aiStmt->execute([$homeId]);
    $latestAi = $aiStmt->fetch();

    // 7. Fetch Current Monthly Bill
    $billingMonth = date('Y-m');
    $billStmt = $pdo->prepare("SELECT * FROM monthly_bills WHERE home_id = ? AND billing_month = ?");
    $billStmt->execute([$homeId, $billingMonth]);
    $currentBill = $billStmt->fetch();

    // 8. Fetch Historical Telemetry for Chart.js (Last 15 time slices)
    $histStmt = $pdo->prepare("
        SELECT energy_usage, water_flow, gas_level, smoke_level, temperature, timestamp 
        FROM sensor_data 
        WHERE home_id = ? 
        ORDER BY timestamp DESC 
        LIMIT 15
    ");
    $histStmt->execute([$homeId]);
    $history = array_reverse($histStmt->fetchAll());

    $chartLabels = [];
    $chartEnergy = [];
    $chartWater  = [];
    $chartGas    = [];

    foreach ($history as $h) {
        $chartLabels[] = date('H:i:s', strtotime($h['timestamp']));
        $chartEnergy[] = (float)$h['energy_usage'];
        $chartWater[]  = (float)$h['water_flow'];
        $chartGas[]    = (float)$h['gas_level'];
    }

    // Threat level evaluation
    $threatLevel = 'SAFE';
    if (!empty($activeAlerts)) {
        foreach ($activeAlerts as $a) {
            if ($a['severity'] === 'CRITICAL') {
                $threatLevel = 'HAZARD';
                break;
            } elseif ($a['severity'] === 'HIGH' && $threatLevel !== 'HAZARD') {
                $threatLevel = 'WARNING';
            }
        }
    }

    $metrics = [
        'power' => [
            'current_watts' => (float)$latestSensor['energy_usage'],
            'kwh_today' => $currentBill ? (float)$currentBill['total_energy_kwh'] : 185.0,
            'cost_today_usd' => $currentBill ? (float)$currentBill['total_bill_lkr'] : 13775.0
        ],
        'water' => [
            'current_flow_lpm' => (float)$latestSensor['water_flow'],
            'liters_today' => $currentBill ? (float)$currentBill['total_water_liters'] : 7500.0
        ],
        'gas' => [
            'current_ppm' => (float)$latestSensor['gas_level']
        ],
        'smoke' => [
            'current_ppm' => (float)$latestSensor['smoke_level']
        ],
        'temperature' => [
            'current_celsius' => (float)$latestSensor['temperature']
        ]
    ];

    jsonResponse([
        'status' => 'success',
        'timestamp' => date('c'),
        'user' => [
            'id' => (int)$user['id'],
            'name' => $user['name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'home_id' => $homeId,
            'home_name' => $home['home_name'],
            'location' => $home['location']
        ],
        'system_status' => [
            'threat_level' => $threatLevel,
            'active_alert_count' => count($activeAlerts),
            'guardian_armed' => true
        ],
        'metrics' => $metrics,
        'telemetry' => [
            'energy_usage' => (float)$latestSensor['energy_usage'],
            'water_flow'   => (float)$latestSensor['water_flow'],
            'gas_level'    => (float)$latestSensor['gas_level'],
            'smoke_level'  => (float)$latestSensor['smoke_level'],
            'temperature'  => (float)$latestSensor['temperature'],
            'door_status'  => $latestSensor['door_status'],
            'motion'       => (bool)$latestSensor['motion']
        ],
        'actuators' => $actuators,
        'active_alerts' => $activeAlerts,
        'resolved_alerts' => $resolvedAlerts,
        'ai_insight' => $latestAi ?: [
            'detected_pattern' => 'Equilibrium Baseline',
            'anomaly_score' => 0.05,
            'recommendation' => 'All environmental and electrical metrics are within calibrated safe bounds.'
        ],
        'billing' => [
            'billing_month' => $billingMonth,
            'total_kwh' => $currentBill ? (float)$currentBill['total_energy_kwh'] : 150.0,
            'total_water_liters' => $currentBill ? (float)$currentBill['total_water_liters'] : 6500.0,
            'total_bill_lkr' => $currentBill ? (float)$currentBill['total_bill_lkr'] : 12480.0,
            'bill_status' => $currentBill['bill_status'] ?? 'UNPAID'
        ],
        'charts' => [
            'labels' => $chartLabels,
            'energy' => $chartEnergy,
            'water'  => $chartWater,
            'gas'    => $chartGas
        ]
    ]);
}

/**
 * Executes IoT simulation scenarios and evaluates the Autonomous AI Guardian Engine.
 */
function handleSimulateScenario(PDO $pdo, int $homeId): void {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true) ?? $_POST;
    $scenario = $input['scenario'] ?? 'normal_tick';

    $pdo->beginTransaction();

    try {
        switch ($scenario) {
            // -----------------------------------------------------------------
            // SCENARIO 1: NORMAL TICK
            // -----------------------------------------------------------------
            case 'normal_tick':
                $energy = rand(520, 890) + (rand(0, 99) / 100);
                $water  = (rand(0, 10) > 4) ? (rand(1, 4) + (rand(0, 99) / 100)) : 0.0;
                $gas    = rand(15, 23) + (rand(0, 99) / 100);
                $smoke  = rand(8, 14) + (rand(0, 99) / 100);
                $temp   = rand(22, 24) + (rand(0, 99) / 100);
                $motion = rand(0, 10) > 7 ? 1 : 0;

                insertSensorData($pdo, $homeId, 'CLOSED', $motion, $gas, $smoke, $temp, $water, $energy);
                $message = "Normal telemetry tick processed. Baseline nominal.";
                break;

            // -----------------------------------------------------------------
            // SCENARIO 2: CRITICAL GAS LEAK (> 300 ppm)
            // -----------------------------------------------------------------
            case 'gas_leak':
                $gas = 485.50; // Threshold is 300
                insertSensorData($pdo, $homeId, 'CLOSED', 0, $gas, 12.0, 24.5, 2.0, 650.0);

                // AUTONOMOUS AI GUARDIAN ACTIONS:
                // 1. Close Gas Solenoid Valve
                updateActuator($pdo, $homeId, 'gas_valve', 'CLOSED', 'AI Guardian: Autonomous shutoff - gas leak detected (485.50 ppm)');
                // 2. Activate Emergency Ventilation Fan
                updateActuator($pdo, $homeId, 'ventilation', 'ON', 'AI Guardian: Forced extraction ventilation engaged');

                // 3. Insert Critical Alert
                insertAlert($pdo, $homeId, 'GAS_LEAK', 'CRITICAL GAS LEAK DETECTED: Kitchen sniffer reached 485.50 ppm. Main gas solenoid valve closed autonomously. Do not create sparks.', 'CRITICAL');

                // 4. Log AI Result
                insertAiResult($pdo, $homeId, 'Severe Hydrocarbon Gas Anomaly', 0.98, 'Immediate area evacuation advised. Solenoid valve isolated. Ventilate premises thoroughly before inspecting gas lines.');

                $message = "CRITICAL GAS LEAK (485.50 ppm)! AI Guardian autonomously closed Main Gas Valve and activated ventilation.";
                break;

            // -----------------------------------------------------------------
            // SCENARIO 3: FIRE HAZARD & SMOKE RUNAWAY (> 80 ppm / > 55°C)
            // -----------------------------------------------------------------
            case 'fire_hazard':
                $smoke = 195.0; // Critical > 80
                $temp  = 68.5;  // Critical > 55
                insertSensorData($pdo, $homeId, 'OPEN', 1, 22.0, $smoke, $temp, 0.0, 850.0);

                // AUTONOMOUS AI GUARDIAN ACTIONS:
                updateActuator($pdo, $homeId, 'gas_valve', 'CLOSED', 'AI Guardian: Gas supply isolated to prevent secondary explosion');
                updateActuator($pdo, $homeId, 'ventilation', 'ON', 'AI Guardian: Smoke extraction ventilation activated');

                insertAlert($pdo, $homeId, 'FIRE_HAZARD', 'FIRE HAZARD DETECTED: Smoke level 195.0 ppm with rapid thermal runaway to 68.5°C. Primary gas fuel isolated.', 'CRITICAL');
                insertAiResult($pdo, $homeId, 'Thermal Escalation & Smoke Runaway', 0.99, 'Evacuate via primary safety route immediately. Audible emergency beacon activated. Contact emergency fire services.');

                $message = "FIRE HAZARD DETECTED! AI Guardian closed gas line and engaged smoke extraction fans.";
                break;

            // -----------------------------------------------------------------
            // SCENARIO 4: WATER PIPE RUPTURE (> 25 L/min)
            // -----------------------------------------------------------------
            case 'water_rupture':
                $water = 44.50; // Critical > 25 L/min
                insertSensorData($pdo, $homeId, 'CLOSED', 0, 18.0, 10.0, 23.5, $water, 620.0);

                // AUTONOMOUS AI GUARDIAN ACTIONS:
                updateActuator($pdo, $homeId, 'water_valve', 'CLOSED', 'AI Guardian: Autonomous closure - pipe rupture detected (44.50 L/min)');

                insertAlert($pdo, $homeId, 'WATER_RUPTURE', 'WATER MAIN RUPTURE DETECTED: Continuous abnormal flow rate of 44.50 L/min. Main motorized shutoff valve closed to avert flooding.', 'CRITICAL');
                insertAiResult($pdo, $homeId, 'Catastrophic Pipe Failure Signature', 0.95, 'Main supply shutoff valve engaged in <250ms. Inspect utility manifolds, water heater supply line, and bathroom risers.');

                $message = "WATER PIPE RUPTURE (44.50 L/min)! AI Guardian autonomously closed Main Water Shutoff Valve.";
                break;

            // -----------------------------------------------------------------
            // SCENARIO 5: ELECTRICAL GRID OVERLOAD (> 4500 W)
            // -----------------------------------------------------------------
            case 'power_surge':
                $energy = 5850.0; // Critical > 4500 W
                insertSensorData($pdo, $homeId, 'CLOSED', 0, 17.0, 9.5, 24.0, 2.0, $energy);

                // AUTONOMOUS AI GUARDIAN ACTIONS:
                updateActuator($pdo, $homeId, 'power_breaker', 'OFF', 'AI Guardian: Overload trip executed (5850.00 W)');

                insertAlert($pdo, $homeId, 'POWER_OVERLOAD', 'SEVERE ELECTRICAL OVERLOAD: Instantaneous grid load reached 5,850W. Smart breaker contactor tripped to protect internal wiring.', 'HIGH');
                insertAiResult($pdo, $homeId, 'Severe Peak Inductive Surge', 0.91, 'Grid contactor opened. Disconnect heavy inductive appliances (EV charger, HVAC compressor, oven) before manual reset.');

                $message = "ELECTRICAL OVERLOAD (5,850W)! AI Guardian autonomously tripped the Smart Circuit Breaker.";
                break;

            // -----------------------------------------------------------------
            // SCENARIO 6: SYSTEM RESTORE & RESET TO NORMAL
            // -----------------------------------------------------------------
            case 'reset_normal':
                insertSensorData($pdo, $homeId, 'CLOSED', 0, 17.0, 10.0, 23.5, 2.2, 590.0);

                updateActuator($pdo, $homeId, 'gas_valve', 'OPEN', 'Baseline restored by user');
                updateActuator($pdo, $homeId, 'water_valve', 'OPEN', 'Baseline restored by user');
                updateActuator($pdo, $homeId, 'power_breaker', 'ON', 'Baseline restored by user');
                updateActuator($pdo, $homeId, 'ventilation', 'OFF', 'Standby restored by user');

                // Mark unread alerts resolved
                $resStmt = $pdo->prepare("UPDATE alerts SET status = 'RESOLVED' WHERE home_id = ? AND status = 'UNREAD'");
                $resStmt->execute([$homeId]);

                insertAlert($pdo, $homeId, 'SYSTEM_RECOVERY', 'Sanctuary restored to safe calibrated baseline. All valves open and guardian armed.', 'LOW');
                insertAiResult($pdo, $homeId, 'System Equilibrium Restored', 0.05, 'All telemetry parameters nominal. Telemetry stream optimal.');

                $message = "System normalized! All valves reopened, breakers closed, and active alerts marked resolved.";
                break;

            default:
                $pdo->rollBack();
                jsonResponse(['status' => 'error', 'message' => "Unrecognized scenario '{$scenario}'."], 400);
                return;
        }

        $pdo->commit();

        jsonResponse([
            'status' => 'success',
            'scenario' => $scenario,
            'message' => $message
        ]);

    } catch (Exception $e) {
        $pdo->rollBack();
        jsonResponse(['status' => 'error', 'message' => 'Simulation error: ' . $e->getMessage()], 500);
    }
}

/**
 * Manual actuator toggle handler.
 */
function handleToggleActuator(PDO $pdo, int $homeId): void {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $controlType = $data['control_type'] ?? '';

    if (!in_array($controlType, ['gas_valve', 'water_valve', 'power_breaker', 'ventilation'])) {
        jsonResponse(['status' => 'error', 'message' => 'Invalid actuator control type.'], 400);
    }

    $stmt = $pdo->prepare("SELECT id, state, control_name FROM actuators WHERE home_id = ? AND control_type = ?");
    $stmt->execute([$homeId, $controlType]);
    $act = $stmt->fetch();

    if (!$act) {
        jsonResponse(['status' => 'error', 'message' => 'Actuator not found.'], 404);
    }

    // Toggle state
    $isCurrentlyActive = in_array($act['state'], ['OPEN', 'ON']);
    if ($controlType === 'power_breaker' || $controlType === 'ventilation') {
        $newState = $isCurrentlyActive ? 'OFF' : 'ON';
    } else {
        $newState = $isCurrentlyActive ? 'CLOSED' : 'OPEN';
    }

    $actionMsg = "Manual toggle: Switched to {$newState} by user at " . date('H:i:s');
    $upd = $pdo->prepare("UPDATE actuators SET state = ?, last_action = ?, updated_at = NOW() WHERE id = ?");
    $upd->execute([$newState, $actionMsg, $act['id']]);

    jsonResponse([
        'status' => 'success',
        'message' => "{$act['control_name']} is now {$newState}.",
        'control_type' => $controlType,
        'state' => $newState
    ]);
}

/**
 * Resolves an active alert.
 */
function handleResolveAlert(PDO $pdo, int $homeId): void {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $alertId = (int)($data['alert_id'] ?? 0);

    if (!$alertId) {
        jsonResponse(['status' => 'error', 'message' => 'Missing alert ID.'], 400);
    }

    $stmt = $pdo->prepare("UPDATE alerts SET status = 'RESOLVED' WHERE id = ? AND home_id = ?");
    $stmt->execute([$alertId, $homeId]);

    jsonResponse(['status' => 'success', 'message' => "Alert #{$alertId} marked as RESOLVED."]);
}

/**
 * Ingests external IoT microcontroller data.
 */
function handleIoTIngest(PDO $pdo, int $homeId): void {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;

    $doorStatus  = ($data['door_status'] ?? 'CLOSED') === 'OPEN' ? 'OPEN' : 'CLOSED';
    $motion      = !empty($data['motion']) ? 1 : 0;
    $gasLevel    = isset($data['gas_level']) ? (float)$data['gas_level'] : 16.0;
    $smokeLevel  = isset($data['smoke_level']) ? (float)$data['smoke_level'] : 10.0;
    $temperature = isset($data['temperature']) ? (float)$data['temperature'] : 24.0;
    $waterFlow   = isset($data['water_flow']) ? (float)$data['water_flow'] : 0.0;
    $energyUsage = isset($data['energy_usage']) ? (float)$data['energy_usage'] : 600.0;

    insertSensorData($pdo, $homeId, $doorStatus, $motion, $gasLevel, $smokeLevel, $temperature, $waterFlow, $energyUsage);

    // AI Guardian Rule Engine evaluation
    if ($gasLevel > 300.0) {
        updateActuator($pdo, $homeId, 'gas_valve', 'CLOSED', 'AI Auto: Gas threshold breach');
        updateActuator($pdo, $homeId, 'ventilation', 'ON', 'AI Auto: Forced ventilation');
        insertAlert($pdo, $homeId, 'GAS_LEAK', "Gas level breached critical threshold ({$gasLevel} ppm). Main valve closed.", 'CRITICAL');
    }
    if ($waterFlow > 25.0) {
        updateActuator($pdo, $homeId, 'water_valve', 'CLOSED', 'AI Auto: Water line rupture breach');
        insertAlert($pdo, $homeId, 'WATER_RUPTURE', "Water flow breached threshold ({$waterFlow} L/min). Water valve closed.", 'CRITICAL');
    }

    jsonResponse(['status' => 'success', 'message' => 'IoT Telemetry ingested and evaluated.']);
}

// -----------------------------------------------------------------------------
// HELPER ROUTINES
// -----------------------------------------------------------------------------
function insertSensorData(PDO $pdo, int $homeId, string $door, int $motion, float $gas, float $smoke, float $temp, float $water, float $energy): void {
    $stmt = $pdo->prepare("
        INSERT INTO sensor_data (home_id, door_status, motion, gas_level, smoke_level, temperature, water_flow, energy_usage, timestamp)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->execute([$homeId, $door, $motion, $gas, $smoke, $temp, $water, $energy]);
}

function updateActuator(PDO $pdo, int $homeId, string $type, string $state, string $action): void {
    $stmt = $pdo->prepare("UPDATE actuators SET state = ?, last_action = ?, updated_at = NOW() WHERE home_id = ? AND control_type = ?");
    $stmt->execute([$state, $action, $homeId, $type]);
}

function insertAlert(PDO $pdo, int $homeId, string $type, string $message, string $severity): void {
    $stmt = $pdo->prepare("INSERT INTO alerts (home_id, alert_type, message, severity, status, timestamp) VALUES (?, ?, ?, ?, 'UNREAD', NOW())");
    $stmt->execute([$homeId, $type, $message, $severity]);
}

function insertAiResult(PDO $pdo, int $homeId, string $pattern, float $score, string $rec): void {
    $stmt = $pdo->prepare("INSERT INTO ai_results (home_id, detected_pattern, anomaly_score, recommendation, timestamp) VALUES (?, ?, ?, ?, NOW())");
    $stmt->execute([$homeId, $pattern, $score, $rec]);
}
