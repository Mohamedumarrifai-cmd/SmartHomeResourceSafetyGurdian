# 🛡️ Smart Home Resource & Safety Guardian
### NIBM HNDSE Emerging Technologies (ET) Coursework Project

An enterprise-grade, cyber-physical residential telemetry, autonomous safety automation, and interactive utility auto-billing platform. Engineered with **PHP 8 (OOP & PDO), MySQL 8.0, Vanilla JS, Chart.js, and Docker**, this platform continuously streams household resource consumption, performs predictive AI anomaly analysis, calculates real-time tariffs in Sri Lankan Rupees (LKR), and initiates autonomous shutoffs in `<200ms` during acute emergencies.

---

## 📁 Project Architecture & File Hierarchy

```text
Smart_Home_Resource_-_Safety_Guardian/
│
├── database/
│   └── schema.sql              # Module 1: Complete Relational MySQL Setup (smart_home_db)
│
├── includes/
│   └── db.php                  # Module 2: Robust PDO Singleton & Session Security Guards
│
├── auth/
│   ├── login_process.php       # Module 2: Bcrypt Authentication & RBAC Session Routing
│   └── register_process.php    # Module 2: User Onboarding & Automated Home Provisioning
│
├── api/
│   ├── sensor_data.php         # Module 2 & 4: REST API for IoT Simulation & AI Guardian
│   └── calculate_bill.php      # Module 2 & 4: Meter Consumption Calculator & Tariff Engine
│
├── assets/
│   ├── css/
│   │   └── style.css           # Module 3: Modern Responsive CSS3 (Dark/Light Design System)
│   └── js/
│       └── dashboard.js        # Module 3 & 4: Chart.js Live Graphs & Telemetry Streaming
│
├── index.php                   # Module 3: Public Landing Page & Demo Access Portal
├── login.php                   # Module 3: Secure Split-Screen Authentication Portal
├── register.php                # Module 3: Resident Registration Portal
├── user_dashboard.php          # Module 3 & 4: Live Telemetry, Meter Calculator & Actuators
├── admin_dashboard.php         # Module 3: Fleet Operations Command & Anomaly Audit Log
│
├── scripts/
│   ├── setup_db.php            # CLI Utility: Automated Database Initializer & Healthcheck
│   └── iot_device_simulator.php# CLI Utility: Standalone Microcontroller Edge Simulator
│
├── Dockerfile                  # Module 5: Hardened PHP 8.2 + Apache Cloud Container
├── docker-compose.yml          # Module 5: Multi-Container Cloud Orchestration (Web + DB)
└── README.md                   # Complete NIBM ET Technical Architecture & Assessment Guide
```

---

## 🏗️ Relational Database Schema (`smart_home_db`)

```mermaid
erDiagram
    USERS ||--o{ HOMES : owns
    HOMES ||--o{ ACTUATORS : contains
    HOMES ||--o{ SENSOR_DATA : logs
    HOMES ||--o{ METER_READINGS : records
    HOMES ||--o{ MONTHLY_BILLS : generates
    HOMES ||--o{ ALERTS : triggers
    HOMES ||--o{ AI_RESULTS : analyzes

    USERS {
        int id PK
        string name
        string email UK
        string password
        enum role "user | admin"
        timestamp created_at
    }

    HOMES {
        int id PK
        int user_id FK
        string home_name
        string location
        timestamp created_at
    }

    ACTUATORS {
        int id PK
        int home_id FK
        string control_name
        enum control_type "gas_valve | water_valve | power_breaker | ventilation"
        enum state "OPEN | CLOSED | ON | OFF"
        string last_action
        timestamp updated_at
    }

    SENSOR_DATA {
        bigint id PK
        int home_id FK
        enum door_status "OPEN | CLOSED"
        boolean motion
        float gas_level
        float smoke_level
        float temperature
        float water_flow
        float energy_usage
        timestamp timestamp
    }

    METER_READINGS {
        int id PK
        int home_id FK
        enum utility_type "ELECTRICITY | WATER | GAS"
        float previous_reading
        float current_reading
        float units_consumed
        float calculated_cost
        date reading_date
        timestamp timestamp
    }

    MONTHLY_BILLS {
        int id PK
        int home_id FK
        string billing_month
        float total_energy_kwh
        float total_water_liters
        float total_bill_lkr
        enum bill_status "UNPAID | PAID | EXCEEDED"
        timestamp created_at
    }

    ALERTS {
        int id PK
        int home_id FK
        string alert_type
        text message
        enum severity "LOW | MEDIUM | HIGH | CRITICAL"
        enum status "UNREAD | RESOLVED"
        timestamp timestamp
    }

    AI_RESULTS {
        int id PK
        int home_id FK
        string detected_pattern
        float anomaly_score
        text recommendation
        timestamp timestamp
    }
```

---

## 🔑 Pre-Configured Test Credentials

| Role | Email | Password | Access Scope |
| :--- | :--- | :--- | :--- |
| **System Administrator** | `admin@smarthome.io` | `Admin@123` | Central Command: Fleet Diagnostics, Global Sanctuaries, Invoicing Overview |
| **Resident User (Sarah)** | `user@smarthome.io` | `User@123` | Villa Lotus Sanctuary: Live Telemetry, Interactive Billing, Emergency Switches |

---

## ⚡ Core Business & Autonomous AI Logic

### 1. Autonomous Actuator Countermeasures (Zero-Latency Protection)
The rule engine in `api/sensor_data.php` monitors telemetry streams and initiates autonomous actions:
* **Kitchen Gas Leak (&ge; 300 ppm)**: 
  * Immediately isolates the **Main Gas Solenoid Valve** (`CLOSED`).
  * Forces the **Emergency Exhaust Ventilation** (`ON`).
  * Inserts a `CRITICAL` severity incident alert with spark avoidance instructions.
* **Fire Hazard & Smoke Runaway (&ge; 80 ppm OR &ge; 55°C)**:
  * Shuts down fuel lines (`gas_valve` &rarr; `CLOSED`).
  * Engages smoke extraction ventilation (`ventilation` &rarr; `ON`).
  * Dispatches emergency evacuation instructions.
* **Water Pipe Rupture (&ge; 25 L/min)**:
  * Motorized water supply valve closes in `<200ms` (`water_valve` &rarr; `CLOSED`) to prevent structural foundation flooding.
* **Electrical Grid Overload (&ge; 4,500 W)**:
  * Smart Grid Contactor trips (`power_breaker` &rarr; `OFF`) to prevent cable burn and electrical fires.

### 2. Auto-Billing & Tariff Calculation Engine (`api/calculate_bill.php`)
Calculates utility usage from manual or smart meter inputs and aggregates monthly bills in **Sri Lankan Rupees (LKR)**:
* **Tariff Schedule**:
  * **Electricity**: `40.00 LKR` per kWh
  * **Water**: `12.00 LKR` per 100 Liters (`0.12 LKR/L`)
  * **Gas**: `45.00 LKR` per Unit
* **Interactive 3M / 6M / 9M / 1 Year Historical Trend Analytics**:
  * Dynamic timeframe selector for **3 Months, 6 Months, 9 Months, and 1 Year (12 Months)**.
  * Real-time metric toggle: **Total Bill (LKR)**, **Electricity (kWh)**, **Water (Liters)**, and **Combined Dual View**.
  * Dynamic Unit-to-Bill Auto-Loader: adding newly consumed units auto-calculates tariff cost, combines with past cumulative bills, and immediately refreshes the historical chart via AJAX without page reloads.
* **AI Usage Spike Detection (> 30% Anomaly)**:
  * When a resident logs a meter reading, the system computes the 5-cycle historical baseline.
  * If consumption exceeds the baseline by **> 30%**, an anomaly is flagged:
    * Bill status is marked as **`EXCEEDED`**.
    * A **`HIGH`** severity alert is generated (`USAGE_SPIKE_ANOMALY`).
    * A record is added to `ai_results` with an anomaly score (`0.70 - 0.95`) and root-cause recommendations (e.g. subterranean water leak, faulty compressor).

---

## ☁️ Cloud Deployment & Security Architecture

### 1. Cloud PaaS/IaaS Scalability
* **Stateless Web Nodes**: Containerized PHP 8.2-Apache web workers running behind an **Application Load Balancer (ALB)** with SSL/TLS termination.
* **Auto-Scaling Group (ASG)**: Scales instances horizontally based on CPU utilization (&gt; 65%) and request latency thresholds.
* **Managed Database Layer**: AWS Aurora MySQL or Google Cloud SQL configured with Multi-AZ failover and read replicas for analytical queries.
* **Distributed Caching**: Redis (AWS ElastiCache) manages distributed session states and API rate-limiting tokens.

### 2. Security Protocols
* **SQL Injection Immunity**: 100% of database interactions execute via **PDO Prepared Statements** (`PDO::ATTR_EMULATE_PREPARES => false`).
* **Bcrypt Password Cryptography**: Passwords hashed with one-way Bcrypt key derivation (`password_hash($pass, PASSWORD_BCRYPT)`).
* **CSRF Mitigation**: Cryptographic tokens derived from `random_bytes(32)` validate state-changing POST requests.
* **XSS Defense**: Strict HTML entity escaping (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`).
* **Data-at-Rest Encryption**: Transparent database tablespace encryption using AES-256 via Cloud KMS.
* **Data-in-Transit Encryption**: TLS 1.3 enforced across all public endpoints with HTTP Strict Transport Security (HSTS).

---

## 🚀 Fast-Track Local Execution Guide

### Option 1: Quick XAMPP Setup (Windows)
1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open your terminal in this directory and run the automated bootstrapper:
   ```powershell
   php scripts/setup_db.php
   ```
3. Open in your browser:
   ```text
   http://localhost/Smart_Home_Resource_&_Safety_Guardian/
   ```
4. Click **"Resident Demo (Sarah)"** or **"System Admin"** for 1-click evaluation!

### Option 2: Cloud Docker Deployment
```bash
docker compose up -d --build
```
Access the application at `http://localhost:8080/`.
