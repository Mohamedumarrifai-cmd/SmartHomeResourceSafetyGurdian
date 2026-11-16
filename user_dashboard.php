<?php
/**
 * Smart Home Resource & Safety Guardian
 * Resident Dashboard: Live Monitoring, Emergency Valves, Dynamic Bill Calculator & History Graph
 */

require_once __DIR__ . '/includes/db.php';
requireAuth();

$user = getCurrentUser();
$pdo = getDBConnection();
$homeId = (int)($user['home_id'] ?? 2);
if ($homeId <= 0) $homeId = 2;

// Initial fetch for server-side hydration
$sStmt = $pdo->prepare("SELECT * FROM sensor_data WHERE home_id = ? ORDER BY timestamp DESC LIMIT 1");
$sStmt->execute([$homeId]);
$latestSensor = $sStmt->fetch() ?: [
    'energy_usage' => 650.0,
    'water_flow' => 2.4,
    'gas_level' => 18.2,
    'smoke_level' => 10.5,
    'temperature' => 23.6,
    'door_status' => 'CLOSED',
    'motion' => 0
];

// Fetch Safety Valves and Switches
$actStmt = $pdo->prepare("SELECT * FROM actuators WHERE home_id = ? ORDER BY id ASC");
$actStmt->execute([$homeId]);
$actuators = $actStmt->fetchAll();

// Friendly names map for actuators
$friendlyActuatorNames = [
    'gas_valve' => 'Main Gas Valve',
    'water_valve' => 'Main Water Valve',
    'power_breaker' => 'Main Electricity Switch',
    'ventilation' => 'Exhaust Fan / Ventilation'
];

// Fetch Current Monthly Bill
$billingMonth = date('Y-m');
$billStmt = $pdo->prepare("SELECT * FROM monthly_bills WHERE home_id = ? AND billing_month = ?");
$billStmt->execute([$homeId, $billingMonth]);
$currentBill = $billStmt->fetch() ?: [
    'total_energy_kwh' => 140.0,
    'total_water_liters' => 5800.0,
    'total_bill_lkr' => 6296.0,
    'bill_status' => 'UNPAID'
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Smart Home | <?= sanitize($user['home_name']); ?></title>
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
                <!-- Live System Threat Status Pill -->
                <div class="status-pill" id="system-status-pill">
                    <span class="status-dot"></span>
                    <span id="system-status-text">Checking Sensors...</span>
                </div>
            </div>

            <div class="nav-actions">
                <a href="#meterBillingSection" class="btn btn-primary btn-sm" style="font-weight: 700; background: linear-gradient(135deg, #0284c7, #2563eb); border: none; box-shadow: 0 0 12px rgba(37, 99, 235, 0.4);">
                    🔢 Bill Calculator & Graph
                </a>
                <div style="display: flex; align-items: center; gap: 10px; font-size: 0.85rem;">
                    <span style="font-weight: 700; color: var(--text-primary);"><?= sanitize($user['name']); ?></span>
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

    <main class="container" style="padding-top: 24px; padding-bottom: 50px;">

        <!-- Emergency Safety Alert Banner -->
        <div class="ai-banner" id="ai-guardian-banner" style="display: none;">
            <div class="ai-banner-icon">🚨</div>
            <div class="ai-banner-content" style="flex: 1;">
                <h4 id="ai-banner-title">EMERGENCY SAFETY ALERT</h4>
                <p id="ai-banner-msg">Danger detected! Automatic safety shutoffs have been activated to protect your home.</p>
                <div style="padding: 10px 14px; background: rgba(0,0,0,0.25); border-radius: var(--radius-sm); border-left: 3px solid #f87171; font-size: 0.85rem;">
                    <strong>Safety Advice:</strong> <span id="ai-banner-rec">Please move to a safe place. Safety valves are closed.</span>
                </div>
            </div>
            <div class="ai-banner-actions">
                <button type="button" class="btn btn-sm btn-secondary" data-sim-scenario="reset_normal" style="background: rgba(255,255,255,0.15); border: 1px solid rgba(255,255,255,0.3); color: #fff;">
                    Reset / All Clear
                </button>
            </div>
        </div>

        <!-- Real-Time Metrics Cards Grid -->
        <div class="metrics-grid">
            <!-- Electricity Card -->
            <div class="metric-card">
                <div class="metric-header">
                    <span class="metric-label">Electricity Usage</span>
                    <div class="metric-icon-box" style="color: #3b82f6; background: rgba(59, 130, 246, 0.12);">⚡</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-power-val"><?= number_format($latestSensor['energy_usage'], 1); ?></span>
                    <span class="metric-unit">Watts</span>
                </div>
                <div class="metric-footer">
                    <span>This Month: <strong id="metric-power-kwh"><?= $currentBill['total_energy_kwh']; ?></strong> kWh</span>
                    <span>Rate: <strong>40.00 LKR/kWh</strong></span>
                </div>
            </div>

            <!-- Water Card -->
            <div class="metric-card water">
                <div class="metric-header">
                    <span class="metric-label">Water Flow</span>
                    <div class="metric-icon-box" style="color: #0284c7; background: rgba(2, 132, 199, 0.12);">💧</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-water-val"><?= number_format($latestSensor['water_flow'], 1); ?></span>
                    <span class="metric-unit">Liters/min</span>
                </div>
                <div class="metric-footer">
                    <span>This Month: <strong id="metric-water-today"><?= number_format($currentBill['total_water_liters']); ?></strong> Liters</span>
                    <span style="color: var(--accent-green);">Normal</span>
                </div>
            </div>

            <!-- Gas Level Card -->
            <div class="metric-card gas">
                <div class="metric-header">
                    <span class="metric-label">Kitchen Gas Level</span>
                    <div class="metric-icon-box" style="color: #f59e0b; background: rgba(245, 158, 11, 0.12);">☣️</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-gas-val"><?= number_format($latestSensor['gas_level'], 1); ?></span>
                    <span class="metric-unit">ppm</span>
                </div>
                <div class="metric-footer">
                    <span>Danger Level: <strong>300</strong> ppm</span>
                    <span style="color: var(--accent-green);">Air is Clean & Safe</span>
                </div>
            </div>

            <!-- Smoke Card -->
            <div class="metric-card smoke">
                <div class="metric-header">
                    <span class="metric-label">Smoke & Fire Detector</span>
                    <div class="metric-icon-box" style="color: #ef4444; background: rgba(239, 68, 68, 0.12);">🔥</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-smoke-val"><?= number_format($latestSensor['smoke_level'], 1); ?></span>
                    <span class="metric-unit">ppm</span>
                </div>
                <div class="metric-footer">
                    <span>Danger Level: <strong>80</strong> ppm</span>
                    <span style="color: var(--accent-green);">Safe</span>
                </div>
            </div>

            <!-- Total Bill Card -->
            <div class="metric-card temp" id="cardMonthlyBill">
                <div class="metric-header">
                    <span class="metric-label">This Month's Total Bill</span>
                    <div class="metric-icon-box" style="color: #8b5cf6; background: rgba(139, 92, 246, 0.12);">🇱🇰</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value" id="metric-bill-val">LKR <?= number_format($currentBill['total_bill_lkr'], 2); ?></span>
                </div>
                <div class="metric-footer">
                    <span>Status: <strong id="metric-bill-status"><?= $currentBill['bill_status']; ?></strong></span>
                    <span style="color: var(--accent-cyan); font-family: var(--font-mono); font-weight: 600;"><?= $billingMonth; ?></span>
                </div>
            </div>
        </div>

        <!-- ===================================================================== -->
        <!-- Add Meter Reading & Live Bill Calculator Form                         -->
        <!-- ===================================================================== -->
        <section id="meterBillingSection" class="card" style="margin-bottom: 28px; background: linear-gradient(135deg, rgba(59, 130, 246, 0.08), rgba(139, 92, 246, 0.09)); border: 2px solid var(--accent-blue); box-shadow: 0 0 24px rgba(59, 130, 246, 0.15);">
            <div class="card-header">
                <div>
                    <h3 class="card-title" style="margin-bottom: 4px; display: flex; align-items: center; gap: 8px;">
                        <span>🔢 Add Meter Reading & Calculate Bill</span>
                        <span style="font-size: 0.72rem; padding: 2px 8px; border-radius: 4px; background: #2563eb; color: #fff; font-weight: 700;">ACTIVE CALCULATOR</span>
                    </h3>
                    <p style="color: var(--text-secondary); font-size: 0.85rem;">
                        Enter your meter reading or units used below. We will calculate the cost, add it to your monthly bill, and update your usage graph automatically.
                    </p>
                </div>
                <span class="status-pill" style="font-size: 0.75rem; background: rgba(59, 130, 246, 0.2); color: #93c5fd; border-color: rgba(59, 130, 246, 0.4);">
                    ⚡ Live Unit-to-Bill Engine
                </span>
            </div>

            <form id="meterBillingForm" onsubmit="calculateAndLoadBill(event)" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)) 160px; gap: 16px; align-items: end;">
                <!-- Utility Selection -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="utilityType">Select Utility</label>
                    <select id="utilityType" onchange="onUtilityTypeChange()" class="form-control" style="background: var(--bg-surface);">
                        <option value="ELECTRICITY" selected>⚡ Electricity (40.00 LKR per kWh)</option>
                        <option value="WATER">💧 Water (12.00 LKR per 100 Liters)</option>
                        <option value="GAS">☣️ Kitchen Gas (45.00 LKR per Unit)</option>
                    </select>
                </div>

                <!-- Input 1: Units Used -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="unitsConsumedInput">
                        Units Used (<span id="unitLabelSpan">kWh</span>):
                    </label>
                    <input type="number" step="0.1" min="0.1" id="unitsConsumedInput" oninput="onUnitsInput(this.value)" class="form-control" placeholder="e.g. 50.0" required>
                </div>

                <!-- Input 2: Current Meter Number -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="currentMeterReading">
                        Or Meter Number: <span id="prevReadingBadge" style="color: var(--accent-cyan); font-family: var(--font-mono); font-weight: 700;">Last: 1425.0</span>
                    </label>
                    <input type="number" step="0.1" id="currentMeterReading" oninput="onReadingInput(this.value)" class="form-control" placeholder="Meter number" required>
                </div>

                <!-- Reading Date -->
                <div class="form-group" style="margin-bottom: 0;">
                    <label class="form-label" for="readingDate">Date</label>
                    <input type="date" id="readingDate" class="form-control" value="<?= date('Y-m-d'); ?>" required>
                </div>

                <!-- Submit Button -->
                <button type="submit" class="btn btn-primary" id="btnCalculateBill" style="height: 44px; font-weight: 700;">
                    Add to My Bill →
                </button>
            </form>

            <!-- Live Calculation Preview Bar (As resident types) -->
            <div id="meterLivePreview" style="display: none; margin-top: 16px; font-size: 0.85rem; padding: 12px 18px; border-radius: var(--radius-sm); background: rgba(59, 130, 246, 0.08); border: 1px dashed rgba(59, 130, 246, 0.35); animation: toast-in 0.25s ease;">
                <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
                    <div>
                        <span style="color: var(--text-muted);">Units Used:</span>
                        <strong id="previewUnits" style="color: var(--accent-cyan); font-family: var(--font-mono);">0.0</strong>
                    </div>
                    <div>
                        <span style="color: var(--text-muted);">Cost for these units:</span>
                        <strong id="previewCost" style="color: var(--accent-green); font-family: var(--font-mono);">LKR 0.00</strong>
                    </div>
                    <div>
                        <span style="color: var(--text-muted);">Previous Bill Amount:</span>
                        <strong id="previewPriorBill" style="color: var(--text-secondary); font-family: var(--font-mono);">LKR <?= number_format($currentBill['total_bill_lkr'], 2); ?></strong>
                    </div>
                    <div style="padding: 4px 10px; background: rgba(245, 158, 11, 0.15); border-radius: var(--radius-sm); border: 1px solid rgba(245, 158, 11, 0.3);">
                        <span style="color: var(--accent-amber); font-weight: 600;">New Total Bill:</span>
                        <strong id="previewProjectedBill" style="color: #fbbf24; font-family: var(--font-mono); font-size: 1rem;">LKR 0.00</strong>
                    </div>
                </div>
            </div>

            <!-- Meter Calculation Result Banner -->
            <div id="meterResultBox" style="display: none; margin-top: 18px; padding: 18px; border-radius: var(--radius-sm); background: var(--bg-surface); border: 1px solid var(--border-color); animation: toast-in 0.3s ease;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <div>
                        <span id="meterCalcTitle" style="font-weight: 700; font-size: 1rem; color: var(--accent-green);"></span>
                        <p id="meterCalcSub" style="font-size: 0.85rem; color: var(--text-secondary); margin-top: 3px;"></p>
                    </div>
                    <div style="text-align: right;">
                        <span style="font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; font-weight: 600;">New Total Bill</span>
                        <div id="meterCostDisplay" style="font-size: 1.6rem; font-weight: 800; font-family: var(--font-mono); color: var(--accent-cyan);"></div>
                    </div>
                </div>

                <!-- Anomaly Warning Sub-box if Usage Spikes > 30% -->
                <div id="meterAnomalyAlert" style="display: none; margin-top: 14px; padding: 12px 16px; border-radius: var(--radius-sm); background: rgba(239, 68, 68, 0.12); border-left: 4px solid var(--accent-red); font-size: 0.85rem; color: #fca5a5;">
                    <strong id="anomalyTitle">⚠️ High Usage Warning (+XX% higher than normal):</strong> <span id="anomalyRec"></span>
                </div>
            </div>
        </section>

        <!-- ===================================================================== -->
        <!-- Monthly Usage & Bill History (3M / 6M / 9M / 1 Year)                  -->
        <!-- ===================================================================== -->
        <section class="card" style="margin-bottom: 28px;">
            <div class="card-header" style="flex-wrap: wrap; gap: 14px;">
                <div>
                    <h3 class="card-title" style="margin-bottom: 4px;">
                        <span>📈 Monthly Usage & Bill History</span>
                    </h3>
                    <p style="color: var(--text-secondary); font-size: 0.85rem;">
                        See how much electricity, water, and money you spent over the past months.
                    </p>
                </div>

                <div style="display: flex; align-items: center; flex-wrap: wrap; gap: 10px;">
                    <!-- Metric Mode Selector -->
                    <div class="filter-btn-group" id="metricModeGroup">
                        <button type="button" class="filter-btn active" data-metric-mode="bills">🇱🇰 Bill (LKR)</button>
                        <button type="button" class="filter-btn" data-metric-mode="energy">⚡ Electricity (kWh)</button>
                        <button type="button" class="filter-btn" data-metric-mode="water">💧 Water (100L)</button>
                        <button type="button" class="filter-btn" data-metric-mode="combined">📊 Combined</button>
                    </div>

                    <!-- Time Range Filter: 3M, 6M, 9M, 1 Year -->
                    <div class="filter-btn-group" id="trendRangeGroup">
                        <button type="button" class="filter-btn" data-trend-range="3">3 Months</button>
                        <button type="button" class="filter-btn active" data-trend-range="6">6 Months</button>
                        <button type="button" class="filter-btn" data-trend-range="9">9 Months</button>
                        <button type="button" class="filter-btn" data-trend-range="12">1 Year (12M)</button>
                    </div>
                </div>
            </div>

            <!-- Historical Trend Statistical Summary Chips -->
            <div class="trend-stats-grid">
                <div class="trend-stat-chip">
                    <span class="stat-label">Average Monthly Bill</span>
                    <span class="stat-val" id="statPeriodAvg">LKR --</span>
                    <span class="stat-sub">Average spent per month</span>
                </div>
                <div class="trend-stat-chip">
                    <span class="stat-label">Highest Bill Month</span>
                    <span class="stat-val" id="statPeakMonth">LKR --</span>
                    <span class="stat-sub" id="statPeakSub">Highest amount billed</span>
                </div>
                <div class="trend-stat-chip" id="statChipDiff">
                    <span class="stat-label">Compared to Last Month</span>
                    <span class="stat-val" id="statDiffPct">0.0%</span>
                    <span class="stat-sub" id="statDiffSub">Usage change from previous month</span>
                </div>
                <div class="trend-stat-chip">
                    <span class="stat-label">Total Amount Spent</span>
                    <span class="stat-val" id="statTotalPeriod">LKR --</span>
                    <span class="stat-sub" id="statPeriodLabel">Total of selected months</span>
                </div>
            </div>

            <!-- Chart Canvas -->
            <div style="position: relative; height: 320px; width: 100%;">
                <canvas id="historicalTrendsChart"></canvas>
            </div>
        </section>

        <!-- Test Emergency Situations Panel -->
        <section class="sim-panel">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
                <div>
                    <h3 style="font-size: 1.15rem; display: flex; align-items: center; gap: 8px;">
                        <span>🧪 Test Emergency Situations (Simulation)</span>
                    </h3>
                    <p style="color: var(--text-secondary); font-size: 0.85rem;">
                        Click any button below to test how your smart home responds to emergencies like gas leaks, water leaks, fire, and power overloads.
                    </p>
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.85rem; font-weight: 600; cursor: pointer;">
                        <input type="checkbox" id="toggle-auto-stream" checked style="width: 16px; height: 16px; accent-color: var(--accent-blue);">
                        Live Sensor Updates
                    </label>
                </div>
            </div>

            <div class="sim-grid">
                <!-- Trigger 1: Normal Day -->
                <button type="button" class="btn-sim" data-sim-scenario="normal_tick">
                    <div class="btn-sim-icon">📊</div>
                    <div class="btn-sim-title">Normal Home Day</div>
                    <div class="btn-sim-desc">Test normal everyday electricity and water use.</div>
                </button>

                <!-- Trigger 2: Gas Leak Emergency -->
                <button type="button" class="btn-sim hazard" data-sim-scenario="gas_leak">
                    <div class="btn-sim-icon">☣️</div>
                    <div class="btn-sim-title" style="color: var(--accent-red);">Gas Leak Emergency</div>
                    <div class="btn-sim-desc">Test automatic gas shutoff valve when gas leaks.</div>
                </button>

                <!-- Trigger 3: Fire Emergency -->
                <button type="button" class="btn-sim hazard" data-sim-scenario="fire_hazard">
                    <div class="btn-sim-icon">🔥</div>
                    <div class="btn-sim-title" style="color: var(--accent-red);">Fire Emergency</div>
                    <div class="btn-sim-desc">Test smoke alarm and automatic exhaust fan.</div>
                </button>

                <!-- Trigger 4: Water Leak Emergency -->
                <button type="button" class="btn-sim warning" data-sim-scenario="water_rupture">
                    <div class="btn-sim-icon">💧</div>
                    <div class="btn-sim-title" style="color: #38bdf8;">Water Leak Emergency</div>
                    <div class="btn-sim-desc">Test automatic water shutoff when pipes leak.</div>
                </button>

                <!-- Trigger 5: Electricity Overload -->
                <button type="button" class="btn-sim warning" data-sim-scenario="power_surge">
                    <div class="btn-sim-icon">⚡</div>
                    <div class="btn-sim-title" style="color: var(--accent-amber);">Electricity Overload</div>
                    <div class="btn-sim-desc">Test automatic breaker trip to prevent electrical fire.</div>
                </button>

                <!-- Trigger 6: Reset to Normal -->
                <button type="button" class="btn-sim restore" data-sim-scenario="reset_normal" style="background: rgba(16, 185, 129, 0.08); border-color: rgba(16, 185, 129, 0.3);">
                    <div class="btn-sim-icon">✅</div>
                    <div class="btn-sim-title" style="color: var(--accent-green);">Reset to Normal</div>
                    <div class="btn-sim-desc">Reopen all valves and clear all safety warnings.</div>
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
                            <span>⚡ Electricity Usage (Watts)</span>
                        </h3>
                        <span style="font-size: 0.8rem; color: var(--text-muted); font-family: var(--font-mono);">
                            Updates every 3s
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
                            <span>💧 Water Flow & Kitchen Gas Levels</span>
                        </h3>
                        <span style="font-size: 0.8rem; color: var(--text-muted); font-family: var(--font-mono);">
                            Live stream
                        </span>
                    </div>
                    <div class="chart-container">
                        <canvas id="resourceFlowChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Right Column: Emergency Safety Valves & Switches -->
            <div style="display: flex; flex-direction: column; gap: 24px;">
                <!-- Actuators Panel -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>🎛️ Emergency Safety Valves & Switches</span>
                        </h3>
                        <span class="status-pill" style="font-size: 0.75rem;">Auto Protection On</span>
                    </div>
                    <div class="actuators-list">
                        <?php foreach ($actuators as $act): ?>
                            <?php 
                                $friendlyTitle = $friendlyActuatorNames[$act['control_type']] ?? $act['control_name'];
                                $isOpen = ($act['state'] === 'OPEN' || $act['state'] === 'ON');
                            ?>
                            <div class="actuator-item">
                                <div class="actuator-info">
                                    <span class="actuator-name"><?= sanitize($friendlyTitle); ?></span>
                                    <span class="actuator-desc"><?= sanitize($act['last_action']); ?></span>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span id="actuator-state-<?= $act['control_type']; ?>" class="switch-btn <?= $isOpen ? 'state-on' : 'state-off'; ?>">
                                        <?= $act['state']; ?>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-secondary" data-actuator-type="<?= $act['control_type']; ?>">
                                        <?= $isOpen ? 'Turn Off / Close' : 'Turn On / Open'; ?>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Active Safety Warnings -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>🚨 Active Safety Warnings</span>
                        </h3>
                    </div>
                    <div class="alerts-list" id="active-alerts-list">
                        <div style="text-align:center; padding: 20px; color: var(--text-muted); font-size: 0.85rem;">
                            Checking for safety warnings...
                        </div>
                    </div>
                </div>

                <!-- Past Safety Events -->
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">
                            <span>📜 Past Safety Events (Resolved)</span>
                        </h3>
                    </div>
                    <div class="alerts-list" id="resolved-alerts-list">
                        <div style="text-align:center; padding: 20px; color: var(--text-muted); font-size: 0.85rem;">
                            Loading past events...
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
                <strong>Smart Home Resource & Safety Guardian</strong> &copy; <?= date('Y'); ?>. NIBM HNDSE Emerging Technologies Coursework.
            </div>
            <div style="display: flex; gap: 16px;">
                <a href="api/sensor_data.php?action=telemetry" target="_blank">Raw Telemetry JSON</a>
                <a href="README.md" target="_blank">Architecture Summary</a>
            </div>
        </div>
    </footer>

    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script src="assets/js/dashboard.js"></script>
    <script>
        // State for Dynamic Meter Auto-Billing & Trends
        let meterBillingState = {
            previousReadings: { ELECTRICITY: 1425.0, WATER: 4850.0, GAS: 210.0 },
            tariffs: { ELECTRICITY: 40.0, WATER: 12.0, GAS: 45.0 },
            currentTotalBill: <?= (float)$currentBill['total_bill_lkr']; ?>,
            trendRange: 6,
            metricMode: 'bills',
            trendData: null
        };

        let trendChartInstance = null;

        // Initialize previous readings & historical trend chart on page load
        async function fetchPreviousReadingsAndTrends() {
            try {
                const res = await fetch('api/calculate_bill.php');
                const data = await res.json();
                if (data.status === 'success') {
                    meterBillingState.previousReadings = data.previous_readings;
                    meterBillingState.tariffs = data.tariffs;
                    meterBillingState.currentTotalBill = data.current_monthly_bill.total_bill_lkr;
                    meterBillingState.trendData = data.initial_trends;

                    onUtilityTypeChange();
                    renderHistoricalTrendsChart(data.initial_trends);
                }
            } catch (e) {
                console.warn('Could not fetch initial billing data:', e);
                onUtilityTypeChange();
            }
        }

        // Fetch Trends for specific range (3, 6, 9, 12 months)
        async function fetchTrends(rangeMonths) {
            meterBillingState.trendRange = rangeMonths;
            try {
                const res = await fetch(`api/calculate_bill.php?action=trends&range=${rangeMonths}`);
                const data = await res.json();
                if (data.status === 'success') {
                    meterBillingState.trendData = data.trends;
                    renderHistoricalTrendsChart(data.trends);
                }
            } catch (err) {
                console.error('Failed to fetch historical trends:', err);
            }
        }

        function onUtilityTypeChange() {
            const type = document.getElementById('utilityType').value;
            const prev = meterBillingState.previousReadings[type] || 0.0;
            const rate = meterBillingState.tariffs[type] || 40.0;
            const unitName = type === 'ELECTRICITY' ? 'kWh' : (type === 'WATER' ? '100 Liters' : 'Units');

            document.getElementById('unitLabelSpan').textContent = unitName;
            document.getElementById('prevReadingBadge').textContent = `Last: ${Number(prev).toFixed(1)} ${type === 'ELECTRICITY' ? 'kWh' : 'Units'}`;

            const unitsInput = document.getElementById('unitsConsumedInput');
            const dialInput  = document.getElementById('currentMeterReading');

            // Default suggestion: 25 units
            const defaultUnits = 25.0;
            unitsInput.value = defaultUnits.toFixed(1);
            dialInput.value  = (prev + defaultUnits).toFixed(1);

            calculateLivePreview(defaultUnits);
        }

        function onUnitsInput(val) {
            const units = parseFloat(val);
            const type = document.getElementById('utilityType').value;
            const prev = meterBillingState.previousReadings[type] || 0.0;
            const dialInput = document.getElementById('currentMeterReading');

            if (!isNaN(units) && units > 0) {
                dialInput.value = (prev + units).toFixed(1);
                calculateLivePreview(units);
            } else {
                document.getElementById('meterLivePreview').style.display = 'none';
            }
        }

        function onReadingInput(val) {
            const current = parseFloat(val);
            const type = document.getElementById('utilityType').value;
            const prev = meterBillingState.previousReadings[type] || 0.0;
            const unitsInput = document.getElementById('unitsConsumedInput');

            if (!isNaN(current) && current > prev) {
                const units = current - prev;
                unitsInput.value = units.toFixed(1);
                calculateLivePreview(units);
            } else {
                document.getElementById('meterLivePreview').style.display = 'none';
            }
        }

        function calculateLivePreview(units) {
            const type = document.getElementById('utilityType').value;
            const rate = meterBillingState.tariffs[type] || 40.0;
            const previewBox = document.getElementById('meterLivePreview');

            const addedCost = units * rate;
            const projectedBill = meterBillingState.currentTotalBill + addedCost;
            const unitName = type === 'ELECTRICITY' ? 'kWh' : (type === 'WATER' ? '100L' : 'Units');

            previewBox.style.display = 'block';
            document.getElementById('previewUnits').textContent = `${units.toFixed(1)} ${unitName}`;
            document.getElementById('previewCost').textContent = `+ LKR ${addedCost.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            document.getElementById('previewPriorBill').textContent = `LKR ${meterBillingState.currentTotalBill.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
            document.getElementById('previewProjectedBill').textContent = `LKR ${projectedBill.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
        }

        // Handle AJAX Submit to Add Units into Monthly Bill
        async function calculateAndLoadBill(e) {
            e.preventDefault();
            const btn = document.getElementById('btnCalculateBill');
            btn.disabled = true;
            btn.textContent = 'Calculating...';

            const payload = {
                utility_type: document.getElementById('utilityType').value,
                units_consumed: document.getElementById('unitsConsumedInput').value,
                current_reading: document.getElementById('currentMeterReading').value,
                reading_date: document.getElementById('readingDate').value,
                trend_range: meterBillingState.trendRange
            };

            try {
                const res = await fetch('api/calculate_bill.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                if (data.status === 'success') {
                    // Update state
                    meterBillingState.previousReadings[data.new_entry.utility_type] = data.new_entry.current_reading;
                    meterBillingState.currentTotalBill = data.cumulative_bill.cumulative_total_bill_lkr;

                    // Display Output Banner
                    const resultBox = document.getElementById('meterResultBox');
                    resultBox.style.display = 'block';

                    document.getElementById('meterCalcTitle').textContent = `✓ Successfully added ${data.new_entry.units_consumed} ${data.new_entry.utility_type} units to your Monthly Bill!`;
                    document.getElementById('meterCalcSub').textContent = `Previous: ${data.new_entry.previous_reading} ➔ New: ${data.new_entry.current_reading} | Added Cost: LKR ${Number(data.new_entry.added_cost_lkr).toFixed(2)} | Previous Total: LKR ${Number(data.cumulative_bill.prior_bill_lkr).toFixed(2)}`;
                    document.getElementById('meterCostDisplay').textContent = `LKR ${Number(data.cumulative_bill.cumulative_total_bill_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;

                    // Animate Cumulative Bill Card on Dashboard
                    const billCard = document.getElementById('cardMonthlyBill');
                    const billVal = document.getElementById('metric-bill-val');
                    billVal.textContent = `LKR ${Number(data.cumulative_bill.cumulative_total_bill_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
                    document.getElementById('metric-bill-status').textContent = data.cumulative_bill.bill_status;

                    if (billCard) {
                        billCard.style.boxShadow = '0 0 25px rgba(16, 185, 129, 0.45)';
                        billCard.style.borderColor = 'var(--accent-green)';
                        setTimeout(() => {
                            billCard.style.boxShadow = '';
                            billCard.style.borderColor = '';
                        }, 2200);
                    }

                    // Anomaly Banner
                    const anomalyBox = document.getElementById('meterAnomalyAlert');
                    if (data.ai_analysis.anomaly_detected) {
                        anomalyBox.style.display = 'block';
                        document.getElementById('anomalyTitle').textContent = `⚠️ High Usage Warning (+${data.ai_analysis.spike_percentage}% higher than normal):`;
                        document.getElementById('anomalyRec').textContent = data.ai_analysis.recommendation;
                    } else {
                        anomalyBox.style.display = 'none';
                    }

                    // Re-render historical trends chart immediately with updated data
                    if (data.updated_trends) {
                        meterBillingState.trendData = data.updated_trends;
                        renderHistoricalTrendsChart(data.updated_trends);
                    }

                    // Refresh input suggestions
                    onUtilityTypeChange();

                    if (window.SHG) {
                        window.SHG.showToast(data.message, data.ai_analysis.anomaly_detected ? 'error' : 'success');
                        window.SHG.fetchTelemetry();
                    }
                } else {
                    alert('Calculation Error: ' + data.message);
                }
            } catch (err) {
                alert('Connection Error: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Add to My Bill →';
            }
        }

        // =====================================================================
        // Chart.js Historical Trends Rendering (3M, 6M, 9M, 1 Year)
        // =====================================================================
        function renderHistoricalTrendsChart(trends) {
            if (!trends || !trends.labels) return;

            const canvas = document.getElementById('historicalTrendsChart');
            if (!canvas) return;

            // 1. Update Statistical Chips
            const stats = trends.stats || {};
            document.getElementById('statPeriodAvg').textContent = `LKR ${Number(stats.average_bill_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            document.getElementById('statPeakMonth').textContent = `LKR ${Number(stats.peak_bill_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            document.getElementById('statTotalPeriod').textContent = `LKR ${Number(stats.total_period_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            document.getElementById('statPeriodLabel').textContent = `Total across ${trends.range_months} months`;

            const diffChip = document.getElementById('statChipDiff');
            const diffVal  = document.getElementById('statDiffPct');
            const diffPct  = stats.diff_pct_from_prev || 0.0;

            if (diffPct > 0) {
                diffVal.textContent = `+${diffPct}% ↑`;
                diffChip.className = 'trend-stat-chip positive';
            } else if (diffPct < 0) {
                diffVal.textContent = `${diffPct}% ↓`;
                diffChip.className = 'trend-stat-chip negative';
            } else {
                diffVal.textContent = `0.0%`;
                diffChip.className = 'trend-stat-chip';
            }

            // 2. Render / Update Chart.js
            const isDark = (document.documentElement.getAttribute('data-theme') || 'dark') === 'dark';
            const gridColor = isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(0, 0, 0, 0.06)';
            const textColor = isDark ? '#9ca3af' : '#64748b';

            const ctx = canvas.getContext('2d');
            const mode = meterBillingState.metricMode;

            let datasets = [];

            if (mode === 'bills') {
                const billGradient = ctx.createLinearGradient(0, 0, 0, 300);
                billGradient.addColorStop(0, 'rgba(139, 92, 246, 0.45)');
                billGradient.addColorStop(1, 'rgba(139, 92, 246, 0.02)');

                datasets = [{
                    label: 'Total Bill (LKR)',
                    type: 'line',
                    data: trends.bills_lkr,
                    borderColor: '#8b5cf6',
                    borderWidth: 3,
                    backgroundColor: billGradient,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 5,
                    pointHoverRadius: 8,
                    pointBackgroundColor: '#a78bfa'
                }];
            } else if (mode === 'energy') {
                const energyGradient = ctx.createLinearGradient(0, 0, 0, 300);
                energyGradient.addColorStop(0, 'rgba(59, 130, 246, 0.45)');
                energyGradient.addColorStop(1, 'rgba(59, 130, 246, 0.02)');

                datasets = [{
                    label: 'Electricity (kWh)',
                    type: 'bar',
                    data: trends.energy_kwh,
                    backgroundColor: 'rgba(59, 130, 246, 0.65)',
                    borderColor: '#3b82f6',
                    borderWidth: 1.5,
                    borderRadius: 6
                }];
            } else if (mode === 'water') {
                datasets = [{
                    label: 'Water (100 Liters)',
                    type: 'bar',
                    data: trends.water_liters.map(v => (v / 100).toFixed(1)),
                    backgroundColor: 'rgba(2, 132, 199, 0.65)',
                    borderColor: '#0284c7',
                    borderWidth: 1.5,
                    borderRadius: 6
                }];
            } else {
                // Combined View: Bill as Line, Energy as Bar
                datasets = [
                    {
                        label: 'Total Bill (LKR)',
                        type: 'line',
                        data: trends.bills_lkr,
                        borderColor: '#8b5cf6',
                        borderWidth: 2.5,
                        tension: 0.35,
                        pointRadius: 4,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Electricity (kWh)',
                        type: 'bar',
                        data: trends.energy_kwh,
                        backgroundColor: 'rgba(59, 130, 246, 0.45)',
                        borderColor: '#3b82f6',
                        borderWidth: 1,
                        borderRadius: 6,
                        yAxisID: 'y1'
                    }
                ];
            }

            if (trendChartInstance) {
                trendChartInstance.destroy();
            }

            trendChartInstance = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: trends.labels,
                    datasets: datasets
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: 600 },
                    plugins: {
                        legend: {
                            display: true,
                            labels: { color: textColor, font: { family: "'Plus Jakarta Sans', sans-serif" } }
                        },
                        tooltip: {
                            backgroundColor: isDark ? '#1f2937' : '#ffffff',
                            titleColor: isDark ? '#f9fafb' : '#0f172a',
                            bodyColor: isDark ? '#d1d5db' : '#334155',
                            borderColor: isDark ? 'rgba(255, 255, 255, 0.1)' : 'rgba(0,0,0,0.1)',
                            borderWidth: 1,
                            padding: 12,
                            callbacks: {
                                label: function(context) {
                                    const val = context.parsed.y;
                                    if (context.dataset.label.includes('LKR')) {
                                        return `${context.dataset.label}: LKR ${Number(val).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
                                    }
                                    return `${context.dataset.label}: ${val}`;
                                }
                            }
                        }
                    },
                    scales: {
                        x: {
                            grid: { color: gridColor },
                            ticks: { color: textColor }
                        },
                        y: {
                            position: 'left',
                            grid: { color: gridColor },
                            ticks: {
                                color: textColor,
                                callback: function(val) {
                                    return mode === 'bills' || mode === 'combined' ? 'LKR ' + Number(val).toLocaleString() : val;
                                }
                            }
                        },
                        ...(mode === 'combined' ? {
                            y1: {
                                position: 'right',
                                grid: { drawOnChartArea: false },
                                ticks: { color: textColor, callback: (v) => v + ' kWh' }
                            }
                        } : {})
                    }
                }
            });
        }

        // Setup Filter Buttons for Range (3M, 6M, 9M, 1 Year) & Metric Modes
        function setupTrendControls() {
            // Range buttons
            const rangeBtns = document.querySelectorAll('#trendRangeGroup [data-trend-range]');
            rangeBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    rangeBtns.forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    const range = parseInt(this.getAttribute('data-trend-range'), 10);
                    fetchTrends(range);
                });
            });

            // Metric mode buttons
            const modeBtns = document.querySelectorAll('#metricModeGroup [data-metric-mode]');
            modeBtns.forEach(btn => {
                btn.addEventListener('click', function() {
                    modeBtns.forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    meterBillingState.metricMode = this.getAttribute('data-metric-mode');
                    renderHistoricalTrendsChart(meterBillingState.trendData);
                });
            });
        }

        document.addEventListener('DOMContentLoaded', () => {
            fetchPreviousReadingsAndTrends();
            setupTrendControls();
        });
    </script>
</body>
</html>
