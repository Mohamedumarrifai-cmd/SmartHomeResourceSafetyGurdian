<<<<<<< HEAD
# 🛡️ Smart Home Resource & Safety Guardian

An enterprise-grade, cyber-physical residential telemetry and autonomous hazard mitigation system. Built with **PHP 8, MySQL, PDO, Chart.js, and Docker**, this application continuously monitors household resource consumption (electricity, water, gas) while executing millisecond autonomous countermeasures against environmental and structural hazards.

---

## 📁 Project Structure

```text
Smart_Home_Resource_-_Safety_Guardian/
│
├── database/
│   └── schema.sql              # Module 1: Complete MySQL Database Setup
│
├── api/
│   └── sensor_data.php         # Module 2: REST API for IoT Sensor Simulation & AI Trigger
│
├── includes/
│   └── db.php                  # Module 2: Secure PDO Database Connection & Session Utilities
│
├── assets/
│   ├── css/
│   │   └── style.css           # Module 3: Modern Responsive UI Styling (Dark/Light Cards)
│   └── js/
│       └── dashboard.js        # Module 3 & 4: Chart.js Live Graphs & IoT Simulation Triggers
│
├── index.php                   # Module 3: Landing / Home / Login Redirect
├── login.php                   # Module 3: Secure Login Portal (With 1-Click Demo Logins)
├── register.php                # Module 3: User Registration Portal (Auto-provisions IoT Nodes)
├── login_process.php           # Module 2: Authentication Backend Script (Bcrypt & CSRF)
├── register_process.php        # Module 2: User Creation Backend Script (IoT Bootstrapping)
├── logout.php                  # Session Destruction Script
├── user_dashboard.php          # Module 3 & 4: User Live Status, Simulation Panel & Charts
├── admin_dashboard.php         # Module 3: System-wide Analytics & Admin Controls
├── Dockerfile                  # Module 5: Cloud Containerization Config (PHP 8.2 + Apache)
├── docker-compose.yml          # Module 5: Multi-Container Cloud Orchestration (Web + DB)
└── README.md                   # Project Documentation (Cloud & Security Architecture Summary)
```

---

## 🏗️ Architectural Overview by Module

### Module 1: Complete MySQL Database Setup (`database/schema.sql`)
The relational data model manages multi-tenant users, distributed sensor nodes, time-series telemetry readings, emergency actuator switches, and incident logs.

```mermaid
erDiagram
    USERS ||--o{ SENSORS : owns
    USERS ||--o{ ACTUATORS : controls
    USERS ||--o{ SENSOR_READINGS : generates
    USERS ||--o{ ALERTS : triggers
    SENSORS ||--o{ SENSOR_READINGS : records
    SENSORS ||--o{ ALERTS : flags

    USERS {
        int id PK
        string full_name
        string email UK
        string password
        enum role "user | admin"
        string home_name
        enum status "active | suspended"
        datetime created_at
    }

    SENSORS {
        int id PK
        int user_id FK
        string device_code
        string name
        enum type "power | water | gas | smoke | temperature"
        string room
        decimal current_value
        string unit
        decimal threshold_warning
        decimal threshold_critical
        enum status "normal | warning | critical | offline"
        datetime last_updated
    }

    SENSOR_READINGS {
        bigint id PK
        int sensor_id FK
        int user_id FK
        decimal reading_value
        string unit
        enum status
        datetime recorded_at
    }

    ACTUATORS {
        int id PK
        int user_id FK
        string control_name
        enum control_type "gas_valve | water_valve | power_breaker | ventilation"
        enum state "OPEN | CLOSED | ON | OFF"
        tinyint auto_mode
        string last_action
        datetime updated_at
    }

    ALERTS {
        int id PK
        int user_id FK
        int sensor_id FK
        enum alert_type
        enum severity "info | warning | hazard | critical"
        string title
        text message
        text ai_recommendation
        string action_taken
        enum status "active | acknowledged | resolved"
        datetime created_at
        datetime resolved_at
    }
```

#### Pre-Configured Demo Credentials:
| Role | Email | Password | Access Scope |
| :--- | :--- | :--- | :--- |
| **System Administrator** | `admin@smarthome.io` | `Admin@123` | Fleet Management, Global Sensors, User Controls, Global Audit |
| **Resident Resident** | `user@smarthome.io` | `User@123` | Villa Aurora #402: Live Telemetry, Simulation Lab, Actuators |

---

### Module 2: REST Telemetry API & Autonomous AI Guardian Engine

The REST API at `api/sensor_data.php` serves as the communication gateway for client dashboards, external IoT edge microcontrollers (ESP32 / Raspberry Pi), and the AI Guardian decision engine.

#### Endpoints Specification:
1. `GET /api/sensor_data.php?action=telemetry`
   - Returns live telemetry for the authenticated user (or specified user for admins), including current sensor values, daily aggregated metrics, actuator states, active incident alerts, and recent time-series for Chart.js.
2. `POST /api/sensor_data.php?action=simulate`
   - Injects simulated telemetry pulses or triggers acute hazard events.
   - Body: `{"scenario": "<scenario_name>"}`
   - Supported Scenarios:
     - `normal_tick`: Normal fluctuations across power, water, gas, smoke, and temperature.
     - `gas_leak`: Induces 475.50 ppm gas concentration (Critical > 300 ppm).
     - `fire_hazard`: Induces 192.40 ppm smoke & 67.8°C thermal runaway.
     - `water_rupture`: Induces 44.20 L/min burst flow (Critical > 25 L/min).
     - `power_surge`: Induces 5,820 Watts electrical surge (Critical > 4,500 W).
     - `reset_normal`: Restores baseline values, opens all valves, energizes breaker, marks alerts resolved.
3. `POST /api/sensor_data.php?action=toggle_actuator`
   - Manual override switch for solenoid valves, breakers, and ventilation fans.
   - Body: `{"control_type": "gas_valve|water_valve|power_breaker|ventilation", "state": "OPEN|CLOSED|ON|OFF"}`
4. `POST /api/sensor_data.php?action=resolve_alert`
   - Acknowledges and resolves a safety incident.
   - Body: `{"alert_id": 1}`
5. `POST /api/sensor_data.php?action=iot_ingest`
   - Ingests telemetry readings from external hardware or MQTT gateways.

#### AI Guardian Decision Matrix:
| Trigger Condition | Evaluated Threat | Autonomous Mitigation Dispatched |
| :--- | :--- | :--- |
| **Kitchen Gas Sniffer &ge; 300 ppm** | Critical Gas Leak (Explosion risk) | 1. Close Main Gas Solenoid Valve (`gas_valve` &rarr; `CLOSED`)<br>2. Force Emergency Ventilation (`ventilation` &rarr; `ON`)<br>3. Generate Critical Alert with spark avoidance instructions |
| **Smoke Sensor &ge; 80 ppm OR Temp &ge; 55&deg;C** | Fire Hazard & Thermal Runaway | 1. Activate Emergency Smoke Extraction Fans (`ventilation` &rarr; `ON`)<br>2. Close Gas Line to isolate fuel<br>3. Dispatch high-priority evacuation warning |
| **Water Flowmeter &ge; 25 L/min** | Main Water Pipe Rupture / Flood | 1. Close Motorized Main Water Supply Valve (`water_valve` &rarr; `CLOSED`)<br>2. Prevent property foundation damage |
| **Electrical Load &ge; 4,500 Watts** | Grid Circuit Overload | 1. Trip Smart Grid Breaker Contactor (`power_breaker` &rarr; `OFF`)<br>2. Protect wire insulation from thermal fires |

---

### Module 3: Modern Responsive UI Styling (`assets/css/style.css`)
- **Theme Engine**: Seamless toggling between **Dark Mode** (cyber-physical glassmorphism) and **Light Mode** (clean SaaS layout), persisted via `localStorage`.
- **Responsive Layout**: Fluid CSS Grid and Flexbox layouts optimized for mobile, tablet, and 4K displays.
- **Dynamic Threat Indicators**: Pulsing LED status badges (`@keyframes pulse-hazard`) and red emergency alert banners that automatically appear when the AI Guardian detects anomalies.
- **Micro-Interactions**: Real-time toast notifications, smooth card lift effects, and instant state switches for actuators.

---

### Module 4: Chart.js Live Graphs (`assets/js/dashboard.js`)
- **Real-Time Electrical Load**: Cubic spline line chart streaming instantaneous wattage with area gradients and adaptive critical threshold color changes.
- **Dual-Axis Resource Telemetry**: Displays water flow rate (L/min) on the primary Y-axis and gas concentration (ppm) on the secondary Y-axis.
- **Fleet Operational Health**: Donut chart in the Admin Console showing system-wide sensor status distribution (Normal, Warning, Critical).
- **Auto-Streaming Engine**: Configurable interval polling with pause/resume controls that keep charts in sync without page reloads.

---

### Module 5: Cloud Containerization & Security Architecture

#### Containerization (`Dockerfile` & `docker-compose.yml`)
- Based on the official `php:8.2-apache` image with PHP MySQL extensions (`pdo_mysql`, `mysqli`) and Apache `mod_rewrite`.
- Multi-container architecture pairing the web container with a MySQL 8.0 service.
- Automatic database initialization via `./database/schema.sql` mounted into `/docker-entrypoint-initdb.d/`.

#### Security Architecture:
1. **SQL Injection Defense**: 100% of database interactions are executed using **PDO Prepared Statements** with parameterized inputs (`PDO::ATTR_EMULATE_PREPARES => false`).
2. **Password Cryptography**: Passwords are hashed using the **Bcrypt** algorithm (`password_hash($pass, PASSWORD_BCRYPT)`) and validated with `password_verify()`.
3. **Cross-Site Request Forgery (CSRF)**: State-changing operations validate cryptographic CSRF tokens generated via `random_bytes(32)`.
4. **Cross-Site Scripting (XSS)**: Output rendering is sanitized with `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`.
5. **Session Hardening**: Sessions enforce `httponly`, `samesite=Lax`, strict lifetime limits, and `session_regenerate_id(true)` upon authentication to prevent session fixation attacks.
6. **Role-Based Access Control (RBAC)**: Strict separation between `user` and `admin` portals.

---

## 🚀 Quick Start & Installation

### Option A: Local Development with XAMPP (Apache + MySQL)

1. **Place Code in XAMPP Web Root**:
   Clone or copy this folder to your XAMPP `htdocs` directory:
   ```text
   d:\xampp\htdocs\Smart_Home_Resource_&_Safety_Guardian
   ```
2. **Start Services**:
   Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. **Initialize Database**:
   - Open phpMyAdmin (`http://localhost/phpmyadmin`).
   - Create a database named `smart_home_guardian`.
   - Import `database/schema.sql`.
   *(Note: If the database is missing, the application includes an automatic bootstrapper that attempts to initialize the schema automatically on first run).*
4. **Access the Portal**:
   Open your browser to:
   ```text
   http://localhost/Smart_Home_Resource_&_Safety_Guardian/
   ```
   Use the **1-Click Demo Buttons** on the login page or enter:
   - **Resident**: `user@smarthome.io` / `User@123`
   - **Administrator**: `admin@smarthome.io` / `Admin@123`

---

### Option B: Cloud Container Deployment with Docker

1. **Build and Run**:
   From the project root directory, run:
   ```bash
   docker compose up -d --build
   ```
2. **Access Application**:
   Navigate to:
   ```text
   http://localhost:8080/
   ```
3. **Stop Containers**:
   ```bash
   docker compose down
   ```

---

## 🧪 Testing the Simulation Lab

1. Sign in as the resident user (`user@smarthome.io` / `User@123`).
2. Navigate to the **IoT Sensor Simulation & AI Trigger Laboratory** section.
3. Click **"Kitchen Gas Leak (475 ppm)"**:
   - Observe the real-time toast alert appear.
   - The Kitchen Gas Solenoid Valve switches to **CLOSED** automatically.
   - Emergency Exhaust Ventilation switches to **ON**.
   - An active incident appears in the Safety Incidents panel with AI guidance.
4. Click **"Restore All Systems"**:
   - All sensors return to safe baselines.
   - Valves reopen, fans turn off, and the incident is recorded in the Resolved Audit Log.

---

## 📄 License
Designed and engineered for educational, enterprise IoT prototyping, and residential safety automation demonstrations.

=======
# Smart_Home_Resource_-_Safety_Guardian
Smart Home Resource &amp; Safety Guardian
>>>>>>> 7a4a13c1ca641ee067f86d553f25c6df16e87406
