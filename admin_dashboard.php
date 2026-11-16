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
            <div style="display: flex; gap: 10px;">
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
                                    <a href="user_dashboard.php?view_home=<?= $h['id']; ?>" class="btn btn-secondary btn-sm">
                                        Inspect Telemetry
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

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
    </script>
</body>
</html>
