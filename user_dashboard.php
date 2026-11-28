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

            <div class="nav-actions" style="flex-wrap: wrap; gap: 8px;">
                <a href="#meterBillingSection" class="btn btn-primary btn-sm" style="font-weight: 700; background: linear-gradient(135deg, #0284c7, #2563eb); border: none; box-shadow: 0 0 12px rgba(37, 99, 235, 0.4);">
                    🔢 Bill Calculator
                </a>
                <button type="button" class="btn-icon" id="btnToggleAudio" title="Hazard Siren Audio (Click to Mute/Unmute)" onclick="toggleAudioAlarm()">🔊</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('budgetModal')" title="Set Monthly Budget Target">🎯 Budget</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('faqModal')" title="Help & FAQ">❓ FAQ</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('supportModal')" title="Emergency Hotline & Support">📞 SOS</button>
                <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('profileModal')" title="My Profile & Password">👤 Profile</button>
                <div style="display: flex; align-items: center; gap: 8px; font-size: 0.82rem; padding: 4px 10px; background: rgba(0,0,0,0.2); border-radius: var(--radius-sm);">
                    <span style="font-weight: 700; color: var(--text-primary);"><?= sanitize($user['name']); ?></span>
                    <span style="color: var(--text-muted);">|</span>
                    <span style="color: var(--accent-cyan); font-family: var(--font-mono); font-size: 0.78rem;"><?= sanitize($user['home_name']); ?></span>
                    <?php if ($user['role'] === 'admin'): ?>
                        <a href="admin_dashboard.php" class="btn btn-secondary btn-sm" style="margin-left: 4px; padding: 2px 8px; font-size: 0.72rem;">Admin Console</a>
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
            <div class="metric-card temp" id="cardMonthlyBill" style="display: flex; flex-direction: column; justify-content: space-between;">
                <div>
                    <div class="metric-header">
                        <span class="metric-label">This Month's Total Bill</span>
                        <div class="metric-icon-box" style="color: #8b5cf6; background: rgba(139, 92, 246, 0.12);">🇱🇰</div>
                    </div>
                    <div class="metric-value-box">
                        <span class="metric-value" id="metric-bill-val">LKR <?= number_format($currentBill['total_bill_lkr'], 2); ?></span>
                    </div>
                    <div class="metric-footer" style="flex-wrap: wrap; gap: 4px;">
                        <span>Status: <strong id="metric-bill-status"><?= $currentBill['bill_status']; ?></strong></span>
                        <span style="color: var(--accent-cyan); font-family: var(--font-mono); font-weight: 600;"><?= $billingMonth; ?></span>
                    </div>
                </div>

                <!-- Instant Payment & Invoice Action Buttons -->
                <div style="display: flex; gap: 8px; margin-top: 12px; width: 100%;">
                    <button type="button" id="btnPayBill" onclick="openPaymentModal()" class="btn btn-primary btn-sm" style="flex: 1; padding: 6px 10px; font-weight: 700; background: linear-gradient(135deg, #10b981, #059669); border: none; box-shadow: 0 0 10px rgba(16, 185, 129, 0.3);">
                        💳 Pay Bill
                    </button>
                    <button type="button" onclick="openInvoiceModal()" class="btn btn-secondary btn-sm" style="padding: 6px 12px; font-weight: 600;" title="Print Official Statement">
                        🖨️ Invoice
                    </button>
                </div>
            </div>
        </div>

        <!-- Monthly Budget Target & Live Tracking Bar -->
        <div id="budgetTrackerCard" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; background: rgba(15, 23, 42, 0.45); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 14px 18px; margin-bottom: 24px;">
            <div style="display: flex; align-items: center; gap: 12px;">
                <span style="font-size: 1.5rem;">🎯</span>
                <div>
                    <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong style="font-size: 0.95rem;">Monthly Utility Budget Target:</strong>
                        <span id="displayBudgetLimit" style="font-family: var(--font-mono); font-weight: 700; color: var(--accent-cyan);">LKR 15,000.00</span>
                        <button type="button" onclick="openBudgetModal()" class="btn btn-secondary btn-sm" style="padding: 2px 8px; font-size: 0.72rem;">✏️ Set Limit</button>
                    </div>
                    <div style="font-size: 0.8rem; color: var(--text-secondary); margin-top: 2px;">
                        <span id="budgetStatusNotice">Track and control your monthly utility spending against your target.</span>
                    </div>
                </div>
            </div>
            <div id="budgetProgressBadge" class="status-pill" style="font-size: 0.8rem; padding: 4px 12px; font-weight: 700;">
                <span id="budgetPercentageText">0% of Budget</span>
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

        // ==============================================================================
        // MODAL MANAGEMENT & ADVANCED ENTERPRISE UTILITY FEATURES
        // ==============================================================================
        let currentBudgetLimit = 15000.0;
        let currentTotalBillLkr = <?= (float)$currentBill['total_bill_lkr']; ?>;
        let audioAlarmActive = true;
        let webAudioCtx = null;
        let sirenOsc = null;
        let sirenIntervalId = null;

        function openModal(modalId) {
            const el = document.getElementById(modalId);
            if (el) el.classList.add('active');
        }

        function closeModal(modalId) {
            const el = document.getElementById(modalId);
            if (el) el.classList.remove('active');
        }

        // Close on escape key
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.active').forEach(m => m.classList.remove('active'));
            }
        });

        // 1. Audible Hazard Siren Web Audio API
        function toggleAudioAlarm() {
            audioAlarmActive = !audioAlarmActive;
            const btn = document.getElementById('btnToggleAudio');
            if (btn) {
                btn.textContent = audioAlarmActive ? '🔊' : '🔇';
                btn.title = audioAlarmActive ? 'Hazard Siren Audio: Active (Click to Mute)' : 'Hazard Siren Audio: Muted';
            }
            if (!audioAlarmActive) {
                stopHazardSiren();
            }
        }

        function startHazardSiren() {
            if (!audioAlarmActive) return;
            try {
                if (!webAudioCtx) {
                    webAudioCtx = new (window.AudioContext || window.webkitAudioContext)();
                }
                if (webAudioCtx.state === 'suspended') {
                    webAudioCtx.resume();
                }
                if (sirenIntervalId) return;

                let highTone = true;
                const beep = () => {
                    if (!audioAlarmActive || !webAudioCtx) return;
                    const osc = webAudioCtx.createOscillator();
                    const gain = webAudioCtx.createGain();
                    osc.type = 'sawtooth';
                    osc.frequency.setValueAtTime(highTone ? 880 : 620, webAudioCtx.currentTime);
                    gain.gain.setValueAtTime(0.08, webAudioCtx.currentTime);
                    gain.gain.exponentialRampToValueAtTime(0.005, webAudioCtx.currentTime + 0.26);
                    osc.connect(gain);
                    gain.connect(webAudioCtx.destination);
                    osc.start();
                    osc.stop(webAudioCtx.currentTime + 0.28);
                    highTone = !highTone;
                };

                beep();
                sirenIntervalId = setInterval(beep, 300);
            } catch (err) {
                console.warn('Audio Siren Error:', err);
            }
        }

        function stopHazardSiren() {
            if (sirenIntervalId) {
                clearInterval(sirenIntervalId);
                sirenIntervalId = null;
            }
        }

        window.startHazardSiren = startHazardSiren;
        window.stopHazardSiren = stopHazardSiren;

        // 2. Budget Limit Management
        function openBudgetModal() {
            document.getElementById('inputBudgetLimit').value = currentBudgetLimit;
            openModal('budgetModal');
        }

        async function submitBudgetLimit(e) {
            e.preventDefault();
            const val = parseFloat(document.getElementById('inputBudgetLimit').value) || 15000.0;
            try {
                const res = await fetch('api/calculate_bill.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'update_budget', budget_limit: val })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    currentBudgetLimit = val;
                    updateBudgetDisplay(currentBudgetLimit, currentTotalBillLkr);
                    closeModal('budgetModal');
                    alert('Monthly budget limit updated to LKR ' + val.toLocaleString('en-US', { minimumFractionDigits: 2 }));
                } else {
                    alert('Error: ' + data.message);
                }
            } catch (err) {
                alert('Communication error updating budget: ' + err.message);
            }
        }

        function updateBudgetDisplay(budgetLimit, totalBill) {
            const displayEl = document.getElementById('displayBudgetLimit');
            const badgeEl = document.getElementById('budgetProgressBadge');
            const noticeEl = document.getElementById('budgetStatusNotice');
            if (!displayEl || !badgeEl) return;

            displayEl.textContent = 'LKR ' + Number(budgetLimit).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            const pct = budgetLimit > 0 ? ((totalBill / budgetLimit) * 100).toFixed(1) : 0;
            const diff = totalBill - budgetLimit;

            if (diff > 0) {
                badgeEl.className = 'status-pill hazard';
                badgeEl.textContent = `⚠️ Over Budget: ${pct}% (+LKR ${diff.toLocaleString('en-US', { minimumFractionDigits: 2 })})`;
                noticeEl.textContent = 'Attention: Your spending has surpassed your configured monthly budget target.';
                noticeEl.style.color = 'var(--accent-red)';
            } else if (pct >= 80) {
                badgeEl.className = 'status-pill warning';
                badgeEl.textContent = `⚡ Approaching Limit: ${pct}%`;
                noticeEl.textContent = 'Caution: You have utilized ' + pct + '% of your monthly utility allocation.';
                noticeEl.style.color = 'var(--accent-amber)';
            } else {
                badgeEl.className = 'status-pill';
                badgeEl.style.background = 'rgba(16, 185, 129, 0.15)';
                badgeEl.style.color = 'var(--accent-green)';
                badgeEl.style.borderColor = 'rgba(16, 185, 129, 0.35)';
                badgeEl.textContent = `✓ On Target: ${pct}% of Budget`;
                noticeEl.textContent = 'Good conservation: Spending remains safely within your configured target.';
                noticeEl.style.color = 'var(--text-secondary)';
            }
        }

        // 3. Bill Payment Simulation
        function openPaymentModal() {
            document.getElementById('payModalAmount').textContent = 'LKR ' + Number(currentTotalBillLkr).toLocaleString('en-US', { minimumFractionDigits: 2 });
            document.getElementById('paymentSuccessBox').style.display = 'none';
            document.getElementById('paymentForm').style.display = 'block';
            openModal('payBillModal');
        }

        async function processBillPayment(e) {
            e.preventDefault();
            const btn = document.getElementById('btnSubmitPayment');
            btn.disabled = true;
            btn.textContent = 'Processing Payment...';

            try {
                const res = await fetch('api/calculate_bill.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'pay_bill',
                        payment_method: document.querySelector('input[name="payment_method"]:checked').value,
                        card_last4: (document.getElementById('cardNumber').value.slice(-4) || '8892')
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    document.getElementById('paymentForm').style.display = 'none';
                    document.getElementById('paymentSuccessBox').style.display = 'block';
                    document.getElementById('receiptTxnRef').textContent = data.receipt.transaction_ref;
                    document.getElementById('receiptAmount').textContent = 'LKR ' + Number(data.receipt.amount_paid_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 });
                    document.getElementById('receiptPaidAt').textContent = data.receipt.paid_at;

                    // Update main dashboard UI
                    const statusEl = document.getElementById('metric-bill-status');
                    if (statusEl) {
                        statusEl.textContent = 'PAID';
                        statusEl.style.color = 'var(--accent-green)';
                    }
                    const payBtn = document.getElementById('btnPayBill');
                    if (payBtn) {
                        payBtn.textContent = '✓ Settled';
                        payBtn.style.background = 'rgba(16, 185, 129, 0.2)';
                        payBtn.style.color = 'var(--accent-green)';
                    }
                    fetchTrends(meterBillingState.currentRange || 6);
                } else {
                    alert('Payment Error: ' + data.message);
                }
            } catch (err) {
                alert('Payment submission error: ' + err.message);
            } finally {
                btn.disabled = false;
                btn.textContent = 'Confirm & Settle Payment Now';
            }
        }

        // 4. Official Printable Invoice Statement
        async function openInvoiceModal() {
            try {
                const res = await fetch('api/calculate_bill.php?action=invoice_data');
                const data = await res.json();
                if (data.status !== 'success') {
                    alert('Unable to load invoice: ' + data.message);
                    return;
                }

                const inv = data.invoice;
                document.getElementById('invNumber').textContent = inv.invoice_no;
                document.getElementById('invResidentName').textContent = inv.resident.resident_name;
                document.getElementById('invSanctuaryName').textContent = inv.resident.home_name + ' (Home #' + inv.resident.home_id + ')';
                document.getElementById('invLocation').textContent = inv.resident.location;
                document.getElementById('invPhone').textContent = 'Phone: ' + (inv.resident.phone || '+94 77 123 4567');
                document.getElementById('invMonthFormatted').textContent = inv.month_formatted;
                document.getElementById('invIssueDate').textContent = inv.issue_date;
                document.getElementById('invDueDate').textContent = inv.due_date;
                document.getElementById('invGrandTotal').textContent = 'LKR ' + Number(inv.grand_total_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 });

                const stamp = document.getElementById('invoiceStatusStamp');
                if (inv.bill_status === 'PAID') {
                    stamp.textContent = '✓ PAID';
                    stamp.style.color = '#10b981';
                    stamp.style.borderColor = '#10b981';
                    document.getElementById('invTxnNote').textContent = `Settled on ${inv.paid_at || 'Online'} | Ref: ${inv.transaction_ref || 'N/A'}`;
                } else {
                    stamp.textContent = inv.bill_status === 'EXCEEDED' ? '⚠️ OVERDUE' : 'UNPAID';
                    stamp.style.color = '#ef4444';
                    stamp.style.borderColor = '#ef4444';
                    document.getElementById('invTxnNote').textContent = 'Pay via Resident Dashboard or Smart Guardian portal before due date.';
                }

                // Render Itemized Rows
                const tbody = document.getElementById('invItemsBody');
                if (tbody && inv.items && inv.items.length > 0) {
                    let html = '';
                    inv.items.forEach(it => {
                        html += `
                            <tr style="border-bottom: 1px solid #e2e8f0;">
                                <td style="padding: 10px 12px;"><strong>${it.utility}</strong> Service</td>
                                <td style="padding: 10px 12px; text-align: center;">${Number(it.units).toFixed(1)} ${it.unit_label}</td>
                                <td style="padding: 10px 12px; text-align: right;">LKR ${Number(it.rate_lkr).toFixed(2)}</td>
                                <td style="padding: 10px 12px; text-align: right; font-weight: 700;">LKR ${Number(it.cost_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 })}</td>
                            </tr>
                        `;
                    });
                    html += `
                        <tr style="border-bottom: 1px solid #e2e8f0; color: #64748b;">
                            <td style="padding: 10px 12px;">Infrastructure & Cyber-Physical Telemetry Surcharge</td>
                            <td style="padding: 10px 12px; text-align: center;">Fixed</td>
                            <td style="padding: 10px 12px; text-align: right;">LKR 250.00</td>
                            <td style="padding: 10px 12px; text-align: right; font-weight: 700;">LKR 250.00</td>
                        </tr>
                    `;
                    tbody.innerHTML = html;
                }

                openModal('invoiceModal');
            } catch (err) {
                alert('Failed to load invoice: ' + err.message);
            }
        }

        function printInvoice() {
            window.print();
        }

        // 5. Profile Update
        async function submitProfileUpdate(e) {
            e.preventDefault();
            const name = document.getElementById('profileName').value;
            const phone = document.getElementById('profilePhone').value;
            const currPass = document.getElementById('currentPass').value;
            const newPass = document.getElementById('newPass').value;

            try {
                const res = await fetch('api/calculate_bill.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_profile',
                        name: name,
                        phone: phone,
                        current_password: currPass,
                        new_password: newPass
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    alert('Profile updated successfully!');
                    closeModal('profileModal');
                } else {
                    alert('Update failed: ' + data.message);
                }
            } catch (err) {
                alert('Profile update error: ' + err.message);
            }
        }

        // 6. Support Ticket Submission
        function submitSupportTicket(e) {
            e.preventDefault();
            const subject = document.getElementById('supportSubject').value;
            const priority = document.getElementById('supportPriority').value;
            const ref = 'TKT-SHG-' + Math.floor(100000 + Math.random() * 900000);
            alert(`Support Request Dispatched!\n\nTicket Ref: ${ref}\nPriority: ${priority}\nSubject: ${subject}\n\nOur Central Operations Command has logged your request.`);
            closeModal('supportModal');
            document.getElementById('supportSubject').value = '';
            document.getElementById('supportDesc').value = '';
        }

        // Hook initial budget display
        document.addEventListener('DOMContentLoaded', () => {
            updateBudgetDisplay(currentBudgetLimit, currentTotalBillLkr);
        });
    </script>

    <!-- ============================================================================== -->
    <!-- MODAL DIALOGS SYSTEM                                                           -->
    <!-- ============================================================================== -->

    <!-- 1. Online Bill Payment Modal -->
    <div class="modal-backdrop" id="payBillModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3>💳 Settle Monthly Utility Bill</h3>
                <button type="button" class="modal-close" onclick="closeModal('payBillModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div style="background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.25); border-radius: var(--radius-md); padding: 16px; margin-bottom: 20px; text-align: center;">
                    <span style="font-size: 0.8rem; color: var(--text-muted); text-transform: uppercase; font-weight: 700;">Outstanding Balance</span>
                    <div id="payModalAmount" style="font-size: 2rem; font-weight: 800; font-family: var(--font-mono); color: var(--accent-cyan); margin: 4px 0;">
                        LKR <?= number_format($currentBill['total_bill_lkr'], 2); ?>
                    </div>
                    <span id="payModalMonth" style="font-size: 0.85rem; color: var(--text-secondary);">Billing Period: <?= $billingMonth; ?></span>
                </div>

                <form id="paymentForm" onsubmit="processBillPayment(event)">
                    <div class="form-group">
                        <label class="form-label">Payment Gateway</label>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px;">
                            <label style="display: flex; align-items: center; gap: 8px; padding: 10px; border: 1px solid var(--accent-blue); border-radius: var(--radius-sm); cursor: pointer; background: rgba(59, 130, 246, 0.1);">
                                <input type="radio" name="payment_method" value="VISA" checked>
                                <span>💳 Visa / Mastercard</span>
                            </label>
                            <label style="display: flex; align-items: center; gap: 8px; padding: 10px; border: 1px solid var(--border-color); border-radius: var(--radius-sm); cursor: pointer;">
                                <input type="radio" name="payment_method" value="LANKAPAY">
                                <span>🇱🇰 LankaPay / CEB</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="cardholderName">Cardholder Name</label>
                        <input type="text" id="cardholderName" class="form-control" value="<?= sanitize($user['name']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="cardNumber">Card Number (Mock Sandbox)</label>
                        <input type="text" id="cardNumber" class="form-control" value="4532 8820 9912 8892" required>
                    </div>

                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                        <div class="form-group">
                            <label class="form-label" for="cardExpiry">Expiry Date</label>
                            <input type="text" id="cardExpiry" class="form-control" value="12/28" placeholder="MM/YY" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="cardCvv">CVV Code</label>
                            <input type="password" id="cardCvv" class="form-control" value="882" maxlength="3" required>
                        </div>
                    </div>

                    <div style="font-size: 0.75rem; color: var(--text-muted); display: flex; align-items: center; gap: 6px; margin-bottom: 20px;">
                        🔒 <span>256-Bit SSL Encrypted Mock Gateway for Academic Evaluation.</span>
                    </div>

                    <button type="submit" id="btnSubmitPayment" class="btn btn-primary" style="width: 100%; padding: 12px; font-weight: 700; background: linear-gradient(135deg, #10b981, #059669); border: none;">
                        Confirm & Settle Payment Now
                    </button>
                </form>

                <!-- Payment Success Receipt View -->
                <div id="paymentSuccessBox" style="display: none; text-align: center; padding: 16px;">
                    <div style="font-size: 3rem; margin-bottom: 8px;">✅</div>
                    <h4 style="color: var(--accent-green); margin-bottom: 6px;">Payment Successful!</h4>
                    <p style="font-size: 0.85rem; color: var(--text-secondary); margin-bottom: 16px;">Your utility bill has been settled and updated in the database.</p>
                    
                    <div style="background: rgba(0,0,0,0.25); border: 1px solid var(--border-color); border-radius: var(--radius-sm); padding: 14px; text-align: left; font-size: 0.82rem; margin-bottom: 20px;">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                            <span style="color: var(--text-muted);">Transaction Ref:</span>
                            <strong id="receiptTxnRef" style="font-family: var(--font-mono); color: var(--accent-cyan);">TXN-SHG-000000</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                            <span style="color: var(--text-muted);">Amount Paid:</span>
                            <strong id="receiptAmount" style="font-family: var(--font-mono); color: var(--accent-green);">LKR 0.00</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between;">
                            <span style="color: var(--text-muted);">Payment Time:</span>
                            <span id="receiptPaidAt" style="color: var(--text-secondary);">2026-11-28 10:45:00</span>
                        </div>
                    </div>

                    <div style="display: flex; gap: 10px;">
                        <button type="button" class="btn btn-secondary" onclick="closeModal('payBillModal')" style="flex: 1;">Close</button>
                        <button type="button" class="btn btn-primary" onclick="closeModal('payBillModal'); openInvoiceModal();" style="flex: 1;">🖨️ View Receipt Invoice</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Official Utility Statement Invoice Modal -->
    <div class="modal-backdrop" id="invoiceModal">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <h3>🖨️ Official Utility Billing Statement</h3>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="btn btn-primary btn-sm" onclick="printInvoice()" style="font-weight: 700;">
                        🖨️ Print / Save PDF
                    </button>
                    <button type="button" class="modal-close" onclick="closeModal('invoiceModal')">&times;</button>
                </div>
            </div>
            <div class="modal-body" id="printableInvoiceArea" style="background: #ffffff; color: #0f172a; padding: 32px; border-radius: var(--radius-sm); font-family: 'Plus Jakarta Sans', sans-serif;">
                <!-- Header -->
                <div style="display: flex; justify-content: space-between; align-items: start; border-bottom: 2px solid #0284c7; padding-bottom: 16px; margin-bottom: 20px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <div style="width: 42px; height: 42px; border-radius: 8px; background: #0284c7; color: #fff; display: flex; align-items: center; justify-content: center; font-size: 1.4rem;">🛡️</div>
                            <div>
                                <h2 style="font-size: 1.3rem; font-weight: 800; color: #0f172a; margin: 0;">SMART HOME GUARDIAN</h2>
                                <span style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">National Smart Energy & Water Telemetry Board</span>
                            </div>
                        </div>
                        <p style="font-size: 0.8rem; color: #64748b; margin-top: 6px;">
                            ISO 9001:2026 Certified Cyber-Physical Utility Management System
                        </p>
                    </div>
                    <div style="text-align: right;">
                        <span id="invoiceStatusStamp" style="display: inline-block; padding: 4px 12px; border: 2px solid #ef4444; border-radius: 6px; color: #ef4444; font-weight: 800; font-size: 0.95rem; text-transform: uppercase; transform: rotate(-5deg);">
                            UNPAID
                        </span>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 8px;">
                            Statement Ref: <strong id="invNumber" style="font-family: monospace; color: #0f172a;">INV-SHG-202611-0002</strong>
                        </div>
                    </div>
                </div>

                <!-- Resident & Statement Info Grid -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; font-size: 0.85rem;">
                    <div style="background: #f8fafc; padding: 14px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Account & Residence Details</span>
                        <div style="font-size: 1.05rem; font-weight: 700; color: #0f172a; margin-top: 4px;" id="invResidentName">Resident Name</div>
                        <div style="color: #475569;" id="invSanctuaryName">Villa Sanctuary</div>
                        <div style="color: #64748b;" id="invLocation">Colombo, Sri Lanka</div>
                        <div style="color: #64748b; font-family: monospace;" id="invPhone">Phone: +94 77 123 4567</div>
                    </div>
                    <div style="background: #f8fafc; padding: 14px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Billing Schedule</span>
                        <div style="display: flex; justify-content: space-between; margin-top: 6px;">
                            <span style="color: #64748b;">Billing Month:</span>
                            <strong id="invMonthFormatted" style="color: #0f172a;">November 2026</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                            <span style="color: #64748b;">Issue Date:</span>
                            <span id="invIssueDate" style="color: #0f172a; font-family: monospace;">2026-11-28</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                            <span style="color: #64748b;">Due Date:</span>
                            <strong id="invDueDate" style="color: #ef4444; font-family: monospace;">2026-12-15</strong>
                        </div>
                    </div>
                </div>

                <!-- Itemized Consumption & Tariff Table -->
                <table style="width: 100%; border-collapse: collapse; font-size: 0.85rem; margin-bottom: 24px;">
                    <thead>
                        <tr style="background: #0f172a; color: #ffffff;">
                            <th style="padding: 10px 12px; text-align: left;">Utility Description</th>
                            <th style="padding: 10px 12px; text-align: center;">Units Used</th>
                            <th style="padding: 10px 12px; text-align: right;">Tariff Rate</th>
                            <th style="padding: 10px 12px; text-align: right;">Amount (LKR)</th>
                        </tr>
                    </thead>
                    <tbody id="invItemsBody" style="color: #334155;">
                        <tr style="border-bottom: 1px solid #e2e8f0;">
                            <td style="padding: 10px 12px;">⚡ Grid Electricity</td>
                            <td style="padding: 10px 12px; text-align: center;">150.0 kWh</td>
                            <td style="padding: 10px 12px; text-align: right;">LKR 40.00 / kWh</td>
                            <td style="padding: 10px 12px; text-align: right; font-weight: 700;">LKR 6,000.00</td>
                        </tr>
                    </tbody>
                </table>

                <!-- Summary & Total -->
                <div style="display: flex; justify-content: space-between; align-items: end; border-top: 2px solid #0f172a; padding-top: 14px;">
                    <div style="font-size: 0.78rem; color: #64748b; max-width: 380px;">
                        <div><strong>Payment Terms:</strong> Settle before due date to ensure continuous calibrated actuator armed status.</div>
                        <div style="font-family: monospace; margin-top: 4px;" id="invTxnNote">Digital verification enabled via SHA-256 hash.</div>
                    </div>
                    <div style="text-align: right;">
                        <span style="font-size: 0.8rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Total Amount Due</span>
                        <div id="invGrandTotal" style="font-size: 1.8rem; font-weight: 800; font-family: monospace; color: #0284c7;">
                            LKR 0.00
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Monthly Budget Target Modal -->
    <div class="modal-backdrop" id="budgetModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3>🎯 Set Monthly Utility Budget Target</h3>
                <button type="button" class="modal-close" onclick="closeModal('budgetModal')">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 16px;">
                    Define a monthly spending cap. If your electricity and water consumption passes this limit, the system will trigger real-time budget threshold warnings.
                </p>

                <form id="budgetForm" onsubmit="submitBudgetLimit(event)">
                    <div class="form-group">
                        <label class="form-label" for="inputBudgetLimit">Monthly Spending Limit (LKR)</label>
                        <input type="number" step="100" min="1000" id="inputBudgetLimit" class="form-control" value="15000" required>
                    </div>

                    <div style="display: flex; gap: 8px; margin-bottom: 20px; flex-wrap: wrap;">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('inputBudgetLimit').value = 8000">LKR 8,000</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('inputBudgetLimit').value = 12000">LKR 12,000</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('inputBudgetLimit').value = 15000">LKR 15,000</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="document.getElementById('inputBudgetLimit').value = 20000">LKR 20,000</button>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-weight: 700;">
                        Save Budget Target
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- 4. User Profile & Security Settings Modal -->
    <div class="modal-backdrop" id="profileModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3>👤 Resident Profile & Security</h3>
                <button type="button" class="modal-close" onclick="closeModal('profileModal')">&times;</button>
            </div>
            <div class="modal-body">
                <form id="profileForm" onsubmit="submitProfileUpdate(event)">
                    <div class="form-group">
                        <label class="form-label" for="profileName">Full Name</label>
                        <input type="text" id="profileName" class="form-control" value="<?= sanitize($user['name']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="profileEmail">Registered Email</label>
                        <input type="email" id="profileEmail" class="form-control" value="<?= sanitize($user['email']); ?>" disabled style="opacity: 0.6; cursor: not-allowed;">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="profilePhone">Emergency Contact Phone</label>
                        <input type="text" id="profilePhone" class="form-control" value="+94 77 123 4567" placeholder="+94 7X XXX XXXX" required>
                    </div>

                    <div style="border-top: 1px solid var(--border-color); padding-top: 16px; margin-top: 16px;">
                        <span style="font-size: 0.85rem; font-weight: 700; color: var(--text-primary);">Change Password (Optional)</span>
                        <div class="form-group" style="margin-top: 10px;">
                            <label class="form-label" for="currentPass">Current Password</label>
                            <input type="password" id="currentPass" class="form-control" placeholder="Enter current password to authorize change">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="newPass">New Password</label>
                            <input type="password" id="newPass" class="form-control" placeholder="Minimum 6 characters">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-weight: 700;">
                        Save Profile Changes
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- 5. User Guide & FAQ Modal -->
    <div class="modal-backdrop" id="faqModal">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <h3>❓ User Guide & Frequently Asked Questions</h3>
                <button type="button" class="modal-close" onclick="closeModal('faqModal')">&times;</button>
            </div>
            <div class="modal-body" style="font-size: 0.88rem; line-height: 1.6;">
                <div style="margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid var(--border-color);">
                    <h4 style="color: var(--accent-cyan); margin-bottom: 4px;">1. How does the AI Safety Guardian protect my home?</h4>
                    <p style="color: var(--text-secondary);">
                        The system continuously monitors high-frequency IoT telemetry. When sensors detect dangerous gas levels (&gt;300 ppm), severe pipe bursts (&gt;25 L/min), or extreme electrical overloads (&gt;5000 W), the AI rule engine automatically sends an immediate shutoff signal to the gas solenoid, water shutoff, or smart breaker contactor within milliseconds.
                    </p>
                </div>
                <div style="margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid var(--border-color);">
                    <h4 style="color: var(--accent-cyan); margin-bottom: 4px;">2. How does the Dynamic Bill Calculator work?</h4>
                    <p style="color: var(--text-secondary);">
                        Whenever you enter your new meter reading or units used, the system computes: <code>Units = Current Reading - Previous Reading</code>, applies official tariff rates (Electricity: LKR 40.00/kWh, Water: LKR 12.00/100L, Gas: LKR 45.00/unit), and instantly adds it to your current month's cumulative bill without reloading the page.
                    </p>
                </div>
                <div style="margin-bottom: 18px; padding-bottom: 14px; border-bottom: 1px solid var(--border-color);">
                    <h4 style="color: var(--accent-cyan); margin-bottom: 4px;">3. What does "Settled" / "PAID" status mean?</h4>
                    <p style="color: var(--text-secondary);">
                        When your bill is unpaid, click <strong>"💳 Pay Bill"</strong> to process your monthly payment online. Once confirmed, you will receive an official Transaction Reference number, and your bill status turns into a verified green <strong>PAID</strong> stamp.
                    </p>
                </div>
                <div style="margin-bottom: 18px;">
                    <h4 style="color: var(--accent-cyan); margin-bottom: 4px;">4. Can I print an official statement for records?</h4>
                    <p style="color: var(--text-secondary);">
                        Yes! Click <strong>"🖨️ Invoice"</strong> on the Total Bill card to open a full CEB/Water Board standard invoice statement and print or save it as a PDF.
                    </p>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('faqModal')">Close</button>
            </div>
        </div>
    </div>

    <!-- 6. Emergency Support & Dispatch Hotline Modal -->
    <div class="modal-backdrop" id="supportModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3>📞 24/7 Emergency Dispatch & Maintenance</h3>
                <button type="button" class="modal-close" onclick="closeModal('supportModal')">&times;</button>
            </div>
            <div class="modal-body">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 20px;">
                    <div style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.3); border-radius: var(--radius-sm); padding: 14px; text-align: center;">
                        <span style="font-size: 1.5rem;">🚨</span>
                        <div style="font-weight: 700; color: #fca5a5; font-size: 0.9rem;">Emergency Hotline</div>
                        <div style="font-size: 1.25rem; font-weight: 800; font-family: monospace; color: #ef4444;">1990</div>
                        <span style="font-size: 0.72rem; color: var(--text-muted);">Suwa Seriya / Fire Rescue</span>
                    </div>
                    <div style="background: rgba(59, 130, 246, 0.12); border: 1px solid rgba(59, 130, 246, 0.3); border-radius: var(--radius-sm); padding: 14px; text-align: center;">
                        <span style="font-size: 1.5rem;">🛡️</span>
                        <div style="font-weight: 700; color: #93c5fd; font-size: 0.9rem;">Guardian Helpdesk</div>
                        <div style="font-size: 1.15rem; font-weight: 800; font-family: monospace; color: var(--accent-cyan);">+94 11 234 5678</div>
                        <span style="font-size: 0.72rem; color: var(--text-muted);">24/7 Central Operations</span>
                    </div>
                </div>

                <form onsubmit="submitSupportTicket(event)">
                    <div class="form-group">
                        <label class="form-label" for="supportSubject">Inquiry / Dispatch Request</label>
                        <input type="text" id="supportSubject" class="form-control" placeholder="e.g. Actuator inspection request" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="supportPriority">Priority</label>
                        <select id="supportPriority" class="form-control">
                            <option value="Normal">Normal Maintenance</option>
                            <option value="Urgent">Urgent Sensor Calibration</option>
                            <option value="Critical">Critical Hardware Issue</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="supportDesc">Details</label>
                        <textarea id="supportDesc" class="form-control" rows="3" placeholder="Describe the maintenance or emergency issue..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 10px; font-weight: 700;">
                        Submit Support Request
                    </button>
                </form>
            </div>
        </div>
    </div>
    </script>
</body>
</html>
