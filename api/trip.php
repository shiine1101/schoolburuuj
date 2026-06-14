<?php
// Trip lifecycle API for drivers.

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking_helpers.php';

if (empty($_SESSION['user_id']) || $_SESSION['role_id'] !== 3) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only drivers can manage trips']);
    exit();
}

$body = tracking_read_json_body();
$input = array_merge($_POST, $_GET, $body);
$action = $input['action'] ?? '';
$driverId = (int)$_SESSION['user_id'];
$busId = filter_var($input['bus_id'] ?? 0, FILTER_VALIDATE_INT);
$latitude = isset($input['latitude']) ? filter_var($input['latitude'], FILTER_VALIDATE_FLOAT) : null;
$longitude = isset($input['longitude']) ? filter_var($input['longitude'], FILTER_VALIDATE_FLOAT) : null;

if (!$busId) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Missing bus ID']);
    exit();
}

try {
    $stmtAssigned = $pdo->prepare("SELECT id FROM driver_bus_assignments WHERE driver_user_id = ? AND bus_id = ? LIMIT 1");
    $stmtAssigned->execute([$driverId, $busId]);
    if (!$stmtAssigned->fetchColumn()) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'This bus is not assigned to the current driver']);
        exit();
    }

    if ($action === 'start') {
        $stmtOpen = $pdo->prepare("SELECT * FROM trips WHERE bus_id = ? AND driver_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
        $stmtOpen->execute([$busId, $driverId]);
        $openTrip = $stmtOpen->fetch();

        if ($openTrip) {
            echo json_encode(['success' => true, 'message' => 'Trip already active', 'trip' => $openTrip]);
            exit();
        }

        $stmt = $pdo->prepare("
            INSERT INTO trips (bus_id, driver_id, start_latitude, start_longitude, last_location_update)
            VALUES (?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$busId, $driverId, $latitude, $longitude]);
        $tripId = (int)$pdo->lastInsertId();

        $stmtLocation = $pdo->prepare("
            INSERT INTO locations (bus_id, trip_id, driver_id, latitude, longitude, tracking_status, geofence_status, last_updated)
            VALUES (?, ?, ?, COALESCE(?, 0), COALESCE(?, 0), 'Stopped', 'No Geofence', CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE trip_id = VALUES(trip_id), driver_id = VALUES(driver_id), tracking_status = 'Stopped', last_updated = CURRENT_TIMESTAMP
        ");
        $stmtLocation->execute([$busId, $tripId, $driverId, $latitude, $longitude]);

        tracking_log_alert($pdo, $tripId, $busId, $driverId, 'Trip Started', 'info', 'Driver started a new trip.', $latitude, $longitude, 1);

        echo json_encode(['success' => true, 'message' => 'Trip started', 'trip_id' => $tripId]);
        exit();
    }

    if ($action === 'end') {
        $stmtTrip = $pdo->prepare("SELECT * FROM trips WHERE bus_id = ? AND driver_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
        $stmtTrip->execute([$busId, $driverId]);
        $trip = $stmtTrip->fetch();

        if (!$trip) {
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'No active trip found']);
            exit();
        }

        $stmt = $pdo->prepare("
            UPDATE trips
            SET status = 'Completed', end_time = NOW(), end_latitude = ?, end_longitude = ?, last_status = 'Stopped'
            WHERE id = ?
        ");
        $stmt->execute([$latitude, $longitude, $trip['id']]);

        $stmtLocation = $pdo->prepare("
            UPDATE locations
            SET tracking_status = 'Off Trip', speed_kmh = 0, trip_id = NULL, last_updated = CURRENT_TIMESTAMP
            WHERE bus_id = ?
        ");
        $stmtLocation->execute([$busId]);

        tracking_log_alert($pdo, (int)$trip['id'], $busId, $driverId, 'Trip Ended', 'info', 'Driver ended the active trip.', $latitude, $longitude, 1);

        echo json_encode(['success' => true, 'message' => 'Trip ended']);
        exit();
    }

    if ($action === 'status') {
        $stmtTrip = $pdo->prepare("SELECT * FROM trips WHERE bus_id = ? AND driver_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
        $stmtTrip->execute([$busId, $driverId]);
        echo json_encode(['success' => true, 'trip' => $stmtTrip->fetch() ?: null]);
        exit();
    }

    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid trip action']);
} catch (PDOException $e) {
    error_log("Trip API failure: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Trip database failure']);
}
?>
