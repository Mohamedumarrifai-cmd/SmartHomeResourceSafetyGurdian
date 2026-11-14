<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 3: User Registration Portal
 */

require_once __DIR__ . '/includes/db.php';

initSession();

// Redirect if already logged in
if (isLoggedIn()) {
    header("Location: user_dashboard.php");
    exit;
}

$errorMessage = $_SESSION['reg_error'] ?? null;
unset($_SESSION['reg_error']);

$old = $_SESSION['reg_old'] ?? [];
unset($_SESSION['reg_old']);
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Sanctuary | Smart Home Resource & Safety Guardian</title>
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
            </div>
        </div>
    </header>

    <main class="auth-wrapper">
        <div class="auth-card" style="max-width: 520px;">
            <div class="auth-header">
                <div class="brand-icon" style="margin: 0 auto 16px; width: 48px; height: 48px; font-size: 1.5rem;">🏡</div>
                <h2>Register Sanctuary</h2>
                <p>Deploy AI Guardian telemetry & automated actuators to your home</p>
            </div>

            <?php if ($errorMessage): ?>
                <div style="padding: 12px 16px; border-radius: var(--radius-sm); background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; font-size: 0.85rem; margin-bottom: 20px;">
                    ⚠️ <?= sanitize($errorMessage); ?>
                </div>
            <?php endif; ?>

            <form action="register_process.php" method="POST" id="regForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken(); ?>">

                <div class="form-group">
                    <label class="form-label" for="full_name">Full Legal / Preferred Name</label>
                    <input type="text" id="full_name" name="full_name" class="form-control" placeholder="Sarah Jenkins" value="<?= sanitize($old['full_name'] ?? ''); ?>" required autofocus>
                </div>

                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="resident@smarthome.io" value="<?= sanitize($old['email'] ?? ''); ?>" required>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div class="form-group">
                        <label class="form-label" for="home_name">Residence Label</label>
                        <input type="text" id="home_name" name="home_name" class="form-control" placeholder="Villa Aurora #402" value="<?= sanitize($old['home_name'] ?? 'Villa Aurora #402'); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="phone">Emergency Mobile</label>
                        <input type="tel" id="phone" name="phone" class="form-control" placeholder="+1 (555) 742-9921" value="<?= sanitize($old['phone'] ?? ''); ?>">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 14px;">
                    <div class="form-group">
                        <label class="form-label" for="password">Password</label>
                        <input type="password" id="password" name="password" class="form-control" placeholder="Min. 6 chars" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="confirm_password">Confirm Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-type password" required>
                    </div>
                </div>

                <div style="padding: 12px; border-radius: var(--radius-sm); background: rgba(59, 130, 246, 0.08); border: 1px solid rgba(59, 130, 246, 0.2); font-size: 0.8rem; color: var(--text-secondary); margin-bottom: 20px;">
                    ℹ️ <strong>Auto-Provisioning:</strong> Registering provisions 5 standard telemetry probes (Power, Water, Gas, Smoke, Temp) and 4 emergency actuators automatically.
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px;">
                    Complete Registration & Provision IoT
                </button>
            </form>

            <div style="text-align: center; margin-top: 24px; font-size: 0.85rem; color: var(--text-secondary);">
                Already have an account? <a href="login.php" style="font-weight: 600;">Sign in here</a>
            </div>
        </div>
    </main>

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
    </script>
</body>
</html>

