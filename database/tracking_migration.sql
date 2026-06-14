-- Live GPS Tracking migration for existing Buruuj Technical School installations.
-- Run this once on databases that were created before the live tracking upgrade.

USE `buruug_bus`;

ALTER TABLE `locations`
    ADD COLUMN IF NOT EXISTS `trip_id` INT NULL AFTER `bus_id`,
    ADD COLUMN IF NOT EXISTS `driver_id` INT NULL AFTER `trip_id`,
    ADD COLUMN IF NOT EXISTS `speed_kmh` DECIMAL(7, 2) NOT NULL DEFAULT 0.00 AFTER `longitude`,
    ADD COLUMN IF NOT EXISTS `direction` DECIMAL(6, 2) NULL AFTER `speed_kmh`,
    ADD COLUMN IF NOT EXISTS `tracking_status` ENUM('Moving', 'Stopped', 'Out of Route', 'GPS Lost', 'Off Trip') NOT NULL DEFAULT 'Off Trip' AFTER `direction`,
    ADD COLUMN IF NOT EXISTS `geofence_status` ENUM('Inside', 'Outside', 'No Geofence') NOT NULL DEFAULT 'No Geofence' AFTER `tracking_status`,
    ADD COLUMN IF NOT EXISTS `distance_traveled_km` DECIMAL(10, 3) NOT NULL DEFAULT 0.000 AFTER `geofence_status`;

CREATE TABLE IF NOT EXISTS `trips` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bus_id` INT NOT NULL,
    `driver_id` INT NOT NULL,
    `status` ENUM('Active', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Active',
    `start_time` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `end_time` DATETIME NULL,
    `start_latitude` DECIMAL(10, 8) NULL,
    `start_longitude` DECIMAL(11, 8) NULL,
    `end_latitude` DECIMAL(10, 8) NULL,
    `end_longitude` DECIMAL(11, 8) NULL,
    `total_distance_km` DECIMAL(10, 3) NOT NULL DEFAULT 0.000,
    `last_status` ENUM('Moving', 'Stopped', 'Out of Route', 'GPS Lost') NOT NULL DEFAULT 'Stopped',
    `last_location_update` DATETIME NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `gps_locations` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `trip_id` INT NULL,
    `bus_id` INT NOT NULL,
    `driver_id` INT NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `speed_kmh` DECIMAL(7, 2) NOT NULL DEFAULT 0.00,
    `direction` DECIMAL(6, 2) NULL,
    `status` ENUM('Moving', 'Stopped', 'Out of Route', 'GPS Lost') NOT NULL DEFAULT 'Stopped',
    `geofence_status` ENUM('Inside', 'Outside', 'No Geofence') NOT NULL DEFAULT 'No Geofence',
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE SET NULL,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`user_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `geofences` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bus_id` INT NULL,
    `name` VARCHAR(120) NOT NULL,
    `type` ENUM('route', 'zone') NOT NULL DEFAULT 'zone',
    `geometry_json` JSON NOT NULL,
    `buffer_meters` INT NOT NULL DEFAULT 120,
    `speed_limit_kmh` DECIMAL(6, 2) NOT NULL DEFAULT 60.00,
    `stop_threshold_minutes` INT NOT NULL DEFAULT 5,
    `color` VARCHAR(20) NOT NULL DEFAULT '#1e3a8a',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `route_history` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `trip_id` INT NOT NULL,
    `bus_id` INT NOT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `speed_kmh` DECIMAL(7, 2) NOT NULL DEFAULT 0.00,
    `direction` DECIMAL(6, 2) NULL,
    `status` ENUM('Moving', 'Stopped', 'Out of Route', 'GPS Lost') NOT NULL DEFAULT 'Stopped',
    `sequence_no` INT NOT NULL,
    `recorded_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `bus_tracking_logs` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `trip_id` INT NULL,
    `bus_id` INT NOT NULL,
    `driver_id` INT NULL,
    `event_type` ENUM('Trip Started', 'Trip Ended', 'Out of Route', 'Speed Limit', 'Stopped Too Long', 'GPS Lost', 'GPS Restored') NOT NULL,
    `severity` ENUM('info', 'warning', 'critical') NOT NULL DEFAULT 'info',
    `message` TEXT NOT NULL,
    `latitude` DECIMAL(10, 8) NULL,
    `longitude` DECIMAL(11, 8) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE SET NULL,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE INDEX idx_trips_bus_status ON trips(bus_id, status);
CREATE INDEX idx_gps_trip_recorded ON gps_locations(trip_id, recorded_at);
CREATE INDEX idx_gps_bus_recorded ON gps_locations(bus_id, recorded_at);
CREATE INDEX idx_route_history_trip ON route_history(trip_id, sequence_no);
CREATE INDEX idx_geofences_bus_active ON geofences(bus_id, is_active);
CREATE INDEX idx_tracking_logs_bus_created ON bus_tracking_logs(bus_id, created_at);
