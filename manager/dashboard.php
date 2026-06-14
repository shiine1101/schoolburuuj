<?php
// Manager Dashboard for Buruuj Technical School

require_once __DIR__ . '/../includes/auth.php';

// Enforce Manager Role (2)
check_role([2]);

$stats = [
    'students' => 0,
    'drivers' => 0,
    'buses' => 0,
    'active_buses' => 0,
    'trips_today' => 0
];
$activeBuses = [];

try {
    $stats['students'] = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    $stats['drivers'] = $pdo->query("SELECT COUNT(*) FROM drivers")->fetchColumn();
    $stats['buses'] = $pdo->query("SELECT COUNT(*) FROM buses")->fetchColumn();
    $stats['active_buses'] = $pdo->query("SELECT COUNT(*) FROM buses WHERE status = 'Active'")->fetchColumn();
    $stats['trips_today'] = $pdo->query("SELECT COUNT(*) FROM locations WHERE last_updated >= NOW() - INTERVAL 12 HOUR")->fetchColumn();

    // Fetch active tracking list of buses
    $activeBuses = $pdo->query("
        SELECT b.id, b.bus_name, b.plate_number, l.last_updated, u.full_name as driver_name 
        FROM buses b 
        JOIN locations l ON b.id = l.bus_id
        LEFT JOIN driver_bus_assignments dba ON b.id = dba.bus_id
        LEFT JOIN users u ON dba.driver_user_id = u.id
        WHERE b.status = 'Active'
        ORDER BY l.last_updated DESC LIMIT 5
    ")->fetchAll();

} catch (PDOException $e) {
    error_log("Failed loading manager dashboard stats: " . $e->getMessage());
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Manager Dashboard</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Fleet overview, student assignments, and tracking panel.</p>
    </div>
</div>

<!-- Stats Grid -->
<div class="stats-grid">
    <div class="stat-card">
        <div class="stat-info">
            <span class="stat-label">Total Students</span>
            <span class="stat-value"><?php echo $stats['students']; ?></span>
        </div>
        <div class="stat-icon"><i class="fas fa-user-graduate"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <span class="stat-label">Total Drivers</span>
            <span class="stat-value"><?php echo $stats['drivers']; ?></span>
        </div>
        <div class="stat-icon"><i class="fas fa-id-card"></i></div>
    </div>
    <div class="stat-card">
        <div class="stat-info">
            <span class="stat-label">Total Buses</span>
            <span class="stat-value"><?php echo $stats['buses']; ?></span>
        </div>
        <div class="stat-icon"><i class="fas fa-bus"></i></div>
    </div>
    <div class="stat-card accent-success">
        <div class="stat-info">
            <span class="stat-label">Active Buses</span>
            <span class="stat-value"><?php echo $stats['active_buses']; ?></span>
        </div>
        <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
    </div>
    <div class="stat-card accent-yellow">
        <div class="stat-info">
            <span class="stat-label">Trips Today</span>
            <span class="stat-value"><?php echo $stats['trips_today']; ?></span>
        </div>
        <div class="stat-icon"><i class="fas fa-map-location-dot"></i></div>
    </div>
</div>

<!-- Active Buses Status table for Manager -->
<div class="card">
    <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
        <h3 class="card-title"><i class="fas fa-satellite-dish" style="color: var(--primary);"></i> Active Trips Live Location Status</h3>
        <a href="/buruujbus/manager/tracking.php" class="btn btn-primary btn-sm"><i class="fas fa-map-marked-alt"></i> Go to Map</a>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="table" style="font-size: 0.85rem;">
                <thead>
                    <tr>
                        <th>Bus Name</th>
                        <th>Plate Number</th>
                        <th>Driver</th>
                        <th>Last Ping</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($activeBuses)): ?>
                        <tr>
                            <td colspan="4" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                No buses are currently transmitting GPS locations.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activeBuses as $b): 
                            $timeDiff = time() - strtotime($b['last_updated']);
                            $isOnline = $timeDiff < 60;
                            $statusBadge = $isOnline ? '<span class="status-badge active">Online</span>' : '<span class="status-badge inactive">Idle</span>';
                        ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($b['bus_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($b['plate_number']); ?></td>
                                <td><?php echo htmlspecialchars($b['driver_name'] ?? 'Unassigned'); ?></td>
                                <td>
                                    <?php echo htmlspecialchars($b['last_updated']); ?>
                                    <div style="margin-top: 0.2rem;"><?php echo $statusBadge; ?></div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
