<?php
// API Endpoint for Global Search
// Method: GET
// Parameter: q (Query string)

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';

// Enforce Super Admin or Manager roles
if (empty($_SESSION['user_id']) || !in_array($_SESSION['role_id'], [1, 2])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$query = trim($_GET['q'] ?? '');
if (strlen($query) < 2) {
    echo json_encode([]);
    exit();
}

$roleDir = ($_SESSION['role_id'] === 1) ? 'admin' : 'manager';
$results = [];
$searchTerm = "%$query%";

try {
    // 1. Search Students
    $stmtStudent = $pdo->prepare("
        SELECT u.id, u.full_name, u.phone, s.student_id, s.class 
        FROM users u 
        JOIN students s ON u.id = s.user_id 
        WHERE (u.full_name LIKE ? OR u.phone LIKE ? OR s.student_id LIKE ? OR s.class LIKE ?) 
        LIMIT 5
    ");
    $stmtStudent->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    while ($row = $stmtStudent->fetch()) {
        $results[] = [
            'title' => $row['full_name'] . ' (' . $row['student_id'] . ')',
            'type' => 'Student',
            'subtitle' => 'Class: ' . $row['class'] . ' | Phone: ' . $row['phone'],
            'url' => "/buruujbus/{$roleDir}/students.php?search_id=" . $row['id']
        ];
    }

    // 2. Search Drivers
    $stmtDriver = $pdo->prepare("
        SELECT u.id, u.full_name, u.phone, d.driver_id, d.license_number 
        FROM users u 
        JOIN drivers d ON u.id = d.user_id 
        WHERE (u.full_name LIKE ? OR u.phone LIKE ? OR d.driver_id LIKE ? OR d.license_number LIKE ?) 
        LIMIT 5
    ");
    $stmtDriver->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    while ($row = $stmtDriver->fetch()) {
        $results[] = [
            'title' => $row['full_name'] . ' (' . $row['driver_id'] . ')',
            'type' => 'Driver',
            'subtitle' => 'License: ' . $row['license_number'] . ' | Phone: ' . $row['phone'],
            'url' => "/buruujbus/{$roleDir}/drivers.php?search_id=" . $row['id']
        ];
    }

    // 3. Search Buses
    $stmtBus = $pdo->prepare("
        SELECT id, bus_name, plate_number, color 
        FROM buses 
        WHERE (bus_name LIKE ? OR plate_number LIKE ?) 
        LIMIT 5
    ");
    $stmtBus->execute([$searchTerm, $searchTerm]);
    while ($row = $stmtBus->fetch()) {
        $results[] = [
            'title' => $row['bus_name'] . ' (' . $row['plate_number'] . ')',
            'type' => 'Bus',
            'subtitle' => 'Color: ' . $row['color'],
            'url' => "/buruujbus/{$roleDir}/buses.php?search_id=" . $row['id']
        ];
    }

    echo json_encode($results);

} catch (PDOException $e) {
    error_log("Global Search failure: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Search operation failed']);
}
?>
