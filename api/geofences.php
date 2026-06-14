<?php
// Geofence API for drawing, saving, and loading approved routes/zones.

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/tracking_helpers.php';

if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];
$body = tracking_read_json_body();
$input = array_merge($_POST, $_GET, $body);

try {
    if ($method === 'GET') {
        $busId = filter_var($input['bus_id'] ?? 0, FILTER_VALIDATE_INT);

        if ($_SESSION['role_id'] === 3) {
            $stmtBus = $pdo->prepare("SELECT bus_id FROM driver_bus_assignments WHERE driver_user_id = ? LIMIT 1");
            $stmtBus->execute([$_SESSION['user_id']]);
            $busId = (int)$stmtBus->fetchColumn();
        }

        $stmt = $pdo->prepare("
            SELECT id, bus_id, name, type, geometry_json, buffer_meters, speed_limit_kmh, stop_threshold_minutes, color, is_active
            FROM geofences
            WHERE is_active = 1 AND (bus_id = ? OR bus_id IS NULL)
            ORDER BY bus_id DESC, id DESC
        ");
        $stmt->execute([$busId ?: 0]);
        $geofences = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['geometry'] = json_decode($row['geometry_json'], true);
            unset($row['geometry_json']);
            $geofences[] = $row;
        }

        echo json_encode(['success' => true, 'geofences' => $geofences]);
        exit();
    }

    if (!in_array($_SESSION['role_id'], [1, 2])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Only managers and super admins can manage geofences']);
        exit();
    }

    if ($method !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'message' => 'Method not allowed']);
        exit();
    }

    $action = $input['action'] ?? 'save';

    if ($action === 'delete') {
        $id = filter_var($input['id'] ?? 0, FILTER_VALIDATE_INT);
        if (!$id) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Missing geofence ID']);
            exit();
        }

        $stmt = $pdo->prepare("UPDATE geofences SET is_active = 0 WHERE id = ?");
        $stmt->execute([$id]);
        echo json_encode(['success' => true, 'message' => 'Geofence deleted']);
        exit();
    }

    $busId = !empty($input['bus_id']) ? filter_var($input['bus_id'], FILTER_VALIDATE_INT) : null;
    $name = trim($input['name'] ?? 'Approved Route');
    $type = ($input['type'] ?? 'zone') === 'route' ? 'route' : 'zone';
    $points = $input['points'] ?? [];
    $bufferMeters = max(10, (int)($input['buffer_meters'] ?? 120));
    $speedLimit = max(5, tracking_float($input['speed_limit_kmh'] ?? 60));
    $stopThreshold = max(1, (int)($input['stop_threshold_minutes'] ?? 5));
    $color = preg_match('/^#[0-9a-fA-F]{6}$/', $input['color'] ?? '') ? $input['color'] : '#1e3a8a';

    if (!is_array($points) || count($points) < ($type === 'zone' ? 3 : 2)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Draw a valid route or zone before saving']);
        exit();
    }

    $cleanPoints = [];
    foreach ($points as $point) {
        if (!isset($point['lat'], $point['lng']) || !is_numeric($point['lat']) || !is_numeric($point['lng'])) {
            continue;
        }
        $cleanPoints[] = ['lat' => (float)$point['lat'], 'lng' => (float)$point['lng']];
    }

    $geometry = json_encode(['type' => $type, 'points' => $cleanPoints]);

    $stmt = $pdo->prepare("
        INSERT INTO geofences (bus_id, name, type, geometry_json, buffer_meters, speed_limit_kmh, stop_threshold_minutes, color, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$busId ?: null, $name, $type, $geometry, $bufferMeters, $speedLimit, $stopThreshold, $color, $_SESSION['user_id']]);

    echo json_encode(['success' => true, 'message' => 'Geofence saved', 'id' => (int)$pdo->lastInsertId()]);
} catch (PDOException $e) {
    error_log("Geofence API failure: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Geofence database failure']);
}
?>
