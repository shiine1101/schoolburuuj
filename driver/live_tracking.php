<?php
// Live Tracking Page for Driver
require_once __DIR__ . '/../includes/auth.php';

// Enforce Driver Role (3)
check_role([3]);

$userId = $_SESSION['user_id'];
$bus = null;
$students = [];
$error = '';

try {
    // 1. Fetch driver details
    $stmtDriver = $pdo->prepare("SELECT u.*, d.* FROM users u JOIN drivers d ON u.id = d.user_id WHERE u.id = ? LIMIT 1");
    $stmtDriver->execute([$userId]);
    $driver = $stmtDriver->fetch();

    if ($driver) {
        // 2. Fetch assigned bus
        $stmtBus = $pdo->prepare("SELECT b.* FROM driver_bus_assignments dba JOIN buses b ON dba.bus_id = b.id WHERE dba.driver_user_id = ? LIMIT 1");
        $stmtBus->execute([$userId]);
        $bus = $stmtBus->fetch();

        if ($bus) {
            // 3. Fetch students assigned to this bus
            $stmtStudents = $pdo->prepare("
                SELECT u.full_name, s.pickup_lat, s.pickup_lng, s.dropoff_lat, s.dropoff_lng
                FROM student_bus_assignments sba
                JOIN users u ON sba.student_user_id = u.id
                JOIN students s ON u.id = s.user_id
                WHERE sba.bus_id = ? AND u.status = 'Active'
            ");
            $stmtStudents->execute([$bus['id']]);
            $students = $stmtStudents->fetchAll();
        }
    }
} catch (PDOException $e) {
    $error = "Failed to load tracking data: " . $e->getMessage();
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Live GPS Transmission</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Transmit live coordinates, manage trip status, and verify your route progress.</p>
    </div>
    <div class="page-actions">
        <?php if ($bus): ?>
            <!-- GPS Control Dashboard Buttons -->
            <button class="btn btn-primary" id="start-trip-btn">
                <i class="fas fa-play"></i> Start Trip
            </button>
            <button class="btn btn-danger" id="stop-trip-btn" style="display: none;">
                <i class="fas fa-stop"></i> Stop Trip
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
    </div>
<?php endif; ?>

<!-- Trip status banner -->
<?php if ($bus): ?>
    <div class="alert alert-success" style="background-color: var(--primary-light); color: var(--primary); border-color: var(--border);">
        <div style="display: flex; justify-content: space-between; width: 100%; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <div>
                <i class="fas fa-satellite-dish"></i> 
                <strong>GPS Status:</strong> <span id="driver-gps-status"><span class="status-badge inactive">Off Trip</span></span>
            </div>
            <div>
                <strong>Assigned Bus:</strong> <?php echo htmlspecialchars($bus['bus_name']); ?> (<?php echo htmlspecialchars($bus['plate_number']); ?>)
            </div>
        </div>
    </div>

    <!-- Telemetry Cards -->
    <div class="driver-telemetry">
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Current Speed</span>
                <span class="stat-value" id="driver-speed" style="font-size: 1.35rem;">0.0 KM/H</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Distance Traveled</span>
                <span class="stat-value" id="driver-distance" style="font-size: 1.35rem;">0.00 KM</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Geofence Status</span>
                <span class="stat-value" id="driver-geofence" style="font-size: 1.35rem;">No Geofence</span>
            </div>
        </div>
        <div class="stat-card">
            <div class="stat-info">
                <span class="stat-label">Last Update</span>
                <span class="stat-value" id="driver-last-update" style="font-size: 1.35rem;">Waiting...</span>
            </div>
        </div>
    </div>

    <!-- Interactive Map Card -->
    <div class="card" style="width: 100%;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-location-arrow" style="color: var(--primary); margin-right: 0.5rem;"></i> Active Route Map</h3>
        </div>
        <div class="card-body" style="padding: 0; min-height: 450px; position: relative;">
            <div id="driver-map" style="height: 450px; width: 100%;"></div>
        </div>
    </div>

    <script>
        window.driverAssignedStops = <?php echo json_encode(array_map(function($student) {
            return [
                'name' => $student['full_name'],
                'pickup_lat' => $student['pickup_lat'],
                'pickup_lng' => $student['pickup_lng'],
                'dropoff_lat' => $student['dropoff_lat'],
                'dropoff_lng' => $student['dropoff_lng'],
            ];
        }, $students)); ?>;

        document.addEventListener('DOMContentLoaded', function() {
            // Setup driver coordinate capture & transmission logic
            initDriverTracking(
                '<?php echo $bus['id']; ?>', 
                'start-trip-btn', 
                'stop-trip-btn', 
                'driver-gps-status'
            );
        });
    </script>
<?php else: ?>
    <div class="card" style="max-width: 600px; margin: 0 auto; padding: 2.5rem; text-align: center;">
        <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: var(--danger); margin-bottom: 1.5rem;"></i>
        <h3 style="margin-bottom: 0.5rem;">No Bus Assigned</h3>
        <p style="color: var(--text-muted); line-height: 1.6;">You are currently not assigned to any bus route. Please contact support or manager to configure your assignment.</p>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
