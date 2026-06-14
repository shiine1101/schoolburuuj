<?php
// Database Patch 2 - Attendance & Payments patch
// Run: http://localhost:8080/buruujbus/database/patch2.php

require_once __DIR__ . '/../config/db.php';

$results = [];

// 1. Create attendance table
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `attendance` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `student_user_id` int(11) NOT NULL,
          `bus_id` int(11) DEFAULT NULL,
          `attendance_date` date NOT NULL,
          `status` enum('Present','Absent','Late','Excused') NOT NULL DEFAULT 'Present',
          `notes` text DEFAULT NULL,
          `recorded_by` int(11) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          PRIMARY KEY (`id`),
          UNIQUE KEY `student_date` (`student_user_id`,`attendance_date`),
          KEY `attendance_date` (`attendance_date`),
          KEY `bus_id` (`bus_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $results[] = ['status' => 'OK', 'message' => 'attendance table created/verified.'];
} catch (PDOException $e) {
    $results[] = ['status' => 'ERROR', 'message' => 'attendance table: ' . $e->getMessage()];
}

// 2. Create payments table (if not exists)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `payments` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `student_user_id` int(11) NOT NULL,
          `payment_month` varchar(7) NOT NULL COMMENT 'Format: YYYY-MM',
          `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
          `status` enum('Paid','Unpaid','Pending') NOT NULL DEFAULT 'Unpaid',
          `payment_date` date DEFAULT NULL,
          `payment_method` varchar(50) DEFAULT NULL,
          `transaction_id` varchar(100) DEFAULT NULL,
          `notes` text DEFAULT NULL,
          `updated_by` int(11) DEFAULT NULL,
          `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
          PRIMARY KEY (`id`),
          UNIQUE KEY `student_month` (`student_user_id`,`payment_month`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $results[] = ['status' => 'OK', 'message' => 'payments table created/verified.'];
} catch (PDOException $e) {
    $results[] = ['status' => 'ERROR', 'message' => 'payments table: ' . $e->getMessage()];
}

// 3. Create maintenance_reports table (if not exists)
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `maintenance_reports` (
          `id` int(11) NOT NULL AUTO_INCREMENT,
          `bus_id` int(11) NOT NULL,
          `driver_user_id` int(11) DEFAULT NULL,
          `report_type` enum('Breakdown','Scheduled Maintenance','Accident','Other') NOT NULL DEFAULT 'Breakdown',
          `description` text NOT NULL,
          `status` enum('Reported','In Progress','Resolved') NOT NULL DEFAULT 'Reported',
          `priority` enum('Low','Medium','High','Critical') NOT NULL DEFAULT 'Medium',
          `resolution_notes` text DEFAULT NULL,
          `reported_at` timestamp NOT NULL DEFAULT current_timestamp(),
          `resolved_at` timestamp NULL DEFAULT NULL,
          PRIMARY KEY (`id`),
          KEY `bus_id` (`bus_id`),
          KEY `status` (`status`),
          KEY `reported_at` (`reported_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
    ");
    $results[] = ['status' => 'OK', 'message' => 'maintenance_reports table created/verified.'];
} catch (PDOException $e) {
    $results[] = ['status' => 'ERROR', 'message' => 'maintenance_reports table: ' . $e->getMessage()];
}

// 4. Ensure Financial Officer role exists (role_id = 5)
try {
    $pdo->exec("INSERT IGNORE INTO roles (id, name, description) VALUES (5, 'Financial Officer', 'Manage and view student payment records and maintenance overview.')");
    $results[] = ['status' => 'OK', 'message' => 'Financial Officer role ensured (id=5).'];
} catch (PDOException $e) {
    $results[] = ['status' => 'ERROR', 'message' => 'Role seed: ' . $e->getMessage()];
}

// 5. Ensure Financial Officer default account exists
try {
    $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = 'finance@buruug.com'");
    $stmtCheck->execute();
    if (!$stmtCheck->fetch()) {
        $hash = password_hash('finance123', PASSWORD_DEFAULT);
        $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, status) VALUES (?, ?, 5, 'Finance Officer', '+15550000010', 'Active')")->execute(['finance@buruug.com', $hash]);
        $results[] = ['status' => 'OK', 'message' => 'Financial Officer account created: finance@buruug.com / finance123'];
    } else {
        $results[] = ['status' => 'OK', 'message' => 'Financial Officer account already exists.'];
    }
} catch (PDOException $e) {
    $results[] = ['status' => 'ERROR', 'message' => 'Finance user seed: ' . $e->getMessage()];
}

// 6. Auto-generate current month payment records for all active students
try {
    $currentMonth = date('Y-m');
    $stmtCheck = $pdo->prepare("
        SELECT u.id FROM users u JOIN students s ON u.id = s.user_id 
        WHERE u.status = 'Active' AND u.id NOT IN (
            SELECT student_user_id FROM payments WHERE payment_month = ?
        )
    ");
    $stmtCheck->execute([$currentMonth]);
    $missing = $stmtCheck->fetchAll(PDO::FETCH_COLUMN);
    $count = 0;
    if (!empty($missing)) {
        $stmtInsert = $pdo->prepare("INSERT IGNORE INTO payments (student_user_id, payment_month, amount, status) VALUES (?, ?, 0.00, 'Unpaid')");
        foreach ($missing as $sid) {
            $stmtInsert->execute([$sid, $currentMonth]);
            $count++;
        }
    }
    $results[] = ['status' => 'OK', 'message' => "Auto-generated $count payment records for current month ($currentMonth)."];
} catch (PDOException $e) {
    $results[] = ['status' => 'ERROR', 'message' => 'Payment auto-gen: ' . $e->getMessage()];
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Database Patch 2 - Buruuj</title>
    <style>
        body { font-family: monospace; background: #0f172a; color: #e2e8f0; padding: 2rem; }
        h1 { color: #43c1db; }
        .ok { color: #4ade80; }
        .error { color: #f87171; }
        .item { margin: 0.5rem 0; padding: 0.5rem 1rem; background: #1e293b; border-radius: 4px; border-left: 4px solid; }
        .item.ok { border-color: #4ade80; }
        .item.error { border-color: #f87171; }
        a { color: #43c1db; }
    </style>
</head>
<body>
    <h1>⚙️ Database Patch 2 Results</h1>
    <?php foreach ($results as $r): ?>
        <div class="item <?php echo strtolower($r['status']); ?>">
            <strong class="<?php echo strtolower($r['status']); ?>">[<?php echo $r['status']; ?>]</strong>
            <?php echo htmlspecialchars($r['message']); ?>
        </div>
    <?php endforeach; ?>
    <br>
    <p>✅ Patch complete. <a href="/buruujbus/login.php">Go to Login →</a></p>
</body>
</html>
