<?php
// Super Admin Dashboard for Buruuj Technical School

require_once __DIR__ . '/../includes/auth.php';

// Enforce Super Admin Role (1)
check_role([1]);

$stats = [
    'students' => 0,
    'drivers' => 0,
    'buses' => 0,
    'active_buses' => 0,
    'trips_today' => 0
];
$recentLogs = [];
$activeBuses = [];

try {
    // 1. Total Students
    $stats['students'] = $pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();

    // 2. Total Drivers
    $stats['drivers'] = $pdo->query("SELECT COUNT(*) FROM drivers")->fetchColumn();

    // 3. Total Buses
    $stats['buses'] = $pdo->query("SELECT COUNT(*) FROM buses")->fetchColumn();

    // 4. Active Buses
    $stats['active_buses'] = $pdo->query("SELECT COUNT(*) FROM buses WHERE status = 'Active'")->fetchColumn();

    // 5. Today's Trips (Buses that transmitted coordinate updates in the last 12 hours)
    $stats['trips_today'] = $pdo->query("SELECT COUNT(*) FROM locations WHERE last_updated >= NOW() - INTERVAL 12 HOUR")->fetchColumn();

    // 6. Fetch recent activity logs
    $recentLogs = $pdo->query("
        SELECT l.*, u.full_name 
        FROM activity_logs l 
        LEFT JOIN users u ON l.user_id = u.id 
        ORDER BY l.created_at DESC LIMIT 6
    ")->fetchAll();

    // 7. Fetch active tracking list of buses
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
    error_log("Failed loading admin dashboard stats: " . $e->getMessage());
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Super Admin Dashboard</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">System overview, live activity, and core fleet metrics.</p>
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

<div class="form-row">
    <!-- Active Buses Live Status -->
    <div style="flex: 1.2; display: flex; flex-direction: column;">
        <div class="card" style="height: 100%;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-satellite-dish" style="color: var(--primary);"></i> Active Trips Live Location Status</h3>
                <a href="/buruujbus/admin/tracking.php" class="btn btn-primary btn-sm" style="font-size: 0.75rem;"><i class="fas fa-map-marked-alt"></i> Go to Map</a>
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
                                    $isOnline = $timeDiff < 60; // Pinged within 1 minute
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
    </div>

    <!-- Recent Logs -->
    <div style="flex: 1; display: flex; flex-direction: column;">
        <div class="card" style="height: 100%;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-clipboard-list" style="color: var(--primary);"></i> Recent System Logs</h3>
            </div>
            <div class="card-body" style="padding: 0;">
                <ul style="list-style: none; font-size: 0.85rem;">
                    <?php if (empty($recentLogs)): ?>
                        <li style="padding: 1.5rem; text-align: center; color: var(--text-muted);">No system logs recorded yet.</li>
                    <?php else: ?>
                        <?php foreach ($recentLogs as $log): ?>
                            <li style="padding: 0.9rem 1.2rem; border-bottom: 1px solid var(--border); display: flex; flex-direction: column; gap: 0.2rem;">
                                <div style="display: flex; justify-content: space-between; align-items: flex-start;">
                                    <strong style="color: var(--primary); font-weight: 600;"><?php echo htmlspecialchars($log['action']); ?></strong>
                                    <span style="font-size: 0.75rem; color: var(--text-muted);"><?php echo date('M d, H:i', strtotime($log['created_at'])); ?></span>
                                </div>
                                <div style="color: var(--text-main); font-size: 0.8rem;"><?php echo htmlspecialchars($log['details'] ?? ''); ?></div>
                                <div style="color: var(--text-muted); font-size: 0.7rem;">IP: <?php echo htmlspecialchars($log['ip_address'] ?? 'Unknown'); ?> • User: <?php echo htmlspecialchars($log['full_name'] ?? 'Guest'); ?></div>
                            </li>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
