<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 2: REST API for IoT Sensor Simulation & AI Trigger
 * 
 * Provides REST endpoints for live telemetry polling, automated IoT sensor
 * simulation pulses, actuator toggle states, and the AI Safety Guardian Engine.
 */

require_once __DIR__ . '/../includes/db.php';

initSession();

header('Content-Type: application/json; charset=utf-8');

// Handle preflight if called cross-origin
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

try {
    $pdo = getDBConnection();
} catch (Exception $e) {
    jsonResponse([
        'status' => 'error',
        'message' => 'Database connection failed. Please ensure MySQL service is running.',
        'details' => $e->getMessage()
    ], 500);
}

// Determine target User ID
$userId = $_SESSION['user_id'] ?? null;

// Allow Admin to query a specific user's telemetry via ?user_id=X
if (isset($_GET['user_id']) && isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
    $userId = (int)$_GET['user_id'];
}

// Support demo/fallback user if session is missing for IoT hardware simulation ingest
if (!$userId) {
    $rawInput = file_get_contents('php://input');
    $inputData = json_decode($rawInput, true) ?? [];
    if (!empty($inputData['user_id'])) {
        $userId = (int)$inputData['user_id'];
    } else {
        // Fallback to default resident user (ID: 2) if present
        $userCheck = $pdo->query("SELECT id FROM users WHERE role = 'user' ORDER BY id ASC LIMIT 1")->fetch();
        if ($userCheck) {
            $userId = (int)$userCheck['id'];
        }
    }
}

if (!$userId) {
    jsonResponse([
        'status' => 'error',
        'message' => 'Unauthenticated request. Please sign in.'
    ], 401);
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
        handleGetTelemetry($pdo, $userId);
        break;

    case 'simulate':
        handleSimulateScenario($pdo, $userId);
        break;

    case 'toggle_actuator':
        handleToggleActuator($pdo, $userId);
        break;

    case 'resolve_alert':
        handleResolveAlert($pdo, $userId);
        break;

    case 'iot_ingest':
        handleIoTIngest($pdo, $userId);
        break;

    default:
        // Default to returning telemetry for GET, or instructions
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            handleGetTelemetry($pdo, $userId);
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
 * Returns complete live telemetry, metrics, actuator states, active alerts,
 * and chart series data for the resident dashboard.
 */
function handleGetTelemetry(PDO $pdo, int $userId): void {
    // 1. Fetch User Info
    $userStmt = $pdo->prepare("SELECT id, full_name, email, role, home_name, phone FROM users WHERE id = ?");
    $userStmt->execute([$userId]);
    $user = $userStmt->fetch();

    if (!$user) {
        jsonResponse(['status' => 'error', 'message' => 'User profile not found.'], 404);
    }

    // 2. Fetch All Sensors for User
    $sensorStmt = $pdo->prepare("SELECT * FROM sensors WHERE user_id = ? ORDER BY id ASC");
    $sensorStmt->execute([$userId]);
    $sensors = $sensorStmt->fetchAll();

    // 3. Fetch Actuators
    $actuatorStmt = $pdo->prepare("SELECT * FROM actuators WHERE user_id = ? ORDER BY id ASC");
    $actuatorStmt->execute([$userId]);
    $actuators = $actuatorStmt->fetchAll();

    // 4. Fetch Active Alerts (Active / Acknowledged)
    $alertStmt = $pdo->prepare("
        SELECT * FROM alerts 
        WHERE user_id = ? AND status IN ('active', 'acknowledged') 
        ORDER BY FIELD(severity, 'critical', 'hazard', 'warning', 'info'), created_at DESC
    ");
    $alertStmt->execute([$userId]);
    $activeAlerts = $alertStmt->fetchAll();

    // 5. Fetch Recent Resolved Alerts (last 5)
    $historyAlertStmt = $pdo->prepare("
        SELECT * FROM alerts 
        WHERE user_id = ? AND status = 'resolved' 
        ORDER BY resolved_at DESC, created_at DESC LIMIT 5
    ");
    $historyAlertStmt->execute([$userId]);
    $recentResolved = $historyAlertStmt->fetchAll();

    // 6. Aggregate Chart Series Data (Recent 15 readings per sensor type)
    $chartData = [
        'labels' => [],
        'power' => [],
        'water' => [],
        'gas' => [],
        'smoke' => [],
        'temperature' => []
    ];

    $readingsStmt = $pdo->prepare("
        SELECT sr.reading_value, sr.unit, sr.recorded_at, s.type
        FROM sensor_readings sr
        JOIN sensors s ON sr.sensor_id = s.id
        WHERE sr.user_id = ?
        ORDER BY sr.recorded_at DESC
        LIMIT 60
    ");
    $readingsStmt->execute([$userId]);
    $recentReadings = array_reverse($readingsStmt->fetchAll());

    // Group into timeline
    foreach ($recentReadings as $r) {
        $timeLabel = date('H:i:s', strtotime($r['recorded_at']));
        if (!in_array($timeLabel, $chartData['labels']) && count($chartData['labels']) < 15) {
            $chartData['labels'][] = $timeLabel;
        }
        $chartData[$r['type']][] = (float)$r['reading_value'];
    }

    // Ensure labels exist even if few readings
    if (empty($chartData['labels'])) {
        $chartData['labels'] = [date('H:i:s', time() - 30), date('H:i:s', time() - 15), date('H:i:s')];
    }

    // 7. Calculate Real-time Summary Metrics
    $sensorMap = [];
    foreach ($sensors as $s) {
        $sensorMap[$s['type']] = $s;
    }

    $powerVal = isset($sensorMap['power']) ? (float)$sensorMap['power']['current_value'] : 0.0;
    $waterVal = isset($sensorMap['water']) ? (float)$sensorMap['water']['current_value'] : 0.0;
    $gasVal   = isset($sensorMap['gas'])   ? (float)$sensorMap['gas']['current_value']   : 0.0;
    $smokeVal = isset($sensorMap['smoke']) ? (float)$sensorMap['smoke']['current_value'] : 0.0;
    $tempVal  = isset($sensorMap['temperature']) ? (float)$sensorMap['temperature']['current_value'] : 22.0;

    // Daily resource consumption estimates
    $powerKwhToday = round(($powerVal * 6.5) / 1000, 2); // Simulated accumulated kWh today
    $powerCostToday = round($powerKwhToday * 0.165, 2);   // $0.165/kWh
    $waterLitersToday = round($waterVal * 45 + 120, 1);    // Simulated Liters today

    // System Threat Level
    $threatLevel = 'SAFE';
    if (!empty($activeAlerts)) {
        foreach ($activeAlerts as $a) {
            if ($a['severity'] === 'critical' || $a['severity'] === 'hazard') {
                $threatLevel = 'HAZARD';
                break;
            } elseif ($a['severity'] === 'warning') {
                $threatLevel = 'WARNING';
            }
        }
    }

    jsonResponse([
        'status' => 'success',
        'timestamp' => date('c'),
        'user' => [
            'id' => (int)$user['id'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
            'home_name' => $user['home_name']
        ],
        'system_status' => [
            'threat_level' => $threatLevel,
            'active_alert_count' => count($activeAlerts),
            'sensors_online' => count($sensors),
            'guardian_armed' => true
        ],
        'metrics' => [
            'power' => [
                'current_watts' => $powerVal,
                'kwh_today' => $powerKwhToday,
                'cost_today_usd' => $powerCostToday,
                'status' => $sensorMap['power']['status'] ?? 'normal'
            ],
            'water' => [
                'current_flow_lpm' => $waterVal,
                'liters_today' => $waterLitersToday,
                'status' => $sensorMap['water']['status'] ?? 'normal'
            ],
            'gas' => [
                'current_ppm' => $gasVal,
                'status' => $sensorMap['gas']['status'] ?? 'normal'
            ],
            'smoke' => [
                'current_ppm' => $smokeVal,
                'status' => $sensorMap['smoke']['status'] ?? 'normal'
            ],
            'temperature' => [
                'current_celsius' => $tempVal,
                'status' => $sensorMap['temperature']['status'] ?? 'normal'
            ]
        ],
        'sensors' => $sensors,
        'actuators' => $actuators,
        'active_alerts' => $activeAlerts,
        'recent_resolved' => $recentResolved,
        'charts' => $chartData
    ]);
}

/**
 * Handles IoT Simulation triggers and executes the AI Guardian Safety Engine.
 */
function handleSimulateScenario(PDO $pdo, int $userId): void {
    // Determine scenario from GET or POST JSON
    $scenario = $_POST['scenario'] ?? $_GET['scenario'] ?? '';
    if (empty($scenario)) {
        $input = json_decode(file_get_contents('php://input'), true);
        $scenario = $input['scenario'] ?? 'normal_tick';
    }

    // Fetch user's sensors
    $stmt = $pdo->prepare("SELECT * FROM sensors WHERE user_id = ?");
    $stmt->execute([$userId]);
    $sensors = $stmt->fetchAll();

    if (empty($sensors)) {
        jsonResponse(['status' => 'error', 'message' => 'No sensors provisioned for this user.'], 404);
    }

    $sensorByType = [];
    foreach ($sensors as $s) {
        $sensorByType[$s['type']] = $s;
    }

    $simulationMessage = '';
    $triggeredAlert = null;
    $actuatorChanges = [];

    $pdo->beginTransaction();

    switch ($scenario) {
        // -----------------------------------------------------------------
        // SCENARIO 1: NORMAL TICK (Periodic telemetry drift within safe range)
        // -----------------------------------------------------------------
        case 'normal_tick':
            $newValues = [
                'power' => rand(480, 1150) + (rand(0, 99) / 100),
                'water' => (rand(0, 10) > 3) ? (rand(1, 6) + (rand(0, 99) / 100)) : 0.00,
                'gas' => rand(14, 24) + (rand(0, 99) / 100),
                'smoke' => rand(8, 16) + (rand(0, 99) / 100),
                'temperature' => rand(21, 24) + (rand(0, 99) / 100)
            ];

            foreach ($newValues as $type => $val) {
                if (isset($sensorByType[$type])) {
                    updateSensorReading($pdo, $userId, (int)$sensorByType[$type]['id'], $type, $val, $sensorByType[$type]['unit'], 'normal');
                }
            }
            $simulationMessage = 'Normal telemetry tick processed. All readings within nominal limits.';
            break;

        // -----------------------------------------------------------------
        // SCENARIO 2: GAS LEAK HAZARD
        // -----------------------------------------------------------------
        case 'gas_leak':
            if (isset($sensorByType['gas'])) {
                $gasVal = 475.50; // Critical threshold is 300
                updateSensorReading($pdo, $userId, (int)$sensorByType['gas']['id'], 'gas', $gasVal, 'ppm', 'critical');
                
                // AI GUARDIAN ACTION: Close Gas Valve, Activate Emergency Exhaust
                setActuatorState($pdo, $userId, 'gas_valve', 'CLOSED', 'AI Guardian: Autonomous shutoff due to gas leak threshold breach (475.50 ppm)');
                setActuatorState($pdo, $userId, 'ventilation', 'ON', 'AI Guardian: Forced emergency ventilation engaged for toxic gas evacuation');

                // Log Critical Alert
                $alertId = createAlert($pdo, $userId, (int)$sensorByType['gas']['id'], 'gas_leak', 'critical',
                    '🚨 CRITICAL GAS LEAK DETECTED',
                    "Kitchen Gas Sniffer detected toxic gas concentration of {$gasVal} ppm (Critical Threshold: 300.00 ppm). Potential explosive atmosphere.",
                    'AI Guardian autonomous lockdown engaged: Main gas solenoid isolated and auxiliary ventilation forced ON. Evacuate premises immediately, do NOT toggle wall switches or create sparks.',
                    'Main Gas Solenoid Valve CLOSED, Emergency Exhaust Fan ACTIVATED'
                );

                $actuatorChanges = ['gas_valve' => 'CLOSED', 'ventilation' => 'ON'];
                $simulationMessage = "AI Guardian triggered: Critical Gas Leak detected ({$gasVal} ppm). Autonomous shutoffs engaged.";
            }
            break;

        // -----------------------------------------------------------------
        // SCENARIO 3: FIRE HAZARD & SMOKE RUNAWAY
        // -----------------------------------------------------------------
        case 'fire_hazard':
            if (isset($sensorByType['smoke']) && isset($sensorByType['temperature'])) {
                $smokeVal = 192.40; // Critical is 80
                $tempVal = 67.80;   // Critical is 55
                updateSensorReading($pdo, $userId, (int)$sensorByType['smoke']['id'], 'smoke', $smokeVal, 'ppm', 'critical');
                updateSensorReading($pdo, $userId, (int)$sensorByType['temperature']['id'], 'temperature', $tempVal, '°C', 'critical');

                // AI GUARDIAN ACTION: Activate Ventilation, Trip Power to prevent electrical arc fires
                setActuatorState($pdo, $userId, 'ventilation', 'ON', 'AI Guardian: Smoke extraction ventilation activated');
                setActuatorState($pdo, $userId, 'gas_valve', 'CLOSED', 'AI Guardian: Gas supply isolated to prevent secondary explosion');

                // Log Fire Alert
                $alertId = createAlert($pdo, $userId, (int)$sensorByType['smoke']['id'], 'fire_hazard', 'critical',
                    '🔥 DANGEROUS FIRE HAZARD DETECTED',
                    "Aerosol smoke density reached {$smokeVal} ppm coupled with extreme thermal spike to {$tempVal}°C in living quarters.",
                    'AI Guardian safety protocol active: Secondary gas fuel source isolated, smart smoke extraction fans running. Evacuate through primary safe exit immediately and dial emergency services (911/112).',
                    'Gas valve closed, smoke extraction active, high-priority emergency broadcast dispatched'
                );

                $actuatorChanges = ['gas_valve' => 'CLOSED', 'ventilation' => 'ON'];
                $simulationMessage = "AI Guardian triggered: Smoke density ({$smokeVal} ppm) and thermal anomaly ({$tempVal}°C) detected!";
            }
            break;

        // -----------------------------------------------------------------
        // SCENARIO 4: WATER PIPE RUPTURE / FLOOD THREAT
        // -----------------------------------------------------------------
        case 'water_rupture':
            if (isset($sensorByType['water'])) {
                $waterVal = 44.20; // Critical is 25 L/min
                updateSensorReading($pdo, $userId, (int)$sensorByType['water']['id'], 'water', $waterVal, 'L/min', 'critical');

                // AI GUARDIAN ACTION: Close Main Water Valve immediately
                setActuatorState($pdo, $userId, 'water_valve', 'CLOSED', 'AI Guardian: Autonomous main valve closure to prevent structural flooding');

                // Log Water Alert
                $alertId = createAlert($pdo, $userId, (int)$sensorByType['water']['id'], 'water_rupture', 'hazard',
                    '💧 WATER PIPE RUPTURE DETECTED',
                    "Water flow rate spiked to {$waterVal} L/min, indicating high-volume line failure or ruptured appliance supply line.",
                    'AI Guardian emergency shutoff triggered: Main water supply line closed in <200ms to avert water damage. Inspect utility room, heaters, and bathroom lines prior to reopening valve.',
                    'Main Water Supply Shutoff Valve CLOSED'
                );

                $actuatorChanges = ['water_valve' => 'CLOSED'];
                $simulationMessage = "AI Guardian triggered: Pipe rupture detected ({$waterVal} L/min). Water main shutoff engaged.";
            }
            break;

        // -----------------------------------------------------------------
        // SCENARIO 5: POWER GRID SURGE / OVERLOAD
        // -----------------------------------------------------------------
        case 'power_surge':
            if (isset($sensorByType['power'])) {
                $powerVal = 5820.00; // Critical is 4500 W
                updateSensorReading($pdo, $userId, (int)$sensorByType['power']['id'], 'power', $powerVal, 'W', 'critical');

                // AI GUARDIAN ACTION: Trip circuit breaker to prevent cable burn / electrical fire
                setActuatorState($pdo, $userId, 'power_breaker', 'OFF', 'AI Guardian: Overload protection trip executed (5820.00 W)');

                // Log Power Surge Alert
                $alertId = createAlert($pdo, $userId, (int)$sensorByType['power']['id'], 'power_surge', 'warning',
                    '⚡ SEVERE ELECTRICAL OVERLOAD',
                    "Total circuit draw spiked to {$powerVal} Watts, exceeding panel design rating and threatening thermal runaway.",
                    'AI Guardian automated breaker protection engaged: Main breaker contactor opened to protect home infrastructure. Unplug heavy inductive loads before reconnecting.',
                    'Smart Grid Breaker Contactor TRIPPED (OFF)'
                );

                $actuatorChanges = ['power_breaker' => 'OFF'];
                $simulationMessage = "AI Guardian triggered: Electrical surge ({$powerVal} W). Smart breaker contactor tripped.";
            }
            break;

        // -----------------------------------------------------------------
        // SCENARIO 6: SYSTEM RESTORE & EQUILIBRIUM RESET
        // -----------------------------------------------------------------
        case 'reset_normal':
            // Reset all sensors to baseline safe values
            $safeBaselines = [
                'power' => 640.00,
                'water' => 2.40,
                'gas' => 17.50,
                'smoke' => 11.20,
                'temperature' => 22.80
            ];

            foreach ($safeBaselines as $t => $bVal) {
                if (isset($sensorByType[$t])) {
                    updateSensorReading($pdo, $userId, (int)$sensorByType[$t]['id'], $t, $bVal, $sensorByType[$t]['unit'], 'normal');
                }
            }

            // Restore all actuators to standard operating posture
            setActuatorState($pdo, $userId, 'gas_valve', 'OPEN', 'System restored to normal baseline');
            setActuatorState($pdo, $userId, 'water_valve', 'OPEN', 'System restored to normal baseline');
            setActuatorState($pdo, $userId, 'power_breaker', 'ON', 'System restored to normal baseline');
            setActuatorState($pdo, $userId, 'ventilation', 'OFF', 'System restored to normal baseline');

            // Mark all active alerts as resolved
            $resolveStmt = $pdo->prepare("
                UPDATE alerts 
                SET status = 'resolved', resolved_at = NOW() 
                WHERE user_id = ? AND status IN ('active', 'acknowledged')
            ");
            $resolveStmt->execute([$userId]);

            // Add recovery record
            createAlert($pdo, $userId, null, 'system_event', 'info',
                '✅ System Normalization Restored',
                'All environmental sensors and safety actuators have returned to calibrated baseline operation.',
                'Telemetry stream is optimal. Guardian automated safety protocols remain fully armed in active monitor mode.',
                'All valves opened, breaker closed, exhaust returned to standby'
            );

            $actuatorChanges = ['gas_valve' => 'OPEN', 'water_valve' => 'OPEN', 'power_breaker' => 'ON', 'ventilation' => 'OFF'];
            $simulationMessage = 'Sanctuary safety baseline successfully restored. All active alerts marked resolved.';
            break;

        default:
            $pdo->rollBack();
            jsonResponse(['status' => 'error', 'message' => "Unrecognized simulation scenario '{$scenario}'."], 400);
            return;
    }

    $pdo->commit();

    jsonResponse([
        'status' => 'success',
        'scenario' => $scenario,
        'message' => $simulationMessage,
        'actuator_changes' => $actuatorChanges
    ]);
}

/**
 * Handles manual or programmatic actuator state toggling.
 */
function handleToggleActuator(PDO $pdo, int $userId): void {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;

    $actuatorId = !empty($data['actuator_id']) ? (int)$data['actuator_id'] : null;
    $controlType = $data['control_type'] ?? null;
    $targetState = strtoupper(trim($data['state'] ?? ''));

    if (!$actuatorId && !$controlType) {
        jsonResponse(['status' => 'error', 'message' => 'Missing actuator identifier.'], 400);
    }

    // Determine current state if toggling without explicit state
    if ($actuatorId) {
        $stmt = $pdo->prepare("SELECT * FROM actuators WHERE id = ? AND user_id = ?");
        $stmt->execute([$actuatorId, $userId]);
    } else {
        $stmt = $pdo->prepare("SELECT * FROM actuators WHERE control_type = ? AND user_id = ?");
        $stmt->execute([$controlType, $userId]);
    }
    $actuator = $stmt->fetch();

    if (!$actuator) {
        jsonResponse(['status' => 'error', 'message' => 'Actuator control not found for this user.'], 404);
    }

    if (empty($targetState)) {
        // Toggle automatically
        if (in_array($actuator['state'], ['OPEN', 'ON'])) {
            $targetState = ($actuator['control_type'] === 'power_breaker' || $actuator['control_type'] === 'ventilation') ? 'OFF' : 'CLOSED';
        } else {
            $targetState = ($actuator['control_type'] === 'power_breaker' || $actuator['control_type'] === 'ventilation') ? 'ON' : 'OPEN';
        }
    }

    // Validate state string
    if (!in_array($targetState, ['OPEN', 'CLOSED', 'ON', 'OFF'])) {
        jsonResponse(['status' => 'error', 'message' => 'Invalid target state.'], 400);
    }

    $updateStmt = $pdo->prepare("
        UPDATE actuators 
        SET state = ?, last_action = ?, updated_at = NOW() 
        WHERE id = ? AND user_id = ?
    ");
    $actionMsg = "Manual override: Set to {$targetState} by user at " . date('H:i:s');
    $updateStmt->execute([$targetState, $actionMsg, $actuator['id'], $userId]);

    jsonResponse([
        'status' => 'success',
        'message' => "Actuator '{$actuator['control_name']}' is now {$targetState}.",
        'actuator' => [
            'id' => (int)$actuator['id'],
            'control_type' => $actuator['control_type'],
            'control_name' => $actuator['control_name'],
            'state' => $targetState,
            'last_action' => $actionMsg
        ]
    ]);
}

/**
 * Marks an active or acknowledged alert as resolved.
 */
function handleResolveAlert(PDO $pdo, int $userId): void {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;
    $alertId = (int)($data['alert_id'] ?? 0);

    if (!$alertId) {
        jsonResponse(['status' => 'error', 'message' => 'Missing alert ID.'], 400);
    }

    $stmt = $pdo->prepare("
        UPDATE alerts 
        SET status = 'resolved', resolved_at = NOW() 
        WHERE id = ? AND user_id = ?
    ");
    $stmt->execute([$alertId, $userId]);

    if ($stmt->rowCount() > 0) {
        jsonResponse([
            'status' => 'success',
            'message' => "Incident alert #{$alertId} has been resolved.",
            'alert_id' => $alertId
        ]);
    } else {
        jsonResponse(['status' => 'error', 'message' => 'Alert not found or already resolved.'], 404);
    }
}

/**
 * Ingests external IoT hardware reading (ESP32 / Raspberry Pi / MQTT Bridge).
 */
function handleIoTIngest(PDO $pdo, int $userId): void {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true) ?? $_POST;

    $deviceCode = trim($data['device_code'] ?? '');
    $readingVal = isset($data['value']) ? (float)$data['value'] : null;

    if (empty($deviceCode) || $readingVal === null) {
        jsonResponse(['status' => 'error', 'message' => 'Required parameters: device_code and value.'], 400);
    }

    $sensorStmt = $pdo->prepare("SELECT * FROM sensors WHERE device_code = ? AND user_id = ?");
    $sensorStmt->execute([$deviceCode, $userId]);
    $sensor = $sensorStmt->fetch();

    if (!$sensor) {
        jsonResponse(['status' => 'error', 'message' => "Device code '{$deviceCode}' not registered for user."], 404);
    }

    // Evaluate threshold status
    $status = 'normal';
    if ($readingVal >= (float)$sensor['threshold_critical']) {
        $status = 'critical';
    } elseif ($readingVal >= (float)$sensor['threshold_warning']) {
        $status = 'warning';
    }

    updateSensorReading($pdo, $userId, (int)$sensor['id'], $sensor['type'], $readingVal, $sensor['unit'], $status);

    // AI Guardian Evaluation
    if ($status === 'critical') {
        if ($sensor['type'] === 'gas') {
            setActuatorState($pdo, $userId, 'gas_valve', 'CLOSED', "Auto-shutoff by IoT ingest threshold breach ({$readingVal} ppm)");
            setActuatorState($pdo, $userId, 'ventilation', 'ON', 'Auto-ventilation engaged');
        } elseif ($sensor['type'] === 'water') {
            setActuatorState($pdo, $userId, 'water_valve', 'CLOSED', "Auto-shutoff by IoT ingest threshold breach ({$readingVal} L/min)");
        }
    }

    jsonResponse([
        'status' => 'success',
        'message' => "Reading recorded for {$deviceCode}.",
        'reading' => [
            'device_code' => $deviceCode,
            'value' => $readingVal,
            'unit' => $sensor['unit'],
            'evaluated_status' => $status
        ]
    ]);
}

// -------------------------------------------------------------------------
// REUSABLE HELPER ROUTINES
// -------------------------------------------------------------------------

function updateSensorReading(PDO $pdo, int $userId, int $sensorId, string $type, float $value, string $unit, string $status): void {
    // 1. Update Sensor Table
    $uStmt = $pdo->prepare("
        UPDATE sensors 
        SET current_value = ?, status = ?, last_updated = NOW() 
        WHERE id = ? AND user_id = ?
    ");
    $uStmt->execute([$value, $status, $sensorId, $userId]);

    // 2. Insert into Historical Readings
    $iStmt = $pdo->prepare("
        INSERT INTO sensor_readings (sensor_id, user_id, reading_value, unit, status, recorded_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    $iStmt->execute([$sensorId, $userId, $value, $unit, $status]);
}

function setActuatorState(PDO $pdo, int $userId, string $controlType, string $state, string $actionReason): void {
    $stmt = $pdo->prepare("
        UPDATE actuators 
        SET state = ?, last_action = ?, updated_at = NOW() 
        WHERE user_id = ? AND control_type = ?
    ");
    $stmt->execute([$state, $actionReason, $userId, $controlType]);
}

function createAlert(PDO $pdo, int $userId, ?int $sensorId, string $type, string $severity, string $title, string $message, string $aiRec, string $actionTaken): int {
    $stmt = $pdo->prepare("
        INSERT INTO alerts (user_id, sensor_id, alert_type, severity, title, message, ai_recommendation, action_taken, status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', NOW())
    ");
    $stmt->execute([$userId, $sensorId, $type, $severity, $title, $message, $aiRec, $actionTaken]);
    return (int)$pdo->lastInsertId();
}

