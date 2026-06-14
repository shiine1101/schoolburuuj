<?php
// Driver Management CRUD for Super Admin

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

// Handle Form submissions (Add / Edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $fullName = sanitize($_POST['full_name'] ?? '');
        $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
        $phone = sanitize($_POST['phone'] ?? '');
        $altPhone = sanitize($_POST['alt_phone'] ?? '');
        $licenseNumber = sanitize($_POST['license_number'] ?? '');
        $nationalId = sanitize($_POST['national_id'] ?? '');
        $addressLocation = sanitize($_POST['address_location'] ?? '');
        
        $busId = filter_var($_POST['bus_id'] ?? 0, FILTER_VALIDATE_INT);
        $status = $_POST['status'] ?? 'Active';
        $password = $_POST['password'] ?? '';

        if (empty($fullName) || empty($email) || empty($phone) || empty($licenseNumber) || empty($nationalId) || empty($addressLocation)) {
            $error = 'Please fill in all required fields.';
        } elseif ($_POST['submit_type'] === 'add' && empty($password)) {
            $error = 'Password is required for new drivers.';
        } else {
            try {
                $pdo->beginTransaction();

                // Validate unique fields
                $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmtCheck->execute([$email, $editId]);
                if ($stmtCheck->fetch()) {
                    throw new Exception("Email address is already in use by another account.");
                }

                $stmtCheckLicense = $pdo->prepare("SELECT user_id FROM drivers WHERE license_number = ? AND user_id != ?");
                $stmtCheckLicense->execute([$licenseNumber, $editId]);
                if ($stmtCheckLicense->fetch()) {
                    throw new Exception("License number is already registered.");
                }

                $stmtCheckNid = $pdo->prepare("SELECT user_id FROM drivers WHERE national_id = ? AND user_id != ?");
                $stmtCheckNid->execute([$nationalId, $editId]);
                if ($stmtCheckNid->fetch()) {
                    throw new Exception("National ID is already registered.");
                }

                // Check if the bus already has an active driver assigned
                if ($busId > 0) {
                    $stmtCheckBusDriver = $pdo->prepare("SELECT driver_user_id FROM driver_bus_assignments WHERE bus_id = ? AND driver_user_id != ?");
                    $stmtCheckBusDriver->execute([$busId, $editId]);
                    $existingBusDriver = $stmtCheckBusDriver->fetchColumn();
                    if ($existingBusDriver) {
                        // Retrieve current driver name
                        $stmtDriverName = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
                        $stmtDriverName->execute([$existingBusDriver]);
                        $exName = $stmtDriverName->fetchColumn();
                        throw new Exception("Bus is already assigned to Driver '$exName'. Unassign that driver first.");
                    }
                }

                // Handle Photo Upload
                $photoPath = null;
                if (isset($_FILES['driver_photo']) && $_FILES['driver_photo']['error'] === UPLOAD_ERR_OK) {
                    $fileTmpPath = $_FILES['driver_photo']['tmp_name'];
                    $fileName = $_FILES['driver_photo']['name'];
                    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                    
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
                    if (in_array($fileExtension, $allowedExtensions)) {
                        $newFileName = 'driver_' . time() . '_' . rand(100, 999) . '.' . $fileExtension;
                        $uploadFileDir = __DIR__ . '/../uploads/';
                        
                        if (!is_dir($uploadFileDir)) {
                            mkdir($uploadFileDir, 0755, true);
                        }
                        
                        $dest_path = $uploadFileDir . $newFileName;
                        if (move_uploaded_file($fileTmpPath, $dest_path)) {
                            $photoPath = 'uploads/' . $newFileName;
                        }
                    } else {
                        throw new Exception("Invalid file extension. Only JPG, JPEG, PNG, and GIF allowed.");
                    }
                }

                if ($_POST['submit_type'] === 'add') {
                    // Create user record (Driver role = 3)
                    $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                    $stmtUser = $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, alt_phone, status) VALUES (?, ?, 3, ?, ?, ?, ?)");
                    $stmtUser->execute([$email, $hashedPass, $fullName, $phone, $altPhone, $status]);
                    $newUserId = $pdo->lastInsertId();

                    // Generate Driver ID
                    $driverIdCode = generate_driver_id($pdo);

                    // Insert driver details
                    $stmtDriver = $pdo->prepare("INSERT INTO drivers (user_id, driver_id, license_number, national_id, address_location, driver_photo) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmtDriver->execute([$newUserId, $driverIdCode, $licenseNumber, $nationalId, $addressLocation, $photoPath]);

                    // Assign to bus if selected
                    if ($busId > 0) {
                        $stmtAssign = $pdo->prepare("INSERT INTO driver_bus_assignments (driver_user_id, bus_id) VALUES (?, ?)");
                        $stmtAssign->execute([$newUserId, $busId]);
                    }

                    log_activity($pdo, 'Create Driver', "Created driver $fullName ($driverIdCode).");
                    notify_admins_and_managers($pdo, 'New Driver Added', "Driver $fullName ($driverIdCode) was registered successfully.");

                    $success = "Driver profile created successfully with ID: $driverIdCode.";
                } else {
                    // Update user credentials
                    if (!empty($password)) {
                        $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                        $stmtUser = $pdo->prepare("UPDATE users SET email = ?, password = ?, full_name = ?, phone = ?, alt_phone = ?, status = ? WHERE id = ?");
                        $stmtUser->execute([$email, $hashedPass, $fullName, $phone, $altPhone, $status, $editId]);
                    } else {
                        $stmtUser = $pdo->prepare("UPDATE users SET email = ?, full_name = ?, phone = ?, alt_phone = ?, status = ? WHERE id = ?");
                        $stmtUser->execute([$email, $fullName, $phone, $altPhone, $status, $editId]);
                    }

                    // Handle photo update mapping
                    if ($photoPath) {
                        // Delete old photo
                        $stmtOld = $pdo->prepare("SELECT driver_photo FROM drivers WHERE user_id = ?");
                        $stmtOld->execute([$editId]);
                        $oldPhoto = $stmtOld->fetchColumn();
                        if ($oldPhoto && file_exists(__DIR__ . '/../' . $oldPhoto)) {
                            unlink(__DIR__ . '/../' . $oldPhoto);
                        }

                        $stmtDriver = $pdo->prepare("UPDATE drivers SET license_number = ?, national_id = ?, address_location = ?, driver_photo = ? WHERE user_id = ?");
                        $stmtDriver->execute([$licenseNumber, $nationalId, $addressLocation, $photoPath, $editId]);
                    } else {
                        $stmtDriver = $pdo->prepare("UPDATE drivers SET license_number = ?, national_id = ?, address_location = ? WHERE user_id = ?");
                        $stmtDriver->execute([$licenseNumber, $nationalId, $addressLocation, $editId]);
                    }

                    // Update assignment
                    $pdo->prepare("DELETE FROM driver_bus_assignments WHERE driver_user_id = ?")->execute([$editId]);
                    if ($busId > 0) {
                        $stmtAssign = $pdo->prepare("INSERT INTO driver_bus_assignments (driver_user_id, bus_id) VALUES (?, ?)");
                        $stmtAssign->execute([$editId, $busId]);
                    }

                    log_activity($pdo, 'Update Driver', "Updated driver ID: $editId details.");
                    $success = "Driver profile updated successfully.";
                }

                $pdo->commit();
                $action = 'list';
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = 'Error occurred: ' . $e->getMessage();
            }
        }
    }
}

// Handle Delete Request
if ($action === 'delete' && $editId > 0) {
    try {
        $pdo->beginTransaction();

        $stmtDetails = $pdo->prepare("SELECT u.full_name, d.driver_id, d.driver_photo FROM users u JOIN drivers d ON u.id = d.user_id WHERE u.id = ?");
        $stmtDetails->execute([$editId]);
        $details = $stmtDetails->fetch();

        if ($details) {
            // Delete photo file
            if ($details['driver_photo'] && file_exists(__DIR__ . '/../' . $details['driver_photo'])) {
                unlink(__DIR__ . '/../' . $details['driver_photo']);
            }

            // Delete user cascades
            $stmtDel = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmtDel->execute([$editId]);

            log_activity($pdo, 'Delete Driver', "Deleted driver {$details['full_name']} ({$details['driver_id']}).");
            $success = "Driver {$details['full_name']} removed from system.";
        }

        $pdo->commit();
        $action = 'list';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = 'Database failed to delete driver: ' . $e->getMessage();
    }
}

// Fetch all active buses for dropdown selection
$busesList = [];
try {
    $busesList = $pdo->query("SELECT id, bus_name, plate_number FROM buses WHERE status = 'Active'")->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to load buses dropdown: " . $e->getMessage());
}

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $ep = [];
    $ew = " WHERE u.role_id=3 ";
    if (!empty($searchTerm)) {
        $ew .= " AND (u.full_name LIKE ? OR d.driver_id LIKE ? OR d.license_number LIKE ?) ";
        $ep = ["%$searchTerm%", "%$searchTerm%", "%$searchTerm%"];
    }
    $se = $pdo->prepare("SELECT u.full_name, u.email, u.phone, u.alt_phone, u.status, d.driver_id, d.license_number, d.national_id, d.address_location, b.bus_name FROM users u JOIN drivers d ON u.id=d.user_id LEFT JOIN driver_bus_assignments dba ON u.id=dba.driver_user_id LEFT JOIN buses b ON dba.bus_id=b.id $ew ORDER BY d.driver_id DESC");
    $se->execute($ep);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="drivers_export_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Driver ID', 'Full Name', 'Email', 'Phone', 'Alt Phone', 'License No.', 'National ID', 'Address', 'Assigned Bus', 'Status']);
    foreach ($se->fetchAll() as $row) {
        fputcsv($out, [$row['driver_id'], $row['full_name'], $row['email'], $row['phone'], $row['alt_phone'] ?? '', $row['license_number'], $row['national_id'], $row['address_location'], $row['bus_name'] ?? 'Unassigned', $row['status']]);
    }
    fclose($out); exit;
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Drivers Directory</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Manage driver system profiles, registration details, and assignments.</p>
    </div>
    <div class="page-actions">
        <?php if ($action === 'list'): ?>
            <a href="?action=list&search=<?php echo urlencode($searchTerm); ?>&export=csv" class="btn btn-light"><i class="fas fa-file-csv"></i> Export CSV</a>
            <a href="?action=add" class="btn btn-primary" id="add-driver-toggle"><i class="fas fa-plus"></i> Add Driver</a>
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
            <h3 class="card-title">All Registered Drivers</h3>
            
            <form action="drivers.php" method="GET" style="display: flex; gap: 0.5rem;" id="local-driver-filter">
                <input type="text" name="search" id="drivers-search" data-live-search="drivers-table" class="form-control" placeholder="Type to search instantly..." value="<?php echo htmlspecialchars($searchTerm); ?>" style="width: 240px; padding: 0.4rem 0.8rem; font-size: 0.85rem;" autocomplete="off">
                <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-search"></i> Go</button>
            </form>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table" id="drivers-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;">Photo</th>
                            <th>Driver ID</th>
                            <th>Full Name</th>
                            <th>License Number</th>
                            <th>National ID</th>
                            <th>Phone</th>
                            <th>Assigned Bus</th>
                            <th>Status</th>
                            <th style="width: 150px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Pagination parameters
                        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
                        if ($page < 1) $page = 1;
                        $limit = 10;
                        $offset = ($page - 1) * $limit;

                        try {
                            $whereQuery = " WHERE u.role_id = 3 ";
                            $params = [];

                            if ($searchId > 0) {
                                $whereQuery .= " AND u.id = ? ";
                                $params[] = $searchId;
                            } elseif (!empty($searchTerm)) {
                                $whereQuery .= " AND (u.full_name LIKE ? OR u.phone LIKE ? OR d.driver_id LIKE ? OR d.license_number LIKE ? OR d.national_id LIKE ?) ";
                                $likeTerm = "%$searchTerm%";
                                $params = [$likeTerm, $likeTerm, $likeTerm, $likeTerm, $likeTerm];
                            }

                            // Total Count for Pagination
                            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN drivers d ON u.id = d.user_id" . $whereQuery);
                            $stmtCount->execute($params);
                            $totalRows = $stmtCount->fetchColumn();
                            $totalPages = ceil($totalRows / $limit);

                            // Fetch records
                            $sqlDrivers = "
                                SELECT u.id, u.full_name, u.email, u.phone, u.status, d.driver_id, d.license_number, d.national_id, d.driver_photo, b.bus_name 
                                FROM users u 
                                JOIN drivers d ON u.id = d.user_id 
                                LEFT JOIN driver_bus_assignments dba ON u.id = dba.driver_user_id
                                LEFT JOIN buses b ON dba.bus_id = b.id
                                $whereQuery
                                ORDER BY d.driver_id DESC 
                                LIMIT $limit OFFSET $offset
                            ";
                            $stmtList = $pdo->prepare($sqlDrivers);
                            $stmtList->execute($params);
                            $list = $stmtList->fetchAll();

                            if (empty($list)):
                        ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">No drivers found in directory.</td>
                                </tr>
                            <?php 
                            else: 
                                foreach ($list as $row):
                                    $photo = (!empty($row['driver_photo']) && file_exists(__DIR__ . '/../' . $row['driver_photo'])) ? '/buruujbus/' . htmlspecialchars($row['driver_photo']) : '/buruujbus/assets/images/default-avatar.svg';
                            ?>
                                    <tr>
                                        <td>
                                            <img src="<?php echo $photo; ?>" alt="Avatar" style="width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 1px solid var(--border);">
                                        </td>
                                        <td><span class="status-badge active" style="font-family: monospace; font-size: 0.8rem; background-color: var(--primary-light); color: var(--primary);"><?php echo htmlspecialchars($row['driver_id']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong><br><span style="font-size:0.75rem; color:var(--text-muted);"><?php echo htmlspecialchars($row['email']); ?></span></td>
                                        <td><?php echo htmlspecialchars($row['license_number']); ?></td>
                                        <td><?php echo htmlspecialchars($row['national_id']); ?></td>
                                        <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                        <td><?php echo htmlspecialchars($row['bus_name'] ?? 'Unassigned'); ?></td>
                                        <td><span class="status-badge <?php echo strtolower($row['status']); ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                                        <td style="text-align: right;">
                                            <a href="?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-light btn-sm" title="Edit Profile"><i class="fas fa-edit"></i></a>
                                            <a href="?action=delete&id=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this driver profile permanently? This cannot be undone.');" title="Delete Profile"><i class="fas fa-trash-alt"></i></a>
                                        </td>
                                    </tr>
                            <?php 
                                endforeach;
                            endif;
                        } catch (PDOException $e) {
                            echo '<tr><td colspan="9" style="color:var(--danger);">Error loading directory: ' . $e->getMessage() . '</td></tr>';
                        }
                        ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination Controls -->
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
        'full_name' => '',
        'email' => '',
        'phone' => '',
        'alt_phone' => '',
        'license_number' => '',
        'national_id' => '',
        'address_location' => '',
        'bus_id' => 0,
        'status' => 'Active'
    ];

    if ($action === 'edit' && $editId > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT u.full_name, u.email, u.phone, u.alt_phone, u.status, d.license_number, d.national_id, d.address_location, dba.bus_id 
                FROM users u 
                JOIN drivers d ON u.id = d.user_id 
                LEFT JOIN driver_bus_assignments dba ON u.id = dba.driver_user_id 
                WHERE u.id = ? LIMIT 1
            ");
            $stmt->execute([$editId]);
            $fetched = $stmt->fetch();
            if ($fetched) {
                $formData = array_merge($formData, $fetched);
            }
        } catch (PDOException $e) {
            error_log("Failed to load driver edit details: " . $e->getMessage());
        }
    }
?>
    <!-- ADD OR EDIT Driver FORM -->
    <div class="card" style="max-width: 800px; margin: 0 auto;">
        <div class="card-header">
            <h3 class="card-title"><?php echo ($action === 'add') ? 'Register New Driver' : 'Edit Driver Profile'; ?></h3>
        </div>
        <div class="card-body">
            <form action="drivers.php?id=<?php echo $editId; ?>" method="POST" enctype="multipart/form-data" autocomplete="off" id="driver-crud-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="submit_type" value="<?php echo $action; ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="full_name" class="form-label">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" placeholder="Michael Driver" required value="<?php echo htmlspecialchars($formData['full_name']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="email" class="form-label">Email Address (Username) *</label>
                        <input type="email" id="email" name="email" class="form-control" placeholder="driver@example.com" required value="<?php echo htmlspecialchars($formData['email']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number *</label>
                        <input type="text" id="phone" name="phone" class="form-control" placeholder="+1..." required value="<?php echo htmlspecialchars($formData['phone']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="alt_phone" class="form-label">Alternative Phone Number</label>
                        <input type="text" id="alt_phone" name="alt_phone" class="form-control" placeholder="+1..." value="<?php echo htmlspecialchars($formData['alt_phone'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="license_number" class="form-label">Driver License Number *</label>
                        <input type="text" id="license_number" name="license_number" class="form-control" placeholder="DL-XXXXX" required value="<?php echo htmlspecialchars($formData['license_number']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="national_id" class="form-label">National ID Card Number *</label>
                        <input type="text" id="national_id" name="national_id" class="form-control" placeholder="NID-XXXXX" required value="<?php echo htmlspecialchars($formData['national_id']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="address_location" class="form-label">Home / Base Address Location *</label>
                        <input type="text" id="address_location" name="address_location" class="form-control" placeholder="City, District" required value="<?php echo htmlspecialchars($formData['address_location']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="bus_id" class="form-label">Assigned School Bus</label>
                        <select id="bus_id" name="bus_id" class="form-control">
                            <option value="0">-- Unassigned --</option>
                            <?php foreach ($busesList as $b): ?>
                                <option value="<?php echo $b['id']; ?>" <?php echo ($formData['bus_id'] == $b['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($b['bus_name'] . ' (' . $b['plate_number'] . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password" class="form-label">Password <?php echo ($action === 'add') ? '*' : '(Leave blank to keep current)'; ?></label>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" <?php echo ($action === 'add') ? 'required' : ''; ?>>
                    </div>
                    <div class="form-group">
                        <label for="status" class="form-label">Account Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="Active" <?php echo ($formData['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($formData['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="driver_photo" class="form-label">Driver Photo File</label>
                    <input type="file" id="driver_photo" name="driver_photo" class="form-control" accept="image/*">
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-save"></i> Save Driver</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
