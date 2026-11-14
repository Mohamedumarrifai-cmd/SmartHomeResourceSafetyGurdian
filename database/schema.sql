-- =====================================================================
-- Smart Home Resource & Safety Guardian
-- Module 1: Complete MySQL Database Setup
-- Description: Production database schema with tables, constraints,
--              indexes, and initial seed data for IoT telemetry and AI triggers.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `smart_home_guardian`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `smart_home_guardian`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `alerts`;
DROP TABLE IF EXISTS `actuators`;
DROP TABLE IF EXISTS `sensor_readings`;
DROP TABLE IF EXISTS `sensors`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. USERS TABLE
-- ---------------------------------------------------------------------
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(120) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    `phone` VARCHAR(25) DEFAULT '+1 (555) 234-5678',
    `home_name` VARCHAR(100) DEFAULT 'Smart Villa 104',
    `status` ENUM('active', 'suspended') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_email` (`email`),
    INDEX `idx_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. SENSORS TABLE
-- ---------------------------------------------------------------------
CREATE TABLE `sensors` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `device_code` VARCHAR(50) NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `type` ENUM('power', 'water', 'gas', 'smoke', 'temperature') NOT NULL,
    `room` VARCHAR(80) NOT NULL,
    `current_value` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `unit` VARCHAR(20) NOT NULL,
    `threshold_warning` DECIMAL(10,2) NOT NULL,
    `threshold_critical` DECIMAL(10,2) NOT NULL,
    `status` ENUM('normal', 'warning', 'critical', 'offline') NOT NULL DEFAULT 'normal',
    `last_updated` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user_sensor` (`user_id`, `type`),
    INDEX `idx_device_code` (`device_code`),
    CONSTRAINT `fk_sensors_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. SENSOR READINGS TABLE (IoT Telemetry Time-Series)
-- ---------------------------------------------------------------------
CREATE TABLE `sensor_readings` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `sensor_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `reading_value` DECIMAL(10,2) NOT NULL,
    `unit` VARCHAR(20) NOT NULL,
    `status` ENUM('normal', 'warning', 'critical') NOT NULL DEFAULT 'normal',
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sensor_time` (`sensor_id`, `recorded_at`),
    INDEX `idx_user_time` (`user_id`, `recorded_at`),
    CONSTRAINT `fk_readings_sensor` FOREIGN KEY (`sensor_id`)
        REFERENCES `sensors` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_readings_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. ACTUATORS & SMART SWITCHES TABLE
-- ---------------------------------------------------------------------
CREATE TABLE `actuators` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `control_name` VARCHAR(100) NOT NULL,
    `control_type` ENUM('gas_valve', 'water_valve', 'power_breaker', 'ventilation') NOT NULL,
    `state` ENUM('OPEN', 'CLOSED', 'ON', 'OFF') NOT NULL DEFAULT 'OPEN',
    `auto_mode` TINYINT(1) NOT NULL DEFAULT 1,
    `last_action` VARCHAR(255) DEFAULT 'System online and calibrated',
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user_actuator` (`user_id`, `control_type`),
    CONSTRAINT `fk_actuators_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. SAFETY ALERTS & AI GUARDIAN INCIDENTS TABLE
-- ---------------------------------------------------------------------
CREATE TABLE `alerts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `sensor_id` INT NULL,
    `alert_type` ENUM('gas_leak', 'fire_hazard', 'water_rupture', 'power_surge', 'temperature_spike', 'system_event') NOT NULL,
    `severity` ENUM('info', 'warning', 'hazard', 'critical') NOT NULL DEFAULT 'warning',
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `ai_recommendation` TEXT NOT NULL,
    `action_taken` VARCHAR(255) DEFAULT 'Automated safety protocol triggered',
    `status` ENUM('active', 'acknowledged', 'resolved') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `resolved_at` DATETIME NULL DEFAULT NULL,
    INDEX `idx_user_alert_status` (`user_id`, `status`),
    INDEX `idx_severity` (`severity`),
    CONSTRAINT `fk_alerts_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_alerts_sensor` FOREIGN KEY (`sensor_id`)
        REFERENCES `sensors` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- INITIAL SEED DATA
-- Default Passwords:
-- Admin: Admin@123
-- User:  User@123
-- =====================================================================

INSERT INTO `users` (`id`, `full_name`, `email`, `password`, `role`, `phone`, `home_name`, `status`, `created_at`) VALUES
(1, 'System Administrator', 'admin@smarthome.io', '$2y$10$/7bhgXJfAgPtTx5hTengdOHe0H22otFQx3pXOHNe.Ezwh6wM2RH/C', 'admin', '+1 (800) 555-0199', 'Central Command Center', 'active', NOW()),
(2, 'Sarah Jenkins', 'user@smarthome.io', '$2y$10$gZGDKr5EwhiabzDmYsMj8.2nBbpuYpBe8QmQbFiiiU8qot8O6Nmjm', 'user', '+1 (555) 742-9921', 'Villa Aurora #402', 'active', NOW());

-- ---------------------------------------------------------------------
-- Seed Sensors for Resident (User ID: 2)
-- ---------------------------------------------------------------------
INSERT INTO `sensors` (`id`, `user_id`, `device_code`, `name`, `type`, `room`, `current_value`, `unit`, `threshold_warning`, `threshold_critical`, `status`, `last_updated`) VALUES
(1, 2, 'PWR-MAIN-01', 'Smart Circuit Telemetry', 'power', 'Main Electrical Panel', 680.00, 'W', 3500.00, 4500.00, 'normal', NOW()),
(2, 2, 'WTR-FLOW-01', 'Intelligent Water Flowmeter', 'water', 'Basement Utility', 2.80, 'L/min', 15.00, 25.00, 'normal', NOW()),
(3, 2, 'GAS-SNIF-01', 'Natural Gas & LPG Sniffer', 'gas', 'Kitchen Range Zone', 18.00, 'ppm', 150.00, 300.00, 'normal', NOW()),
(4, 2, 'SMK-OPTC-01', 'Optical Smoke & Aerosol Sensor', 'smoke', 'Living Room Ceiling', 11.50, 'ppm', 40.00, 80.00, 'normal', NOW()),
(5, 2, 'TMP-HVAC-01', 'Multi-zone Thermal Probe', 'temperature', 'Living Quarters', 23.40, '°C', 38.00, 55.00, 'normal', NOW());

-- ---------------------------------------------------------------------
-- Seed Actuators for Resident (User ID: 2)
-- ---------------------------------------------------------------------
INSERT INTO `actuators` (`id`, `user_id`, `control_name`, `control_type`, `state`, `auto_mode`, `last_action`, `updated_at`) VALUES
(1, 2, 'Main Gas Solenoid Valve', 'gas_valve', 'OPEN', 1, 'Auto-protection armed', NOW()),
(2, 2, 'Main Water Supply Shutoff', 'water_valve', 'OPEN', 1, 'Pressure calibrated', NOW()),
(3, 2, 'Smart Grid Breaker Contactor', 'power_breaker', 'ON', 1, 'Grid sync nominal', NOW()),
(4, 2, 'Emergency Exhaust Ventilation', 'ventilation', 'OFF', 1, 'Standby mode', NOW());

-- ---------------------------------------------------------------------
-- Seed Historical Readings for User 2 (for Initial Live Graphs)
-- ---------------------------------------------------------------------
INSERT INTO `sensor_readings` (`sensor_id`, `user_id`, `reading_value`, `unit`, `status`, `recorded_at`) VALUES
-- Power (Watts)
(1, 2, 420.00, 'W', 'normal', DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(1, 2, 450.00, 'W', 'normal', DATE_SUB(NOW(), INTERVAL 50 MINUTE)),
(1, 2, 890.00, 'W', 'normal', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
(1, 2, 1200.00, 'W', 'normal', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(1, 2, 750.00, 'W', 'normal', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(1, 2, 620.00, 'W', 'normal', DATE_SUB(NOW(), INTERVAL 10 MINUTE)),
(1, 2, 680.00, 'W', 'normal', NOW()),

-- Water (L/min)
(2, 2, 0.00, 'L/min', 'normal', DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(2, 2, 0.00, 'L/min', 'normal', DATE_SUB(NOW(), INTERVAL 50 MINUTE)),
(2, 2, 4.50, 'L/min', 'normal', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
(2, 2, 8.20, 'L/min', 'normal', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(2, 2, 3.10, 'L/min', 'normal', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(2, 2, 0.00, 'L/min', 'normal', DATE_SUB(NOW(), INTERVAL 10 MINUTE)),
(2, 2, 2.80, 'L/min', 'normal', NOW()),

-- Gas (ppm)
(3, 2, 14.00, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(3, 2, 15.00, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 50 MINUTE)),
(3, 2, 17.00, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
(3, 2, 16.50, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(3, 2, 18.20, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(3, 2, 17.80, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 10 MINUTE)),
(3, 2, 18.00, 'ppm', 'normal', NOW()),

-- Smoke (ppm)
(4, 2, 10.00, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(4, 2, 11.20, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
(4, 2, 12.00, 'ppm', 'normal', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(4, 2, 11.50, 'ppm', 'normal', NOW()),

-- Temperature (°C)
(5, 2, 22.80, '°C', 'normal', DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(5, 2, 23.10, '°C', 'normal', DATE_SUB(NOW(), INTERVAL 40 MINUTE)),
(5, 2, 23.60, '°C', 'normal', DATE_SUB(NOW(), INTERVAL 20 MINUTE)),
(5, 2, 23.40, '°C', 'normal', NOW());

-- ---------------------------------------------------------------------
-- Seed Safety Log Alerts
-- ---------------------------------------------------------------------
INSERT INTO `alerts` (`id`, `user_id`, `sensor_id`, `alert_type`, `severity`, `title`, `message`, `ai_recommendation`, `action_taken`, `status`, `created_at`, `resolved_at`) VALUES
(1, 2, 1, 'power_surge', 'warning', 'Minor Peak Demand Surge', 'Transient load fluctuation reached 3,650 W during HVAC startup.', 'AI Guardian monitored grid equilibrium. No breaker trip necessary. Advise staggering high-draw appliances.', 'Load threshold observed', 'resolved', DATE_SUB(NOW(), INTERVAL 2 HOUR), DATE_SUB(NOW(), INTERVAL 1 HOUR)),
(2, 2, NULL, 'system_event', 'info', 'AI Guardian Self-Diagnostic Completed', 'All 5 sensor telemetry probes and 4 automated emergency shutoff valves responded within 12ms latency.', 'Systems fully operational. Automated defense grid armed in autonomous fail-safe mode.', 'Diagnostic baseline established', 'resolved', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY));

