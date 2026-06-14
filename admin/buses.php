<?php
// Bus Management CRUD for Super Admin

require_once __DIR__ . '/../includes/auth.php';

// Enforce Super Admin Role (1)
check_role([1]);

$error = '';
$success = '';

$action = $_GET['action'] ?? 'list';
$editId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);
$searchId = filter_var($_GET['search_id'] ?? 0, FILTER_VALIDATE_INT);
$searchTerm = $_GET['search'] ?? '';

// Generate CSRF token
$csrf_token = generate_csrf_token();

// Handle Form Submissions (Add / Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $busName = sanitize($_POST['bus_name'] ?? '');
        $plateNumber = sanitize($_POST['plate_number'] ?? '');
        $color = sanitize($_POST['color'] ?? '');
        $capacity = filter_var($_POST['capacity'] ?? 0, FILTER_VALIDATE_INT);
        $mfgYear = filter_var($_POST['manufacturing_year'] ?? 0, FILTER_VALIDATE_INT);
        $status = $_POST['status'] ?? 'Active';

        if (empty($busName) || empty($plateNumber) || empty($color) || !$capacity || !$mfgYear) {
            $error = 'Please fill in all required fields.';
        } else {
            try {
                // Check unique plate number
                $stmtCheck = $pdo->prepare("SELECT id FROM buses WHERE plate_number = ? AND id != ?");
                $stmtCheck->execute([$plateNumber, $editId]);
                if ($stmtCheck->fetch()) {
                    throw new Exception("Plate number is already registered.");
                }

                if ($_POST['submit_type'] === 'add') {
                    $stmt = $pdo->prepare("INSERT INTO buses (bus_name, plate_number, color, capacity, manufacturing_year, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$busName, $plateNumber, $color, $capacity, $mfgYear, $status]);
                    $newBusId = $pdo->lastInsertId();

                    // Create tracking record placeholder
                    $stmtLoc = $pdo->prepare("INSERT IGNORE INTO locations (bus_id, latitude, longitude) VALUES (?, 40.98500000, 29.04500000)");
                    $stmtLoc->execute([$newBusId]);

                    log_activity($pdo, 'Create Bus', "Created bus $busName ($plateNumber).");
                    notify_admins_and_managers($pdo, 'New Bus Added', "Bus $busName ($plateNumber) was added to fleet.");

                    $success = "Bus added successfully.";
                } else {
                    $stmt = $pdo->prepare("UPDATE buses SET bus_name = ?, plate_number = ?, color = ?, capacity = ?, manufacturing_year = ?, status = ? WHERE id = ?");
                    $stmt->execute([$busName, $plateNumber, $color, $capacity, $mfgYear, $status, $editId]);

                    log_activity($pdo, 'Update Bus', "Updated bus ID: $editId details.");
                    $success = "Bus details updated successfully.";
                }

                $action = 'list';
            } catch (Exception $e) {
                $error = 'Error occurred: ' . $e->getMessage();
            }
        }
    }
}

// Handle Delete Request
if ($action === 'delete' && $editId > 0) {
    try {
        $pdo->beginTransaction();

        // Retrieve plate and name
        $stmtDetails = $pdo->prepare("SELECT bus_name, plate_number FROM buses WHERE id = ?");
        $stmtDetails->execute([$editId]);
        $details = $stmtDetails->fetch();

        if ($details) {
            // Delete bus
            $stmtDel = $pdo->prepare("DELETE FROM buses WHERE id = ?");
            $stmtDel->execute([$editId]);

            log_activity($pdo, 'Delete Bus', "Deleted bus {$details['bus_name']} ({$details['plate_number']}).");
            $success = "Bus {$details['bus_name']} removed from system.";
        }

        $pdo->commit();
        $action = 'list';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = 'Database failed to delete bus: ' . $e->getMessage();
    }
}

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $exportParams = [];
    $exportWhere = " WHERE 1=1 ";
    if (!empty($searchTerm)) {
        $exportWhere .= " AND (b.bus_name LIKE ? OR b.plate_number LIKE ?) ";
        $exportParams[] = "%$searchTerm%";
        $exportParams[] = "%$searchTerm%";
    }
    $stmtExport = $pdo->prepare("SELECT b.*, u.full_name as driver_name FROM buses b LEFT JOIN driver_bus_assignments dba ON b.id = dba.bus_id LEFT JOIN users u ON dba.driver_user_id = u.id $exportWhere ORDER BY b.id DESC");
    $stmtExport->execute($exportParams);
    $exportData = $stmtExport->fetchAll();
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="buses_export_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Bus ID', 'Bus Name', 'Plate Number', 'Color', 'Capacity', 'Mfg Year', 'Driver', 'Status', 'Created']);
    foreach ($exportData as $row) {
        fputcsv($out, ['BUS-' . str_pad($row['id'],4,'0',STR_PAD_LEFT), $row['bus_name'], $row['plate_number'], $row['color'], $row['capacity'], $row['manufacturing_year'], $row['driver_name'] ?? 'Unassigned', $row['status'], $row['created_at']]);
    }
    fclose($out); exit;
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Buses Fleet Directory</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Manage vehicles, fleet capacity, status, and route settings.</p>
    </div>
    <div class="page-actions">
        <?php if ($action === 'list'): ?>
            <a href="?action=list&search=<?php echo urlencode($searchTerm); ?>&export=csv" class="btn btn-light"><i class="fas fa-file-csv"></i> Export CSV</a>
            <a href="?action=add" class="btn btn-primary" id="add-bus-toggle"><i class="fas fa-plus"></i> Add Bus</a>
        <?php else: ?>
            <a href="?action=list" class="btn btn-light"><i class="fas fa-arrow-left"></i> Back to List</a>
        <?php endif; ?>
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

<?php if ($action === 'list'): ?>
    <!-- LIST VIEW MODE -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">All Fleet Vehicles</h3>
            
            <form action="buses.php" method="GET" style="display: flex; gap: 0.5rem;" id="local-bus-filter">
                <input type="text" name="search" id="buses-search" data-live-search="buses-table" class="form-control" placeholder="Type to search instantly..." value="<?php echo htmlspecialchars($searchTerm); ?>" style="width: 240px; padding: 0.4rem 0.8rem; font-size: 0.85rem;" autocomplete="off">
                <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-search"></i> Go</button>
            </form>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table" id="buses-table">
                    <thead>
                        <tr>
                            <th>Bus ID</th>
                            <th>Bus Name</th>
                            <th>Plate Number</th>
                            <th>Color</th>
                            <th>Capacity</th>
                            <th>Mfg Year</th>
                            <th>Driver Assigned</th>
                            <th>Students Count</th>
                            <th>Status</th>
                            <th style="width: 150px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Pagination
                        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
                        if ($page < 1) $page = 1;
                        $limit = 10;
                        $offset = ($page - 1) * $limit;
                        $totalPages = 1;

                        try {
                            $whereQuery = " WHERE 1=1 ";
                            $params = [];

                            if ($searchId > 0) {
                                $whereQuery .= " AND b.id = ? ";
                                $params[] = $searchId;
                            } elseif (!empty($searchTerm)) {
                                $whereQuery .= " AND (b.bus_name LIKE ? OR b.plate_number LIKE ?) ";
                                $likeTerm = "%$searchTerm%";
                                $params = [$likeTerm, $likeTerm];
                            }

                            // Total count
                            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM buses b" . $whereQuery);
                            $stmtCount->execute($params);
                            $totalRows = $stmtCount->fetchColumn();
                            $totalPages = ceil($totalRows / $limit);

                            // Fetch records
                            $sqlBuses = "
                                SELECT b.*, u.full_name as driver_name,
                                (SELECT COUNT(*) FROM student_bus_assignments sba WHERE sba.bus_id = b.id) as student_count
                                FROM buses b
                                LEFT JOIN driver_bus_assignments dba ON b.id = dba.bus_id
                                LEFT JOIN users u ON dba.driver_user_id = u.id
                                $whereQuery
                                ORDER BY b.id DESC 
                                LIMIT $limit OFFSET $offset
                            ";
                            $stmtList = $pdo->prepare($sqlBuses);
                            $stmtList->execute($params);
                            $list = $stmtList->fetchAll();

                            if (empty($list)):
                        ?>
                                <tr>
                                    <td colspan="10" style="text-align: center; color: var(--text-muted); padding: 2rem;">No buses found in fleet.</td>
                                </tr>
                            <?php 
                            else: 
                                foreach ($list as $row):
                            ?>
                                    <tr>
                                        <td><span class="status-badge active" style="font-family: monospace; font-size: 0.8rem; background-color: var(--primary-light); color: var(--primary);">BUS-<?php echo str_pad($row['id'], 4, '0', STR_PAD_LEFT); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($row['bus_name']); ?></strong></td>
                                        <td><span style="font-family: monospace; font-size: 0.85rem; font-weight: 700; border: 1px solid var(--border); padding: 0.2rem 0.4rem; border-radius: var(--radius-sm);"><?php echo htmlspecialchars($row['plate_number']); ?></span></td>
                                        <td><?php echo htmlspecialchars($row['color']); ?></td>
                                        <td><?php echo htmlspecialchars($row['capacity']); ?> seats</td>
                                        <td><?php echo htmlspecialchars($row['manufacturing_year']); ?></td>
                                        <td><?php echo htmlspecialchars($row['driver_name'] ?? 'None Assigned'); ?></td>
                                        <td>
                                            <span style="font-weight: 700; background-color: var(--primary-light); color: var(--primary); padding: 0.2rem 0.5rem; border-radius: 50%; font-size: 0.8rem;">
                                                <?php echo $row['student_count']; ?>
                                            </span>
                                        </td>
                                        <td><span class="status-badge <?php echo strtolower($row['status']); ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                                        <td style="text-align: right;">
                                            <a href="?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-light btn-sm" title="Edit Bus"><i class="fas fa-edit"></i></a>
                                            <a href="?action=delete&id=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this bus permanently? Active student assignments will be removed.');" title="Delete Bus"><i class="fas fa-trash-alt"></i></a>
                                        </td>
                                    </tr>
                            <?php 
                                endforeach;
                            endif;
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="10" style="color:var(--danger);">Error loading directory: ' . $e->getMessage() . '</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <?php if ($totalPages > 1): ?>
                <div class="pagination-container" style="padding: 1rem 1.5rem;">
                    <div class="pagination-info">Showing page <?php echo $page; ?> of <?php echo $totalPages; ?></div>
                    <ul class="pagination-list">
                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                            <li class="pagination-item <?php echo $i === $page ? 'active' : ''; ?>">
                                <a href="?action=list&page=<?php echo $i; ?>&search=<?php echo urlencode($searchTerm); ?>"><?php echo $i; ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </div>
    </div>

<?php else:
    // ADD / EDIT FORM VIEW MODE
    $formData = [
        'bus_name' => '',
        'plate_number' => '',
        'color' => '',
        'capacity' => '',
        'manufacturing_year' => '',
        'status' => 'Active'
    ];

    if ($action === 'edit' && $editId > 0) {
        try {
            $stmt = $pdo->prepare("SELECT * FROM buses WHERE id = ? LIMIT 1");
            $stmt->execute([$editId]);
            $fetched = $stmt->fetch();
            if ($fetched) {
                $formData = array_merge($formData, $fetched);
            }
        } catch (PDOException $e) {
            error_log("Failed to load bus edit details: " . $e->getMessage());
        }
    }
?>
    <!-- ADD OR EDIT Bus FORM -->
    <div class="card" style="max-width: 650px; margin: 0 auto;">
        <div class="card-header">
            <h3 class="card-title"><?php echo ($action === 'add') ? 'Register New Bus' : 'Edit Bus Details'; ?></h3>
        </div>
        <div class="card-body">
            <form action="buses.php?id=<?php echo $editId; ?>" method="POST" autocomplete="off" id="bus-crud-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="submit_type" value="<?php echo $action; ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="bus_name" class="form-label">Bus Name *</label>
                        <input type="text" id="bus_name" name="bus_name" class="form-control" placeholder="Yellow Falcon" required value="<?php echo htmlspecialchars($formData['bus_name']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="plate_number" class="form-label">Plate Number *</label>
                        <input type="text" id="plate_number" name="plate_number" class="form-control" placeholder="34-BB-9999" required value="<?php echo htmlspecialchars($formData['plate_number']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="color" class="form-label">Bus Color *</label>
                        <input type="text" id="color" name="color" class="form-control" placeholder="Yellow" required value="<?php echo htmlspecialchars($formData['color']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="capacity" class="form-label">Seating Capacity *</label>
                        <input type="number" id="capacity" name="capacity" class="form-control" placeholder="30" required value="<?php echo htmlspecialchars($formData['capacity']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="manufacturing_year" class="form-label">Manufacturing Year *</label>
                        <input type="number" id="manufacturing_year" name="manufacturing_year" class="form-control" placeholder="2022" required value="<?php echo htmlspecialchars($formData['manufacturing_year']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="status" class="form-label">Vehicle Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="Active" <?php echo ($formData['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($formData['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-save"></i> Save Bus</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
