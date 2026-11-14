<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 3 & 4: User Live Status, Simulation Panel & Charts
 */

require_once __DIR__ . '/includes/db.php';

requireAuth();

$user = getCurrentUser();
$pdo = getDBConnection();

// Initial fetch to render server-side state immediately
$sensorStmt = $pdo->prepare("SELECT * FROM sensors WHERE user_id = ? ORDER BY id ASC");
$sensorStmt->execute([$user['id']]);
$sensors = $sensorStmt->fetchAll();

$actuatorStmt = $pdo->prepare("SELECT * FROM actuators WHERE user_id = ? ORDER BY id ASC");
$actuatorStmt->execute([$user['id']]);
$actuators = $actuatorStmt->fetchAll();

// Map initial values
$sensorMap = [];
foreach ($sensors as $s) {
    $sensorMap[$s['type']] = $s;
}

$initialPower = isset($sensorMap['power']) ? (float)$sensorMap['power']['current_value'] : 680.00;
$initialWater = isset($sensorMap['water']) ? (float)$sensorMap['water']['current_value'] : 2.80;
$initialGas   = isset($sensorMap['gas'])   ? (float)$sensorMap['gas']['current_value']   : 18.00;
$initialSmoke = isset($sensorMap['smoke']) ? (float)$sensorMap['smoke']['current_value'] : 11.50;
$initialTemp  = isset($sensorMap['temperature']) ? (float)$sensorMap['temperature']['current_value'] : 23.40;
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Resident Guardian | <?= sanitize($user['home_name']); ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛡️</text></svg>">
</head>
<body>

    <!-- Navigation Header -->
    <header class="navbar">
        <div class="container nav-container">
            <div style="display: flex; align-items: center; gap: 20px;">
                <a href="user_dashboard.php" class="brand">
                    <div class="brand-icon">🛡️</div>
                    <span>Smart Guardian</span>
                </a>
                <!-- Real-time Status Pill -->
                <div class="status-pill" id="system-status-pill">
                    <span class="status-dot"></span>
                    <span id="system-status-text">CONNECTING TELEMETRY...</span>
                </div>
            </div>

            <div class="nav-actions">
                <div style="display: flex; align-items: center; gap: 10px; font-size: 0.85rem;">
                    <span style="font-weight: 700; color: var(--text-primary);"><?= sanitize($user['full_name']); ?></span>
                    <span style="color: var(--text-muted);">|</span>
                    <span style="color: var(--accent-cyan); font-family: var(--font-mono); font-size: 0.8rem;"><?= sanitize($user['home_name']); ?></span>
                    <?php if ($user['role'] === 'admin'): ?>
                        <a href="admin_dashboard.php" class="btn btn-secondary btn-sm" style="margin-left: 8px;">Admin Console</a>
                    <?php endif; ?>
                </div>

                <button type="button" class="btn-icon" id="theme-toggle-btn" title="Toggle Light/Dark Theme">☀️</button>
                <a href="logout.php" class="btn btn-secondary btn-sm" title="End Session">Sign Out</a>
            </div>
        </div>
    </header>

    <main class="container" style="padding-top: 24px; padding-bottom: 40px;">

        <!-- Autonomous AI Guardian Threat Mitigation Banner (Hidden by Default) -->
        <div class="ai-banner" id="ai-guardian-banner" style="display: none;">
            <div class="ai-banner-icon">🚨</div>
            <div class="ai-banner-content" style="flex: 1;">
                <h4 id="ai-banner-title">CRITICAL HAZARD DETECTED</h4>
                <p id="ai-banner-msg">Anomaly detected by edge IoT sensors. Autonomous countermeasures have been dispatched.</p>
                <div style="padding: 10px 14px; background: rgba(0,0,0,0.25); border-radius: var(--radius-sm); border-left: 3px solid #f87171; font-size: 0.85rem;">
                    <strong>AI Recommendation:</strong> <span id="ai-banner-rec">Evacuate vicinity immediately and observe containment status.</span>
                </div>
            </div>
            <div class="ai-banner-actions">
                <button type="button" class="btn btn-sm btn-secondary" data-sim-scenario="reset_normal" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: #fff;">
                    Reset to Safe Baseline
                </button>
            </div>
        </div>

        <!-- Real-Time Metrics Cards Grid -->
        <div class="metrics-grid">
            <!-- Electricity Card -->
            <div class="metric-card">
                <div class="metric-header">
                    <span class="metric-label">Electrical Load</span>
                    <div class="metric-icon-box" style="color: #3b82f6; background: rgba(59, 130, 246, 0.12);">⚡</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-power-val"><?= number_format($initialPower, 1); ?></span>
                    <span class="metric-unit">Watts</span>
                </div>
                <div class="metric-footer">
                    <span>Today: <strong id="metric-power-kwh">4.42</strong> kWh</span>
                    <span>Est. Cost: <strong id="metric-power-cost">$0.73</strong></span>
                </div>
            </div>

            <!-- Water Card -->
            <div class="metric-card water">
                <div class="metric-header">
                    <span class="metric-label">Water Flow</span>
                    <div class="metric-icon-box" style="color: #0284c7; background: rgba(2, 132, 199, 0.12);">💧</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-water-val"><?= number_format($initialWater, 1); ?></span>
                    <span class="metric-unit">L/min</span>
                </div>
                <div class="metric-footer">
                    <span>Accumulated: <strong id="metric-water-today">246</strong> Liters</span>
                    <span style="color: var(--accent-green);">Optimal</span>
                </div>
            </div>

            <!-- Gas Sniffer Card -->
            <div class="metric-card gas">
                <div class="metric-header">
                    <span class="metric-label">Kitchen Gas (LPG)</span>
                    <div class="metric-icon-box" style="color: #f59e0b; background: rgba(245, 158, 11, 0.12);">☣️</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-gas-val"><?= number_format($initialGas, 1); ?></span>
                    <span class="metric-unit">ppm</span>
                </div>
                <div class="metric-footer">
                    <span>Critical Limit: <strong>300</strong> ppm</span>
                    <span style="color: var(--accent-green);">Air Pure</span>
                </div>
            </div>

            <!-- Smoke Card -->
            <div class="metric-card smoke">
                <div class="metric-header">
                    <span class="metric-label">Smoke & Aerosols</span>
                    <div class="metric-icon-box" style="color: #ef4444; background: rgba(239, 68, 68, 0.12);">🔥</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-smoke-val"><?= number_format($initialSmoke, 1); ?></span>
                    <span class="metric-unit">ppm</span>
                </div>
                <div class="metric-footer">
                    <span>Critical Limit: <strong>80</strong> ppm</span>
                    <span style="color: var(--accent-green);">No Smoke</span>
                </div>
            </div>

            <!-- Ambient Temp Card -->
            <div class="metric-card temp">
                <div class="metric-header">
                    <span class="metric-label">Thermal Monitor</span>
                    <div class="metric-icon-box" style="color: #8b5cf6; background: rgba(139, 92, 246, 0.12);">🌡️</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-temp-val"><?= number_format($initialTemp, 1); ?></span>
                    <span class="metric-unit">°C</span>
                </div>
                <div class="metric-footer">
                    <span>HVAC Target: <strong>22.5°C</strong></span>
                    <span style="color: var(--accent-green);">Calibrated</span>
                </div>
            </div>
        </div>

        <!-- IoT Simulation & AI Threat Trigger Panel -->
        <section class="sim-panel">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h3 style="font-size: 1.15rem; display: flex; align-items: center; gap: 8px;">
                        <span>🧪 IoT Sensor Simulation & AI Trigger Laboratory</span>
                    </h3>
                    <p style="color: var(--text-secondary); font-size: 0.85rem;">
                        Inject real-time telemetry pulses or induce severe safety emergencies to observe autonomous AI Guardian mitigation.
                    </p>
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" id="toggle-auto-stream" checked style="width: 16px; height: 16px; accent-color: var(--accent-blue);">
                        Live Telemetry Stream
                    </label>
                </div>
            </div>

            <div class="sim-grid">
                <!-- Trigger 1: Normal Drift -->
                <button type="button" class="btn-sim" data-sim-scenario="normal_tick">
                    <div class="btn-sim-icon">📊</div>
                    <div class="btn-sim-title">Normal Load Pulse</div>
                    <div class="btn-sim-desc">Fluctuates telemetry within nominal safe operational parameters.</div>
                </button>

                <!-- Trigger 2: Gas Leak Emergency -->
                <button type="button" class="btn-sim hazard" data-sim-scenario="gas_leak">
                    <div class="btn-sim-icon">☣️</div>
                    <div class="btn-sim-title" style="color: var(--accent-red);">Kitchen Gas Leak (475 ppm)</div>
                    <div class="btn-sim-desc">Breaches threshold & triggers autonomous gas valve shutoff.</div>
                </button>

                <!-- Trigger 3: Fire Hazard -->
                <button type="button" class="btn-sim hazard" data-sim-scenario="fire_hazard">
                    <div class="btn-sim-icon">🔥</div>
                    <div class="btn-sim-title" style="color: var(--accent-red);">Fire & Smoke Hazard</div>
                    <div class="btn-sim-desc">Induces 192 ppm smoke + 68°C thermal spike, triggering ventilation.</div>
                </button>

                <!-- Trigger 4: Water Pipe Rupture -->
                <button type="button" class="btn-sim warning" data-sim-scenario="water_rupture">
                    <div class="btn-sim-icon">💧</div>
                    <div class="btn-sim-title" style="color: #38bdf8;">Water Main Rupture</div>
                    <div class="btn-sim-desc">Injects 44 L/min burst flow; triggers auto-closure of water main.</div>
                </button>

                <!-- Trigger 5: Electrical Surge -->
                <button type="button" class="btn-sim warning" data-sim-scenario="power_surge">
                    <div class="btn-sim-icon">⚡</div>
                    <div class="btn-sim-title" style="color: var(--accent-amber);">Grid Surge (5.8 kW)</div>
                    <div class="btn-sim-desc">Trips smart circuit breaker contactor to prevent cable fire.</div>
                </button>

                <!-- Trigger 6: Safe Reset -->
                <button type="button" class="btn-sim restore" data-sim-scenario="reset_normal" style="background: rgba(16, 185, 129, 0.08); border-color: rgba(16, 185, 129, 0.3);">
                    <div class="btn-sim-icon">✅</div>
                    <div class="btn-sim-title" style="color: var(--accent-green);">Restore All Systems</div>
                    <div class="btn-sim-desc">Resets all sensors, opens valves, clears active alerts.</div>
                </button>
            </div>
        </section>

        <!-- Main Dashboard Split: Visual Analytics & Actuator Controls -->
        <div class="dashboard-grid">
            <!-- Left Column: Chart.js Live Graphs -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <!-- Chart 1: Power Consumption -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>⚡ Grid Electrical Telemetry (Watts)</span>
                        </h3>
                        <span style="font-size: 0.8rem; color: var(--text-muted); font-family: var(--font-mono);">
                            Polling: 3000ms
                        </span>
                    </div>
                    <div class="chart-container">
                        <canvas id="powerUsageChart"></canvas>
                    </div>
                </div>

                <!-- Chart 2: Resource Dynamics (Water vs Gas) -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>💧 Resource Telemetry (Water Flow vs Kitchen Gas)</span>
                        </h3>
                        <span style="font-size: 0.8rem; color: var(--text-muted); font-family: var(--font-mono);">
                            Dual Axis Stream
                        </span>
                    </div>
                    <div class="chart-container">
                        <canvas id="resourceFlowChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Right Column: Emergency Actuators & Incident Logs -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <!-- Actuators Panel -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>🎛️ Safety Actuators</span>
                        </h3>
                        <span class="status-pill" style="font-size: 0.75rem;">AI Armed</span>
                    </div>
                    <div class="actuators-list">
                        <?php foreach ($actuators as $act): ?>
                            <div class="actuator-item">
                                <div class="actuator-info">
                                    <span class="actuator-name"><?= sanitize($act['control_name']); ?></span>
                                    <span class="actuator-desc">Protocol: Autonomous Auto-Trip</span>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span id="actuator-state-<?= $act['control_type']; ?>" class="switch-btn <?= ($act['state'] === 'OPEN' || $act['state'] === 'ON') ? 'state-on' : 'state-off'; ?>">
                                        <?= $act['state']; ?>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-secondary" data-actuator-type="<?= $act['control_type']; ?>">
                                        <?= ($act['state'] === 'OPEN' || $act['state'] === 'ON') ? 'Trip' : 'Open'; ?>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Active Alerts & Recommendations -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>🚨 Active Safety Incidents</span>
                        </h3>
                    </div>
                    <div class="alerts-list" id="active-alerts-list">
                        <div style="text-align:center; padding: 20px; color: var(--text-muted); font-size: 0.85rem;">
                            Polling active incidents...
                        </div>
                    </div>
                </div>

                <!-- Incident History -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>📜 Resolved Safety Audit Log</span>
                        </h3>
                    </div>
                    <div class="alerts-list" id="resolved-alerts-list">
                        <div style="text-align:center; padding: 20px; color: var(--text-muted); font-size: 0.85rem;">
                            Loading history...
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer>
        <div class="container footer-content">
            <div>
                <strong>Smart Home Resource & Safety Guardian</strong> &copy; <?= date('Y'); ?>. Edge-Connected Telemetry Node.
            </div>
            <div style="display: flex; gap: 16px;">
                <a href="api/sensor_data.php?action=telemetry" target="_blank">Raw Telemetry JSON</a>
                <a href="README.md" target="_blank">Security Specs</a>
            </div>
        </div>
    </footer>

    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <!-- Dashboard Controller -->
    <script src="assets/js/dashboard.js"></script>
</body>
</html>

