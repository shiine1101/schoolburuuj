<?php
// DB Setup and Seeder Script for Buruuj Technical School
// Run this file from command line or browser to initialize the database: php database/setup.php

$host = '127.0.0.1:3307';
$username = 'root';
$password = ''; // Default XAMPP password is empty

try {
    // 1. Connect to MySQL Server (Without DB)
    echo "Connecting to MySQL server...\n";
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // 2. Create database
    echo "Creating database if not exists...\n";
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `buruug_bus` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;");

    // 3. Connect to buruug_bus database
    $pdo->exec("USE `buruug_bus`");
    echo "Connected to database `buruug_bus`.\n";

    // 4. Read and execute schema.sql
    $schemaFile = __DIR__ . '/schema.sql';
    if (!file_exists($schemaFile)) {
        throw new Exception("schema.sql not found at $schemaFile");
    }

    echo "Executing schema SQL commands...\n";
    $sql = file_get_contents($schemaFile);
    // Execute the full SQL script
    $pdo->exec($sql);
    echo "Database schema tables created successfully.\n";

    // 5. Seed Roles
    echo "Seeding roles...\n";
    $roles = [
        ['id' => 1, 'name' => 'Super Admin', 'description' => 'Full access to system control and user management.'],
        ['id' => 2, 'name' => 'Manager', 'description' => 'Manage students, drivers, and buses without permanent delete access.'],
        ['id' => 3, 'name' => 'Driver', 'description' => 'View route, assigned bus/students and update live GPS coordinates.'],
        ['id' => 4, 'name' => 'Student', 'description' => 'View personal bus, driver details and live bus position on map.']
    ];

    $stmtRole = $pdo->prepare("INSERT INTO roles (id, name, description) VALUES (:id, :name, :description) ON DUPLICATE KEY UPDATE name=:name, description=:description");
    foreach ($roles as $role) {
        $stmtRole->execute($role);
    }
    echo "Roles seeded successfully.\n";

    // 6. Seed Default Users
    echo "Seeding default users...\n";

    $users = [
        [
            'email' => 'admin@buruug.com',
            'password' => password_hash('admin123', PASSWORD_DEFAULT),
            'role_id' => 1,
            'full_name' => 'John Admin',
            'phone' => '+15550000001',
            'alt_phone' => null,
            'status' => 'Active'
        ],
        [
            'email' => 'manager@buruug.com',
            'password' => password_hash('manager123', PASSWORD_DEFAULT),
            'role_id' => 2,
            'full_name' => 'Sarah Manager',
            'phone' => '+15550000002',
            'alt_phone' => null,
            'status' => 'Active'
        ],
        [
            'email' => 'driver@buruug.com',
            'password' => password_hash('driver123', PASSWORD_DEFAULT),
            'role_id' => 3,
            'full_name' => 'Michael Driver',
            'phone' => '+15550000003',
            'alt_phone' => '+15550000004',
            'status' => 'Active'
        ],
        [
            'email' => 'student@buruug.com',
            'password' => password_hash('student123', PASSWORD_DEFAULT),
            'role_id' => 4,
            'full_name' => 'Alex Student',
            'phone' => '+15550000005',
            'alt_phone' => '+15550000006',
            'status' => 'Active'
        ]
    ];

    $stmtUser = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmtInsertUser = $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, alt_phone, status) VALUES (?, ?, ?, ?, ?, ?, ?)");

    $createdUsers = [];
    foreach ($users as $u) {
        $stmtUser->execute([$u['email']]);
        $existing = $stmtUser->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            $stmtInsertUser->execute([
                $u['email'],
                $u['password'],
                $u['role_id'],
                $u['full_name'],
                $u['phone'],
                $u['alt_phone'],
                $u['status']
            ]);
            $userId = $pdo->lastInsertId();
            echo "Created user: {$u['email']} (ID: $userId)\n";
        } else {
            $userId = $existing['id'];
            echo "User already exists: {$u['email']} (ID: $userId)\n";
        }
        $createdUsers[$u['role_id']] = $userId;
    }

    // 7. Seed Student specific details
    $studentId = $createdUsers[4];
    $stmtStudentCheck = $pdo->prepare("SELECT user_id FROM students WHERE user_id = ?");
    $stmtStudentCheck->execute([$studentId]);
    if (!$stmtStudentCheck->fetch()) {
        $stmtInsertStudent = $pdo->prepare("INSERT INTO students (user_id, student_id, class, home_location, pickup_lat, pickup_lng, dropoff_lat, dropoff_lng) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        // Center coordinates near Istanbul/Kadikoy for tracking demonstrations
        $stmtInsertStudent->execute([
            $studentId,
            'STU-10001',
            'Class 10-A',
            'Kadikoy Square, Istanbul',
            40.99100000,
            29.02700000,
            2.05903930,
            45.23581280
        ]);
        echo "Student profile details seeded.\n";
    }

    // 8. Seed Driver specific details
    $driverId = $createdUsers[3];
    $stmtDriverCheck = $pdo->prepare("SELECT user_id FROM drivers WHERE user_id = ?");
    $stmtDriverCheck->execute([$driverId]);
    if (!$stmtDriverCheck->fetch()) {
        $stmtInsertDriver = $pdo->prepare("INSERT INTO drivers (user_id, driver_id, license_number, national_id, address_location) VALUES (?, ?, ?, ?, ?)");
        $stmtInsertDriver->execute([
            $driverId,
            'DRV-10001',
            'DL-A10928374',
            'NID-992288331',
            'Uskudar, Istanbul'
        ]);
        echo "Driver profile details seeded.\n";
    }

    // 9. Seed a default Bus
    $stmtBusCheck = $pdo->prepare("SELECT id FROM buses WHERE plate_number = ?");
    $stmtBusCheck->execute(['34-BB-9999']);
    if (!$stmtBusCheck->fetch()) {
        $stmtInsertBus = $pdo->prepare("INSERT INTO buses (bus_name, plate_number, color, capacity, manufacturing_year, status) VALUES (?, ?, ?, ?, ?, ?)");
        $stmtInsertBus->execute([
            'Yellow Falcon',
            '34-BB-9999',
            'Yellow',
            30,
            2022,
            'Active'
        ]);
        $busId = $pdo->lastInsertId();
        echo "Default Bus 'Yellow Falcon' created (ID: $busId).\n";

        // Create assignment for driver to this bus
        $stmtDriverAssign = $pdo->prepare("INSERT INTO driver_bus_assignments (driver_user_id, bus_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE bus_id = ?");
        $stmtDriverAssign->execute([$driverId, $busId, $busId]);
        echo "Assigned Driver to Default Bus.\n";

        // Create assignment for student to this bus
        $stmtStudentAssign = $pdo->prepare("INSERT INTO student_bus_assignments (student_user_id, bus_id) VALUES (?, ?) ON DUPLICATE KEY UPDATE bus_id = ?");
        $stmtStudentAssign->execute([$studentId, $busId, $busId]);
        echo "Assigned Student to Default Bus.\n";

        // Set initial location for this bus
        $stmtLoc = $pdo->prepare("INSERT INTO locations (bus_id, latitude, longitude) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE latitude = ?, longitude = ?");
        $stmtLoc->execute([$busId, 40.98500000, 29.04500000, 40.98500000, 29.04500000]);
        echo "Default live location set for Bus.\n";
    }

    echo "\nDatabase Setup and Seeding completed successfully!\n";
    echo "Login Credentials:\n";
    echo "========================================\n";
    echo "Super Admin: admin@buruug.com | admin123\n";
    echo "Manager:     manager@buruug.com | manager123\n";
    echo "Driver:      driver@buruug.com  | driver123\n";
    echo "Student:     student@buruug.com | student123\n";
    echo "========================================\n";

} catch (PDOException $e) {
    echo "Database Error: " . $e->getMessage() . "\n";
    exit(1);
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
    exit(1);
}
?>
