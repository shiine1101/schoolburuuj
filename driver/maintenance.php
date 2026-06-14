<?php
// Breakdowns & Maintenance reporting for Driver
require_once __DIR__ . '/../includes/auth.php';

// Enforce Driver Role (3)
check_role([3]);

$userId = $_SESSION['user_id'];
$bus = null;
$reports = [];
$error = '';
$success = '';

// Generate CSRF token
$csrf_token = generate_csrf_token();

try {
    // 1. Fetch assigned bus
    $stmtBus = $pdo->prepare("SELECT b.* FROM driver_bus_assignments dba JOIN buses b ON dba.bus_id = b.id WHERE dba.driver_user_id = ? LIMIT 1");
    $stmtBus->execute([$userId]);
    $bus = $stmtBus->fetch();

    if ($bus) {
        $busId = $bus['id'];

        // 2. Handle Form Submission
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $post_token = $_POST['csrf_token'] ?? '';
            if (!validate_csrf_token($post_token)) {
                $error = 'Security check failed. Please refresh and try again.';
            } else {
                $issueType = sanitize($_POST['issue_type'] ?? 'Maintenance');
                $severity = sanitize($_POST['severity'] ?? 'Medium');
                $description = sanitize($_POST['description'] ?? '');

                if (empty($description)) {
                    $error = 'Please provide a description of the issue.';
                } else {
                    $stmtInsert = $pdo->prepare("
                        INSERT INTO maintenance_reports (bus_id, driver_user_id, issue_type, description, severity, status) 
                        VALUES (?, ?, ?, ?, ?, 'Pending')
                    ");
                    $stmtInsert->execute([$busId, $userId, $issueType, $description, $severity]);

                    // Add Notification to Admins and Managers
                    notify_admins_and_managers(
                        $pdo, 
                        'New Vehicle Issue Reported', 
                        "Driver " . $_SESSION['full_name'] . " reported a " . $severity . " severity " . $issueType . " issue on bus " . $bus['bus_name'] . "."
                    );

                    // Log activity
                    log_activity($pdo, 'Report Maintenance', "Reported $issueType ($severity) for bus {$bus['bus_name']}.");

                    $success = 'Issue reported successfully. The management team has been notified.';
                }
            }
        }

        // 3. Fetch past logs
        $stmtLogs = $pdo->prepare("
            SELECT mr.*, u.full_name as driver_name 
            FROM maintenance_reports mr 
            JOIN users u ON mr.driver_user_id = u.id 
            WHERE mr.bus_id = ? AND mr.driver_user_id = ?
            ORDER BY mr.reported_at DESC
        ");
        $stmtLogs->execute([$busId, $userId]);
        $reports = $stmtLogs->fetchAll();
    }
} catch (PDOException $e) {
    $error = "Failed to process maintenance records: " . $e->getMessage();
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Breakdowns & Maintenance</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Report breakdowns, regular maintenance issues, or log vehicle problems.</p>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger">
        <i class="fas fa-exclamation-circle"></i>
        <span><?php echo htmlspecialchars($error); ?></span>
    </div>
<?php endif; ?>

<?php if (!empty($success)): ?>
    <div class="alert alert-success">
        <i class="fas fa-check-circle"></i>
        <span><?php echo htmlspecialchars($success); ?></span>
    </div>
<?php endif; ?>

<?php if (!$bus): ?>
    <div class="card" style="max-width: 600px; margin: 0 auto; padding: 2.5rem; text-align: center;">
        <i class="fas fa-exclamation-triangle" style="font-size: 3rem; color: var(--danger); margin-bottom: 1.5rem;"></i>
        <h3 style="margin-bottom: 0.5rem;">No Bus Assigned</h3>
        <p style="color: var(--text-muted); line-height: 1.6;">You must be assigned to a bus route to report maintenance. Please contact the administrator.</p>
    </div>
<?php else: ?>
    <div class="form-row">
        <!-- Left: Report New Issue Form -->
        <div style="flex: 1; min-width: 300px;">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-tools" style="color: var(--primary); margin-right: 0.5rem;"></i> Report Vehicle Issue</h3>
                </div>
                <div class="card-body">
                    <form action="maintenance.php" method="POST" autocomplete="off">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                        <div class="form-group">
                            <label for="issue_type" class="form-label">Issue Type *</label>
                            <select id="issue_type" name="issue_type" class="form-control" required>
                                <option value="Breakdown">Breakdown (Vehicle Stopped)</option>
                                <option value="Maintenance">Regular Maintenance (Oil, Tires, brakes, etc.)</option>
                                <option value="Accident">Accident / Collision</option>
                                <option value="Other">Other Issues</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="severity" class="form-label">Severity Level *</label>
                            <select id="severity" name="severity" class="form-control" required>
                                <option value="Low">Low (Non-urgent, can drive)</option>
                                <option value="Medium" selected>Medium (Standard attention needed)</option>
                                <option value="High">High (Needs urgent repair)</option>
                                <option value="Critical">Critical (Dangerous to operate / Towed)</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label for="description" class="form-label">Describe the Problem *</label>
                            <textarea id="description" name="description" class="form-control" rows="5" placeholder="Please describe what is wrong with the bus, details of the breakdown, or regular service requirements..." required></textarea>
                        </div>

                        <button type="submit" class="btn btn-primary" style="width: 100%;"><i class="fas fa-paper-plane"></i> Submit Report</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right: Past Logs -->
        <div style="flex: 1.8; min-width: 320px;">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><i class="fas fa-history" style="color: var(--primary); margin-right: 0.5rem;"></i> My Maintenance Reports</h3>
                </div>
                <div class="card-body" style="padding: 0;">
                    <div class="table-responsive">
                        <table class="table" style="font-size: 0.85rem;">
                            <thead>
                                <tr>
                                    <th>Reported</th>
                                    <th>Type</th>
                                    <th>Severity</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                    <th>Resolution</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($reports)): ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem;">
                                            No maintenance reports filed yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($reports as $row): ?>
                                        <tr>
                                            <td style="white-space: nowrap;"><?php echo date('M d, Y H:i', strtotime($row['reported_at'])); ?></td>
                                            <td><strong><?php echo htmlspecialchars($row['issue_type']); ?></strong></td>
                                            <td>
                                                <span class="status-badge <?php 
                                                    if ($row['severity'] === 'Low') echo 'active';
                                                    elseif ($row['severity'] === 'Medium') echo 'warning';
                                                    else echo 'inactive';
                                                ?>">
                                                    <?php echo htmlspecialchars($row['severity']); ?>
                                                </span>
                                            </td>
                                            <td style="max-width: 150px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;" title="<?php echo htmlspecialchars($row['description']); ?>">
                                                <?php echo htmlspecialchars($row['description']); ?>
                                            </td>
                                            <td>
                                                <span class="status-badge <?php 
                                                    if ($row['status'] === 'Resolved') echo 'active';
                                                    elseif ($row['status'] === 'Pending') echo 'inactive';
                                                    else echo 'warning';
                                                ?>">
                                                    <?php echo htmlspecialchars($row['status']); ?>
                                                </span>
                                            </td>
                                            <td style="max-width: 150px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;" title="<?php echo htmlspecialchars($row['resolution_details'] ?? 'No resolution details yet.'); ?>">
                                                <?php echo htmlspecialchars($row['resolution_details'] ?? 'Pending Resolution'); ?>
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
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
