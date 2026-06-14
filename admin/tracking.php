<?php
// Live Tracking Dashboard for Super Admin

require_once __DIR__ . '/../includes/auth.php';

// Enforce Super Admin Role (1)
check_role([1]);

$buses = [];
try {
    $stmtBuses = $pdo->query("SELECT id, bus_name, plate_number FROM buses WHERE status = 'Active' ORDER BY bus_name ASC");
    $buses = $stmtBuses->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to load buses for tracking dashboard: " . $e->getMessage());
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Live GPS Fleet Tracking</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Real-time bus tracking status, driver telemetry, and student pickup locations.</p>
    </div>
    <div class="page-actions">
        <span class="status-badge active"><i class="fas fa-sync fa-spin"></i> Polling live telemetry</span>
    </div>
</div>

<div class="tracking-layout">
    <div class="card">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
            <h3 class="card-title"><i class="fas fa-map-marked-alt" style="color: var(--primary);"></i> Live Fleet Map</h3>
            <div style="display: flex; gap: 1.5rem; font-size: 0.85rem; font-weight: 600;">
                <div style="display: flex; align-items: center; gap: 0.4rem;">
                    <img src="https://cdn-icons-png.flaticon.com/512/3448/3448339.png" alt="Bus Legend" style="width: 20px; height: 20px;">
                    <span>Active Bus</span>
                </div>
                <div style="display: flex; align-items: center; gap: 0.4rem;">
                    <img src="https://cdn-icons-png.flaticon.com/512/2940/2940653.png" alt="Student Legend" style="width: 20px; height: 20px;">
                    <span>Pickup Location</span>
                </div>
            </div>
        </div>
        <div class="card-body" style="padding: 0; min-height: 650px; position: relative;">
            <div class="map-wrapper" style="border-radius: 0; border: none; height: 650px;">
                <div class="map-search-box">
                    <input type="text" class="form-control map-search-input" id="admin-tracking-map-search" placeholder="Search Google Places, e.g. Hormuud University">
                    <button class="btn btn-primary map-search-btn" id="admin-tracking-map-search-btn" type="button">
                        <i class="fas fa-search"></i> Search
                    </button>
                    <span class="map-search-status" id="admin-tracking-map-search-status"></span>
                </div>
                <div id="admin-tracking-map" class="map-container"></div>
            </div>
        </div>
    </div>

    <div class="tracking-side">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-route" style="color: var(--primary);"></i> Define Geofence</h3>
            </div>
            <div class="card-body">
                <p style="color: var(--text-muted); font-size: 0.9rem; margin-bottom: 1rem;">Draw a polygon for an operational zone or a line for an allowed route.</p>
                <div id="geofence-form" style="display: none;">
                    <div class="form-group">
                        <label class="form-label">Type</label>
                        <strong id="geofence-type-label">Allowed Route</strong>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="geofence-name">Name</label>
                        <input class="form-control" id="geofence-name" value="Approved School Route">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="geofence-bus-id">Bus</label>
                        <select class="form-control" id="geofence-bus-id">
                            <option value="">All buses</option>
                            <?php foreach ($buses as $bus): ?>
                                <option value="<?php echo (int)$bus['id']; ?>"><?php echo htmlspecialchars($bus['bus_name'] . ' - ' . $bus['plate_number']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="geofence-speed">Speed KM/H</label>
                            <input class="form-control" id="geofence-speed" type="number" value="60" min="5">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="geofence-stop">Stop Min</label>
                            <input class="form-control" id="geofence-stop" type="number" value="5" min="1">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="geofence-buffer">Route Buffer M</label>
                            <input class="form-control" id="geofence-buffer" type="number" value="120" min="10">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="geofence-color">Color</label>
                            <input class="form-control" id="geofence-color" type="color" value="#1e3a8a">
                        </div>
                    </div>
                    <button class="btn btn-primary" id="save-geofence-btn"><i class="fas fa-save"></i> Save Geofence</button>
                    <span id="geofence-save-status" style="margin-left: 0.5rem;"></span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-bus" style="color: var(--primary);"></i> Live Buses</h3>
            </div>
            <div class="card-body" id="tracking-bus-list"></div>
        </div>

        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-triangle-exclamation" style="color: var(--warning);"></i> Smart Alerts</h3>
            </div>
            <div class="card-body">
                <ul class="tracking-alerts" id="tracking-alert-list"></ul>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize the admin tracking script on the map container
        initAdminMap('admin-tracking-map');
    });
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
