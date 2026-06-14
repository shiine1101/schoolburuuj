<?php
// API Endpoint to fetch live tracking data for maps and dashboards.

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking_helpers.php';

if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized access']);
    exit();
}

$type = $_GET['type'] ?? '';
$busId = filter_var($_GET['bus_id'] ?? 0, FILTER_VALIDATE_INT);
$tripId = filter_var($_GET['trip_id'] ?? 0, FILTER_VALIDATE_INT);

try {
    if ($type === 'route_history' && ($tripId || $busId)) {
        if (!$tripId && $busId) {
            $stmtTrip = $pdo->prepare("SELECT id FROM trips WHERE bus_id = ? ORDER BY id DESC LIMIT 1");
            $stmtTrip->execute([$busId]);
            $tripId = (int)$stmtTrip->fetchColumn();
        }

        $stmt = $pdo->prepare("
            SELECT latitude, longitude, speed_kmh, direction, status, recorded_at
            FROM route_history
            WHERE trip_id = ?
            ORDER BY sequence_no ASC
            LIMIT 500
        ");
        $stmt->execute([$tripId]);
        echo json_encode($stmt->fetchAll());
    } elseif ($busId) {
        $stmt = $pdo->prepare("
            SELECT
                l.bus_id,
                l.trip_id,
                l.latitude,
                l.longitude,
                l.speed_kmh,
                l.direction,
                CASE
                    WHEN l.last_updated < DATE_SUB(NOW(), INTERVAL 2 MINUTE) AND l.tracking_status <> 'Off Trip' THEN 'GPS Lost'
                    ELSE l.tracking_status
                END AS tracking_status,
                l.geofence_status,
                l.distance_traveled_km,
                l.last_updated,
                b.bus_name,
                b.plate_number,
                u.full_name AS driver_name,
                t.start_time,
                t.end_time,
                t.status AS trip_status,
                t.total_distance_km,
                TIMESTAMPDIFF(SECOND, t.start_time, COALESCE(t.end_time, NOW())) AS trip_duration_seconds
            FROM locations l
            JOIN buses b ON l.bus_id = b.id
            LEFT JOIN users u ON l.driver_id = u.id
            LEFT JOIN trips t ON l.trip_id = t.id
            WHERE l.bus_id = ?
            LIMIT 1
        ");
        $stmt->execute([$busId]);
        echo json_encode($stmt->fetch() ?: new stdClass());
    } elseif ($type === 'students') {
        $stmt = $pdo->query("
            SELECT u.full_name, s.class, s.home_location, s.pickup_lat, s.pickup_lng, s.dropoff_lat, s.dropoff_lng, b.bus_name
            FROM students s
            JOIN users u ON s.user_id = u.id
            LEFT JOIN student_bus_assignments sba ON s.user_id = sba.student_user_id
            LEFT JOIN buses b ON sba.bus_id = b.id
            WHERE u.status = 'Active' AND s.pickup_lat IS NOT NULL
        ");
        echo json_encode($stmt->fetchAll());
    } elseif ($type === 'buses') {
        $stmt = $pdo->query("
            SELECT
                l.bus_id,
                l.trip_id,
                b.bus_name,
                b.plate_number,
                l.latitude,
                l.longitude,
                l.speed_kmh,
                l.direction,
                CASE
                    WHEN l.last_updated < DATE_SUB(NOW(), INTERVAL 2 MINUTE) AND l.tracking_status <> 'Off Trip' THEN 'GPS Lost'
                    ELSE l.tracking_status
                END AS tracking_status,
                l.geofence_status,
                l.distance_traveled_km,
                l.last_updated,
                u.full_name AS driver_name,
                t.start_time,
                t.end_time,
                t.status AS trip_status,
                TIMESTAMPDIFF(SECOND, t.start_time, COALESCE(t.end_time, NOW())) AS trip_duration_seconds
            FROM locations l
            JOIN buses b ON l.bus_id = b.id
            LEFT JOIN driver_bus_assignments dba ON b.id = dba.bus_id
            LEFT JOIN users u ON COALESCE(l.driver_id, dba.driver_user_id) = u.id
            LEFT JOIN trips t ON l.trip_id = t.id
            WHERE b.status = 'Active'
        ");
        $buses = $stmt->fetchAll();

        foreach ($buses as $bus) {
            if ($bus['tracking_status'] === 'GPS Lost') {
                tracking_log_alert(
                    $pdo,
                    $bus['trip_id'] ? (int)$bus['trip_id'] : null,
                    (int)$bus['bus_id'],
                    null,
                    'GPS Lost',
                    'critical',
                    'GPS signal has not updated for more than 2 minutes.',
                    $bus['latitude'],
                    $bus['longitude'],
                    10
                );
            }
        }

        echo json_encode($buses);
    } elseif ($type === 'alerts') {
        $stmt = $pdo->query("
            SELECT
                bl.event_type,
                bl.severity,
                bl.message,
                bl.latitude,
                bl.longitude,
                DATE_FORMAT(bl.created_at, '%b %d, %H:%i') AS created_at,
                b.bus_name,
                b.plate_number,
                u.full_name AS driver_name
            FROM bus_tracking_logs bl
            JOIN buses b ON bl.bus_id = b.id
            LEFT JOIN users u ON bl.driver_id = u.id
            ORDER BY bl.created_at DESC
            LIMIT 20
        ");
        echo json_encode($stmt->fetchAll());
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid query parameters']);
    }
} catch (PDOException $e) {
    error_log("Failed to load map coordinates: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Database reading error']);
}
?>
