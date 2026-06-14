<?php
// Database Patch Script for Buruuj Technical School
// Run this file via CLI: php database/patch.php or via browser.

require_once __DIR__ . '/../config/db.php';

try {
    echo "Connecting to database...\n";
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 1. Create payments table
    echo "Creating payments table...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `payments` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `student_user_id` INT NOT NULL,
            `payment_month` VARCHAR(7) NOT NULL,
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `status` ENUM('Paid', 'Unpaid', 'Pending') NOT NULL DEFAULT 'Unpaid',
            `payment_date` DATE DEFAULT NULL,
            `payment_method` VARCHAR(50) DEFAULT NULL,
            `transaction_id` VARCHAR(100) DEFAULT NULL,
            `notes` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_student_month` (`student_user_id`, `payment_month`),
            FOREIGN KEY (`student_user_id`) REFERENCES `students` (`user_id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "Payments table verified/created.\n";

    // 2. Create maintenance_reports table
    echo "Creating maintenance_reports table...\n";
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `maintenance_reports` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `bus_id` INT NOT NULL,
            `driver_user_id` INT NOT NULL,
            `issue_type` ENUM('Breakdown', 'Maintenance', 'Accident', 'Other') NOT NULL DEFAULT 'Breakdown',
            `description` TEXT NOT NULL,
            `severity` ENUM('Low', 'Medium', 'High', 'Critical') NOT NULL DEFAULT 'Medium',
            `status` ENUM('Pending', 'In Progress', 'Resolved', 'Cancelled') NOT NULL DEFAULT 'Pending',
            `resolution_details` TEXT DEFAULT NULL,
            `reported_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `resolved_at` TIMESTAMP NULL,
            FOREIGN KEY (`bus_id`) REFERENCES `buses` (`id`) ON DELETE CASCADE,
            FOREIGN KEY (`driver_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    echo "Maintenance reports table verified/created.\n";

    // 3. Seed Financial Officer role
    echo "Checking Financial Officer role...\n";
    $stmtRoleCheck = $pdo->prepare("SELECT id FROM roles WHERE id = 5");
    $stmtRoleCheck->execute();
    if (!$stmtRoleCheck->fetch()) {
        $pdo->exec("INSERT INTO roles (id, name, description) VALUES (5, 'Financial Officer', 'Manage student payment records and view payment matrices.')");
        echo "Role 'Financial Officer' created (ID: 5).\n";
    } else {
        echo "Role 'Financial Officer' already exists.\n";
    }

    // 4. Seed default Financial user
    echo "Checking default Financial Officer user account...\n";
    $stmtUserCheck = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmtUserCheck->execute(['financial@buruug.com']);
    if (!$stmtUserCheck->fetch()) {
        $password = password_hash('financial123', PASSWORD_DEFAULT);
        $stmtInsert = $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, alt_phone, status) VALUES (?, ?, 5, ?, ?, ?, ?)");
        $stmtInsert->execute(['financial@buruug.com', $password, 'Fatima Finance', '0615555555', null, 'Active']);
        echo "Default Financial Officer account created: financial@buruug.com | financial123\n";
    } else {
        echo "Default Financial Officer account already exists.\n";
    }

    echo "\nDatabase patch applied successfully!\n";
} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
