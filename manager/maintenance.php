<?php
// Maintenance and Breakdowns management for Managers
require_once __DIR__ . '/../includes/auth.php';

// Enforce Manager Role (2)
check_role([2]);

$error = '';
$success = '';

// Generate CSRF token
$csrf_token = generate_csrf_token();

// Handle Status Update Post
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed. Please refresh and try again.';
    } else {
        $reportId = filter_var($_POST['report_id'] ?? 0, FILTER_VALIDATE_INT);
        $status = sanitize($_POST['status'] ?? 'Pending');
        $resolution = sanitize($_POST['resolution'] ?? '');

        if ($reportId <= 0) {
            $error = 'Invalid report selection.';
        } else {
            try {
                $resolvedAt = ($status === 'Resolved') ? date('Y-m-d H:i:s') : null;
                $stmtUpdate = $pdo->prepare("
                    UPDATE maintenance_reports 
                    SET status = ?, resolution_details = ?, resolved_at = ? 
                    WHERE id = ?
                ");
                $stmtUpdate->execute([$status, $resolution, $resolvedAt, $reportId]);

                // Fetch details to add user-specific notification and log activity
                $stmtDetails = $pdo->prepare("
                    SELECT mr.*, b.bus_name, u.full_name as driver_name 
                    FROM maintenance_reports mr 
                    JOIN buses b ON mr.bus_id = b.id 
                    JOIN users u ON mr.driver_user_id = u.id 
                    WHERE mr.id = ? LIMIT 1
                ");
                $stmtDetails->execute([$reportId]);
                $details = $stmtDetails->fetch();

                if ($details) {
                    // Notify the driver
                    add_notification(
                        $pdo, 
                        $details['driver_user_id'], 
                        'Maintenance Ticket Updated', 
                        "Your reported issue regarding bus " . $details['bus_name'] . " has been updated to " . $status . " by Manager."
                    );
                    log_activity($pdo, 'Update Maintenance Status (Manager)', "Updated ticket ID $reportId status to $status for bus " . $details['bus_name'] . ".");
                }

                $success = 'Maintenance ticket updated successfully.';
            } catch (PDOException $e) {
                $error = 'Failed to update maintenance ticket: ' . $e->getMessage();
            }
        }
    }
}

// Fetch all maintenance records
$reports = [];
try {
    $reports = $pdo->query("
        SELECT mr.*, b.bus_name, b.plate_number, u.full_name as driver_name 
        FROM maintenance_reports mr 
        JOIN buses b ON mr.bus_id = b.id 
        JOIN users u ON mr.driver_user_id = u.id 
        ORDER BY mr.status ASC, mr.reported_at DESC
    ")->fetchAll();
} catch (PDOException $e) {
    $error = 'Failed to load maintenance records: ' . $e->getMessage();
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Fleet Maintenance Logs</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Review, process, and resolve mechanical issues and breakdowns reported by drivers.</p>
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

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-clipboard-list" style="color: var(--primary); margin-right: 0.5rem;"></i> Reported Issues Directory</h3>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Reported Date</th>
                        <th>Bus details</th>
                        <th>Reported By</th>
                        <th>Issue Type</th>
                        <th>Severity</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Resolution Notes</th>
                        <th style="width: 120px; text-align: right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reports)): ?>
                        <tr>
                            <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 3rem;">
                                <i class="fas fa-check-circle" style="font-size: 2.5rem; display: block; margin-bottom: 1rem; color: var(--success);"></i>
                                All vehicles operating normally. No maintenance issues reported.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($reports as $row): ?>
                            <tr>
                                <td style="white-space: nowrap;"><?php echo date('Y-m-d H:i', strtotime($row['reported_at'])); ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($row['bus_name']); ?></strong><br>
                                    <span style="font-size: 0.75rem; color: var(--text-muted); font-family: monospace;"><?php echo htmlspecialchars($row['plate_number']); ?></span>
                                </td>
                                <td><?php echo htmlspecialchars($row['driver_name']); ?></td>
                                <td><span class="status-badge" style="background-color: var(--primary-light); color: var(--primary);"><?php echo htmlspecialchars($row['issue_type']); ?></span></td>
                                <td>
                                    <span class="status-badge <?php 
                                        if ($row['severity'] === 'Low') echo 'active';
                                        elseif ($row['severity'] === 'Medium') echo 'warning';
                                        else echo 'inactive';
                                    ?>">
                                        <?php echo htmlspecialchars($row['severity']); ?>
                                    </span>
                                </td>
                                <td style="max-width: 200px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;" title="<?php echo htmlspecialchars($row['description']); ?>">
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
                                <td style="max-width: 200px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;" title="<?php echo htmlspecialchars($row['resolution_details'] ?? 'No notes yet'); ?>">
                                    <span style="color: var(--text-muted);"><?php echo htmlspecialchars($row['resolution_details'] ?? 'Pending action'); ?></span>
                                </td>
                                <td style="text-align: right;">
                                    <button class="btn btn-light btn-sm" onclick="openResolutionModal(<?php echo htmlspecialchars(json_encode($row)); ?>)" title="Update Status"><i class="fas fa-edit"></i> Update</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Simple Resolution Modal -->
<div id="resolution-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); z-index: 999; align-items: center; justify-content: center; backdrop-filter: blur(4px);">
    <div class="card" style="width: 100%; max-width: 500px; margin: 1rem;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-tools" style="color: var(--primary);"></i> Update Ticket Status</h3>
            <button onclick="closeResolutionModal()" style="background: none; border: none; font-size: 1.25rem; color: var(--text-muted); cursor: pointer;"><i class="fas fa-times"></i></button>
        </div>
        <div class="card-body">
            <form action="maintenance.php" method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" id="modal-report-id" name="report_id" value="">

                <div class="form-group">
                    <label class="form-label">Vehicle Info</label>
                    <input type="text" id="modal-bus-name" class="form-control" readonly style="background-color: var(--primary-light);">
                </div>

                <div class="form-group">
                    <label for="modal-status" class="form-label">Update Status *</label>
                    <select id="modal-status" name="status" class="form-control" required>
                        <option value="Pending">Pending (Awaiting review)</option>
                        <option value="In Progress">In Progress (Under Repair)</option>
                        <option value="Resolved">Resolved (Fixed & back in service)</option>
                        <option value="Cancelled">Cancelled (Rejected)</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="modal-resolution" class="form-label">Resolution / Action Taken Details *</label>
                    <textarea id="modal-resolution" name="resolution" class="form-control" rows="4" required placeholder="Describe repairs, scheduled appointments, or what actions were taken..."></textarea>
                </div>

                <div style="display: flex; gap: 0.75rem; margin-top: 1.5rem; justify-content: flex-end;">
                    <button type="button" class="btn btn-light" onclick="closeResolutionModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openResolutionModal(data) {
    document.getElementById('modal-report-id').value = data.id;
    document.getElementById('modal-bus-name').value = data.bus_name + ' (' + data.plate_number + ')';
    document.getElementById('modal-status').value = data.status;
    document.getElementById('modal-resolution').value = data.resolution_details || '';
    
    const modal = document.getElementById('resolution-modal');
    modal.style.display = 'flex';
}

// Close modal function
function closeResolutionModal() {
    document.getElementById('resolution-modal').style.display = 'none';
}
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
