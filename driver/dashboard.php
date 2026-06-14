<?php
// Driver Dashboard for Buruuj Technical School

require_once __DIR__ . '/../includes/auth.php';

// Enforce Driver Role (3)
check_role([3]);

$userId = $_SESSION['user_id'];
$driver = null;
$bus = null;
$students = [];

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
                SELECT u.full_name, u.phone, u.alt_phone, s.class, s.home_location, s.pickup_lat, s.pickup_lng, s.dropoff_lat, s.dropoff_lng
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
    error_log("Failed to load Driver Dashboard details: " . $e->getMessage());
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Trip Dashboard</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Manage your assigned route, transmit live GPS tracking, and view student pickups.</p>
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
<?php else: ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-triangle"></i>
        <span>You are currently not assigned to any bus. Please contact support/manager to assign you to a bus route.</span>
    </div>
<?php endif; ?>

<?php if ($bus): ?>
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
<?php endif; ?>

<div class="form-row" style="margin-top: 1.5rem;">
    <!-- Left column: Bus info and live transmission map -->
    <div style="flex: 1.2; min-width: 320px; display: flex; flex-direction: column; gap: 1.5rem;">
        
        <!-- Bus profile details card -->
        <?php if ($bus): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-bus" style="color: var(--primary);"></i> Bus Details</h3>
                </div>
                <div class="card-body">
                    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; font-size: 0.9rem;">
                        <div><strong>Bus Name:</strong> <br><?php echo htmlspecialchars($bus['bus_name']); ?></div>
                        <div><strong>Plate Number:</strong> <br><?php echo htmlspecialchars($bus['plate_number']); ?></div>
                        <div><strong>Bus Color:</strong> <br><?php echo htmlspecialchars($bus['color']); ?></div>
                        <div><strong>Capacity:</strong> <br><?php echo htmlspecialchars($bus['capacity']); ?> passengers</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Mini Tracking Map for Driver verification -->
        <?php if ($bus): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-location-arrow" style="color: var(--primary);"></i> Trip Map</h3>
                </div>
                <div class="card-body" style="padding: 0; min-height: 300px; position: relative;">
                    <div id="driver-map" style="height: 300px; width: 100%;"></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right column: Student manifests table -->
    <div style="flex: 2; min-width: 320px; display: flex; flex-direction: column;">
        <div class="card" style="height: 100%;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-users" style="color: var(--primary);"></i> Assigned Students List (<?php echo count($students); ?>)</h3>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="table-responsive">
                    <table class="table" style="font-size: 0.85rem;">
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>Class</th>
                                <th>Phone Number</th>
                                <th>Alternative Phone</th>
                                <th>Home Location</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($students)): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                        No students assigned to your bus route.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($students as $row): ?>
                                    <tr>
                                        <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong></td>
                                        <td><?php echo htmlspecialchars($row['class']); ?></td>
                                        <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                        <td><?php echo htmlspecialchars($row['alt_phone'] ?? 'N/A'); ?></td>
                                        <td><?php echo htmlspecialchars($row['home_location']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($bus): ?>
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
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
