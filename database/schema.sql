-- Buruuj Technical School Database Schema
-- PHP 8+ / MySQL Compatible

CREATE DATABASE IF NOT EXISTS `buruug_bus` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `buruug_bus`;

-- 1. Roles Table
CREATE TABLE IF NOT EXISTS `roles` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL UNIQUE,
    `description` VARCHAR(255) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Users Table
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(100) NOT NULL UNIQUE,
    `password` VARCHAR(255) NOT NULL,
    `role_id` INT NOT NULL,
    `full_name` VARCHAR(100) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `alt_phone` VARCHAR(20) NULL,
    `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    `remember_token` VARCHAR(100) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Buses Table
CREATE TABLE IF NOT EXISTS `buses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bus_name` VARCHAR(100) NOT NULL,
    `plate_number` VARCHAR(50) NOT NULL UNIQUE,
    `color` VARCHAR(50) NOT NULL,
    `capacity` INT NOT NULL,
    `manufacturing_year` INT NOT NULL,
    `status` ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Students Details Table (Extends users table)
CREATE TABLE IF NOT EXISTS `students` (
    `user_id` INT PRIMARY KEY,
    `student_id` VARCHAR(50) NOT NULL UNIQUE, -- Auto generated, e.g. STU-10001
    `class` VARCHAR(50) NOT NULL,
    `home_location` VARCHAR(255) NOT NULL,
    `pickup_lat` DECIMAL(10, 8) NULL,
    `pickup_lng` DECIMAL(11, 8) NULL,
    `dropoff_lat` DECIMAL(10, 8) NULL,
    `dropoff_lng` DECIMAL(11, 8) NULL,
    `profile_photo` VARCHAR(255) NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Drivers Details Table (Extends users table)
CREATE TABLE IF NOT EXISTS `drivers` (
    `user_id` INT PRIMARY KEY,
    `driver_id` VARCHAR(50) NOT NULL UNIQUE, -- Auto generated, e.g. DRV-10001
    `license_number` VARCHAR(50) NOT NULL UNIQUE,
    `national_id` VARCHAR(50) NOT NULL UNIQUE,
    `address_location` VARCHAR(255) NOT NULL,
    `driver_photo` VARCHAR(255) NULL,
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Student Bus Assignments Table
CREATE TABLE IF NOT EXISTS `student_bus_assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `student_user_id` INT NOT NULL UNIQUE, -- One bus per student
    `bus_id` INT NOT NULL,
    `assigned_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`student_user_id`) REFERENCES `students` (`user_id`) ON DELETE CASCADE,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Driver Bus Assignments Table
CREATE TABLE IF NOT EXISTS `driver_bus_assignments` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `driver_user_id` INT NOT NULL UNIQUE, -- One bus per driver
    `bus_id` INT NOT NULL,
    `assigned_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`driver_user_id`) REFERENCES `drivers` (`user_id`) ON DELETE CASCADE,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. GPS / Tracking Locations Table
CREATE TABLE IF NOT EXISTS `locations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `bus_id` INT NOT NULL UNIQUE,
    `trip_id` INT NULL,
    `driver_id` INT NULL,
    `latitude` DECIMAL(10, 8) NOT NULL,
    `longitude` DECIMAL(11, 8) NOT NULL,
    `speed_kmh` DECIMAL(7, 2) NOT NULL DEFAULT 0.00,
    `direction` DECIMAL(6, 2) NULL,
    `tracking_status` ENUM('Moving', 'Stopped', 'Out of Route', 'GPS Lost', 'Off Trip') NOT NULL DEFAULT 'Off Trip',
    `geofence_status` ENUM('Inside', 'Outside', 'No Geofence') NOT NULL DEFAULT 'No Geofence',
    `distance_traveled_km` DECIMAL(10, 3) NOT NULL DEFAULT 0.000,
    `last_updated` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
    FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`user_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Trips Table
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

-- 10. GPS Location History Table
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

-- 11. Geofences / Allowed Routes Table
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

-- 12. Route History Table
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

-- 13. Bus Tracking Logs / Smart Alerts Table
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

-- 14. Notifications Table
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Activity Logs Table
CREATE TABLE IF NOT EXISTS `activity_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NULL,
    `action` VARCHAR(100) NOT NULL,
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Indices for performance
CREATE INDEX idx_users_email ON users(email);
CREATE INDEX idx_users_status ON users(status);
CREATE INDEX idx_buses_status ON buses(status);
CREATE INDEX idx_notifications_user_unread ON notifications(user_id, is_read);
CREATE INDEX idx_logs_created ON activity_logs(created_at);
CREATE INDEX idx_trips_bus_status ON trips(bus_id, status);
CREATE INDEX idx_gps_trip_recorded ON gps_locations(trip_id, recorded_at);
CREATE INDEX idx_gps_bus_recorded ON gps_locations(bus_id, recorded_at);
CREATE INDEX idx_route_history_trip ON route_history(trip_id, sequence_no);
CREATE INDEX idx_geofences_bus_active ON geofences(bus_id, is_active);
CREATE INDEX idx_tracking_logs_bus_created ON bus_tracking_logs(bus_id, created_at);
