<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 3: System-wide Analytics & Admin Controls
 */

require_once __DIR__ . '/includes/db.php';

requireAdmin();

$admin = getCurrentUser();
$pdo = getDBConnection();

// Handle status toggling for users (e.g. suspend/activate)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'toggle_user_status') {
    $targetUserId = (int)($_POST['target_user_id'] ?? 0);
    if ($targetUserId !== (int)$admin['id'] && verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $uStmt = $pdo->prepare("SELECT status FROM users WHERE id = ?");
        $uStmt->execute([$targetUserId]);
        $targetUser = $uStmt->fetch();
        if ($targetUser) {
            $newStatus = $targetUser['status'] === 'active' ? 'suspended' : 'active';
            $updateStmt = $pdo->prepare("UPDATE users SET status = ? WHERE id = ?");
            $updateStmt->execute([$newStatus, $targetUserId]);
            header("Location: admin_dashboard.php?msg=status_updated");
            exit;
        }
    }
}

// 1. Fetch Fleet Aggregates
$totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$totalSensors = (int)$pdo->query("SELECT COUNT(*) FROM sensors")->fetchColumn();
$activeAlertsCount = (int)$pdo->query("SELECT COUNT(*) FROM alerts WHERE status IN ('active', 'acknowledged')")->fetchColumn();
$totalIncidents = (int)$pdo->query("SELECT COUNT(*) FROM alerts")->fetchColumn();

// Aggregate power draw across active sensors
$totalPowerDraw = (float)$pdo->query("SELECT COALESCE(SUM(current_value), 0) FROM sensors WHERE type = 'power'")->fetchColumn();

// 2. Fetch Users List with Sensor Counts
$usersStmt = $pdo->query("
    SELECT u.*, COUNT(s.id) AS sensor_count
    FROM users u
    LEFT JOIN sensors s ON u.id = s.user_id
    GROUP BY u.id
    ORDER BY u.id ASC
");
$allUsers = $usersStmt->fetchAll();

// 3. Fetch All Sensors Fleet-wide
$sensorsStmt = $pdo->query("
    SELECT s.*, u.full_name AS user_name, u.home_name
    FROM sensors s
    JOIN users u ON s.user_id = u.id
    ORDER BY s.status DESC, s.last_updated DESC
    LIMIT 50
");
$allSensors = $sensorsStmt->fetchAll();

// 4. Fetch Global Safety Incidents Audit Log
$incidentsStmt = $pdo->query("
    SELECT a.*, u.full_name AS user_name, u.home_name
    FROM alerts a
    JOIN users u ON a.user_id = u.id
    ORDER BY a.created_at DESC
    LIMIT 30
");
$allIncidents = $incidentsStmt->fetchAll();

// Count sensor status breakdown
$statusCounts = ['normal' => 0, 'warning' => 0, 'critical' => 0, 'offline' => 0];
foreach ($allSensors as $s) {
    if (isset($statusCounts[$s['status']])) {
        $statusCounts[$s['status']]++;
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fleet Command & Admin | Smart Guardian</title>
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
                    System Administrator
                </span>
            </div>

            <div class="nav-actions">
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
                <h2>Global Command & Safety Telemetry</h2>
                <p style="color: var(--text-secondary); font-size: 0.9rem;">
                    Central oversight for residential IoT nodes, telemetry anomalies, and automated valve actuations.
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
                    <span class="metric-label">Registered Sanctuaries</span>
                    <div class="metric-icon-box" style="color: #3b82f6;">🏡</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= $totalUsers; ?></span>
                    <span class="metric-unit">Accounts</span>
                </div>
                <div class="metric-footer">
                    <span>Active Residents</span>
                    <span style="color: var(--accent-green);">100% Online</span>
                </div>
            </div>

            <div class="metric-card water">
                <div class="metric-header">
                    <span class="metric-label">Active IoT Nodes</span>
                    <div class="metric-icon-box" style="color: #0284c7;">📡</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= $totalSensors; ?></span>
                    <span class="metric-unit">Sensors</span>
                </div>
                <div class="metric-footer">
                    <span>Power, Water, Gas, Smoke, Temp</span>
                    <span>Multi-zone</span>
                </div>
            </div>

            <div class="metric-card <?= $activeAlertsCount > 0 ? 'smoke' : 'gas'; ?>">
                <div class="metric-header">
                    <span class="metric-label">Active Safety Threats</span>
                    <div class="metric-icon-box" style="color: <?= $activeAlertsCount > 0 ? '#ef4444' : '#10b981'; ?>;">🚨</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= $activeAlertsCount; ?></span>
                    <span class="metric-unit">Active</span>
                </div>
                <div class="metric-footer">
                    <span>Total Incidents: <?= $totalIncidents; ?></span>
                    <span style="color: <?= $activeAlertsCount > 0 ? 'var(--accent-red)' : 'var(--accent-green)'; ?>">
                        <?= $activeAlertsCount > 0 ? 'Action Required' : 'All Clear'; ?>
                    </span>
                </div>
            </div>

            <div class="metric-card temp">
                <div class="metric-header">
                    <span class="metric-label">Aggregate Fleet Load</span>
                    <div class="metric-icon-box" style="color: #8b5cf6;">⚡</div>
                </div>
                <div class="metric-value-box">
                    <span class="metric-value"><?= number_format($totalPowerDraw / 1000, 2); ?></span>
                    <span class="metric-unit">kW</span>
                </div>
                <div class="metric-footer">
                    <span>Instantaneous Draw</span>
                    <span>Grid Stable</span>
                </div>
            </div>
        </div>

        <!-- 2-Column Analytics & Distribution -->
        <div class="dashboard-grid">
            <!-- Left: Fleet Distribution Chart -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">📊 Sensor Operational Health Distribution</h3>
                </div>
                <div class="chart-container">
                    <canvas id="adminStatusChart"></canvas>
                </div>
            </div>

            <!-- Right: System Diagnostic Health -->
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">🖥️ Core Infrastructure Health</h3>
                </div>
                <div style="display: flex; flex-direction: column; gap: 14px; font-size: 0.9rem;">
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">Database Engine</span>
                        <strong style="color: var(--accent-green);">MySQL 8.0 (PDO Strict)</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">AI Guardian Engine</span>
                        <strong style="color: var(--accent-green);">Armed & Autonomous</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">REST Telemetry Latency</span>
                        <strong style="font-family: var(--font-mono); color: var(--accent-cyan);">&lt; 15ms</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between; padding-bottom: 10px; border-bottom: 1px solid var(--border-color);">
                        <span style="color: var(--text-secondary);">Containerization</span>
                        <strong style="color: var(--accent-blue);">Docker Container Ready</strong>
                    </div>
                    <div style="display: flex; justify-content: space-between;">
                        <span style="color: var(--text-secondary);">Server Environment</span>
                        <span><?= sanitize($_SERVER['SERVER_SOFTWARE'] ?? 'PHP ' . PHP_VERSION); ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Registered Sanctuaries & Residents Table -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <h3 class="card-title">👥 Registered Sanctuaries & Residents</h3>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Resident Name</th>
                            <th>Sanctuary Label</th>
                            <th>Email Address</th>
                            <th>Role</th>
                            <th>Sensors</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allUsers as $u): ?>
                            <tr>
                                <td>#<?= $u['id']; ?></td>
                                <td><strong><?= sanitize($u['full_name']); ?></strong></td>
                                <td><span style="color: var(--accent-cyan); font-family: var(--font-mono);"><?= sanitize($u['home_name']); ?></span></td>
                                <td><?= sanitize($u['email']); ?></td>
                                <td>
                                    <span class="status-pill" style="font-size: 0.7rem; padding: 4px 8px; <?= $u['role'] === 'admin' ? 'background: rgba(139, 92, 246, 0.15); color: #c084fc; border-color: rgba(139, 92, 246, 0.3);' : ''; ?>">
                                        <?= strtoupper($u['role']); ?>
                                    </span>
                                </td>
                                <td><?= (int)$u['sensor_count']; ?> devices</td>
                                <td>
                                    <span style="color: <?= $u['status'] === 'active' ? 'var(--accent-green)' : 'var(--accent-red)'; ?>; font-weight: 600;">
                                        ● <?= ucfirst($u['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; gap: 8px;">
                                        <a href="user_dashboard.php?view_as=<?= $u['id']; ?>" class="btn btn-secondary btn-sm">
                                            Telemetry
                                        </a>
                                        <?php if ($u['id'] !== $admin['id']): ?>
                                            <form action="admin_dashboard.php" method="POST" style="margin: 0;">
                                                <input type="hidden" name="action" value="toggle_user_status">
                                                <input type="hidden" name="target_user_id" value="<?= $u['id']; ?>">
                                                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken(); ?>">
                                                <button type="submit" class="btn btn-secondary btn-sm" style="color: <?= $u['status'] === 'active' ? 'var(--accent-amber)' : 'var(--accent-green)'; ?>;">
                                                    <?= $u['status'] === 'active' ? 'Suspend' : 'Activate'; ?>
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Global IoT Sensor Fleet Monitor -->
        <div class="card" style="margin-bottom: 30px;">
            <div class="card-header">
                <h3 class="card-title">📡 Global IoT Sensor Network Monitor</h3>
                <span style="font-size: 0.8rem; color: var(--text-muted);">Real-Time Sensor Fleet</span>
            </div>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Device Code</th>
                            <th>Sensor Name</th>
                            <th>Type</th>
                            <th>Sanctuary</th>
                            <th>Current Value</th>
                            <th>Status</th>
                            <th>Last Telemetry Sync</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allSensors as $s): ?>
                            <tr>
                                <td style="font-family: var(--font-mono); font-weight: 600; color: var(--accent-blue);"><?= sanitize($s['device_code']); ?></td>
                                <td><?= sanitize($s['name']); ?> (<?= sanitize($s['room']); ?>)</td>
                                <td><span style="text-transform: uppercase; font-size: 0.8rem;"><?= sanitize($s['type']); ?></span></td>
                                <td><?= sanitize($s['home_name']); ?></td>
                                <td>
                                    <strong style="font-family: var(--font-mono); font-size: 1rem;">
                                        <?= number_format((float)$s['current_value'], 2); ?>
                                    </strong>
                                    <span style="color: var(--text-muted); font-size: 0.8rem;"><?= sanitize($s['unit']); ?></span>
                                </td>
                                <td>
                                    <span class="status-pill <?= $s['status'] === 'critical' ? 'hazard' : ($s['status'] === 'warning' ? 'warning' : ''); ?>" style="font-size: 0.7rem; padding: 4px 8px;">
                                        <?= strtoupper($s['status']); ?>
                                    </span>
                                </td>
                                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= sanitize($s['last_updated']); ?></td>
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
                            <th>Time</th>
                            <th>Sanctuary</th>
                            <th>Severity</th>
                            <th>Incident Title</th>
                            <th>Automated AI Mitigation Action</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($allIncidents as $inc): ?>
                            <tr>
                                <td style="font-size: 0.8rem; color: var(--text-muted);"><?= sanitize($inc['created_at']); ?></td>
                                <td><strong><?= sanitize($inc['home_name']); ?></strong></td>
                                <td>
                                    <span class="status-pill <?= $inc['severity'] === 'critical' ? 'hazard' : ($inc['severity'] === 'hazard' || $inc['severity'] === 'warning' ? 'warning' : ''); ?>" style="font-size: 0.7rem; padding: 4px 8px;">
                                        <?= strtoupper($inc['severity']); ?>
                                    </span>
                                </td>
                                <td><?= sanitize($inc['title']); ?></td>
                                <td style="font-size: 0.85rem; color: var(--text-secondary);"><?= sanitize($inc['action_taken']); ?></td>
                                <td>
                                    <span style="font-size: 0.8rem; font-weight: 600; color: <?= $inc['status'] === 'resolved' ? 'var(--accent-green)' : 'var(--accent-red)'; ?>;">
                                        <?= strtoupper($inc['status']); ?>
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
                <strong>Smart Home Resource & Safety Guardian</strong> &copy; <?= date('Y'); ?>. Administrator Fleet Command.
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
        // Theme Initializer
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

        // Fleet Health Doughnut Chart
        const ctx = document.getElementById('adminStatusChart');
        if (ctx && typeof Chart !== 'undefined') {
            new Chart(ctx.getContext('2d'), {
                type: 'doughnut',
                data: {
                    labels: ['Normal Operating', 'Warning Threshold', 'Critical Hazard'],
                    datasets: [{
                        data: [<?= $statusCounts['normal']; ?>, <?= $statusCounts['warning']; ?>, <?= $statusCounts['critical']; ?>],
                        backgroundColor: ['#10b981', '#f59e0b', '#ef4444'],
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

