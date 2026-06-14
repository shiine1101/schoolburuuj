<?php
// Reports Generation Module for Super Admin

require_once __DIR__ . '/../includes/auth.php';

// Enforce Super Admin Role (1)
check_role([1]);

$reportType = $_GET['type'] ?? 'students';
$data = [];
$reportTitle = '';

try {
    switch ($reportType) {
        case 'drivers':
            $reportTitle = 'Driver Registry Performance Report';
            $stmt = $pdo->query("
                SELECT u.full_name, u.email, u.phone, d.driver_id, d.license_number, d.national_id, d.address_location, b.bus_name 
                FROM users u 
                JOIN drivers d ON u.id = d.user_id 
                LEFT JOIN driver_bus_assignments dba ON u.id = dba.driver_user_id
                LEFT JOIN buses b ON dba.bus_id = b.id
                WHERE u.status = 'Active'
                ORDER BY d.driver_id ASC
            ");
            $data = $stmt->fetchAll();
            break;

        case 'buses':
            $reportTitle = 'School Bus Fleet Utilization Report';
            $stmt = $pdo->query("
                SELECT b.*, u.full_name as driver_name,
                (SELECT COUNT(*) FROM student_bus_assignments sba WHERE sba.bus_id = b.id) as student_count
                FROM buses b
                LEFT JOIN driver_bus_assignments dba ON b.id = dba.bus_id
                LEFT JOIN users u ON dba.driver_user_id = u.id
                ORDER BY b.id ASC
            ");
            $data = $stmt->fetchAll();
            break;

        case 'logs':
            $reportTitle = 'System Security & Activity Logs Report';
            // Limit to last 30 days
            $stmt = $pdo->query("
                SELECT l.*, u.full_name, u.email 
                FROM activity_logs l 
                LEFT JOIN users u ON l.user_id = u.id 
                ORDER BY l.created_at DESC LIMIT 100
            ");
            $data = $stmt->fetchAll();
            break;

        case 'students':
        default:
            $reportType = 'students';
            $reportTitle = 'Student Registry & Assigned Routes Report';
            $stmt = $pdo->query("
                SELECT u.full_name, u.email, u.phone, s.student_id, s.class, s.home_location, b.bus_name 
                FROM users u 
                JOIN students s ON u.id = s.user_id 
                LEFT JOIN student_bus_assignments sba ON u.id = sba.student_user_id
                LEFT JOIN buses b ON sba.bus_id = b.id
                WHERE u.status = 'Active'
                ORDER BY s.student_id ASC
            ");
            $data = $stmt->fetchAll();
            break;
    }
} catch (PDOException $e) {
    error_log("Failed to load reports data: " . $e->getMessage());
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Reports Center</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Compile, print, and export data summaries across student listings, active drivers, and vehicles.</p>
    </div>
    <div class="page-actions">
        <!-- Export Controls -->
        <button class="btn btn-secondary" id="export-excel-btn"><i class="fas fa-file-excel"></i> Export Excel (CSV)</button>
        <button class="btn btn-primary" onclick="window.print();"><i class="fas fa-print"></i> Print / Save PDF</button>
    </div>
</div>

<!-- Report Selection Filter Card -->
<div class="card" id="report-filter-card">
    <div class="card-body">
        <form action="reports.php" method="GET" style="display: flex; align-items: flex-end; gap: 1rem; flex-wrap: wrap;">
            <div class="form-group" style="margin-bottom: 0; flex: 1; min-width: 200px;">
                <label for="type" class="form-label">Select Report Type</label>
                <select id="type" name="type" class="form-control">
                    <option value="students" <?php echo $reportType === 'students' ? 'selected' : ''; ?>>Student Route Listings</option>
                    <option value="drivers" <?php echo $reportType === 'drivers' ? 'selected' : ''; ?>>Driver Registry & Licenses</option>
                    <option value="buses" <?php echo $reportType === 'buses' ? 'selected' : ''; ?>>Bus Fleet & Utilization</option>
                    <option value="logs" <?php echo $reportType === 'logs' ? 'selected' : ''; ?>>System Security Activity Logs</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Run Report</button>
        </form>
    </div>
</div>

<!-- Compiled Report Display Card -->
<div class="card" style="margin-top: 1.5rem;">
    <div class="card-header" style="border-bottom: 2px solid var(--primary);">
        <div style="display: flex; flex-direction: column;">
            <h2 style="font-weight: 800; font-size: 1.35rem; color: var(--primary);"><?php echo htmlspecialchars($reportTitle); ?></h2>
            <span style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.25rem;">Compiled on: <?php echo date('Y-m-d H:i:s'); ?> • Total Records: <?php echo count($data); ?></span>
        </div>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="table" id="report-table">
                
                <?php if ($reportType === 'students'): ?>
                    <thead>
                        <tr>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Email Address</th>
                            <th>Phone Number</th>
                            <th>Class / Grade</th>
                            <th>Home Location</th>
                            <th>Assigned Bus</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($data)): ?>
                            <tr><td colspan="7" style="text-align:center;">No student records found.</td></tr>
                        <?php else: foreach ($data as $row): ?>
                            <tr>
                                <td style="font-family: monospace;"><?php echo htmlspecialchars($row['student_id']); ?></td>
                                <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                <td><?php echo htmlspecialchars($row['class']); ?></td>
                                <td><?php echo htmlspecialchars($row['home_location']); ?></td>
                                <td><?php echo htmlspecialchars($row['bus_name'] ?? 'Unassigned'); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>

                <?php elseif ($reportType === 'drivers'): ?>
                    <thead>
                        <tr>
                            <th>Driver ID</th>
                            <th>Full Name</th>
                            <th>Email Address</th>
                            <th>Phone Number</th>
                            <th>License Number</th>
                            <th>National ID</th>
                            <th>Home Address</th>
                            <th>Assigned Bus</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($data)): ?>
                            <tr><td colspan="8" style="text-align:center;">No driver records found.</td></tr>
                        <?php else: foreach ($data as $row): ?>
                            <tr>
                                <td style="font-family: monospace;"><?php echo htmlspecialchars($row['driver_id']); ?></td>
                                <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong></td>
                                <td><?php echo htmlspecialchars($row['email']); ?></td>
                                <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                <td><?php echo htmlspecialchars($row['license_number']); ?></td>
                                <td><?php echo htmlspecialchars($row['national_id']); ?></td>
                                <td><?php echo htmlspecialchars($row['address_location']); ?></td>
                                <td><?php echo htmlspecialchars($row['bus_name'] ?? 'Unassigned'); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>

                <?php elseif ($reportType === 'buses'): ?>
                    <thead>
                        <tr>
                            <th>Bus ID</th>
                            <th>Bus Name</th>
                            <th>Plate Number</th>
                            <th>Color</th>
                            <th>Seating Capacity</th>
                            <th>Manufacturing Year</th>
                            <th>Driver Assigned</th>
                            <th>Students Count</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($data)): ?>
                            <tr><td colspan="9" style="text-align:center;">No bus fleet records found.</td></tr>
                        <?php else: foreach ($data as $row): ?>
                            <tr>
                                <td style="font-family: monospace;">BUS-<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></td>
                                <td><strong><?php echo htmlspecialchars($row['bus_name']); ?></strong></td>
                                <td><span style="font-family: monospace;"><?php echo htmlspecialchars($row['plate_number']); ?></span></td>
                                <td><?php echo htmlspecialchars($row['color']); ?></td>
                                <td><?php echo htmlspecialchars($row['capacity']); ?> seats</td>
                                <td><?php echo htmlspecialchars($row['manufacturing_year']); ?></td>
                                <td><?php echo htmlspecialchars($row['driver_name'] ?? 'Unassigned'); ?></td>
                                <td><?php echo htmlspecialchars($row['student_count']); ?></td>
                                <td><span class="status-badge <?php echo strtolower($row['status']); ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>

                <?php elseif ($reportType === 'logs'): ?>
                    <thead>
                        <tr>
                            <th>Log ID</th>
                            <th>Action</th>
                            <th>Details</th>
                            <th>User Name</th>
                            <th>Email Address</th>
                            <th>IP Address</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($data)): ?>
                            <tr><td colspan="7" style="text-align:center;">No activity log records found.</td></tr>
                        <?php else: foreach ($data as $row): ?>
                            <tr>
                                <td style="font-family: monospace;"><?php echo $row['id']; ?></td>
                                <td><strong><?php echo htmlspecialchars($row['action']); ?></strong></td>
                                <td style="font-size: 0.8rem;"><?php echo htmlspecialchars($row['details'] ?? ''); ?></td>
                                <td><?php echo htmlspecialchars($row['full_name'] ?? 'Guest / System'); ?></td>
                                <td><?php echo htmlspecialchars($row['email'] ?? 'N/A'); ?></td>
                                <td><?php echo htmlspecialchars($row['ip_address'] ?? 'Unknown'); ?></td>
                                <td style="white-space: nowrap; font-size: 0.8rem;"><?php echo htmlspecialchars($row['created_at']); ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                <?php endif; ?>

            </table>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const exportBtn = document.getElementById('export-excel-btn');
        if (exportBtn) {
            exportBtn.addEventListener('click', function() {
                const table = document.getElementById('report-table');
                if (!table) return;

                let csv = [];
                const rows = table.querySelectorAll('tr');
                
                rows.forEach(row => {
                    const cols = row.querySelectorAll('th, td');
                    let rowData = [];
                    cols.forEach(col => {
                        // Strip HTML tags and quotes
                        let text = col.innerText.replace(/"/g, '""');
                        rowData.push('"' + text + '"');
                    });
                    csv.push(rowData.join(','));
                });

                const csvContent = "data:text/csv;charset=utf-8,\uFEFF" + csv.join('\n');
                const encodedUri = encodeURI(csvContent);
                const link = document.createElement("a");
                link.setAttribute("href", encodedUri);
                link.setAttribute("download", "<?php echo strtolower(str_replace(' ', '_', $reportTitle)); ?>_" + new Date().toISOString().slice(0,10) + ".csv");
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            });
        }
    });
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
