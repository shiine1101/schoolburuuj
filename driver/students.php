<?php
// Assigned Students list for Driver
require_once __DIR__ . '/../includes/auth.php';

// Enforce Driver Role (3)
check_role([3]);

$userId = $_SESSION['user_id'];
$bus = null;
$students = [];
$error = '';

try {
    // 1. Fetch assigned bus
    $stmtBus = $pdo->prepare("SELECT b.* FROM driver_bus_assignments dba JOIN buses b ON dba.bus_id = b.id WHERE dba.driver_user_id = ? LIMIT 1");
    $stmtBus->execute([$userId]);
    $bus = $stmtBus->fetch();

    if ($bus) {
        // 2. Fetch assigned students list
        $stmtStudents = $pdo->prepare("
            SELECT u.full_name, u.phone, u.alt_phone, s.student_id, s.class, s.home_location
            FROM student_bus_assignments sba
            JOIN users u ON sba.student_user_id = u.id
            JOIN students s ON u.id = s.user_id
            WHERE sba.bus_id = ? AND u.status = 'Active'
            ORDER BY s.class ASC, u.full_name ASC
        ");
        $stmtStudents->execute([$bus['id']]);
        $students = $stmtStudents->fetchAll();
    }
} catch (PDOException $e) {
    $error = "Failed to load student manifest: " . $e->getMessage();
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Assigned Students Manifest</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">List of student passengers scheduled for pickup and drop-off on your route.</p>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
    </div>
<?php endif; ?>

<?php if (!$bus): ?>
    <div class="card" style="max-width: 600px; margin: 0 auto; padding: 2.5rem; text-align: center;">
        <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: var(--danger); margin-bottom: 1.5rem;"></i>
        <h3 style="margin-bottom: 0.5rem;">No Bus Assigned</h3>
        <p style="color: var(--text-muted); line-height: 1.6;">You must be assigned to a bus route to view student lists. Please contact the administrator.</p>
    </div>
<?php else: ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <i class="fas fa-users" style="color: var(--primary); margin-right: 0.5rem;"></i> 
                Student Passenger List (<?php echo count($students); ?>)
            </h3>
            <span class="status-badge active" style="font-family: monospace; font-size: 0.85rem; background-color: var(--primary-light); color: var(--primary);">
                Bus: <?php echo htmlspecialchars($bus['bus_name']); ?> (<?php echo htmlspecialchars($bus['plate_number']); ?>)
            </span>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Class / Grade</th>
                            <th>Primary Phone</th>
                            <th>Alternative Phone</th>
                            <th>Home Address</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($students)): ?>
                            <tr>
                                <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 3rem;">
                                    <i class="fas fa-user-slash" style="font-size: 2rem; display: block; margin-bottom: 1rem; color: var(--border-hover);"></i>
                                    No students are currently assigned to your bus route.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($students as $row): ?>
                                <tr>
                                    <td>
                                        <span class="status-badge" style="font-family: monospace; font-size: 0.8rem; background-color: var(--primary-light); color: var(--primary);">
                                            <?php echo htmlspecialchars($row['student_id']); ?>
                                        </span>
                                    </td>
                                    <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($row['class']); ?></td>
                                    <td>
                                        <a href="tel:<?php echo htmlspecialchars($row['phone']); ?>" style="color: var(--primary); text-decoration: none; font-weight: 500;">
                                            <i class="fas fa-phone-alt" style="font-size: 0.8rem; margin-right: 0.25rem;"></i>
                                            <?php echo htmlspecialchars($row['phone']); ?>
                                        </a>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['alt_phone'])): ?>
                                            <a href="tel:<?php echo htmlspecialchars($row['alt_phone']); ?>" style="color: var(--text-main); text-decoration: none;">
                                                <i class="fas fa-phone" style="font-size: 0.8rem; margin-right: 0.25rem; color: var(--text-muted);"></i>
                                                <?php echo htmlspecialchars($row['alt_phone']); ?>
                                            </a>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted);">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['home_location']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
