<?php
// Student Dashboard for Buruuj Technical School

require_once __DIR__ . '/../includes/auth.php';

// Enforce Student Role (4)
check_role([4]);

$userId = $_SESSION['user_id'];
$student = null;
$bus = null;
$driver = null;

try {
    // 1. Fetch student personal & profile details
    $stmtStudent = $pdo->prepare("SELECT u.*, s.* FROM users u JOIN students s ON u.id = s.user_id WHERE u.id = ? LIMIT 1");
    $stmtStudent->execute([$userId]);
    $student = $stmtStudent->fetch();

    if ($student) {
        // 2. Fetch assigned bus
        $stmtBus = $pdo->prepare("SELECT b.* FROM student_bus_assignments sba JOIN buses b ON sba.bus_id = b.id WHERE sba.student_user_id = ? LIMIT 1");
        $stmtBus->execute([$userId]);
        $bus = $stmtBus->fetch();

        if ($bus) {
            // 3. Fetch driver assigned to the same bus
            $stmtDriver = $pdo->prepare("SELECT u.full_name, u.phone, d.driver_id, d.driver_photo 
                                         FROM driver_bus_assignments dba 
                                         JOIN users u ON dba.driver_user_id = u.id 
                                         JOIN drivers d ON u.id = d.user_id 
                                         WHERE dba.bus_id = ? LIMIT 1");
            $stmtDriver->execute([$bus['id']]);
            $driver = $stmtDriver->fetch();
        }
    }
} catch (PDOException $e) {
    error_log("Failed to load Student Dashboard details: " . $e->getMessage());
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Welcome, <?php echo htmlspecialchars($student['full_name'] ?? 'Student'); ?>!</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">View your assigned bus, driver, and live route tracking.</p>
    </div>
</div>

<div class="form-row">
    <!-- Left column: Details Card -->
    <div style="flex: 1; min-width: 320px; display: flex; flex-direction: column; gap: 1.5rem;">
        
        <!-- Personal Information Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-user-graduate" style="color: var(--primary);"></i> Personal Profile</h3>
            </div>
            <div class="card-body">
                <div style="display: flex; flex-direction: column; align-items: center; text-align: center; margin-bottom: 1.5rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border);">
                    <img src="<?php echo (!empty($student['profile_photo']) && file_exists(__DIR__ . '/../' . $student['profile_photo'])) ? '/buruujbus/' . htmlspecialchars($student['profile_photo']) : '/buruujbus/assets/images/default-avatar.svg'; ?>" alt="Profile photo" class="profile-photo-preview">
                    <h4 style="font-weight: 700; font-size: 1.25rem;"><?php echo htmlspecialchars($student['full_name']); ?></h4>
                    <span style="font-size: 0.85rem; color: var(--text-muted); font-weight: 600; background-color: var(--primary-light); padding: 0.2rem 0.6rem; border-radius: 50px; margin-top: 0.25rem;"><?php echo htmlspecialchars($student['student_id']); ?></span>
                </div>
                <table class="table" style="font-size: 0.85rem;">
                    <tr>
                        <td style="font-weight: 600; width: 40%; border: none;">Class:</td>
                        <td style="border: none;"><?php echo htmlspecialchars($student['class']); ?></td>
                    </tr>
                    <tr>
                        <td style="font-weight: 600;">Email:</td>
                        <td><?php echo htmlspecialchars($student['email']); ?></td>
                    </tr>
                    <tr>
                        <td style="font-weight: 600;">Phone:</td>
                        <td><?php echo htmlspecialchars($student['phone']); ?></td>
                    </tr>
                    <?php if (!empty($student['alt_phone'])): ?>
                        <tr>
                            <td style="font-weight: 600;">Alt Phone:</td>
                            <td><?php echo htmlspecialchars($student['alt_phone']); ?></td>
                        </tr>
                    <?php endif; ?>
                    <tr>
                        <td style="font-weight: 600;">Pickup Location:</td>
                        <td><?php echo htmlspecialchars($student['home_location']); ?></td>
                    </tr>
                </table>
            </div>
        </div>

        <!-- Assigned Bus & Driver Card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-bus-alt" style="color: var(--primary);"></i> Bus & Driver Details</h3>
            </div>
            <div class="card-body">
                <?php if ($bus): ?>
                    <div style="margin-bottom: 1.5rem;">
                        <h4 style="font-weight: 700; color: var(--primary); margin-bottom: 0.5rem;"><?php echo htmlspecialchars($bus['bus_name']); ?></h4>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 0.5rem; font-size: 0.85rem;">
                            <div><strong>Plate:</strong> <?php echo htmlspecialchars($bus['plate_number']); ?></div>
                            <div><strong>Color:</strong> <?php echo htmlspecialchars($bus['color']); ?></div>
                            <div><strong>Capacity:</strong> <?php echo htmlspecialchars($bus['capacity']); ?> seats</div>
                            <div><strong>Status:</strong> <span class="status-badge active">Active</span></div>
                        </div>
                    </div>
                    
                    <?php if ($driver): ?>
                        <div style="border-top: 1px solid var(--border); padding-top: 1rem; display: flex; gap: 1rem; align-items: center;">
                            <img src="<?php echo (!empty($driver['driver_photo']) && file_exists(__DIR__ . '/../' . $driver['driver_photo'])) ? '/buruujbus/' . htmlspecialchars($driver['driver_photo']) : '/buruujbus/assets/images/default-avatar.svg'; ?>" alt="Driver photo" style="width: 50px; height: 50px; border-radius: 50%; object-fit: cover; border: 2px solid var(--border);">
                            <div style="display: flex; flex-direction: column;">
                                <span style="font-size: 0.75rem; color: var(--text-muted); font-weight: 600;">ASSIGNED DRIVER</span>
                                <strong style="font-size: 0.95rem;"><?php echo htmlspecialchars($driver['full_name']); ?></strong>
                                <span style="font-size: 0.8rem; color: var(--text-muted);"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($driver['phone']); ?></span>
                            </div>
                        </div>
                    <?php else: ?>
                        <div style="border-top: 1px solid var(--border); padding-top: 1rem; color: var(--text-muted); font-size: 0.85rem;">
                            <i class="fas fa-exclamation-triangle"></i> No driver assigned to this bus yet.
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p style="color: var(--text-muted); font-size: 0.85rem;">
                        <i class="fas fa-exclamation-triangle" style="color: var(--warning);"></i> 
                        You have not been assigned to a school bus route yet. Please contact the manager.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Right column: Live Route Map -->
    <div style="flex: 2; min-width: 320px; display: flex; flex-direction: column;">
        <div class="card" style="height: 100%; display: flex; flex-direction: column;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-map-marked-alt" style="color: var(--primary);"></i> Live Route Tracker</h3>
                <span class="status-badge active" id="map-status"><i class="fas fa-sync fa-spin"></i> Polling live coordinates</span>
            </div>
            <div class="card-body" style="padding: 0; flex-grow: 1; display: flex; flex-direction: column; min-height: 500px;">
                <?php if ($bus && $student['pickup_lat'] && $student['pickup_lng']): ?>
                    <div class="map-wrapper" style="flex-grow: 1; border-radius: 0; border: none; height: 100%;">
                        <div id="student-map" class="map-container"></div>
                    </div>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; min-height: 450px; text-align: center; color: var(--text-muted); padding: 2rem;">
                        <i class="fas fa-map-location" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <p>Live tracking map is unavailable. Ensure you are assigned to a bus and that your home pickup coordinates are configured by the administrator.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($bus && $student['pickup_lat'] && $student['pickup_lng']): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Initialize the Leaflet tracking map
            initStudentMap(
                'student-map', 
                '<?php echo $student['pickup_lat']; ?>', 
                '<?php echo $student['pickup_lng']; ?>', 
                '<?php echo $student['dropoff_lat'] ?? ''; ?>', 
                '<?php echo $student['dropoff_lng'] ?? ''; ?>', 
                '<?php echo $bus['id']; ?>'
            );
        });
    </script>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
