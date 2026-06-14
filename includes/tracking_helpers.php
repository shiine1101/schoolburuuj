<?php
// Shared helpers for live GPS tracking, trip telemetry, geofencing, and smart alerts.

function tracking_read_json_body() {
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return [];
    }

    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function tracking_float($value, $default = 0.0) {
    return is_numeric($value) ? (float)$value : $default;
}

function tracking_distance_km($lat1, $lng1, $lat2, $lng2) {
    $earthRadiusKm = 6371;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) * sin($dLat / 2) +
        cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
        sin($dLng / 2) * sin($dLng / 2);
    $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
    return $earthRadiusKm * $c;
}

function tracking_point_in_polygon($lat, $lng, array $polygon) {
    $inside = false;
    $count = count($polygon);
    if ($count < 3) {
        return false;
    }

    for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
        $yi = (float)$polygon[$i]['lat'];
        $xi = (float)$polygon[$i]['lng'];
        $yj = (float)$polygon[$j]['lat'];
        $xj = (float)$polygon[$j]['lng'];

        $intersect = (($yi > $lat) !== ($yj > $lat)) &&
            ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 0.0000001) + $xi);
        if ($intersect) {
            $inside = !$inside;
        }
    }

    return $inside;
}

function tracking_point_to_segment_meters($lat, $lng, array $start, array $end) {
    $metersPerDegreeLat = 111320;
    $metersPerDegreeLng = 111320 * cos(deg2rad($lat));

    $px = 0;
    $py = 0;
    $sx = ((float)$start['lng'] - $lng) * $metersPerDegreeLng;
    $sy = ((float)$start['lat'] - $lat) * $metersPerDegreeLat;
    $ex = ((float)$end['lng'] - $lng) * $metersPerDegreeLng;
    $ey = ((float)$end['lat'] - $lat) * $metersPerDegreeLat;

    $dx = $ex - $sx;
    $dy = $ey - $sy;
    $lengthSquared = ($dx * $dx) + ($dy * $dy);
    if ($lengthSquared == 0.0) {
        return sqrt(($sx - $px) ** 2 + ($sy - $py) ** 2);
    }

    $t = max(0, min(1, ((($px - $sx) * $dx) + (($py - $sy) * $dy)) / $lengthSquared));
    $projectionX = $sx + ($t * $dx);
    $projectionY = $sy + ($t * $dy);

    return sqrt(($projectionX - $px) ** 2 + ($projectionY - $py) ** 2);
}

function tracking_distance_to_route_meters($lat, $lng, array $points) {
    if (count($points) < 2) {
        return INF;
    }

    $closest = INF;
    for ($i = 0; $i < count($points) - 1; $i++) {
        $closest = min($closest, tracking_point_to_segment_meters($lat, $lng, $points[$i], $points[$i + 1]));
    }

    return $closest;
}

function tracking_get_geofences(PDO $pdo, $busId) {
    $stmt = $pdo->prepare("
        SELECT *
        FROM geofences
        WHERE is_active = 1 AND (bus_id = ? OR bus_id IS NULL)
        ORDER BY bus_id DESC, id DESC
    ");
    $stmt->execute([$busId]);
    return $stmt->fetchAll();
}

function tracking_evaluate_geofence(PDO $pdo, $busId, $lat, $lng) {
    $geofences = tracking_get_geofences($pdo, $busId);
    if (!$geofences) {
        return [
            'status' => 'No Geofence',
            'inside' => true,
            'geofence' => null,
            'speed_limit_kmh' => 60,
            'stop_threshold_minutes' => 5,
        ];
    }

    $first = $geofences[0];
    $insideAny = false;
    $matched = null;

    foreach ($geofences as $geofence) {
        $geometry = json_decode($geofence['geometry_json'], true);
        $points = $geometry['points'] ?? [];
        if (!$points) {
            continue;
        }

        if ($geofence['type'] === 'route') {
            $distance = tracking_distance_to_route_meters($lat, $lng, $points);
            $inside = $distance <= (int)$geofence['buffer_meters'];
        } else {
            $inside = tracking_point_in_polygon($lat, $lng, $points);
        }

        if ($inside) {
            $insideAny = true;
            $matched = $geofence;
            break;
        }
    }

    $reference = $matched ?: $first;
    return [
        'status' => $insideAny ? 'Inside' : 'Outside',
        'inside' => $insideAny,
        'geofence' => $reference,
        'speed_limit_kmh' => (float)$reference['speed_limit_kmh'],
        'stop_threshold_minutes' => (int)$reference['stop_threshold_minutes'],
    ];
}

function tracking_recent_log_exists(PDO $pdo, $busId, $eventType, $minutes = 5) {
    $stmt = $pdo->prepare("
        SELECT id
        FROM bus_tracking_logs
        WHERE bus_id = ? AND event_type = ? AND created_at >= DATE_SUB(NOW(), INTERVAL ? MINUTE)
        LIMIT 1
    ");
    $stmt->execute([$busId, $eventType, $minutes]);
    return (bool)$stmt->fetchColumn();
}

function tracking_log_alert(PDO $pdo, $tripId, $busId, $driverId, $eventType, $severity, $message, $lat = null, $lng = null, $dedupeMinutes = 5) {
    if (tracking_recent_log_exists($pdo, $busId, $eventType, $dedupeMinutes)) {
        return;
    }

    $stmt = $pdo->prepare("
        INSERT INTO bus_tracking_logs (trip_id, bus_id, driver_id, event_type, severity, message, latitude, longitude)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$tripId, $busId, $driverId, $eventType, $severity, $message, $lat, $lng]);

    if (function_exists('notify_admins_and_managers')) {
        notify_admins_and_managers($pdo, $eventType, $message);
    }
}
?>
