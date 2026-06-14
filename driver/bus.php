<?php
// My Bus Details for Driver
require_once __DIR__ . '/../includes/auth.php';

// Enforce Driver Role (3)
check_role([3]);

$userId = $_SESSION['user_id'];
$bus = null;
$error = '';

try {
    // Fetch assigned bus
    $stmtBus = $pdo->prepare("
        SELECT b.* 
        FROM driver_bus_assignments dba 
        JOIN buses b ON dba.bus_id = b.id 
        WHERE dba.driver_user_id = ? 
        LIMIT 1
    ");
    $stmtBus->execute([$userId]);
    $bus = $stmtBus->fetch();
} catch (PDOException $e) {
    $error = "Failed to load bus details: " . $e->getMessage();
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">My Bus Details</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">View structural and fleet details of your assigned vehicle.</p>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
    </div>
<?php endif; ?>

<?php if ($bus): ?>
    <div class="card" style="max-width: 600px; margin: 0 auto;">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-bus" style="color: var(--primary); margin-right: 0.5rem;"></i> 
                <?php echo htmlspecialchars($bus['bus_name']); ?> Configuration
            </h3>
            <span class="status-badge <?php echo strtolower($bus['status']); ?>"><?php echo htmlspecialchars($bus['status']); ?></span>
        </div>
        <div class="card-body" style="padding: 2rem;">
            <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 2rem;">
                <div>
                    <span style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 0.25rem;">VEHICLE NAME</span>
                    <strong style="font-size: 1.1rem; color: var(--text-main);"><?php echo htmlspecialchars($bus['bus_name']); ?></strong>
                </div>
                <div>
                    <span style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 0.25rem;">PLATE NUMBER</span>
                    <strong style="font-size: 1.1rem; color: var(--text-main); font-family: monospace;"><?php echo htmlspecialchars($bus['plate_number']); ?></strong>
                </div>
                <div>
                    <span style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 0.25rem;">BODY COLOR</span>
                    <div style="display: flex; align-items: center; gap: 0.5rem; margin-top: 0.25rem;">
                        <span style="width: 14px; height: 14px; border-radius: 50%; display: inline-block; background-color: <?php echo htmlspecialchars($bus['color']); ?>; border: 1px solid var(--border);"></span>
                        <strong style="font-size: 1.1rem; color: var(--text-main);"><?php echo htmlspecialchars($bus['color']); ?></strong>
                    </div>
                </div>
                <div>
                    <span style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 0.25rem;">PASSENGER CAPACITY</span>
                    <strong style="font-size: 1.1rem; color: var(--text-main);"><?php echo htmlspecialchars($bus['capacity']); ?> Persons</strong>
                </div>
                <div>
                    <span style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 0.25rem;">MANUFACTURING YEAR</span>
                    <strong style="font-size: 1.1rem; color: var(--text-main);"><?php echo htmlspecialchars($bus['manufacturing_year']); ?></strong>
                </div>
                <div>
                    <span style="color: var(--text-muted); font-size: 0.85rem; font-weight: 500; display: block; margin-bottom: 0.25rem;">FLEET STATUS</span>
                    <strong style="font-size: 1.1rem; color: var(--text-main);"><?php echo htmlspecialchars($bus['status'] === 'Active' ? 'In Service' : 'Out of Service'); ?></strong>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="card" style="max-width: 600px; margin: 0 auto; padding: 2.5rem; text-align: center;">
        <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: var(--danger); margin-bottom: 1.5rem;"></i>
        <h3 style="margin-bottom: 0.5rem;">No Bus Assigned</h3>
        <p style="color: var(--text-muted); line-height: 1.6;">You are currently not assigned to any bus in the system. Please reach out to your administrator to map a vehicle to your account.</p>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
