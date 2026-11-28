/**
 * Smart Home Resource & Safety Guardian
 * Module 3 & 4: Chart.js Live Graphs & IoT Simulation Triggers
 */

(function () {
    'use strict';

    // State Variables
    let powerChartInstance = null;
    let resourceChartInstance = null;
    let autoPollingActive = true;
    let pollingIntervalId = null;
    const POLLING_INTERVAL_MS = 3000;

    // DOM Elements
    const elements = {
        powerValue: document.getElementById('metric-power-val'),
        powerKwh: document.getElementById('metric-power-kwh'),
        powerCost: document.getElementById('metric-power-cost'),
        waterValue: document.getElementById('metric-water-val'),
        waterToday: document.getElementById('metric-water-today'),
        gasValue: document.getElementById('metric-gas-val'),
        smokeValue: document.getElementById('metric-smoke-val'),
        tempValue: document.getElementById('metric-temp-val'),
        statusPill: document.getElementById('system-status-pill'),
        statusText: document.getElementById('system-status-text'),
        aiBanner: document.getElementById('ai-guardian-banner'),
        aiBannerTitle: document.getElementById('ai-banner-title'),
        aiBannerMsg: document.getElementById('ai-banner-msg'),
        aiBannerRec: document.getElementById('ai-banner-rec'),
        alertsContainer: document.getElementById('active-alerts-list'),
        historyAlertsContainer: document.getElementById('resolved-alerts-list'),
        autoPollToggle: document.getElementById('toggle-auto-stream'),
        themeToggleBtn: document.getElementById('theme-toggle-btn')
    };

    /**
     * Initializes Charts, Event Listeners, and Telemetry Loop
     */
    function init() {
        initTheme();
        initCharts();
        setupSimulationTriggers();
        setupActuatorControls();
        setupAlertListeners();

        // Initial Telemetry Fetch
        fetchTelemetry();

        // Start Auto-Polling
        startPolling();

        if (elements.autoPollToggle) {
            elements.autoPollToggle.addEventListener('change', function () {
                autoPollingActive = this.checked;
                if (autoPollingActive) {
                    startPolling();
                    showToast('Live IoT Telemetry streaming resumed.', 'info');
                } else {
                    stopPolling();
                    showToast('Live streaming paused.', 'info');
                }
            });
        }

        if (elements.themeToggleBtn) {
            elements.themeToggleBtn.addEventListener('click', toggleTheme);
        }
    }

    /**
     * Theme Toggle Management
     */
    function initTheme() {
        const savedTheme = localStorage.getItem('shg_theme') || 'dark';
        document.documentElement.setAttribute('data-theme', savedTheme);
        updateThemeIcon(savedTheme);
    }

    function toggleTheme() {
        const currentTheme = document.documentElement.getAttribute('data-theme') || 'dark';
        const newTheme = currentTheme === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-theme', newTheme);
        localStorage.setItem('shg_theme', newTheme);
        updateThemeIcon(newTheme);

        // Update Chart font/grid colors
        if (powerChartInstance && resourceChartInstance) {
            updateChartTheme(newTheme);
        }
    }

    function updateThemeIcon(theme) {
        if (!elements.themeToggleBtn) return;
        elements.themeToggleBtn.innerHTML = theme === 'dark' ? '☀️' : '🌙';
        elements.themeToggleBtn.title = theme === 'dark' ? 'Switch to Light Mode' : 'Switch to Dark Mode';
    }

    /**
     * Setup Chart.js Graphs
     */
    function initCharts() {
        const powerCanvas = document.getElementById('powerUsageChart');
        const resourceCanvas = document.getElementById('resourceFlowChart');

        if (!powerCanvas || !resourceCanvas || typeof Chart === 'undefined') {
            return;
        }

        const isDark = (document.documentElement.getAttribute('data-theme') || 'dark') === 'dark';
        const gridColor = isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(0, 0, 0, 0.06)';
        const textColor = isDark ? '#9ca3af' : '#64748b';

        // 1. Power Consumption Trend Chart
        const powerCtx = powerCanvas.getContext('2d');
        const powerGradient = powerCtx.createLinearGradient(0, 0, 0, 300);
        powerGradient.addColorStop(0, 'rgba(59, 130, 246, 0.45)');
        powerGradient.addColorStop(1, 'rgba(59, 130, 246, 0.0)');

        powerChartInstance = new Chart(powerCtx, {
            type: 'line',
            data: {
                labels: ['--:--', '--:--', '--:--', '--:--'],
                datasets: [{
                    label: 'Grid Electrical Load (Watts)',
                    data: [500, 650, 720, 680],
                    borderColor: '#3b82f6',
                    borderWidth: 2.5,
                    backgroundColor: powerGradient,
                    fill: true,
                    tension: 0.35,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#60a5fa'
                }]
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
                        padding: 10
                    }
                },
                scales: {
                    x: {
                        grid: { color: gridColor },
                        ticks: { color: textColor }
                    },
                    y: {
                        grid: { color: gridColor },
                        ticks: { color: textColor },
                        suggestedMin: 0,
                        suggestedMax: 2000
                    }
                }
            }
        });

        // 2. Resource Dynamics: Water vs Gas
        const resourceCtx = resourceCanvas.getContext('2d');
        resourceChartInstance = new Chart(resourceCtx, {
            type: 'line',
            data: {
                labels: ['--:--', '--:--', '--:--', '--:--'],
                datasets: [
                    {
                        label: 'Water Flow (L/min)',
                        data: [0, 2.5, 4.0, 2.8],
                        borderColor: '#0284c7',
                        backgroundColor: 'rgba(2, 132, 199, 0.15)',
                        borderWidth: 2,
                        tension: 0.35,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Gas Sniffer (ppm)',
                        data: [15, 17, 18, 17.5],
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.15)',
                        borderWidth: 2,
                        tension: 0.35,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                animation: { duration: 600 },
                plugins: {
                    legend: {
                        display: true,
                        labels: { color: textColor, font: { family: "'Plus Jakarta Sans', sans-serif" } }
                    }
                },
                scales: {
                    x: {
                        grid: { color: gridColor },
                        ticks: { color: textColor }
                    },
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                        title: { display: true, text: 'L/min', color: textColor },
                        grid: { color: gridColor },
                        ticks: { color: textColor },
                        suggestedMin: 0,
                        suggestedMax: 15
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        title: { display: true, text: 'ppm', color: textColor },
                        grid: { drawOnChartArea: false },
                        ticks: { color: textColor },
                        suggestedMin: 0,
                        suggestedMax: 100
                    }
                }
            }
        });
    }

    function updateChartTheme(theme) {
        const isDark = theme === 'dark';
        const gridColor = isDark ? 'rgba(255, 255, 255, 0.06)' : 'rgba(0, 0, 0, 0.06)';
        const textColor = isDark ? '#9ca3af' : '#64748b';

        [powerChartInstance, resourceChartInstance].forEach(chart => {
            if (!chart) return;
            chart.options.plugins.legend.labels.color = textColor;
            if (chart.options.scales.x) {
                chart.options.scales.x.grid.color = gridColor;
                chart.options.scales.x.ticks.color = textColor;
            }
            if (chart.options.scales.y) {
                chart.options.scales.y.grid.color = gridColor;
                chart.options.scales.y.ticks.color = textColor;
                if (chart.options.scales.y.title) chart.options.scales.y.title.color = textColor;
            }
            if (chart.options.scales.y1) {
                chart.options.scales.y1.ticks.color = textColor;
                if (chart.options.scales.y1.title) chart.options.scales.y1.title.color = textColor;
            }
            chart.update();
        });
    }

    /**
     * Start/Stop Auto Telemetry Polling
     */
    function startPolling() {
        if (pollingIntervalId) clearInterval(pollingIntervalId);
        pollingIntervalId = setInterval(fetchTelemetry, POLLING_INTERVAL_MS);
    }

    function stopPolling() {
        if (pollingIntervalId) {
            clearInterval(pollingIntervalId);
            pollingIntervalId = null;
        }
    }

    /**
     * Fetches live telemetry from the backend REST API
     */
    async function fetchTelemetry() {
        try {
            const response = await fetch('api/sensor_data.php?action=telemetry');
            if (!response.ok) {
                console.warn('Telemetry request returned non-OK status:', response.status);
                return;
            }
            const data = await response.json();
            if (data.status === 'success') {
                renderTelemetry(data);
            }
        } catch (err) {
            console.error('Failed to poll telemetry:', err);
        }
    }

    /**
     * Renders received telemetry to the DOM & Charts
     */
    function renderTelemetry(data) {
        const metrics = data.metrics || {};

        // 1. Update Metrics Cards
        if (elements.powerValue && metrics.power) {
            elements.powerValue.textContent = Number(metrics.power.current_watts).toLocaleString('en-US', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
            if (elements.powerKwh) elements.powerKwh.textContent = metrics.power.kwh_today;
            if (elements.powerCost) elements.powerCost.textContent = '$' + metrics.power.cost_today_usd;
        }

        if (elements.waterValue && metrics.water) {
            elements.waterValue.textContent = Number(metrics.water.current_flow_lpm).toFixed(1);
            if (elements.waterToday) elements.waterToday.textContent = metrics.water.liters_today;
        }

        if (elements.gasValue && metrics.gas) {
            elements.gasValue.textContent = Number(metrics.gas.current_ppm).toFixed(1);
        }

        if (elements.smokeValue && metrics.smoke) {
            elements.smokeValue.textContent = Number(metrics.smoke.current_ppm).toFixed(1);
        }

        if (elements.tempValue && metrics.temperature) {
            elements.tempValue.textContent = Number(metrics.temperature.current_celsius).toFixed(1);
        }

        // 2. Update System Threat Level Pill
        if (elements.statusPill && elements.statusText && data.system_status) {
            const threat = data.system_status.threat_level;
            elements.statusPill.className = 'status-pill';

            if (threat === 'HAZARD') {
                elements.statusPill.classList.add('hazard');
                elements.statusText.textContent = 'EMERGENCY DANGER DETECTED';
            } else if (threat === 'WARNING') {
                elements.statusPill.classList.add('warning');
                elements.statusText.textContent = 'WARNING ALERT';
            } else {
                elements.statusText.textContent = 'ALL SYSTEMS SAFE & NORMAL';
            }
        }

        // 3. Update AI Guardian Emergency Banner & Hazard Siren
        if (elements.aiBanner) {
            const activeCritical = (data.active_alerts || []).find(a => 
                a.severity === 'critical' || a.severity === 'hazard' || 
                a.severity === 'CRITICAL' || a.severity === 'HIGH'
            );
            if (activeCritical) {
                elements.aiBanner.style.display = 'flex';
                if (elements.aiBannerTitle) elements.aiBannerTitle.textContent = activeCritical.title || activeCritical.alert_type || 'CRITICAL HAZARD DETECTED';
                if (elements.aiBannerMsg) elements.aiBannerMsg.textContent = activeCritical.message;
                if (elements.aiBannerRec) elements.aiBannerRec.textContent = activeCritical.ai_recommendation || (data.ai_insight ? data.ai_insight.recommendation : 'Evacuate area and observe automated containment.');
                if (typeof window.startHazardSiren === 'function') window.startHazardSiren();
            } else {
                elements.aiBanner.style.display = 'none';
                if (typeof window.stopHazardSiren === 'function') window.stopHazardSiren();
            }
        }

        // 4. Update Actuators UI
        if (data.actuators && Array.isArray(data.actuators)) {
            data.actuators.forEach(act => {
                const btn = document.querySelector(`[data-actuator-type="${act.control_type}"]`);
                const statusBadge = document.getElementById(`actuator-state-${act.control_type}`);
                if (btn && statusBadge) {
                    const isOpen = act.state === 'OPEN' || act.state === 'ON';
                    statusBadge.textContent = act.state;
                    statusBadge.className = `switch-btn ${isOpen ? 'state-on' : 'state-off'}`;
                    btn.textContent = isOpen ? 'Turn Off / Close' : 'Turn On / Open';
                }
            });
        }

        // 5. Update Charts
        if (data.charts && powerChartInstance && resourceChartInstance) {
            const labels = data.charts.labels || [];
            
            // Power Chart
            if (data.charts.power && data.charts.power.length > 0) {
                powerChartInstance.data.labels = labels;
                powerChartInstance.data.datasets[0].data = data.charts.power;
                
                // If power is in critical range, adjust line color
                const currentPower = metrics.power ? metrics.power.current_watts : 0;
                if (currentPower > 4500) {
                    powerChartInstance.data.datasets[0].borderColor = '#ef4444';
                } else {
                    powerChartInstance.data.datasets[0].borderColor = '#3b82f6';
                }
                powerChartInstance.update();
            }

            // Resource Chart
            if (data.charts.water && data.charts.gas) {
                resourceChartInstance.data.labels = labels;
                resourceChartInstance.data.datasets[0].data = data.charts.water;
                resourceChartInstance.data.datasets[1].data = data.charts.gas;
                resourceChartInstance.update();
            }
        }

        // 6. Update Alerts Feed
        renderAlertsList(data.active_alerts || [], elements.alertsContainer, true);
        renderAlertsList(data.resolved_alerts || data.recent_resolved || [], elements.historyAlertsContainer, false);
    }

    /**
     * Renders list of alerts into container
     */
    function renderAlertsList(alerts, container, isActive) {
        if (!container) return;

        if (alerts.length === 0) {
            container.innerHTML = `<div style="text-align:center; padding: 20px; color: var(--text-muted); font-size: 0.85rem;">No ${isActive ? 'active safety warnings' : 'past events'} recorded.</div>`;
            return;
        }

        container.innerHTML = alerts.map(alert => {
            const sevUpper = (alert.severity || 'INFO').toUpperCase();
            const sevClass = (sevUpper === 'CRITICAL' || sevUpper === 'HAZARD') ? 'critical' : ((sevUpper === 'HIGH' || sevUpper === 'WARNING') ? 'warning' : 'info');
            const icon = (sevUpper === 'CRITICAL' || sevUpper === 'HAZARD') ? '🚨' : ((sevUpper === 'HIGH' || sevUpper === 'WARNING') ? '⚠️' : '⚡');
            const title = alert.title || alert.alert_type || 'Safety Warning';
            const rec = alert.ai_recommendation || 'Safety protection activated automatically.';
            const timeAgo = formatTimeAgo(alert.created_at || alert.timestamp);

            return `
                <div class="alert-item ${sevClass}">
                    <div style="font-size: 1.4rem;">${icon}</div>
                    <div class="alert-body">
                        <div class="alert-title-row">
                            <span class="alert-title">${escapeHtml(title)}</span>
                            <span class="alert-time">${timeAgo}</span>
                        </div>
                        <div class="alert-text">${escapeHtml(alert.message)}</div>
                        <div class="alert-rec">
                            <strong>Safety Advice:</strong> ${escapeHtml(rec)}
                        </div>
                        ${isActive ? `
                            <div style="margin-top: 10px; display: flex; gap: 8px;">
                                <button class="btn btn-sm btn-secondary btn-resolve-alert" data-alert-id="${alert.id}">
                                    ✓ Mark as Resolved
                                </button>
                            </div>
                        ` : ''}
                    </div>
                </div>
            `;
        }).join('');
    }

    /**
     * Setup IoT Simulation Scenario Buttons
     */
    function setupSimulationTriggers() {
        const simButtons = document.querySelectorAll('[data-sim-scenario]');
        simButtons.forEach(btn => {
            btn.addEventListener('click', async function () {
                const scenario = this.getAttribute('data-sim-scenario');
                this.style.opacity = '0.6';
                this.style.pointerEvents = 'none';

                try {
                    const response = await fetch('api/sensor_data.php?action=simulate', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ scenario: scenario })
                    });
                    const res = await response.json();

                    if (res.status === 'success') {
                        showToast(res.message, scenario === 'reset_normal' ? 'success' : (scenario === 'normal_tick' ? 'info' : 'error'));
                        if (scenario !== 'reset_normal' && scenario !== 'normal_tick') {
                            setTimeout(() => {
                                showToast('📲 Emergency Dispatch: Alert SMS sent to resident emergency contact.', 'warning');
                            }, 800);
                        }
                        // Refresh telemetry immediately
                        await fetchTelemetry();
                    } else {
                        showToast(res.message || 'Simulation error', 'error');
                    }
                } catch (err) {
                    showToast('Simulation communication error: ' + err.message, 'error');
                } finally {
                    this.style.opacity = '1';
                    this.style.pointerEvents = 'auto';
                }
            });
        });
    }

    /**
     * Setup Manual Actuator Toggle Buttons
     */
    function setupActuatorControls() {
        document.addEventListener('click', async function (e) {
            const btn = e.target.closest('[data-actuator-type]');
            if (!btn) return;

            const controlType = btn.getAttribute('data-actuator-type');
            btn.disabled = true;

            try {
                const response = await fetch('api/sensor_data.php?action=toggle_actuator', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ control_type: controlType })
                });
                const res = await response.json();

                if (res.status === 'success') {
                    showToast(res.message, 'success');
                    await fetchTelemetry();
                } else {
                    showToast(res.message || 'Actuator toggle error', 'error');
                }
            } catch (err) {
                showToast('Failed to toggle actuator: ' + err.message, 'error');
            } finally {
                btn.disabled = false;
            }
        });
    }

    /**
     * Setup Alert Resolution Listeners
     */
    function setupAlertListeners() {
        document.addEventListener('click', async function (e) {
            const btn = e.target.closest('.btn-resolve-alert');
            if (!btn) return;

            const alertId = btn.getAttribute('data-alert-id');
            btn.disabled = true;

            try {
                const response = await fetch('api/sensor_data.php?action=resolve_alert', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ alert_id: alertId })
                });
                const res = await response.json();

                if (res.status === 'success') {
                    showToast(res.message, 'success');
                    await fetchTelemetry();
                } else {
                    showToast(res.message || 'Failed to resolve alert', 'error');
                }
            } catch (err) {
                showToast('Resolution error: ' + err.message, 'error');
            }
        });
    }

    /**
     * Toast Notifications Helper
     */
    function showToast(message, type = 'info', duration = 4000) {
        let container = document.getElementById('toast-container');
        if (!container) {
            container = document.createElement('div');
            container.id = 'toast-container';
            document.body.appendChild(container);
        }

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;

        const iconMap = {
            success: '✅',
            error: '🚨',
            info: 'ℹ️'
        };

        toast.innerHTML = `
            <span style="font-size: 1.2rem;">${iconMap[type] || 'ℹ️'}</span>
            <div style="flex: 1; font-size: 0.85rem; font-weight: 500;">${escapeHtml(message)}</div>
        `;

        container.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            setTimeout(() => toast.remove(), 300);
        }, duration);
    }

    // Helper: Escape HTML strings
    function escapeHtml(str) {
        if (!str) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    // Helper: Friendly Time Ago
    function formatTimeAgo(dateStr) {
        if (!dateStr) return '';
        const date = new Date(dateStr.replace(' ', 'T'));
        const now = new Date();
        const diffSecs = Math.floor((now - date) / 1000);

        if (diffSecs < 10) return 'Just now';
        if (diffSecs < 60) return `${diffSecs}s ago`;
        const diffMins = Math.floor(diffSecs / 60);
        if (diffMins < 60) return `${diffMins}m ago`;
        const diffHours = Math.floor(diffMins / 60);
        if (diffHours < 24) return `${diffHours}h ago`;
        return date.toLocaleDateString();
    }

    // Export API
    window.SHG = {
        fetchTelemetry,
        showToast,
        toggleTheme
    };

    // Auto-run when DOM is ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();

