<?php
/**
 * Smart Home Resource & Safety Guardian
 * Module 3: Secure Login Portal
 */

require_once __DIR__ . '/includes/db.php';

initSession();

// Redirect if already logged in
if (isLoggedIn()) {
    if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: user_dashboard.php");
    }
    exit;
}

$errorMessage = $_SESSION['auth_error'] ?? null;
unset($_SESSION['auth_error']);

$successMessage = $_SESSION['auth_success'] ?? null;
unset($_SESSION['auth_success']);

if (isset($_GET['registered'])) {
    $successMessage = "Account provisioned successfully! You can now log in.";
} elseif (isset($_GET['msg']) && $_GET['msg'] === 'logged_out') {
    $successMessage = "You have been securely signed out.";
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In | Smart Home Resource & Safety Guardian</title>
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
                <a href="register.php" class="btn btn-secondary btn-sm">Register</a>
            </div>
        </div>
    </header>

    <main class="auth-wrapper">
        <div class="auth-card">
            <div class="auth-header">
                <div class="brand-icon" style="margin: 0 auto 16px; width: 48px; height: 48px; font-size: 1.5rem;">🔐</div>
                <h2>Sanctuary Access</h2>
                <p>Sign in to monitor residential telemetry & emergency systems</p>
            </div>

            <?php if ($errorMessage): ?>
                <div style="padding: 12px 16px; border-radius: var(--radius-sm); background: rgba(239, 68, 68, 0.15); border: 1px solid rgba(239, 68, 68, 0.4); color: #fca5a5; font-size: 0.85rem; margin-bottom: 20px;">
                    ⚠️ <?= sanitize($errorMessage); ?>
                </div>
            <?php endif; ?>

            <?php if ($successMessage): ?>
                <div style="padding: 12px 16px; border-radius: var(--radius-sm); background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.4); color: #6ee7b7; font-size: 0.85rem; margin-bottom: 20px;">
                    ✓ <?= sanitize($successMessage); ?>
                </div>
            <?php endif; ?>

            <form action="login_process.php" method="POST" id="loginForm">
                <input type="hidden" name="csrf_token" value="<?= generateCsrfToken(); ?>">

                <div class="form-group">
                    <label class="form-label" for="email">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="resident@smarthome.io" required autofocus>
                </div>

                <div class="form-group">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <label class="form-label" for="password" style="margin-bottom: 0;">Password</label>
                        <button type="button" id="togglePassword" style="background: none; border: none; color: var(--accent-blue); font-size: 0.8rem; cursor: pointer;">
                            Show
                        </button>
                    </div>
                    <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px; margin-top: 10px;">
                    Authorize & Sign In
                </button>
            </form>

            <!-- Quick Demo Credentials Box -->
            <div class="demo-credentials-box">
                <h5>⚡ Quick 1-Click Demo Evaluation</h5>
                <div class="demo-buttons-row">
                    <button type="button" class="btn btn-secondary btn-sm" id="fillUserDemo" style="flex: 1; font-size: 0.78rem;">
                        👤 Resident Demo
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" id="fillAdminDemo" style="flex: 1; font-size: 0.78rem;">
                        🛡️ Admin Demo
                    </button>
                </div>
            </div>

            <div style="text-align: center; margin-top: 24px; font-size: 0.85rem; color: var(--text-secondary);">
                Don't have an account? <a href="register.php" style="font-weight: 600;">Register sanctuary</a>
            </div>
        </div>
    </main>

    <script>
        // Password visibility toggle
        const toggleBtn = document.getElementById('togglePassword');
        const passInput = document.getElementById('password');
        if (toggleBtn && passInput) {
            toggleBtn.addEventListener('click', () => {
                const isPassword = passInput.type === 'password';
                passInput.type = isPassword ? 'text' : 'password';
                toggleBtn.textContent = isPassword ? 'Hide' : 'Show';
            });
        }

        // Demo credential autofill
        const emailInput = document.getElementById('email');
        document.getElementById('fillUserDemo')?.addEventListener('click', () => {
            emailInput.value = 'user@smarthome.io';
            passInput.value = 'User@123';
            showAutoFillHighlight();
        });

        document.getElementById('fillAdminDemo')?.addEventListener('click', () => {
            emailInput.value = 'admin@smarthome.io';
            passInput.value = 'Admin@123';
            showAutoFillHighlight();
        });

        function showAutoFillHighlight() {
            emailInput.style.borderColor = 'var(--accent-blue)';
            passInput.style.borderColor = 'var(--accent-blue)';
            setTimeout(() => {
                emailInput.style.borderColor = '';
                passInput.style.borderColor = '';
            }, 1000);
        }

        // Theme toggle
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

