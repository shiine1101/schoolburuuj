<?php
// API Endpoint to update GPS location of a bus during an active trip.
// Method: POST
// Parameters: bus_id, latitude, longitude, speed_kmh, direction

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking_helpers.php';

if (empty($_SESSION['user_id']) || $_SESSION['role_id'] !== 3) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only drivers can transmit live GPS coordinates']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method Not Allowed']);
    exit();
}

$body = tracking_read_json_body();
$input = array_merge($_POST, $body);

$driverId = (int)$_SESSION['user_id'];
$busId = filter_var($input['bus_id'] ?? 0, FILTER_VALIDATE_INT);
$latitude = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$longitude = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
$speedKmh = max(0, tracking_float($input['speed_kmh'] ?? $input['speed'] ?? 0));
$direction = isset($input['direction']) && is_numeric($input['direction']) ? (float)$input['direction'] : null;

if (!$busId || $latitude === false || $longitude === false || $latitude === null || $longitude === null) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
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

    $stmtTrip = $pdo->prepare("SELECT * FROM trips WHERE bus_id = ? AND driver_id = ? AND status = 'Active' ORDER BY id DESC LIMIT 1");
    $stmtTrip->execute([$busId, $driverId]);
    $trip = $stmtTrip->fetch();

    if (!$trip) {
        http_response_code(409);
        echo json_encode(['success' => false, 'message' => 'Start a trip before sending GPS coordinates']);
        exit();
    }

    $tripId = (int)$trip['id'];
    $stmtPrevious = $pdo->prepare("SELECT latitude, longitude, status, recorded_at FROM gps_locations WHERE trip_id = ? ORDER BY recorded_at DESC, id DESC LIMIT 1");
    $stmtPrevious->execute([$tripId]);
    $previous = $stmtPrevious->fetch();

    $incrementKm = 0.0;
    if ($previous) {
        $incrementKm = tracking_distance_km((float)$previous['latitude'], (float)$previous['longitude'], (float)$latitude, (float)$longitude);
        if ($incrementKm > 2) {
            $incrementKm = 0.0;
        }
    }

    $geofence = tracking_evaluate_geofence($pdo, $busId, (float)$latitude, (float)$longitude);
    $status = $speedKmh >= 3 ? 'Moving' : 'Stopped';
    if (!$geofence['inside']) {
        $status = 'Out of Route';
    }

    $newDistance = (float)$trip['total_distance_km'] + $incrementKm;

    $pdo->beginTransaction();

    $stmtGps = $pdo->prepare("
        INSERT INTO gps_locations (trip_id, bus_id, driver_id, latitude, longitude, speed_kmh, direction, status, geofence_status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtGps->execute([$tripId, $busId, $driverId, $latitude, $longitude, $speedKmh, $direction, $status, $geofence['status']]);

    $stmtSeq = $pdo->prepare("SELECT COALESCE(MAX(sequence_no), 0) + 1 FROM route_history WHERE trip_id = ?");
    $stmtSeq->execute([$tripId]);
    $sequenceNo = (int)$stmtSeq->fetchColumn();

    $stmtHistory = $pdo->prepare("
        INSERT INTO route_history (trip_id, bus_id, latitude, longitude, speed_kmh, direction, status, sequence_no)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtHistory->execute([$tripId, $busId, $latitude, $longitude, $speedKmh, $direction, $status, $sequenceNo]);

    $stmtLocation = $pdo->prepare("
        INSERT INTO locations (bus_id, trip_id, driver_id, latitude, longitude, speed_kmh, direction, tracking_status, geofence_status, distance_traveled_km, last_updated)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
        ON DUPLICATE KEY UPDATE
            trip_id = VALUES(trip_id),
            driver_id = VALUES(driver_id),
            latitude = VALUES(latitude),
            longitude = VALUES(longitude),
            speed_kmh = VALUES(speed_kmh),
            direction = VALUES(direction),
            tracking_status = VALUES(tracking_status),
            geofence_status = VALUES(geofence_status),
            distance_traveled_km = VALUES(distance_traveled_km),
            last_updated = CURRENT_TIMESTAMP
    ");
    $stmtLocation->execute([$busId, $tripId, $driverId, $latitude, $longitude, $speedKmh, $direction, $status, $geofence['status'], $newDistance]);

    if (!$trip['start_latitude'] || !$trip['start_longitude']) {
        $stmtStart = $pdo->prepare("UPDATE trips SET start_latitude = ?, start_longitude = ? WHERE id = ?");
        $stmtStart->execute([$latitude, $longitude, $tripId]);
    }

    $stmtUpdateTrip = $pdo->prepare("
        UPDATE trips
        SET total_distance_km = ?, last_status = ?, last_location_update = NOW()
        WHERE id = ?
    ");
    $stmtUpdateTrip->execute([$newDistance, $status, $tripId]);

    $pdo->commit();

    if ($geofence['status'] === 'Outside') {
        tracking_log_alert($pdo, $tripId, $busId, $driverId, 'Out of Route', 'critical', 'Bus has left the approved route or zone.', $latitude, $longitude);
    }

    if ($speedKmh > (float)$geofence['speed_limit_kmh']) {
        tracking_log_alert($pdo, $tripId, $busId, $driverId, 'Speed Limit', 'warning', 'Bus exceeded the speed limit. Current speed: ' . round($speedKmh, 1) . ' KM/H.', $latitude, $longitude, 3);
    }

    if ($status === 'Stopped' && $previous && $previous['status'] === 'Stopped') {
        $stoppedSeconds = time() - strtotime($previous['recorded_at']);
        if ($stoppedSeconds >= ((int)$geofence['stop_threshold_minutes'] * 60)) {
            tracking_log_alert($pdo, $tripId, $busId, $driverId, 'Stopped Too Long', 'warning', 'Bus has remained stopped longer than the configured threshold.', $latitude, $longitude, 10);
        }
    }

    echo json_encode([
        'success' => true,
        'message' => 'Location synced successfully',
        'trip_id' => $tripId,
        'status' => $status,
        'geofence_status' => $geofence['status'],
        'distance_traveled_km' => round($newDistance, 3),
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Failed to update bus GPS coordinates: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database update failure']);
}
?>
