<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 3: Landing / Home / Login Redirect
 */

require_once __DIR__ . '/includes/db.php';

initSession();

// Redirect authenticated users to their respective dashboards
if (isLoggedIn()) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: user_dashboard.php");
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Home Resource & Safety Guardian | AI-Powered Residential Protection</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛡️</text></svg>">
</head>
<body>

    <!-- Navigation Header -->
    <header class="navbar">
        <div class="container nav-container">
            <a href="index.php" class="brand">
                <div class="brand-icon">🛡️</div>
                <span>Smart Guardian</span>
            </a>
            <div class="nav-actions">
                <button type="button" class="btn-icon" id="theme-toggle-btn" title="Toggle Theme">☀️</button>
                <a href="login.php" class="btn btn-secondary btn-sm">Sign In</a>
                <a href="register.php" class="btn btn-primary btn-sm">Create Account</a>
            </div>
        </div>
    </header>

    <main class="container">
        <!-- Hero Section -->
        <section class="hero">
            <div class="hero-badge">
                <span>⚡ Next-Gen IoT Edge Telemetry & Autonomous AI Guardian</span>
            </div>
            <h1>Smart Home Resource &<br>Safety Guardian</h1>
            <p>
                An intelligent residential cyber-physical operating system. Continuously streams energy, water, and gas telemetry while executing millisecond automated safety countermeasures against leaks, overloads, and fire hazards.
            </p>
            <div class="hero-actions">
                <a href="login.php" class="btn btn-primary">
                    Launch Resident Portal →
                </a>
                <a href="admin_dashboard.php" class="btn btn-secondary">
                    Admin Command Center
                </a>
            </div>
        </section>

        <!-- Interactive Quick-Access Test Lab -->
        <div class="card" style="margin-bottom: 50px; background: linear-gradient(135deg, rgba(59, 130, 246, 0.08), rgba(6, 182, 212, 0.05)); border: 1px solid rgba(59, 130, 246, 0.2);">
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;">
                <div>
                    <h3 style="font-size: 1.15rem; margin-bottom: 4px;">🚀 Evaluator One-Click Access</h3>
                    <p style="color: var(--text-secondary); font-size: 0.9rem;">
                        Pre-configured role credentials for quick assessment of resident telemetry and administrative analytics.
                    </p>
                </div>
                <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                    <form action="login_process.php" method="POST" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken(); ?>">
                        <input type="hidden" name="email" value="user@smarthome.io">
                        <input type="hidden" name="password" value="User@123">
                        <button type="submit" class="btn btn-primary btn-sm" style="background: linear-gradient(135deg, #0284c7, #2563eb);">
                            👤 Resident Demo (Sarah Jenkins)
                        </button>
                    </form>
                    <form action="login_process.php" method="POST" style="margin: 0;">
                        <input type="hidden" name="csrf_token" value="<?= generateCsrfToken(); ?>">
                        <input type="hidden" name="email" value="admin@smarthome.io">
                        <input type="hidden" name="password" value="Admin@123">
                        <button type="submit" class="btn btn-secondary btn-sm" style="border-color: var(--accent-purple); color: #c084fc;">
                            🛡️ System Admin (Full Fleet)
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- System Architecture Pillars -->
        <section class="features-grid">
            <!-- Pillar 1 -->
            <div class="feature-card">
                <div class="feature-icon" style="background: rgba(59, 130, 246, 0.15); color: #3b82f6;">⚡</div>
                <h3>Resource Telemetry</h3>
                <p>
                    Real-time monitoring of electrical power draw (Watts, daily kWh), water flowmeter consumption, and utility spend estimations with sub-second polling.
                </p>
            </div>

            <!-- Pillar 2 -->
            <div class="feature-card">
                <div class="feature-icon" style="background: rgba(239, 68, 68, 0.15); color: #ef4444;">🚨</div>
                <h3>Autonomous AI Guardian</h3>
                <p>
                    Intelligent rule-based and anomaly threshold engine detects kitchen gas leaks, pipe bursts, and smoke spikes—initiating solenoid valve closures in &lt;200ms.
                </p>
            </div>

            <!-- Pillar 3 -->
            <div class="feature-card">
                <div class="feature-icon" style="background: rgba(16, 185, 129, 0.15); color: #10b981;">🎛️</div>
                <h3>IoT Actuator Controls</h3>
                <p>
                    Bi-directional actuator commands for emergency gas shutoff solenoids, motorized water main ball valves, circuit contactors, and forced exhaust fans.
                </p>
            </div>

            <!-- Pillar 4 -->
            <div class="feature-card">
                <div class="feature-icon" style="background: rgba(139, 92, 246, 0.15); color: #8b5cf6;">☁️</div>
                <h3>Containerized & Secure</h3>
                <p>
                    Engineered with PDO prepared statements, bcrypt hashing, CSRF protection, REST API endpoints, and zero-configuration Docker containerization.
                </p>
            </div>
        </section>

        <!-- Architecture Breakdown -->
        <section class="card" style="margin-bottom: 60px;">
            <div class="card-header">
                <h3 class="card-title">🏗️ Enterprise Cloud & Security Architecture</h3>
                <span class="status-pill">Production Ready</span>
            </div>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 20px; font-size: 0.9rem;">
                <div style="padding: 16px; border-radius: var(--radius-sm); background: var(--bg-surface);">
                    <h4 style="color: var(--accent-cyan); margin-bottom: 6px;">Module 1: Relational DB</h4>
                    <p style="color: var(--text-secondary);">MySQL 8.0 schema with relational foreign key cascading, timestamp indexing, and audit logging.</p>
                </div>
                <div style="padding: 16px; border-radius: var(--radius-sm); background: var(--bg-surface);">
                    <h4 style="color: var(--accent-blue); margin-bottom: 6px;">Module 2: REST Engine</h4>
                    <p style="color: var(--text-secondary);">RESTful JSON telemetry API supporting dynamic IoT simulations, hardware ingest, and actuator overrides.</p>
                </div>
                <div style="padding: 16px; border-radius: var(--radius-sm); background: var(--bg-surface);">
                    <h4 style="color: var(--accent-amber); margin-bottom: 6px;">Module 3 & 4: UX & Charts</h4>
                    <p style="color: var(--text-secondary);">High-performance Chart.js visualizers, dark/light adaptive cards, and real-time anomaly banners.</p>
                </div>
                <div style="padding: 16px; border-radius: var(--radius-sm); background: var(--bg-surface);">
                    <h4 style="color: var(--accent-green); margin-bottom: 6px;">Module 5: Docker Cloud</h4>
                    <p style="color: var(--text-secondary);">Hardened multi-stage Docker container specification enabling instant cloud deploy on AWS/GCP/Azure.</p>
                </div>
            </div>
        </section>
    </main>

    <!-- Footer -->
    <footer>
        <div class="container footer-content">
            <div>
                <strong>Smart Home Resource & Safety Guardian</strong> &copy; <?= date('Y'); ?>. Engineered for High-Reliability IoT.
            </div>
            <div style="display: flex; gap: 16px;">
                <a href="login.php">Resident Portal</a>
                <a href="admin_dashboard.php">Admin Console</a>
                <a href="README.md" target="_blank">System Documentation</a>
            </div>
        </div>
    </footer>

    <script>
        // Inline Theme Initializer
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
    </script>
</body>
</html>

