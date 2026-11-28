<?php
/**
 * NIBM HNDSE Emerging Technologies (ET) Coursework Project
 * Module 3: Admin Command Center & Global Anomaly Oversight
 */

require_once __DIR__ . '/includes/db.php';
requireAdmin();

$admin = getCurrentUser();
$pdo = getDBConnection();

// 1. System-wide Fleet Aggregates
$totalHomes = (int)$pdo->query("SELECT COUNT(*) FROM homes")->fetchColumn();
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$activeIncidentsCount = (int)$pdo->query("SELECT COUNT(*) FROM alerts WHERE status = 'UNREAD'")->fetchColumn();
$totalRevenueLkr = (float)$pdo->query("SELECT COALESCE(SUM(total_bill_lkr), 0) FROM monthly_bills")->fetchColumn();

// Total Energy and Water Consumption fleet-wide
$totalEnergyFleet = (float)$pdo->query("SELECT COALESCE(SUM(total_energy_kwh), 0) FROM monthly_bills")->fetchColumn();
$totalWaterFleet  = (float)$pdo->query("SELECT COALESCE(SUM(total_water_liters), 0) FROM monthly_bills")->fetchColumn();
$currentTariffs   = getTariffRates();

// 2. Fetch All Registered Homes & Users
$homesStmt = $pdo->query("
    SELECT h.*, u.name AS owner_name, u.email AS owner_email,
           (SELECT COUNT(*) FROM alerts WHERE home_id = h.id AND status = 'UNREAD') AS unread_alerts,
           (SELECT total_bill_lkr FROM monthly_bills WHERE home_id = h.id ORDER BY id DESC LIMIT 1) AS last_bill
    FROM homes h
    JOIN users u ON h.user_id = u.id
    ORDER BY h.id ASC
");
$allHomes = $homesStmt->fetchAll();

// 3. Fetch Recent AI Anomaly Detections & Patterns
$aiStmt = $pdo->query("
    SELECT ai.*, h.home_name, u.name AS owner_name
    FROM ai_results ai
    JOIN homes h ON ai.home_id = h.id
    JOIN users u ON h.user_id = u.id
    ORDER BY ai.timestamp DESC
    LIMIT 15
");
$recentAiResults = $aiStmt->fetchAll();

// 4. Fetch Global Safety Alerts Audit Log
$alertsStmt = $pdo->query("
    SELECT a.*, h.home_name, u.name AS owner_name
    FROM alerts a
    JOIN homes h ON a.home_id = h.id
    JOIN users u ON h.user_id = u.id
    ORDER BY a.timestamp DESC
    LIMIT 25
");
$allAlerts = $alertsStmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Oversight | Smart Home Resource & Safety Guardian</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛡️</text></svg>">
    <style>
        .range-btn-admin {
            padding: 5px 12px;
            border: none;
            background: transparent;
            color: var(--text-secondary);
            font-size: 0.78rem;
            font-weight: 600;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: all var(--transition-fast);
        }
        .range-btn-admin:hover {
            color: var(--text-primary);
            background: rgba(255, 255, 255, 0.06);
        }
        .range-btn-admin.active {
            background: linear-gradient(135deg, #0284c7, #2563eb);
            color: #ffffff;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.4);
        }
        .metric-btn-admin {
            padding: 4px 10px;
            border: 1px solid var(--border-color);
            background: rgba(0, 0, 0, 0.2);
            color: var(--text-secondary);
            font-size: 0.75rem;
            font-weight: 600;
            border-radius: var(--radius-sm);
            cursor: pointer;
            transition: all var(--transition-fast);
        }
        .metric-btn-admin:hover {
            color: var(--text-primary);
            background: rgba(255, 255, 255, 0.08);
        }
        .metric-btn-admin.active {
            background: var(--accent-blue);
            border-color: var(--accent-blue);
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(59, 130, 246, 0.3);
        }
        .inspector-stat-card {
            background: rgba(0, 0, 0, 0.2);
            border: 1px solid var(--border-color);
            border-radius: var(--radius-md);
            padding: 14px 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            transition: transform 0.2s ease, border-color 0.2s ease;
        }
        .inspector-stat-card:hover {
            transform: translateY(-2px);
            border-color: rgba(59, 130, 246, 0.3);
        }
    </style>
</head>
<body>

    <!-- Navigation Header -->
    <header class="navbar">
        <div class="container nav-container">
            <div style="display: flex; align-items: center; gap: 20px;">
                <a href="admin_dashboard.php" class="brand">
                    <div class="brand-icon" style="background: linear-gradient(135deg, var(--accent-purple), var(--accent-blue));">🛡️</div>
                    <span>Fleet Command</span>
                </a>
                <span class="status-pill" style="background: rgba(139, 92, 246, 0.15); color: #c084fc; border-color: rgba(139, 92, 246, 0.4);">
                    NIBM ET Admin Console
                </span>
            </div>

            <div class="nav-actions">
                <a href="user_dashboard.php#meterBillingSection" class="btn btn-primary btn-sm" style="font-weight: 700; background: linear-gradient(135deg, #0284c7, #2563eb); border: none; box-shadow: 0 0 12px rgba(37, 99, 235, 0.4);">
                    🔢 Resident Bill Calculator & Graph ➔
                </a>
                <a href="user_dashboard.php" class="btn btn-secondary btn-sm">Resident View</a>
                <button type="button" class="btn-icon" id="theme-toggle-btn" title="Toggle Light/Dark Theme">☀️</button>
                <a href="logout.php" class="btn btn-secondary btn-sm" title="End Session">Sign Out</a>
            </div>
        </div>
    </header>

    <main class="container" style="padding-top: 24px; padding-bottom: 50px;">

        <!-- Header Row -->
        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 14px;">
            <div>
                <h2>Global IoT Fleet & AI Anomaly Operations</h2>
                <p style="color: var(--text-secondary); font-size: 0.9rem;">
                    NIBM HNDSE Emerging Technologies Coursework — Central telemetry, automated bill aggregation & safety oversight.
                </p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <button type="button" class="btn btn-primary btn-sm" onclick="openTariffModal()" style="font-weight: 700; background: linear-gradient(135deg, #0284c7, #2563eb); border: none;">
                    ⚙️ Tariff Rate Settings
                </button>
                <a href="api/calculate_bill.php?action=export_csv&type=bills" class="btn btn-secondary btn-sm" title="Download Invoices CSV">
                    📥 Export Bills CSV
                </a>
                <a href="api/calculate_bill.php?action=export_csv&type=alerts" class="btn btn-secondary btn-sm" title="Download Safety Incidents CSV">
                    📥 Export Alerts CSV
                </a>
                <a href="api/sensor_data.php?action=telemetry" target="_blank" class="btn btn-secondary btn-sm">
                    🌐 Open Telemetry API
                </a>
            </div>
        </div>

        <!-- Fleet Aggregates Grid -->
        <div class="metrics-grid">
            <div class="metric-card">
                <div class="metric-header">
                    <span class="metric-label">Registered Residences</span>
                    <div class="metric-icon-box" style="color: #3b82f6;">🏡</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= $totalHomes; ?></span>
                    <span class="metric-unit">Sanctuaries</span>
                </div>
                <div class="metric-footer">
                    <span>Total Residents: <strong><?= $totalUsers; ?></strong></span>
                    <span style="color: var(--accent-green);">100% Online</span>
                </div>
            </div>

            <div class="metric-card water">
                <div class="metric-header">
                    <span class="metric-label">Fleet Water Consumption</span>
                    <div class="metric-icon-box" style="color: #0284c7;">💧</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= number_format($totalWaterFleet / 1000, 1); ?></span>
                    <span class="metric-unit">kL</span>
                </div>
                <div class="metric-footer">
                    <span>Total Liters Billed</span>
                    <span>No Main Leaks</span>
                </div>
            </div>

            <div class="metric-card <?= $activeIncidentsCount > 0 ? 'smoke' : 'gas'; ?>">
                <div class="metric-header">
                    <span class="metric-label">Unread Safety Threats</span>
                    <div class="metric-icon-box" style="color: <?= $activeIncidentsCount > 0 ? '#ef4444' : '#10b981'; ?>;">🚨</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= $activeIncidentsCount; ?></span>
                    <span class="metric-unit">Active</span>
                </div>
                <div class="metric-footer">
                    <span>Critical Incidents</span>
                    <span style="color: <?= $activeIncidentsCount > 0 ? 'var(--accent-red)' : 'var(--accent-green)'; ?>">
                        <?= $activeIncidentsCount > 0 ? 'Action Dispatched' : 'Nominal'; ?>
                    </span>
                </div>
            </div>

            <div class="metric-card temp">
                <div class="metric-header">
                    <span class="metric-label">Utility Invoicing</span>
                    <div class="metric-icon-box" style="color: #8b5cf6;">🇱🇰</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= number_format($totalRevenueLkr, 0); ?></span>
                    <span class="metric-unit">LKR</span>
                </div>
                <div class="metric-footer">
                    <span>Fleet Energy: <?= number_format($totalEnergyFleet, 0); ?> kWh</span>
                    <span>Tariff Invoiced</span>
                </div>
            </div>
        </div>

        <!-- 2-Column Analytics & Distribution -->
        <div class="dashboard-grid">
            <!-- Left: Fleet Utility Distribution Chart -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">📊 Utility Fleet Consumption Distribution</h3>
                </div>
                <div class="chart-container">
                    <canvas id="adminStatusChart"></canvas>
                </div>
            </div>

            <!-- Right: System Diagnostic Health -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">🖥️ Coursework Architecture Status</h3>
                </div>
                <div style="display: flex; flex-direction: column; gap: 14px; font-size: 0.9rem;">
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">Database Engine</span>
                        <strong style="color: var(--accent-green);">MySQL 8.0 (smart_home_db)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">AI Autonomous Rule Engine</span>
                        <strong style="color: var(--accent-green);">Armed & Autonomous</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">Tariff Calculation Engine</span>
                        <strong style="color: var(--accent-cyan);">55.00 LKR/kWh | 12.00 LKR/100L</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">Containerization</span>
                        <strong style="color: var(--accent-blue);">Docker Container Ready</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">REST Telemetry Latency</span>
                        <strong style="font-family: var(--font-mono); color: var(--accent-cyan);">&lt; 15ms</strong>
                    </div>
                </div>
            </div>
        </div>

        <!-- Registered Smart Residences Table -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <h3 class="card-title">🏡 Registered Smart Residences</h3>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Home ID</th>
                            <th>Sanctuary Name</th>
                            <th>Owner / Resident</th>
                            <th>Location</th>
                            <th>Active Alerts</th>
                            <th>Latest Bill (LKR)</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allHomes as $h): ?>
                            <tr>
                                <td>#<?= $h['id']; ?></td>
                                <td><strong><?= sanitize($h['home_name']); ?></strong></td>
                                <td><?= sanitize($h['owner_name']); ?> <span style="font-size: 0.75rem; color: var(--text-muted);">(<?= sanitize($h['owner_email']); ?>)</span></td>
                                <td><span style="color: var(--accent-cyan); font-family: var(--font-mono);"><?= sanitize($h['location']); ?></span></td>
                                <td>
                                    <?php if ($h['unread_alerts'] > 0): ?>
                                        <span class="status-pill hazard" style="font-size: 0.7rem; padding: 4px 8px;">
                                            🚨 <?= $h['unread_alerts']; ?> ACTIVE
                                        </span>
                                    <?php else: ?>
                                        <span class="status-pill" style="font-size: 0.7rem; padding: 4px 8px;">
                                            ✓ SAFE
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td style="font-family: var(--font-mono); font-weight: 700;">
                                    LKR <?= number_format((float)($h['last_bill'] ?? 0), 2); ?>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        <?php if ($h['id'] > 1): ?>
                                            <button type="button" class="btn btn-primary btn-sm" onclick="selectResidentFromTable(<?= $h['id']; ?>)" style="background: linear-gradient(135deg, #0284c7, #2563eb); border: none; font-weight: 600;">
                                                📊 Inspect Bill
                                            </button>
                                        <?php endif; ?>
                                        <a href="user_dashboard.php?view_home=<?= $h['id']; ?>" class="btn btn-secondary btn-sm" title="Inspect Telemetry">
                                            Telemetry
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ============================================================================== -->
        <!-- RESIDENT INDIVIDUAL UTILITY & BILL INSPECTOR (NIBM COURSEWORK INNOVATION) -->
        <!-- ============================================================================== -->
        <section class="card" id="residentInspectorSection" style="margin-bottom: 30px; border: 1px solid rgba(59, 130, 246, 0.35); box-shadow: 0 10px 30px rgba(2, 132, 199, 0.12); position: relative;">
            
            <!-- Section Header & Resident Switcher -->
            <div class="card-header" style="flex-wrap: wrap; gap: 16px; align-items: center; border-bottom: 1px solid var(--border-color); padding-bottom: 18px;">
                <div>
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <span style="font-size: 1.5rem;">🔍</span>
                        <h3 class="card-title" style="font-size: 1.25rem;">Resident Utility & Bill Inspector</h3>
                        <span class="status-pill" style="background: rgba(59, 130, 246, 0.15); color: var(--accent-blue); border-color: rgba(59, 130, 246, 0.3); font-size: 0.72rem;">
                            Live Comparison & Analytics
                        </span>
                    </div>
                    <p style="color: var(--text-secondary); font-size: 0.88rem; margin-top: 4px;">
                        Select any resident to inspect their individual utility bills, compare their active bill against the previous month and baseline average, and view historical trend graphs.
                    </p>
                </div>

                <!-- Resident Selector Dropdown & Range Controls -->
                <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <label for="adminResidentSelect" style="font-size: 0.82rem; font-weight: 600; color: var(--text-secondary); white-space: nowrap;">
                            Target Resident:
                        </label>
                        <select id="adminResidentSelect" class="form-input" style="min-width: 260px; padding: 7px 12px; font-weight: 600; cursor: pointer; border-color: var(--accent-blue);" onchange="onResidentSelectChanged(this.value)">
                            <?php foreach ($allHomes as $h): ?>
                                <?php if ($h['id'] == 1) continue; // Skip fleet admin ?>
                                <option value="<?= $h['id']; ?>" <?= $h['id'] == 2 ? 'selected' : ''; ?>>
                                    #<?= $h['id']; ?> — <?= sanitize($h['owner_name']); ?> (<?= sanitize($h['home_name']); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Timeframe Range Switcher -->
                    <div class="time-range-group" style="display: inline-flex; background: rgba(0,0,0,0.25); padding: 3px; border-radius: var(--radius-sm); border: 1px solid var(--border-color);">
                        <button type="button" class="range-btn-admin" data-range="3" onclick="setAdminTrendRange(3)">3M</button>
                        <button type="button" class="range-btn-admin active" data-range="6" onclick="setAdminTrendRange(6)">6M</button>
                        <button type="button" class="range-btn-admin" data-range="9" onclick="setAdminTrendRange(9)">9M</button>
                        <button type="button" class="range-btn-admin" data-range="12" onclick="setAdminTrendRange(12)">1 Year</button>
                    </div>

                    <button type="button" class="btn btn-secondary btn-sm" onclick="reloadResidentInspector()" title="Refresh Resident Data">
                        ⟳ Reload
                    </button>
                </div>
            </div>

            <!-- Selected Resident Profile Banner -->
            <div id="inspectorProfileBanner" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; background: rgba(15, 23, 42, 0.4); border-radius: var(--radius-md); padding: 14px 18px; margin: 18px 0; border: 1px solid var(--border-color);">
                <div style="display: flex; align-items: center; gap: 14px;">
                    <div style="width: 44px; height: 44px; border-radius: 50%; background: linear-gradient(135deg, #0284c7, #3b82f6); display: flex; align-items: center; justify-content: center; font-size: 1.3rem; font-weight: 700; color: #fff; box-shadow: 0 0 10px rgba(59, 130, 246, 0.4);">
                        👤
                    </div>
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <h4 id="inspectorOwnerName" style="font-size: 1.05rem; margin: 0;">Resident Name</h4>
                            <span id="inspectorHomeBadge" class="status-pill" style="font-size: 0.72rem; padding: 2px 8px;">Home #2</span>
                        </div>
                        <div style="display: flex; gap: 14px; font-size: 0.8rem; color: var(--text-secondary); margin-top: 3px; flex-wrap: wrap;">
                            <span>🏡 <strong id="inspectorHomeName" style="color: var(--text-primary);">Sanctuary</strong></span>
                            <span>📍 <strong id="inspectorLocation" style="color: var(--accent-cyan);">Location</strong></span>
                            <span>✉️ <span id="inspectorEmail">email@domain.com</span></span>
                        </div>
                    </div>
                </div>

                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-primary btn-sm" onclick="inspectPrintInvoice()" style="font-weight: 600;">
                        🖨️ Print Resident Invoice
                    </button>
                    <a id="inspectorTelemetryLink" href="user_dashboard.php?view_home=2" class="btn btn-secondary btn-sm" target="_blank">
                        🌐 Open Resident Dashboard
                    </a>
                </div>
            </div>

            <!-- 4 Comparison KPI Cards -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px;">
                
                <!-- KPI 1: Current Month Bill -->
                <div class="inspector-stat-card" style="border-left: 4px solid var(--accent-cyan);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.8rem; color: var(--text-secondary); font-weight: 600; text-transform: uppercase;">
                            Current Month Bill
                        </span>
                        <span style="font-size: 1.2rem;">🇱🇰</span>
                    </div>
                    <div style="font-size: 1.5rem; font-weight: 800; font-family: var(--font-mono); color: var(--accent-cyan);">
                        <span id="kpiCurrentBill">LKR 0.00</span>
                    </div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);">
                        <span id="kpiCurrentMonthLabel">Current Active Month</span>
                    </div>
                </div>

                <!-- KPI 2: Previous Month Bill -->
                <div class="inspector-stat-card" style="border-left: 4px solid var(--accent-amber);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.8rem; color: var(--text-secondary); font-weight: 600; text-transform: uppercase;">
                            Previous Month Bill
                        </span>
                        <span style="font-size: 1.2rem;">🗓️</span>
                    </div>
                    <div style="font-size: 1.5rem; font-weight: 800; font-family: var(--font-mono); color: var(--accent-amber);">
                        <span id="kpiPrevBill">LKR 0.00</span>
                    </div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);">
                        <span id="kpiPrevMonthLabel">Before Month Invoiced</span>
                    </div>
                </div>

                <!-- KPI 3: Change vs Previous Month -->
                <div class="inspector-stat-card" id="kpiDiffPrevCard" style="border-left: 4px solid var(--accent-blue);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.8rem; color: var(--text-secondary); font-weight: 600; text-transform: uppercase;">
                            Change vs Before Month
                        </span>
                        <span id="kpiDiffPrevIcon" style="font-size: 1.2rem;">📊</span>
                    </div>
                    <div style="display: flex; align-items: baseline; gap: 8px;">
                        <span id="kpiDiffPrevPct" class="status-pill" style="font-size: 1rem; font-weight: 800; font-family: var(--font-mono); padding: 4px 10px;">
                            +0.0%
                        </span>
                        <span id="kpiDiffPrevLkr" style="font-size: 0.85rem; font-family: var(--font-mono); color: var(--text-secondary);">
                            (LKR 0.00)
                        </span>
                    </div>
                    <div style="font-size: 0.75rem; color: var(--text-muted);">
                        <span id="kpiDiffPrevExplainer">Difference from last month</span>
                    </div>
                </div>

                <!-- KPI 4: Comparison vs Multi-Month Average -->
                <div class="inspector-stat-card" style="border-left: 4px solid var(--accent-purple);">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span style="font-size: 0.8rem; color: var(--text-secondary); font-weight: 600; text-transform: uppercase;">
                            <span id="kpiAvgPeriodLabel">6-Month</span> Baseline Average
                        </span>
                        <span style="font-size: 1.2rem;">⚖️</span>
                    </div>
                    <div style="font-size: 1.5rem; font-weight: 800; font-family: var(--font-mono); color: #c084fc;">
                        <span id="kpiAvgBill">LKR 0.00</span>
                    </div>
                    <div style="font-size: 0.75rem;">
                        <span id="kpiDiffAvgBadge" class="status-pill" style="font-size: 0.72rem; padding: 2px 6px;">
                            vs Avg: +0.0%
                        </span>
                    </div>
                </div>

            </div>

            <!-- Two Side-by-Side Analytics Graphs -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px; margin-bottom: 24px;">
                
                <!-- Chart A: Month-to-Month vs Average Comparison Bar Chart -->
                <div style="background: rgba(0, 0, 0, 0.15); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <div>
                            <h4 style="font-size: 0.98rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                                ⚖️ Before Month vs Current vs Average Comparison
                            </h4>
                            <p style="font-size: 0.78rem; color: var(--text-secondary); margin-top: 2px;">
                                Direct visual comparison between last month, active month, and baseline average.
                            </p>
                        </div>
                    </div>
                    <div style="position: relative; height: 260px; width: 100%;">
                        <canvas id="adminComparisonChart"></canvas>
                    </div>
                </div>

                <!-- Chart B: Historical Consumption & Billing Trend Line Chart -->
                <div style="background: rgba(0, 0, 0, 0.15); border: 1px solid var(--border-color); border-radius: var(--radius-md); padding: 18px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 12px; flex-wrap: wrap; gap: 8px;">
                        <div>
                            <h4 style="font-size: 0.98rem; margin: 0; display: flex; align-items: center; gap: 8px;">
                                📈 Historical Utility Trends (<span id="trendHeaderRange">6M</span>)
                            </h4>
                            <p style="font-size: 0.78rem; color: var(--text-secondary); margin-top: 2px;">
                                Continuous usage trajectory over selected timeframe.
                            </p>
                        </div>
                        <!-- Metric Mode Switcher -->
                        <div style="display: flex; gap: 4px;">
                            <button type="button" class="metric-btn-admin active" data-mode="bill" onclick="setAdminMetricMode('bill')">
                                Bill (LKR)
                            </button>
                            <button type="button" class="metric-btn-admin" data-mode="energy" onclick="setAdminMetricMode('energy')">
                                Energy (kWh)
                            </button>
                            <button type="button" class="metric-btn-admin" data-mode="water" onclick="setAdminMetricMode('water')">
                                Water (L)
                            </button>
                        </div>
                    </div>
                    <div style="position: relative; height: 260px; width: 100%;">
                        <canvas id="adminTrendChart"></canvas>
                    </div>
                </div>

            </div>

            <!-- Detailed Tables for Selected Resident: Monthly Bills & Recent Meter Readings -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(360px, 1fr)); gap: 20px;">
                
                <!-- Table 1: Monthly Bills Invoices -->
                <div>
                    <h4 style="font-size: 0.95rem; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                        📑 Monthly Invoices Log for Resident
                    </h4>
                    <div class="table-responsive" style="max-height: 280px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: var(--radius-sm);">
                        <table class="data-table" style="font-size: 0.82rem;">
                            <thead>
                                <tr>
                                    <th>Month</th>
                                    <th>Energy</th>
                                    <th>Water</th>
                                    <th>Total (LKR)</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody id="inspectorMonthlyBillsBody">
                                <tr><td colspan="5" style="text-align: center; color: var(--text-muted);">Loading billing invoices...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Table 2: Recent Meter Readings Submitted -->
                <div>
                    <h4 style="font-size: 0.95rem; margin-bottom: 10px; display: flex; align-items: center; gap: 8px;">
                        🔢 User-Submitted Meter Readings
                    </h4>
                    <div class="table-responsive" style="max-height: 280px; overflow-y: auto; border: 1px solid var(--border-color); border-radius: var(--radius-sm);">
                        <table class="data-table" style="font-size: 0.82rem;">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th>Utility</th>
                                    <th>Reading</th>
                                    <th>Units</th>
                                    <th>Cost (LKR)</th>
                                </tr>
                            </thead>
                            <tbody id="inspectorMeterReadingsBody">
                                <tr><td colspan="5" style="text-align: center; color: var(--text-muted);">Loading meter submissions...</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>

        </section>

        <!-- AI Pattern Recognition & Anomaly Results -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <h3 class="card-title">🧠 AI Pattern Recognition & Anomaly Audit Log</h3>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Residence</th>
                            <th>Detected Pattern</th>
                            <th>Anomaly Score</th>
                            <th>AI Recommendation</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentAiResults as $ai): ?>
                            <tr>
                                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= sanitize($ai['timestamp']); ?></td>
                                <td><strong><?= sanitize($ai['home_name']); ?></strong></td>
                                <td style="color: var(--accent-amber); font-weight: 600;"><?= sanitize($ai['detected_pattern']); ?></td>
                                <td>
                                    <span style="font-family: var(--font-mono); font-weight: 700; color: <?= $ai['anomaly_score'] > 0.5 ? 'var(--accent-red)' : 'var(--accent-green)'; ?>;">
                                        <?= number_format((float)$ai['anomaly_score'], 2); ?>
                                    </span>
                                </td>
                                <td style="font-size: 0.85rem; color: var(--text-secondary);"><?= sanitize($ai['recommendation']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Global Safety Incidents Audit Log -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">📜 Global Incident & AI Mitigation Audit Log</h3>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Timestamp</th>
                            <th>Residence</th>
                            <th>Severity</th>
                            <th>Alert Type</th>
                            <th>Incident Description</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allAlerts as $a): ?>
                            <tr>
                                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= sanitize($a['timestamp']); ?></td>
                                <td><strong><?= sanitize($a['home_name']); ?></strong></td>
                                <td>
                                    <span class="status-pill <?= $a['severity'] === 'CRITICAL' ? 'hazard' : ($a['severity'] === 'HIGH' ? 'warning' : ''); ?>" style="font-size: 0.7rem; padding: 4px 8px;">
                                        <?= $a['severity']; ?>
                                    </span>
                                </td>
                                <td style="font-family: var(--font-mono); font-size: 0.85rem;"><?= sanitize($a['alert_type']); ?></td>
                                <td style="font-size: 0.85rem; color: var(--text-secondary);"><?= sanitize($a['message']); ?></td>
                                <td>
                                    <span style="font-size: 0.8rem; font-weight: 600; color: <?= $a['status'] === 'RESOLVED' ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                        <?= $a['status']; ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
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
                <a href="user_dashboard.php">Resident Portal</a>
                <a href="README.md" target="_blank">Documentation</a>
            </div>
        </div>
    </footer>

    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
    <script>
        const savedTheme = localStorage.getItem('shg_theme') || 'dark';
        document.documentElement.setAttribute('data-theme', savedTheme);
        const themeBtn = document.getElementById('theme-toggle-btn');
        if (themeBtn) {
            themeBtn.innerHTML = savedTheme === 'dark' ? '☀️' : '🌙';
            themeBtn.addEventListener('click', () => {
                const current = document.documentElement.getAttribute('data-theme') || 'dark';
                const next = current === 'dark' ? 'light' : 'dark';
                document.documentElement.setAttribute('data-theme', next);
                localStorage.setItem('shg_theme', next);
                themeBtn.innerHTML = next === 'dark' ? '☀️' : '🌙';
            });
        }

        // Fleet Distribution Chart
        const ctx = document.getElementById('adminStatusChart');
        if (ctx && typeof Chart !== 'undefined') {
            new Chart(ctx.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: ['Electricity (kWh)', 'Water (kL)', 'Gas Equivalent'],
                    datasets: [{
                        data: [<?= max(1, $totalEnergyFleet); ?>, <?= max(1, $totalWaterFleet / 100); ?>, 65],
                        backgroundColor: ['#3b82f6', '#0284c7', '#f59e0b'],
                        borderWidth: 0
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                color: savedTheme === 'dark' ? '#9ca3af' : '#64748b',
                                font: { family: "'Plus Jakarta Sans', sans-serif" }
                            }
                        }
                    }
                }
            });
        }

        // ==============================================================================
        // RESIDENT INDIVIDUAL UTILITY & BILL INSPECTOR JAVASCRIPT ENGINE
        // ==============================================================================
        let currentInspectorHomeId = 2; // Default to first resident
        let currentInspectorRange = 6;  // Default 6 Months
        let currentInspectorMode = 'bill'; // 'bill', 'energy', 'water'
        let adminComparisonChart = null;
        let adminTrendChart = null;
        let currentResidentData = null;

        // Initialize on page load
        document.addEventListener('DOMContentLoaded', () => {
            const select = document.getElementById('adminResidentSelect');
            if (select) {
                currentInspectorHomeId = parseInt(select.value) || 2;
                loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
            }
        });

        function onResidentSelectChanged(newHomeId) {
            currentInspectorHomeId = parseInt(newHomeId);
            loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
        }

        function selectResidentFromTable(homeId) {
            const select = document.getElementById('adminResidentSelect');
            if (select) {
                select.value = homeId;
            }
            currentInspectorHomeId = parseInt(homeId);
            const targetSection = document.getElementById('residentInspectorSection');
            if (targetSection) {
                targetSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
        }

        function setAdminTrendRange(range) {
            currentInspectorRange = parseInt(range);
            document.querySelectorAll('.range-btn-admin').forEach(btn => {
                btn.classList.toggle('active', parseInt(btn.dataset.range) === currentInspectorRange);
            });
            loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
        }

        function setAdminMetricMode(mode) {
            currentInspectorMode = mode;
            document.querySelectorAll('.metric-btn-admin').forEach(btn => {
                btn.classList.toggle('active', btn.dataset.mode === mode);
            });
            if (currentResidentData && currentResidentData.trends) {
                renderTrendChart(currentResidentData.trends, currentInspectorMode);
            }
        }

        function reloadResidentInspector() {
            loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
        }

        async function loadResidentInspector(homeId, range) {
            try {
                const url = `api/calculate_bill.php?action=admin_inspect&home_id=${encodeURIComponent(homeId)}&range=${encodeURIComponent(range)}`;
                const res = await fetch(url);
                const data = await res.json();

                if (data.status !== 'success') {
                    console.error('Failed to load resident inspection data:', data.message);
                    return;
                }

                currentResidentData = data;
                renderResidentProfile(data.home);
                renderComparisonKpis(data.comparison, range);
                renderComparisonChart(data.comparison);
                renderTrendChart(data.trends, currentInspectorMode);
                renderMonthlyBillsTable(data.monthly_bills);
                renderMeterReadingsTable(data.recent_readings);

            } catch (err) {
                console.error('Error fetching resident inspection data:', err);
            }
        }

        function renderResidentProfile(home) {
            if (!home) return;
            document.getElementById('inspectorOwnerName').textContent = home.owner_name || 'Resident';
            document.getElementById('inspectorHomeBadge').textContent = `Home #${home.id}`;
            document.getElementById('inspectorHomeName').textContent = home.home_name || `Residence #${home.id}`;
            document.getElementById('inspectorLocation').textContent = home.location || 'N/A';
            document.getElementById('inspectorEmail').textContent = home.owner_email || 'N/A';
            
            const telLink = document.getElementById('inspectorTelemetryLink');
            if (telLink) {
                telLink.href = `user_dashboard.php?view_home=${home.id}`;
            }
        }

        function renderComparisonKpis(comparison, range) {
            if (!comparison) return;

            // Current Month Bill
            document.getElementById('kpiCurrentBill').textContent = `LKR ${Number(comparison.current_bill_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

            // Previous Month Bill
            document.getElementById('kpiPrevBill').textContent = `LKR ${Number(comparison.previous_bill_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;

            // Change vs Previous Month
            const diffPct = Number(comparison.diff_from_prev_pct || 0);
            const diffLkr = Number(comparison.diff_from_prev_lkr || 0);
            const pctEl = document.getElementById('kpiDiffPrevPct');
            const lkrEl = document.getElementById('kpiDiffPrevLkr');
            const iconEl = document.getElementById('kpiDiffPrevIcon');
            const cardEl = document.getElementById('kpiDiffPrevCard');
            const explainerEl = document.getElementById('kpiDiffPrevExplainer');

            const sign = diffPct > 0 ? '+' : '';
            pctEl.textContent = `${sign}${diffPct.toFixed(1)}%`;
            lkrEl.textContent = `(${sign}LKR ${Math.abs(diffLkr).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })})`;

            if (diffPct > 0) {
                pctEl.className = 'status-pill hazard';
                iconEl.textContent = '📈';
                cardEl.style.borderLeftColor = 'var(--accent-red)';
                explainerEl.textContent = '⚠️ Bill surged compared to last month';
            } else if (diffPct < 0) {
                pctEl.className = 'status-pill';
                pctEl.style.backgroundColor = 'rgba(16, 185, 129, 0.15)';
                pctEl.style.color = 'var(--accent-green)';
                pctEl.style.borderColor = 'rgba(16, 185, 129, 0.4)';
                iconEl.textContent = '📉';
                cardEl.style.borderLeftColor = 'var(--accent-green)';
                explainerEl.textContent = '🌿 Efficient savings vs last month';
            } else {
                pctEl.className = 'status-pill';
                iconEl.textContent = '➖';
                cardEl.style.borderLeftColor = 'var(--accent-blue)';
                explainerEl.textContent = 'Equilibrium with last month';
            }

            // Average Bill
            document.getElementById('kpiAvgPeriodLabel').textContent = `${range}-Month`;
            document.getElementById('kpiAvgBill').textContent = `LKR ${Number(comparison.average_bill_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
            
            const diffAvgPct = Number(comparison.diff_from_avg_pct || 0);
            const avgSign = diffAvgPct > 0 ? '+' : '';
            const avgBadge = document.getElementById('kpiDiffAvgBadge');
            avgBadge.textContent = `Current vs Baseline Avg: ${avgSign}${diffAvgPct.toFixed(1)}%`;
            if (diffAvgPct > 5) {
                avgBadge.style.color = 'var(--accent-amber)';
                avgBadge.style.borderColor = 'rgba(245, 158, 11, 0.4)';
            } else {
                avgBadge.style.color = 'var(--accent-green)';
                avgBadge.style.borderColor = 'rgba(16, 185, 129, 0.4)';
            }
        }

        function renderComparisonChart(comparison) {
            const canvas = document.getElementById('adminComparisonChart');
            if (!canvas || typeof Chart === 'undefined') return;

            if (adminComparisonChart) {
                adminComparisonChart.destroy();
            }

            const labels = comparison.chart_labels || ['Previous Month', 'Current Month', 'Baseline Average'];
            const values = comparison.chart_values || [0, 0, 0];

            const ctx = canvas.getContext('2d');
            adminComparisonChart = new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        label: 'Bill Amount (LKR)',
                        data: values,
                        backgroundColor: [
                            'rgba(245, 158, 11, 0.75)',  // Amber for Previous Month
                            'rgba(6, 182, 212, 0.75)',   // Cyan for Current Month
                            'rgba(139, 92, 246, 0.75)'   // Purple for Average
                        ],
                        borderColor: [
                            '#f59e0b',
                            '#06b6d4',
                            '#8b5cf6'
                        ],
                        borderWidth: 1.5,
                        borderRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return ` Total: LKR ${Number(context.raw).toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: 'rgba(255, 255, 255, 0.06)' },
                            ticks: {
                                color: '#9ca3af',
                                callback: function(val) {
                                    return 'LKR ' + (val >= 1000 ? (val / 1000).toFixed(1) + 'k' : val);
                                }
                            }
                        },
                        x: {
                            grid: { display: false },
                            ticks: {
                                color: '#9ca3af',
                                font: { weight: '600' }
                            }
                        }
                    }
                }
            });
        }

        function renderTrendChart(trends, mode) {
            const canvas = document.getElementById('adminTrendChart');
            if (!canvas || typeof Chart === 'undefined' || !trends) return;

            if (adminTrendChart) {
                adminTrendChart.destroy();
            }

            document.getElementById('trendHeaderRange').textContent = `${trends.range_months || 6}M`;

            let datasetLabel = 'Total Bill (LKR)';
            let datasetData = trends.bills_lkr || [];
            let strokeColor = '#3b82f6';
            let fillColor = 'rgba(59, 130, 246, 0.15)';
            let unitPrefix = 'LKR ';
            let unitSuffix = '';

            if (mode === 'energy') {
                datasetLabel = 'Electricity (kWh)';
                datasetData = trends.energy_kwh || [];
                strokeColor = '#f59e0b';
                fillColor = 'rgba(245, 158, 11, 0.15)';
                unitPrefix = '';
                unitSuffix = ' kWh';
            } else if (mode === 'water') {
                datasetLabel = 'Water Flow (Liters)';
                datasetData = trends.water_liters || [];
                strokeColor = '#0284c7';
                fillColor = 'rgba(2, 132, 199, 0.15)';
                unitPrefix = '';
                unitSuffix = ' L';
            }

            const ctx = canvas.getContext('2d');
            adminTrendChart = new Chart(ctx, {
                type: 'line',
                data: {
                    labels: trends.labels || [],
                    datasets: [{
                        label: datasetLabel,
                        data: datasetData,
                        borderColor: strokeColor,
                        backgroundColor: fillColor,
                        borderWidth: 2.5,
                        tension: 0.35,
                        fill: true,
                        pointBackgroundColor: strokeColor,
                        pointRadius: 4,
                        pointHoverRadius: 6
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            labels: { color: '#9ca3af', font: { weight: '600' } }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return ` ${datasetLabel}: ${unitPrefix}${Number(context.raw).toLocaleString()}${unitSuffix}`;
                                }
                            }
                        }
                    },
                    scales: {
                        y: {
                            beginAtZero: false,
                            grid: { color: 'rgba(255, 255, 255, 0.06)' },
                            ticks: {
                                color: '#9ca3af',
                                callback: function(val) {
                                    return unitPrefix + (val >= 1000 ? (val / 1000).toFixed(1) + 'k' : val) + unitSuffix;
                                }
                            }
                        },
                        x: {
                            grid: { color: 'rgba(255, 255, 255, 0.04)' },
                            ticks: { color: '#9ca3af' }
                        }
                    }
                }
            });
        }

        function renderMonthlyBillsTable(bills) {
            const tbody = document.getElementById('inspectorMonthlyBillsBody');
            if (!tbody) return;

            if (!bills || bills.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 16px;">No past bills recorded for this residence.</td></tr>';
                return;
            }

            let rowsHtml = '';
            bills.forEach(b => {
                let statusBadge = '<span class="status-pill" style="font-size: 0.7rem; padding: 2px 6px;">UNPAID</span>';
                if (b.bill_status === 'PAID') {
                    statusBadge = '<span class="status-pill" style="background: rgba(16, 185, 129, 0.15); color: var(--accent-green); border-color: rgba(16, 185, 129, 0.3); font-size: 0.7rem; padding: 2px 6px;">✓ PAID</span>';
                } else if (b.bill_status === 'EXCEEDED') {
                    statusBadge = '<span class="status-pill hazard" style="font-size: 0.7rem; padding: 2px 6px;">⚠️ SURGE</span>';
                }

                rowsHtml += `
                    <tr>
                        <td style="font-family: var(--font-mono); font-weight: 600;">${b.billing_month}</td>
                        <td>${Number(b.total_energy_kwh || 0).toLocaleString()} kWh</td>
                        <td>${Number(b.total_water_liters || 0).toLocaleString()} L</td>
                        <td style="font-family: var(--font-mono); font-weight: 700; color: var(--accent-cyan);">
                            LKR ${Number(b.total_bill_lkr || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                        </td>
                        <td>${statusBadge}</td>
                    </tr>
                `;
            });
            tbody.innerHTML = rowsHtml;
        }

        // ==============================================================================
        // ADMIN DYNAMIC TARIFF RATE MANAGEMENT & RESIDENT INVOICE PRINTING
        // ==============================================================================
        function openTariffModal() {
            document.getElementById('tariffSettingsModal').classList.add('active');
        }

        function closeTariffModal() {
            document.getElementById('tariffSettingsModal').classList.remove('active');
        }

        async function submitTariffSettings(e) {
            e.preventDefault();
            const elec = parseFloat(document.getElementById('inputTariffElec').value) || 40.0;
            const water = parseFloat(document.getElementById('inputTariffWater').value) || 12.0;
            const gas = parseFloat(document.getElementById('inputTariffGas').value) || 45.0;

            try {
                const res = await fetch('api/calculate_bill.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_tariffs',
                        tariff_electricity: elec,
                        tariff_water: water,
                        tariff_gas: gas
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    alert('Tariff schedule updated fleet-wide!\n\nElectricity: LKR ' + elec + '/kWh\nWater: LKR ' + water + '/100L\nGas: LKR ' + gas + '/unit');
                    closeTariffModal();
                    // Reload current resident data to reflect new tariffs
                    loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
                } else {
                    alert('Tariff update failed: ' + data.message);
                }
            } catch (err) {
                alert('Communication error: ' + err.message);
            }
        }

        async function inspectPrintInvoice() {
            try {
                const res = await fetch(`api/calculate_bill.php?action=invoice_data&home_id=${currentInspectorHomeId}`);
                const data = await res.json();
                if (data.status !== 'success') {
                    alert('Could not load invoice: ' + data.message);
                    return;
                }

                const inv = data.invoice;
                document.getElementById('admInvNumber').textContent = inv.invoice_no;
                document.getElementById('admInvResidentName').textContent = inv.resident.resident_name;
                document.getElementById('admInvSanctuaryName').textContent = inv.resident.home_name + ' (Home #' + inv.resident.home_id + ')';
                document.getElementById('admInvLocation').textContent = inv.resident.location;
                document.getElementById('admInvPhone').textContent = 'Phone: ' + (inv.resident.phone || '+94 77 123 4567');
                document.getElementById('admInvMonthFormatted').textContent = inv.month_formatted;
                document.getElementById('admInvIssueDate').textContent = inv.issue_date;
                document.getElementById('admInvDueDate').textContent = inv.due_date;
                document.getElementById('admInvGrandTotal').textContent = 'LKR ' + Number(inv.grand_total_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 });

                const stamp = document.getElementById('admInvoiceStatusStamp');
                if (inv.bill_status === 'PAID') {
                    stamp.textContent = '✓ PAID';
                    stamp.style.color = '#10b981';
                    stamp.style.borderColor = '#10b981';
                    document.getElementById('admInvTxnNote').textContent = `Settled on ${inv.paid_at || 'Online'} | Ref: ${inv.transaction_ref || 'N/A'}`;
                } else {
                    stamp.textContent = inv.bill_status === 'EXCEEDED' ? '⚠️ OVERDUE' : 'UNPAID';
                    stamp.style.color = '#ef4444';
                    stamp.style.borderColor = '#ef4444';
                    document.getElementById('admInvTxnNote').textContent = 'Pay via Resident Dashboard or Smart Guardian portal before due date.';
                }

                // Render Itemized Rows
                const tbody = document.getElementById('admInvItemsBody');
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

                document.getElementById('adminInvoiceModal').classList.add('active');
            } catch (err) {
                alert('Failed to load resident statement: ' + err.message);
            }
        }
    </script>

    <!-- ============================================================================== -->
    <!-- ADMIN MODALS                                                                   -->
    <!-- ============================================================================== -->

    <!-- 1. Tariff Rate Settings Modal -->
    <div class="modal-backdrop" id="tariffSettingsModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3>⚙️ Fleet-Wide Utility Tariff Schedule</h3>
                <button type="button" class="modal-close" onclick="closeTariffModal()">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 16px;">
                    Adjust base tariff rates applied across all smart residences. Newly submitted meter readings will compute costs using these updated rates.
                </p>

                <form id="tariffForm" onsubmit="submitTariffSettings(event)">
                    <div class="form-group">
                        <label class="form-label" for="inputTariffElec">⚡ Grid Electricity Tariff (LKR per kWh)</label>
                        <input type="number" step="0.5" min="1" id="inputTariffElec" class="form-control" value="<?= number_format($currentTariffs['ELECTRICITY'], 2, '.', ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="inputTariffWater">💧 Mains Water Tariff (LKR per 100 Liters)</label>
                        <input type="number" step="0.5" min="1" id="inputTariffWater" class="form-control" value="<?= number_format($currentTariffs['WATER'], 2, '.', ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="inputTariffGas">🛢️ Kitchen Gas Tariff (LKR per Unit)</label>
                        <input type="number" step="0.5" min="1" id="inputTariffGas" class="form-control" value="<?= number_format($currentTariffs['GAS'], 2, '.', ''); ?>" required>
                    </div>

                    <div style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 20px;">
                        ℹ️ Changes take effect immediately across all resident calculation forms and invoices.
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-weight: 700;">
                        Save & Apply Fleet Tariffs
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- 2. Admin Resident Printable Invoice Modal -->
    <div class="modal-backdrop" id="adminInvoiceModal">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <h3>🖨️ Resident Official Billing Statement</h3>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()" style="font-weight: 700;">
                        🖨️ Print / Save PDF
                    </button>
                    <button type="button" class="modal-close" onclick="document.getElementById('adminInvoiceModal').classList.remove('active')">&times;</button>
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
                                <span style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">Central Operations Fleet Administration</span>
                            </div>
                        </div>
                        <p style="font-size: 0.8rem; color: #64748b; margin-top: 6px;">
                            Official Statement of Utility Consumption & Autonomous Safety Sentinel Surcharges
                        </p>
                    </div>
                    <div style="text-align: right;">
                        <span id="admInvoiceStatusStamp" style="display: inline-block; padding: 4px 12px; border: 2px solid #ef4444; border-radius: 6px; color: #ef4444; font-weight: 800; font-size: 0.95rem; text-transform: uppercase; transform: rotate(-5deg);">
                            UNPAID
                        </span>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 8px;">
                            Statement Ref: <strong id="admInvNumber" style="font-family: monospace; color: #0f172a;">INV-SHG-0000</strong>
                        </div>
                    </div>
                </div>

                <!-- Resident & Statement Info Grid -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; font-size: 0.85rem;">
                    <div style="background: #f8fafc; padding: 14px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Resident Account Profile</span>
                        <div style="font-size: 1.05rem; font-weight: 700; color: #0f172a; margin-top: 4px;" id="admInvResidentName">Resident Name</div>
                        <div style="color: #475569;" id="admInvSanctuaryName">Villa Sanctuary</div>
                        <div style="color: #64748b;" id="admInvLocation">Location</div>
                        <div style="color: #64748b; font-family: monospace;" id="admInvPhone">Phone: +94 77 123 4567</div>
                    </div>
                    <div style="background: #f8fafc; padding: 14px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Billing Period</span>
                        <div style="display: flex; justify-content: space-between; margin-top: 6px;">
                            <span style="color: #64748b;">Billing Month:</span>
                            <strong id="admInvMonthFormatted" style="color: #0f172a;">Month YYYY</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                            <span style="color: #64748b;">Issue Date:</span>
                            <span id="admInvIssueDate" style="color: #0f172a; font-family: monospace;">YYYY-MM-DD</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                            <span style="color: #64748b;">Due Date:</span>
                            <strong id="admInvDueDate" style="color: #ef4444; font-family: monospace;">YYYY-MM-DD</strong>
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
                    <tbody id="admInvItemsBody" style="color: #334155;">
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
                        <div><strong>Certified by:</strong> Central Administration & Cloud Audit Gateway.</div>
                        <div style="font-family: monospace; margin-top: 4px;" id="admInvTxnNote">Digital signature verified.</div>
                    </div>
                    <div style="text-align: right;">
                        <span style="font-size: 0.8rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Total Amount Due</span>
                        <div id="admInvGrandTotal" style="font-size: 1.8rem; font-weight: 800; font-family: monospace; color: #0284c7;">
                            LKR 0.00
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

        function renderMeterReadingsTable(readings) {
            const tbody = document.getElementById('inspectorMeterReadingsBody');
            if (!tbody) return;

            if (!readings || readings.length === 0) {
                tbody.innerHTML = '<tr><td colspan="5" style="text-align: center; color: var(--text-muted); padding: 16px;">No recent meter submissions recorded.</td></tr>';
                return;
            }

            let rowsHtml = '';
            readings.forEach(r => {
                let typeIcon = '⚡';
                let typeColor = 'var(--accent-blue)';
                if (r.utility_type === 'WATER') {
                    typeIcon = '💧';
                    typeColor = 'var(--accent-cyan)';
                } else if (r.utility_type === 'GAS') {
                    typeIcon = '🛢️';
                    typeColor = 'var(--accent-amber)';
                }

                const dateStr = r.reading_date || (r.timestamp ? r.timestamp.substring(0, 10) : 'N/A');

                rowsHtml += `
                    <tr>
                        <td style="font-size: 0.75rem; color: var(--text-muted);">${dateStr}</td>
                        <td>
                            <span style="font-size: 0.75rem; font-weight: 700; color: ${typeColor};">
                                ${typeIcon} ${r.utility_type}
                            </span>
                        </td>
                        <td style="font-family: var(--font-mono); font-size: 0.75rem;">
                            ${Number(r.previous_reading || 0).toFixed(1)} ➔ ${Number(r.current_reading || 0).toFixed(1)}
                        </td>
                        <td style="font-family: var(--font-mono); font-weight: 600;">
                            +${Number(r.units_consumed || 0).toFixed(1)}
                        </td>
                        <td style="font-family: var(--font-mono); font-weight: 700; color: var(--accent-green);">
                            LKR ${Number(r.calculated_cost || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}
                        </td>
                    </tr>
                `;
            });
            tbody.innerHTML = rowsHtml;
        }

        // ==============================================================================
        // ADMIN DYNAMIC TARIFF RATE MANAGEMENT & RESIDENT INVOICE PRINTING
        // ==============================================================================
        function openTariffModal() {
            document.getElementById('tariffSettingsModal').classList.add('active');
        }

        function closeTariffModal() {
            document.getElementById('tariffSettingsModal').classList.remove('active');
        }

        async function submitTariffSettings(e) {
            e.preventDefault();
            const elec = parseFloat(document.getElementById('inputTariffElec').value) || 40.0;
            const water = parseFloat(document.getElementById('inputTariffWater').value) || 12.0;
            const gas = parseFloat(document.getElementById('inputTariffGas').value) || 45.0;

            try {
                const res = await fetch('api/calculate_bill.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'update_tariffs',
                        tariff_electricity: elec,
                        tariff_water: water,
                        tariff_gas: gas
                    })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    alert('Tariff schedule updated fleet-wide!\n\nElectricity: LKR ' + elec + '/kWh\nWater: LKR ' + water + '/100L\nGas: LKR ' + gas + '/unit');
                    closeTariffModal();
                    // Reload current resident data to reflect new tariffs
                    loadResidentInspector(currentInspectorHomeId, currentInspectorRange);
                } else {
                    alert('Tariff update failed: ' + data.message);
                }
            } catch (err) {
                alert('Communication error: ' + err.message);
            }
        }

        async function inspectPrintInvoice() {
            try {
                const res = await fetch(`api/calculate_bill.php?action=invoice_data&home_id=${currentInspectorHomeId}`);
                const data = await res.json();
                if (data.status !== 'success') {
                    alert('Could not load invoice: ' + data.message);
                    return;
                }

                const inv = data.invoice;
                document.getElementById('admInvNumber').textContent = inv.invoice_no;
                document.getElementById('admInvResidentName').textContent = inv.resident.resident_name;
                document.getElementById('admInvSanctuaryName').textContent = inv.resident.home_name + ' (Home #' + inv.resident.home_id + ')';
                document.getElementById('admInvLocation').textContent = inv.resident.location;
                document.getElementById('admInvPhone').textContent = 'Phone: ' + (inv.resident.phone || '+94 77 123 4567');
                document.getElementById('admInvMonthFormatted').textContent = inv.month_formatted;
                document.getElementById('admInvIssueDate').textContent = inv.issue_date;
                document.getElementById('admInvDueDate').textContent = inv.due_date;
                document.getElementById('admInvGrandTotal').textContent = 'LKR ' + Number(inv.grand_total_lkr).toLocaleString('en-US', { minimumFractionDigits: 2 });

                const stamp = document.getElementById('admInvoiceStatusStamp');
                if (inv.bill_status === 'PAID') {
                    stamp.textContent = '✓ PAID';
                    stamp.style.color = '#10b981';
                    stamp.style.borderColor = '#10b981';
                    document.getElementById('admInvTxnNote').textContent = `Settled on ${inv.paid_at || 'Online'} | Ref: ${inv.transaction_ref || 'N/A'}`;
                } else {
                    stamp.textContent = inv.bill_status === 'EXCEEDED' ? '⚠️ OVERDUE' : 'UNPAID';
                    stamp.style.color = '#ef4444';
                    stamp.style.borderColor = '#ef4444';
                    document.getElementById('admInvTxnNote').textContent = 'Pay via Resident Dashboard or Smart Guardian portal before due date.';
                }

                // Render Itemized Rows
                const tbody = document.getElementById('admInvItemsBody');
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

                document.getElementById('adminInvoiceModal').classList.add('active');
            } catch (err) {
                alert('Failed to load resident statement: ' + err.message);
            }
        }
    </script>

    <!-- ============================================================================== -->
    <!-- ADMIN MODALS                                                                   -->
    <!-- ============================================================================== -->

    <!-- 1. Tariff Rate Settings Modal -->
    <div class="modal-backdrop" id="tariffSettingsModal">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3>⚙️ Fleet-Wide Utility Tariff Schedule</h3>
                <button type="button" class="modal-close" onclick="closeTariffModal()">&times;</button>
            </div>
            <div class="modal-body">
                <p style="color: var(--text-secondary); font-size: 0.85rem; margin-bottom: 16px;">
                    Adjust base tariff rates applied across all smart residences. Newly submitted meter readings will compute costs using these updated rates.
                </p>

                <form id="tariffForm" onsubmit="submitTariffSettings(event)">
                    <div class="form-group">
                        <label class="form-label" for="inputTariffElec">⚡ Grid Electricity Tariff (LKR per kWh)</label>
                        <input type="number" step="0.5" min="1" id="inputTariffElec" class="form-control" value="<?= number_format($currentTariffs['ELECTRICITY'], 2, '.', ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="inputTariffWater">💧 Mains Water Tariff (LKR per 100 Liters)</label>
                        <input type="number" step="0.5" min="1" id="inputTariffWater" class="form-control" value="<?= number_format($currentTariffs['WATER'], 2, '.', ''); ?>" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="inputTariffGas">🛢️ Kitchen Gas Tariff (LKR per Unit)</label>
                        <input type="number" step="0.5" min="1" id="inputTariffGas" class="form-control" value="<?= number_format($currentTariffs['GAS'], 2, '.', ''); ?>" required>
                    </div>

                    <div style="font-size: 0.78rem; color: var(--text-muted); margin-bottom: 20px;">
                        ℹ️ Changes take effect immediately across all resident calculation forms and invoices.
                    </div>

                    <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; font-weight: 700;">
                        Save & Apply Fleet Tariffs
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- 2. Admin Resident Printable Invoice Modal -->
    <div class="modal-backdrop" id="adminInvoiceModal">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <h3>🖨️ Resident Official Billing Statement</h3>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="btn btn-primary btn-sm" onclick="window.print()" style="font-weight: 700;">
                        🖨️ Print / Save PDF
                    </button>
                    <button type="button" class="modal-close" onclick="document.getElementById('adminInvoiceModal').classList.remove('active')">&times;</button>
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
                                <span style="font-size: 0.75rem; color: #64748b; font-weight: 600; text-transform: uppercase;">Central Operations Fleet Administration</span>
                            </div>
                        </div>
                        <p style="font-size: 0.8rem; color: #64748b; margin-top: 6px;">
                            Official Statement of Utility Consumption & Autonomous Safety Sentinel Surcharges
                        </p>
                    </div>
                    <div style="text-align: right;">
                        <span id="admInvoiceStatusStamp" style="display: inline-block; padding: 4px 12px; border: 2px solid #ef4444; border-radius: 6px; color: #ef4444; font-weight: 800; font-size: 0.95rem; text-transform: uppercase; transform: rotate(-5deg);">
                            UNPAID
                        </span>
                        <div style="font-size: 0.8rem; color: #64748b; margin-top: 8px;">
                            Statement Ref: <strong id="admInvNumber" style="font-family: monospace; color: #0f172a;">INV-SHG-0000</strong>
                        </div>
                    </div>
                </div>

                <!-- Resident & Statement Info Grid -->
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; font-size: 0.85rem;">
                    <div style="background: #f8fafc; padding: 14px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Resident Account Profile</span>
                        <div style="font-size: 1.05rem; font-weight: 700; color: #0f172a; margin-top: 4px;" id="admInvResidentName">Resident Name</div>
                        <div style="color: #475569;" id="admInvSanctuaryName">Villa Sanctuary</div>
                        <div style="color: #64748b;" id="admInvLocation">Location</div>
                        <div style="color: #64748b; font-family: monospace;" id="admInvPhone">Phone: +94 77 123 4567</div>
                    </div>
                    <div style="background: #f8fafc; padding: 14px; border-radius: 6px; border: 1px solid #e2e8f0;">
                        <span style="font-size: 0.72rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Billing Period</span>
                        <div style="display: flex; justify-content: space-between; margin-top: 6px;">
                            <span style="color: #64748b;">Billing Month:</span>
                            <strong id="admInvMonthFormatted" style="color: #0f172a;">Month YYYY</strong>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                            <span style="color: #64748b;">Issue Date:</span>
                            <span id="admInvIssueDate" style="color: #0f172a; font-family: monospace;">YYYY-MM-DD</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; margin-top: 4px;">
                            <span style="color: #64748b;">Due Date:</span>
                            <strong id="admInvDueDate" style="color: #ef4444; font-family: monospace;">YYYY-MM-DD</strong>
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
                    <tbody id="admInvItemsBody" style="color: #334155;">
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
                        <div><strong>Certified by:</strong> Central Administration & Cloud Audit Gateway.</div>
                        <div style="font-family: monospace; margin-top: 4px;" id="admInvTxnNote">Digital signature verified.</div>
                    </div>
                    <div style="text-align: right;">
                        <span style="font-size: 0.8rem; color: #64748b; text-transform: uppercase; font-weight: 700;">Total Amount Due</span>
                        <div id="admInvGrandTotal" style="font-size: 1.8rem; font-weight: 800; font-family: monospace; color: #0284c7;">
                            LKR 0.00
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </script>
</body>
</html>
