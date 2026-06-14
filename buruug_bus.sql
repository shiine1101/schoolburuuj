-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Jun 13, 2026 at 11:58 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `buruug_bus`
--

-- --------------------------------------------------------

--
-- Table structure for table `activity_logs`
--

CREATE TABLE `activity_logs` (
  `id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(100) NOT NULL,
  `details` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `activity_logs`
--

INSERT INTO `activity_logs` (`id`, `user_id`, `action`, `details`, `ip_address`, `created_at`) VALUES
(1, 1, 'User Login', 'Successful login from IP address.', '::1', '2026-06-12 18:37:15'),
(2, 1, 'Create Student', 'Created student Anas Abdiwahid Hussein (STU-10002).', '::1', '2026-06-12 18:38:40'),
(3, 3, 'User Login', 'Successful login from IP address.', '::1', '2026-06-12 18:48:39'),
(4, 1, 'User Logout', 'User logged out securely.', '::1', '2026-06-12 18:55:46'),
(5, 5, 'User Login', 'Successful login from IP address.', '::1', '2026-06-12 18:55:57'),
(6, 5, 'User Logout', 'User logged out securely.', '::1', '2026-06-12 18:56:17'),
(7, 1, 'User Login', 'Successful login from IP address.', '::1', '2026-06-12 19:02:18'),
(8, 1, 'Create Bus', 'Created bus Homy (AG5502).', '::1', '2026-06-12 19:11:11'),
(9, 1, 'Create Driver', 'Created driver Mohamed Hassan Mohamed (DRV-10002).', '::1', '2026-06-12 19:12:36'),
(10, 1, 'User Logout', 'User logged out securely.', '::1', '2026-06-12 19:42:29'),
(11, 6, 'User Login', 'Successful login from IP address.', '::1', '2026-06-12 20:18:38'),
(12, 1, 'User Login', 'Successful login from IP address.', '::1', '2026-06-13 05:23:51'),
(13, 1, 'User Logout', 'User logged out securely.', '::1', '2026-06-13 05:54:11'),
(14, 1, 'User Login', 'Successful login from IP address.', '::1', '2026-06-13 06:00:03'),
(15, 1, 'User Login', 'Successful login from IP address.', '::1', '2026-06-13 06:02:18'),
(16, 1, 'User Logout', 'User logged out securely.', '::1', '2026-06-13 07:48:02'),
(17, 3, 'User Login', 'Successful login from IP address.', '::1', '2026-06-13 07:48:29'),
(18, 3, 'User Logout', 'User logged out securely.', '::1', '2026-06-13 07:49:02');

-- --------------------------------------------------------

--
-- Table structure for table `buses`
--

CREATE TABLE `buses` (
  `id` int(11) NOT NULL,
  `bus_name` varchar(100) NOT NULL,
  `plate_number` varchar(50) NOT NULL,
  `color` varchar(50) NOT NULL,
  `capacity` int(11) NOT NULL,
  `manufacturing_year` int(11) NOT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `buses`
--

INSERT INTO `buses` (`id`, `bus_name`, `plate_number`, `color`, `capacity`, `manufacturing_year`, `status`, `created_at`, `updated_at`) VALUES
(1, 'Yellow Falcon', '34-BB-9999', 'Yellow', 30, 2022, 'Active', '2026-06-12 18:31:55', '2026-06-12 18:31:55'),
(2, 'Homy', 'AG5502', 'White', 19, 2020, 'Active', '2026-06-12 19:11:11', '2026-06-12 19:11:11');

-- --------------------------------------------------------

--
-- Table structure for table `drivers`
--

CREATE TABLE `drivers` (
  `user_id` int(11) NOT NULL,
  `driver_id` varchar(50) NOT NULL,
  `license_number` varchar(50) NOT NULL,
  `national_id` varchar(50) NOT NULL,
  `address_location` varchar(255) NOT NULL,
  `driver_photo` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `drivers`
--

INSERT INTO `drivers` (`user_id`, `driver_id`, `license_number`, `national_id`, `address_location`, `driver_photo`) VALUES
(3, 'DRV-10001', 'DL-A10928374', 'NID-992288331', 'Uskudar, Istanbul', NULL),
(6, 'DRV-10002', '92882828222', '2i28862828822', 'Dharkenley', NULL);

-- --------------------------------------------------------

--
-- Table structure for table `driver_bus_assignments`
--

CREATE TABLE `driver_bus_assignments` (
  `id` int(11) NOT NULL,
  `driver_user_id` int(11) NOT NULL,
  `bus_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `driver_bus_assignments`
--

INSERT INTO `driver_bus_assignments` (`id`, `driver_user_id`, `bus_id`, `assigned_at`) VALUES
(1, 3, 1, '2026-06-12 18:31:55'),
(2, 6, 2, '2026-06-12 19:12:36');

-- --------------------------------------------------------

--
-- Table structure for table `locations`
--

CREATE TABLE `locations` (
  `id` int(11) NOT NULL,
  `bus_id` int(11) NOT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `last_updated` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `locations`
--

INSERT INTO `locations` (`id`, `bus_id`, `latitude`, `longitude`, `last_updated`) VALUES
(1, 1, 40.98500000, 29.04500000, '2026-06-12 18:31:55'),
(2, 2, 40.98500000, 29.04500000, '2026-06-12 19:11:11');

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `title` varchar(150) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifications`
--

INSERT INTO `notifications` (`id`, `user_id`, `title`, `message`, `is_read`, `created_at`) VALUES
(1, 1, 'Login Successful', 'Welcome back to Buruug Bus Management System!', 0, '2026-06-12 18:37:15'),
(2, 1, 'New Student Added', 'Student Anas Abdiwahid Hussein (STU-10002) was registered successfully.', 0, '2026-06-12 18:38:40'),
(3, 2, 'New Student Added', 'Student Anas Abdiwahid Hussein (STU-10002) was registered successfully.', 0, '2026-06-12 18:38:40'),
(4, 3, 'Login Successful', 'Welcome back to Buruug Bus Management System!', 1, '2026-06-12 18:48:39'),
(5, 5, 'Login Successful', 'Welcome back to Buruug Bus Management System!', 0, '2026-06-12 18:55:57'),
(6, 1, 'Login Successful', 'Welcome back to Buruug Bus Management System!', 0, '2026-06-12 19:02:18'),
(7, 1, 'New Bus Added', 'Bus Homy (AG5502) was added to fleet.', 0, '2026-06-12 19:11:11'),
(8, 2, 'New Bus Added', 'Bus Homy (AG5502) was added to fleet.', 0, '2026-06-12 19:11:11'),
(9, 1, 'New Driver Added', 'Driver Mohamed Hassan Mohamed (DRV-10002) was registered successfully.', 0, '2026-06-12 19:12:36'),
(10, 2, 'New Driver Added', 'Driver Mohamed Hassan Mohamed (DRV-10002) was registered successfully.', 0, '2026-06-12 19:12:36'),
(11, 6, 'Login Successful', 'Welcome back to Buruuj Bus Management System!', 0, '2026-06-12 20:18:38'),
(12, 1, 'Login Successful', 'Welcome back to Buruuj Bus Management System!', 0, '2026-06-13 05:23:51'),
(13, 1, 'Login Successful', 'Welcome back to Buruuj Technical School!', 0, '2026-06-13 06:00:03'),
(14, 1, 'Login Successful', 'Welcome back to Buruuj Technical School!', 0, '2026-06-13 06:02:18'),
(15, 3, 'Login Successful', 'Welcome back to Buruuj Technical School!', 0, '2026-06-13 07:48:30');

-- --------------------------------------------------------

--
-- Table structure for table `roles`
--

CREATE TABLE `roles` (
  `id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `roles`
--

INSERT INTO `roles` (`id`, `name`, `description`) VALUES
(1, 'Super Admin', 'Full access to system control and user management.'),
(2, 'Manager', 'Manage students, drivers, and buses without permanent delete access.'),
(3, 'Driver', 'View route, assigned bus/students and update live GPS coordinates.'),
(4, 'Student', 'View personal bus, driver details and live bus position on map.');

-- --------------------------------------------------------

--
-- Table structure for table `students`
--

CREATE TABLE `students` (
  `user_id` int(11) NOT NULL,
  `student_id` varchar(50) NOT NULL,
  `class` varchar(50) NOT NULL,
  `home_location` varchar(255) NOT NULL,
  `pickup_lat` decimal(10,8) DEFAULT NULL,
  `pickup_lng` decimal(11,8) DEFAULT NULL,
  `dropoff_lat` decimal(10,8) DEFAULT NULL,
  `dropoff_lng` decimal(11,8) DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `students`
--

INSERT INTO `students` (`user_id`, `student_id`, `class`, `home_location`, `pickup_lat`, `pickup_lng`, `dropoff_lat`, `dropoff_lng`, `profile_photo`) VALUES
(4, 'STU-10001', 'Class 10-A', 'Kadikoy Square, Istanbul', 40.99100000, 29.02700000, 40.97800000, 29.07300000, NULL),
(5, 'STU-10002', '12', 'Hodan taleex', NULL, NULL, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `student_bus_assignments`
--

CREATE TABLE `student_bus_assignments` (
  `id` int(11) NOT NULL,
  `student_user_id` int(11) NOT NULL,
  `bus_id` int(11) NOT NULL,
  `assigned_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `student_bus_assignments`
--

INSERT INTO `student_bus_assignments` (`id`, `student_user_id`, `bus_id`, `assigned_at`) VALUES
(1, 4, 1, '2026-06-12 18:31:55'),
(2, 5, 1, '2026-06-12 18:38:40');

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(11) NOT NULL,
  `email` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role_id` int(11) NOT NULL,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `alt_phone` varchar(20) DEFAULT NULL,
  `status` enum('Active','Inactive') NOT NULL DEFAULT 'Active',
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `email`, `password`, `role_id`, `full_name`, `phone`, `alt_phone`, `status`, `remember_token`, `created_at`, `updated_at`) VALUES
(1, 'admin@buruug.com', '$2y$10$81Is7QtDFAhj3tte0.d4Ke/n66r/pjnGbYnRux1h3FWm3iTLZQhe6', 1, 'John Admin', '+15550000001', NULL, 'Active', NULL, '2026-06-12 18:31:55', '2026-06-12 18:31:55'),
(2, 'manager@buruug.com', '$2y$10$LZzCcJP/KxbJ9CuOcbLkyedUW6ntPMCmf6WV/MTRICYnEILRY07By', 2, 'Sarah Manager', '+15550000002', NULL, 'Active', NULL, '2026-06-12 18:31:55', '2026-06-12 18:31:55'),
(3, 'driver@buruug.com', '$2y$10$T4HNmTOQpLRjl1QFffosouX.679g9r02uAWXRmJ0RCS5tKtCPiq4m', 3, 'Michael Driver', '+15550000003', '+15550000004', 'Active', NULL, '2026-06-12 18:31:55', '2026-06-12 18:31:55'),
(4, 'student@buruug.com', '$2y$10$zBIouQeSTjYzp6ag.xZ.Eejc0yaqQTB.uajt6NV55W1NGgAHyQane', 4, 'Alex Student', '+15550000005', '+15550000006', 'Active', NULL, '2026-06-12 18:31:55', '2026-06-12 18:31:55'),
(5, 'anas@gmail.com', '$2y$10$XZ96BWivdscpw62GpOMUgu9945g7akB7kE0aHTHpVXJwGQbJLane6', 4, 'Anas Abdiwahid Hussein', '0613496943', '0613496944', 'Active', NULL, '2026-06-12 18:38:40', '2026-06-12 18:38:40'),
(6, 'moha@gmail.com', '$2y$10$JyIu8Qf2drn7ByH7vSIY9Oc1TMib/LK2/NRy7LQT.MopJqdt4In.u', 3, 'Mohamed Hassan Mohamed', '0612560774', '0612677777', 'Active', NULL, '2026-06-12 19:12:36', '2026-06-12 19:12:36');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD PRIMARY KEY (`id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `idx_logs_created` (`created_at`);

--
-- Indexes for table `buses`
--
ALTER TABLE `buses`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `plate_number` (`plate_number`),
  ADD KEY `idx_buses_status` (`status`);

--
-- Indexes for table `drivers`
--
ALTER TABLE `drivers`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `driver_id` (`driver_id`),
  ADD UNIQUE KEY `license_number` (`license_number`),
  ADD UNIQUE KEY `national_id` (`national_id`);

--
-- Indexes for table `driver_bus_assignments`
--
ALTER TABLE `driver_bus_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `driver_user_id` (`driver_user_id`),
  ADD KEY `bus_id` (`bus_id`);

--
-- Indexes for table `locations`
--
ALTER TABLE `locations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `bus_id` (`bus_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user_unread` (`user_id`,`is_read`);

--
-- Indexes for table `roles`
--
ALTER TABLE `roles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indexes for table `students`
--
ALTER TABLE `students`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `student_id` (`student_id`);

--
-- Indexes for table `student_bus_assignments`
--
ALTER TABLE `student_bus_assignments`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `student_user_id` (`student_user_id`),
  ADD KEY `bus_id` (`bus_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `role_id` (`role_id`),
  ADD KEY `idx_users_email` (`email`),
  ADD KEY `idx_users_status` (`status`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `activity_logs`
--
ALTER TABLE `activity_logs`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `buses`
--
ALTER TABLE `buses`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `driver_bus_assignments`
--
ALTER TABLE `driver_bus_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `locations`
--
ALTER TABLE `locations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=16;

--
-- AUTO_INCREMENT for table `roles`
--
ALTER TABLE `roles`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `student_bus_assignments`
--
ALTER TABLE `student_bus_assignments`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `activity_logs`
--
ALTER TABLE `activity_logs`
  ADD CONSTRAINT `activity_logs_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `drivers`
--
ALTER TABLE `drivers`
  ADD CONSTRAINT `drivers_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `driver_bus_assignments`
--
ALTER TABLE `driver_bus_assignments`
  ADD CONSTRAINT `driver_bus_assignments_ibfk_1` FOREIGN KEY (`driver_user_id`) REFERENCES `drivers` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `driver_bus_assignments_ibfk_2` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `locations`
--
ALTER TABLE `locations`
  ADD CONSTRAINT `locations_ibfk_1` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `notifications_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `students`
--
ALTER TABLE `students`
  ADD CONSTRAINT `students_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `student_bus_assignments`
--
ALTER TABLE `student_bus_assignments`
  ADD CONSTRAINT `student_bus_assignments_ibfk_1` FOREIGN KEY (`student_user_id`) REFERENCES `students` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `student_bus_assignments_ibfk_2` FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `users`
--
ALTER TABLE `users`
  ADD CONSTRAINT `users_ibfk_1` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
