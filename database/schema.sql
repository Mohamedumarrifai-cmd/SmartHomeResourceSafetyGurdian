-- ==============================================================================
-- NIBM HNDSE Emerging Technologies (ET) Coursework Project
-- Project Title: Smart Home Resource & Safety Guardian
-- Module 1: Relational Database Setup Script (smart_home_db)
-- ==============================================================================

CREATE DATABASE IF NOT EXISTS `smart_home_db`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `smart_home_db`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `ai_results`;
DROP TABLE IF EXISTS `alerts`;
DROP TABLE IF EXISTS `monthly_bills`;
DROP TABLE IF EXISTS `meter_readings`;
DROP TABLE IF EXISTS `sensor_data`;
DROP TABLE IF EXISTS `actuators`;
DROP TABLE IF EXISTS `homes`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ------------------------------------------------------------------------------
-- 1. USERS TABLE
-- ------------------------------------------------------------------------------
CREATE TABLE `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('user', 'admin') NOT NULL DEFAULT 'user',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_users_email` (`email`),
    INDEX `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 2. HOMES TABLE
-- ------------------------------------------------------------------------------
CREATE TABLE `homes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `home_name` VARCHAR(120) NOT NULL,
    `location` VARCHAR(150) NOT NULL DEFAULT 'Colombo, Sri Lanka',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_homes_user` (`user_id`),
    CONSTRAINT `fk_homes_user` FOREIGN KEY (`user_id`)
        REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 3. ACTUATORS & SMART SWITCHES TABLE (Emergency Auto-Shutoffs)
-- ------------------------------------------------------------------------------
CREATE TABLE `actuators` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `home_id` INT NOT NULL,
    `control_name` VARCHAR(100) NOT NULL,
    `control_type` ENUM('gas_valve', 'water_valve', 'power_breaker', 'ventilation') NOT NULL,
    `state` ENUM('OPEN', 'CLOSED', 'ON', 'OFF') NOT NULL DEFAULT 'OPEN',
    `last_action` VARCHAR(255) DEFAULT 'System online and calibrated',
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_actuators_home` (`home_id`),
    CONSTRAINT `fk_actuators_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 4. SENSOR DATA TABLE (Real-time IoT Telemetry Stream)
-- ------------------------------------------------------------------------------
CREATE TABLE `sensor_data` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `home_id` INT NOT NULL,
    `door_status` ENUM('OPEN', 'CLOSED') NOT NULL DEFAULT 'CLOSED',
    `motion` TINYINT(1) NOT NULL DEFAULT 0,
    `gas_level` FLOAT NOT NULL DEFAULT 15.0,
    `smoke_level` FLOAT NOT NULL DEFAULT 10.0,
    `temperature` FLOAT NOT NULL DEFAULT 24.0,
    `water_flow` FLOAT NOT NULL DEFAULT 0.0,
    `energy_usage` FLOAT NOT NULL DEFAULT 550.0,
    `timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_sensor_home_time` (`home_id`, `timestamp`),
    CONSTRAINT `fk_sensordata_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 5. METER READINGS TABLE (Manual or Smart Meter Ingestion)
-- ------------------------------------------------------------------------------
CREATE TABLE `meter_readings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `home_id` INT NOT NULL,
    `utility_type` ENUM('ELECTRICITY', 'WATER', 'GAS') NOT NULL,
    `previous_reading` FLOAT NOT NULL DEFAULT 0.0,
    `current_reading` FLOAT NOT NULL,
    `units_consumed` FLOAT NOT NULL,
    `calculated_cost` FLOAT NOT NULL,
    `reading_date` DATE NOT NULL,
    `timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_meter_home_utility` (`home_id`, `utility_type`),
    INDEX `idx_meter_date` (`reading_date`),
    CONSTRAINT `fk_meter_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 6. MONTHLY BILLS TABLE (Cumulative Invoicing in LKR)
-- ------------------------------------------------------------------------------
CREATE TABLE `monthly_bills` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `home_id` INT NOT NULL,
    `billing_month` VARCHAR(7) NOT NULL COMMENT 'Format YYYY-MM',
    `total_energy_kwh` FLOAT NOT NULL DEFAULT 0.0,
    `total_water_liters` FLOAT NOT NULL DEFAULT 0.0,
    `total_bill_lkr` FLOAT NOT NULL DEFAULT 0.0,
    `bill_status` ENUM('UNPAID', 'PAID', 'EXCEEDED') NOT NULL DEFAULT 'UNPAID',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_bills_home_month` (`home_id`, `billing_month`),
    CONSTRAINT `fk_bills_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 7. ALERTS TABLE (Safety Hazards, Threat Incidents & Overload Alerts)
-- ------------------------------------------------------------------------------
CREATE TABLE `alerts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `home_id` INT NOT NULL,
    `alert_type` VARCHAR(80) NOT NULL COMMENT 'GAS_LEAK, FIRE_HAZARD, WATER_RUPTURE, POWER_OVERLOAD, USAGE_SPIKE_ANOMALY',
    `message` TEXT NOT NULL,
    `severity` ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') NOT NULL DEFAULT 'MEDIUM',
    `status` ENUM('UNREAD', 'RESOLVED') NOT NULL DEFAULT 'UNREAD',
    `timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_alerts_home_status` (`home_id`, `status`),
    INDEX `idx_alerts_severity` (`severity`),
    CONSTRAINT `fk_alerts_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 8. AI RESULTS TABLE (Predictive Pattern Recognition & Anomaly Scores)
-- ------------------------------------------------------------------------------
CREATE TABLE `ai_results` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `home_id` INT NOT NULL,
    `detected_pattern` VARCHAR(150) NOT NULL,
    `anomaly_score` FLOAT NOT NULL COMMENT '0.00 (Nominal) to 1.00 (Critical Spike)',
    `recommendation` TEXT NOT NULL,
    `timestamp` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ai_home_time` (`home_id`, `timestamp`),
    CONSTRAINT `fk_ai_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==============================================================================
-- INITIAL SEED DATA
-- Default Passwords:
-- Admin: Admin@123  -> $2y$10$/7bhgXJfAgPtTx5hTengdOHe0H22otFQx3pXOHNe.Ezwh6wM2RH/C
-- User:  User@123   -> $2y$10$gZGDKr5EwhiabzDmYsMj8.2nBbpuYpBe8QmQbFiiiU8qot8O6Nmjm
-- ==============================================================================

INSERT INTO `users` (`id`, `name`, `email`, `password`, `role`, `created_at`) VALUES
(1, 'System Administrator', 'admin@smarthome.io', '$2y$10$/7bhgXJfAgPtTx5hTengdOHe0H22otFQx3pXOHNe.Ezwh6wM2RH/C', 'admin', NOW()),
(2, 'Sarah Jenkins', 'user@smarthome.io', '$2y$10$gZGDKr5EwhiabzDmYsMj8.2nBbpuYpBe8QmQbFiiiU8qot8O6Nmjm', 'user', NOW());

INSERT INTO `homes` (`id`, `user_id`, `home_name`, `location`, `created_at`) VALUES
(1, 1, 'Central Operations Command', 'NIBM Innovation Tower, Colombo 03', NOW()),
(2, 2, 'Villa Lotus Sanctuary', 'Green Valley Residences, Colombo 07', NOW());

INSERT INTO `actuators` (`home_id`, `control_name`, `control_type`, `state`, `last_action`, `updated_at`) VALUES
(2, 'Main Gas Solenoid Valve', 'gas_valve', 'OPEN', 'Autonomous defense armed', NOW()),
(2, 'Main Water Supply Shutoff', 'water_valve', 'OPEN', 'Flow meter calibrated', NOW()),
(2, 'Smart Grid Breaker Contactor', 'power_breaker', 'ON', 'Grid frequency nominal', NOW()),
(2, 'Emergency Exhaust Ventilation', 'ventilation', 'OFF', 'Standby mode', NOW());

INSERT INTO `sensor_data` (`home_id`, `door_status`, `motion`, `gas_level`, `smoke_level`, `temperature`, `water_flow`, `energy_usage`, `timestamp`) VALUES
(2, 'CLOSED', 0, 16.0, 9.0, 23.2, 0.0, 420.0, DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(2, 'CLOSED', 0, 17.5, 9.5, 23.5, 2.5, 680.0, DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(2, 'OPEN',   1, 18.0, 10.0, 23.8, 4.2, 950.0, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(2, 'CLOSED', 0, 17.8, 11.0, 24.0, 1.8, 710.0, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
(2, 'CLOSED', 0, 18.2, 10.5, 23.6, 2.4, 650.0, NOW());

-- ------------------------------------------------------------------------------
-- 12-Month Historical Monthly Bills (Home ID: 2)
-- Enables rich 3-Month, 6-Month, 9-Month, and 1-Year interactive analytics!
-- ------------------------------------------------------------------------------
INSERT INTO `monthly_bills` (`home_id`, `billing_month`, `total_energy_kwh`, `total_water_liters`, `total_bill_lkr`, `bill_status`, `created_at`) VALUES
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 11 MONTH), '%Y-%m'), 155.0, 6200.0, 6944.0, 'PAID', DATE_SUB(NOW(), INTERVAL 11 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 10 MONTH), '%Y-%m'), 168.0, 6500.0, 7500.0, 'PAID', DATE_SUB(NOW(), INTERVAL 10 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 9 MONTH),  '%Y-%m'), 175.0, 6900.0, 7828.0, 'PAID', DATE_SUB(NOW(), INTERVAL 9 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 8 MONTH),  '%Y-%m'), 188.0, 7200.0, 8384.0, 'PAID', DATE_SUB(NOW(), INTERVAL 8 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 7 MONTH),  '%Y-%m'), 215.0, 7800.0, 9536.0, 'PAID', DATE_SUB(NOW(), INTERVAL 7 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 6 MONTH),  '%Y-%m'), 198.0, 7400.0, 8808.0, 'PAID', DATE_SUB(NOW(), INTERVAL 6 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 5 MONTH),  '%Y-%m'), 182.0, 7100.0, 8132.0, 'PAID', DATE_SUB(NOW(), INTERVAL 5 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 4 MONTH),  '%Y-%m'), 172.0, 6800.0, 7696.0, 'PAID', DATE_SUB(NOW(), INTERVAL 4 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 3 MONTH),  '%Y-%m'), 178.0, 7000.0, 7960.0, 'PAID', DATE_SUB(NOW(), INTERVAL 3 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 2 MONTH),  '%Y-%m'), 165.0, 6600.0, 7392.0, 'PAID', DATE_SUB(NOW(), INTERVAL 2 MONTH)),
(2, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 1 MONTH),  '%Y-%m'), 185.0, 7500.0, 8300.0, 'PAID', DATE_SUB(NOW(), INTERVAL 1 MONTH)),
(2, DATE_FORMAT(NOW(), '%Y-%m'),                              140.0, 5800.0, 6296.0, 'UNPAID', NOW());

-- ------------------------------------------------------------------------------
-- Seed Meter Readings for Home ID: 2
-- ------------------------------------------------------------------------------
INSERT INTO `meter_readings` (`home_id`, `utility_type`, `previous_reading`, `current_reading`, `units_consumed`, `calculated_cost`, `reading_date`, `timestamp`) VALUES
(2, 'ELECTRICITY', 1240.0, 1425.0, 185.0, 7400.0, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 'WATER',       4100.0, 4850.0, 750.0, 90.0,   DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 'GAS',         210.0,  245.0,  35.0,  1575.0, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 'ELECTRICITY', 1425.0, 1565.0, 140.0, 5600.0, CURRENT_DATE, NOW()),
(2, 'WATER',       4850.0, 5430.0, 580.0, 69.6,   CURRENT_DATE, NOW());

INSERT INTO `alerts` (`home_id`, `alert_type`, `message`, `severity`, `status`, `timestamp`) VALUES
(2, 'SYSTEM_DIAGNOSTIC', 'AI Safety Guardian armed in autonomous protection mode. All telemetry probes online.', 'LOW', 'RESOLVED', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'POWER_OVERLOAD_PREVENTED', 'Temporary transient spike of 3,850W safely regulated by smart contactor.', 'MEDIUM', 'RESOLVED', DATE_SUB(NOW(), INTERVAL 12 HOUR));

INSERT INTO `ai_results` (`home_id`, `detected_pattern`, `anomaly_score`, `recommendation`, `timestamp`) VALUES
(2, 'Off-Peak Energy Optimization', 0.08, 'Optimal energy balance detected. Shift high-draw washing cycles to 23:00 - 05:00 for off-peak tariff reduction.', NOW()),
(2, 'Acoustic Water Flow Equilibrium', 0.04, 'No continuous micro-leaks detected. Pipe pressure integrity is 99.4%.', NOW());
