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
    `phone` VARCHAR(30) DEFAULT '+94 77 123 4567',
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
    `budget_limit` FLOAT DEFAULT 15000.0,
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
    `paid_at` TIMESTAMP NULL DEFAULT NULL,
    `transaction_ref` VARCHAR(100) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_bills_home_month` (`home_id`, `billing_month`),
    CONSTRAINT `fk_bills_home` FOREIGN KEY (`home_id`)
        REFERENCES `homes` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------------------
-- 7. SYSTEM SETTINGS TABLE (Dynamic Tariff Schedules & Configurations)
-- ------------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(50) PRIMARY KEY,
    `setting_value` TEXT NOT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES
('tariff_electricity', '40.00'),
('tariff_water', '12.00'),
('tariff_gas', '45.00'),
('currency', 'LKR'),
('system_name', 'Smart Home Resource & Safety Guardian');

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
(2, 'Sarah Jenkins', 'user@smarthome.io', '$2y$10$gZGDKr5EwhiabzDmYsMj8.2nBbpuYpBe8QmQbFiiiU8qot8O6Nmjm', 'user', NOW()),
(3, 'Mohamed Umar Rifai', 'umar@smarthome.io', '$2y$10$gZGDKr5EwhiabzDmYsMj8.2nBbpuYpBe8QmQbFiiiU8qot8O6Nmjm', 'user', NOW()),
(4, 'Kasun Jayawardena', 'kasun@smarthome.io', '$2y$10$gZGDKr5EwhiabzDmYsMj8.2nBbpuYpBe8QmQbFiiiU8qot8O6Nmjm', 'user', NOW());

INSERT INTO `homes` (`id`, `user_id`, `home_name`, `location`, `created_at`) VALUES
(1, 1, 'Central Operations Command', 'NIBM Innovation Tower, Colombo 03', NOW()),
(2, 2, 'Villa Lotus Sanctuary', 'Green Valley Residences, Colombo 07', NOW()),
(3, 3, 'Villa Aurora #402', 'Marine Drive, Colombo 04', NOW()),
(4, 4, 'Green Heights #101', 'Peradeniya Road, Kandy', NOW());

INSERT INTO `actuators` (`home_id`, `control_name`, `control_type`, `state`, `last_action`, `updated_at`) VALUES
(2, 'Main Gas Solenoid Valve', 'gas_valve', 'OPEN', 'Autonomous defense armed', NOW()),
(2, 'Main Water Supply Shutoff', 'water_valve', 'OPEN', 'Flow meter calibrated', NOW()),
(2, 'Smart Grid Breaker Contactor', 'power_breaker', 'ON', 'Grid frequency nominal', NOW()),
(2, 'Emergency Exhaust Ventilation', 'ventilation', 'OFF', 'Standby mode', NOW()),
(3, 'Main Gas Solenoid Valve', 'gas_valve', 'OPEN', 'System online and calibrated', NOW()),
(3, 'Main Water Supply Shutoff', 'water_valve', 'OPEN', 'Normal water pressure', NOW()),
(3, 'Smart Grid Breaker Contactor', 'power_breaker', 'ON', 'Grid online', NOW()),
(3, 'Emergency Exhaust Ventilation', 'ventilation', 'OFF', 'Standby mode', NOW()),
(4, 'Main Gas Solenoid Valve', 'gas_valve', 'OPEN', 'Calibrated', NOW()),
(4, 'Main Water Supply Shutoff', 'water_valve', 'OPEN', 'Normal pressure', NOW()),
(4, 'Smart Grid Breaker Contactor', 'power_breaker', 'ON', 'Online', NOW()),
(4, 'Emergency Exhaust Ventilation', 'ventilation', 'OFF', 'Standby mode', NOW());

INSERT INTO `sensor_data` (`home_id`, `door_status`, `motion`, `gas_level`, `smoke_level`, `temperature`, `water_flow`, `energy_usage`, `timestamp`) VALUES
(2, 'CLOSED', 0, 16.0, 9.0, 23.2, 0.0, 420.0, DATE_SUB(NOW(), INTERVAL 60 MINUTE)),
(2, 'CLOSED', 0, 17.5, 9.5, 23.5, 2.5, 680.0, DATE_SUB(NOW(), INTERVAL 45 MINUTE)),
(2, 'OPEN',   1, 18.0, 10.0, 23.8, 4.2, 950.0, DATE_SUB(NOW(), INTERVAL 30 MINUTE)),
(2, 'CLOSED', 0, 17.8, 11.0, 24.0, 1.8, 710.0, DATE_SUB(NOW(), INTERVAL 15 MINUTE)),
(2, 'CLOSED', 0, 18.2, 10.5, 23.6, 2.4, 650.0, NOW());

-- ------------------------------------------------------------------------------
-- 12-Month Historical Monthly Bills (Home ID: 2 - Sarah Jenkins)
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
-- 12-Month Historical Monthly Bills (Home ID: 3 - Mohamed Umar Rifai)
-- Shows a recent +18.5% consumption surge (Spike trend for Admin comparison)
-- ------------------------------------------------------------------------------
INSERT INTO `monthly_bills` (`home_id`, `billing_month`, `total_energy_kwh`, `total_water_liters`, `total_bill_lkr`, `bill_status`, `created_at`) VALUES
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 11 MONTH), '%Y-%m'), 190.0, 7800.0, 8536.0, 'PAID', DATE_SUB(NOW(), INTERVAL 11 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 10 MONTH), '%Y-%m'), 205.0, 8100.0, 9172.0, 'PAID', DATE_SUB(NOW(), INTERVAL 10 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 9 MONTH),  '%Y-%m'), 210.0, 8300.0, 9396.0, 'PAID', DATE_SUB(NOW(), INTERVAL 9 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 8 MONTH),  '%Y-%m'), 218.0, 8500.0, 9740.0, 'PAID', DATE_SUB(NOW(), INTERVAL 8 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 7 MONTH),  '%Y-%m'), 225.0, 8900.0, 10068.0, 'PAID', DATE_SUB(NOW(), INTERVAL 7 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 6 MONTH),  '%Y-%m'), 215.0, 8400.0, 9608.0, 'PAID', DATE_SUB(NOW(), INTERVAL 6 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 5 MONTH),  '%Y-%m'), 220.0, 8600.0, 9832.0, 'PAID', DATE_SUB(NOW(), INTERVAL 5 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 4 MONTH),  '%Y-%m'), 210.0, 8200.0, 9384.0, 'PAID', DATE_SUB(NOW(), INTERVAL 4 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 3 MONTH),  '%Y-%m'), 225.0, 8700.0, 10044.0, 'PAID', DATE_SUB(NOW(), INTERVAL 3 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 2 MONTH),  '%Y-%m'), 215.0, 8500.0, 9620.0, 'PAID', DATE_SUB(NOW(), INTERVAL 2 MONTH)),
(3, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 1 MONTH),  '%Y-%m'), 210.0, 8300.0, 9396.0, 'PAID', DATE_SUB(NOW(), INTERVAL 1 MONTH)),
(3, DATE_FORMAT(NOW(), '%Y-%m'),                              252.0, 9600.0, 11232.0, 'EXCEEDED', NOW());

-- ------------------------------------------------------------------------------
-- 12-Month Historical Monthly Bills (Home ID: 4 - Kasun Jayawardena)
-- Shows energy conservation efficiency (-11.4% savings vs previous month)
-- ------------------------------------------------------------------------------
INSERT INTO `monthly_bills` (`home_id`, `billing_month`, `total_energy_kwh`, `total_water_liters`, `total_bill_lkr`, `bill_status`, `created_at`) VALUES
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 11 MONTH), '%Y-%m'), 130.0, 4800.0, 5776.0, 'PAID', DATE_SUB(NOW(), INTERVAL 11 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 10 MONTH), '%Y-%m'), 135.0, 5000.0, 6000.0, 'PAID', DATE_SUB(NOW(), INTERVAL 10 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 9 MONTH),  '%Y-%m'), 140.0, 5200.0, 6224.0, 'PAID', DATE_SUB(NOW(), INTERVAL 9 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 8 MONTH),  '%Y-%m'), 142.0, 5100.0, 6292.0, 'PAID', DATE_SUB(NOW(), INTERVAL 8 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 7 MONTH),  '%Y-%m'), 148.0, 5400.0, 6568.0, 'PAID', DATE_SUB(NOW(), INTERVAL 7 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 6 MONTH),  '%Y-%m'), 140.0, 5200.0, 6224.0, 'PAID', DATE_SUB(NOW(), INTERVAL 6 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 5 MONTH),  '%Y-%m'), 138.0, 5000.0, 6120.0, 'PAID', DATE_SUB(NOW(), INTERVAL 5 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 4 MONTH),  '%Y-%m'), 132.0, 4900.0, 5868.0, 'PAID', DATE_SUB(NOW(), INTERVAL 4 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 3 MONTH),  '%Y-%m'), 136.0, 5100.0, 6052.0, 'PAID', DATE_SUB(NOW(), INTERVAL 3 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 2 MONTH),  '%Y-%m'), 130.0, 4800.0, 5776.0, 'PAID', DATE_SUB(NOW(), INTERVAL 2 MONTH)),
(4, DATE_FORMAT(DATE_SUB(NOW(), INTERVAL 1 MONTH),  '%Y-%m'), 135.0, 5000.0, 6000.0, 'PAID', DATE_SUB(NOW(), INTERVAL 1 MONTH)),
(4, DATE_FORMAT(NOW(), '%Y-%m'),                              120.0, 4400.0, 5328.0, 'UNPAID', NOW());

-- ------------------------------------------------------------------------------
-- Seed Meter Readings for Home IDs: 2, 3, and 4
-- ------------------------------------------------------------------------------
INSERT INTO `meter_readings` (`home_id`, `utility_type`, `previous_reading`, `current_reading`, `units_consumed`, `calculated_cost`, `reading_date`, `timestamp`) VALUES
(2, 'ELECTRICITY', 1240.0, 1425.0, 185.0, 7400.0, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 'WATER',       4100.0, 4850.0, 750.0, 90.0,   DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 'GAS',         210.0,  245.0,  35.0,  1575.0, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(2, 'ELECTRICITY', 1425.0, 1565.0, 140.0, 5600.0, CURRENT_DATE, NOW()),
(2, 'WATER',       4850.0, 5430.0, 580.0, 69.6,   CURRENT_DATE, NOW()),
(3, 'ELECTRICITY', 1820.0, 2030.0, 210.0, 8400.0, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(3, 'WATER',       6200.0, 7030.0, 830.0, 99.6,   DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(3, 'ELECTRICITY', 2030.0, 2282.0, 252.0, 10080.0, CURRENT_DATE, NOW()),
(3, 'WATER',       7030.0, 7990.0, 960.0, 115.2,  CURRENT_DATE, NOW()),
(4, 'ELECTRICITY', 980.0,  1115.0, 135.0, 5400.0, DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(4, 'WATER',       3100.0, 3600.0, 500.0, 60.0,   DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY), DATE_SUB(NOW(), INTERVAL 30 DAY)),
(4, 'ELECTRICITY', 1115.0, 1235.0, 120.0, 4800.0, CURRENT_DATE, NOW()),
(4, 'WATER',       3600.0, 4040.0, 440.0, 52.8,   CURRENT_DATE, NOW());

INSERT INTO `alerts` (`home_id`, `alert_type`, `message`, `severity`, `status`, `timestamp`) VALUES
(2, 'SYSTEM_DIAGNOSTIC', 'AI Safety Guardian armed in autonomous protection mode. All telemetry probes online.', 'LOW', 'RESOLVED', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 'POWER_OVERLOAD_PREVENTED', 'Temporary transient spike of 3,850W safely regulated by smart contactor.', 'MEDIUM', 'RESOLVED', DATE_SUB(NOW(), INTERVAL 12 HOUR));

INSERT INTO `ai_results` (`home_id`, `detected_pattern`, `anomaly_score`, `recommendation`, `timestamp`) VALUES
(2, 'Off-Peak Energy Optimization', 0.08, 'Optimal energy balance detected. Shift high-draw washing cycles to 23:00 - 05:00 for off-peak tariff reduction.', NOW()),
(2, 'Acoustic Water Flow Equilibrium', 0.04, 'No continuous micro-leaks detected. Pipe pressure integrity is 99.4%.', NOW());
