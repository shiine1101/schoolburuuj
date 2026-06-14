<?php
// Student Management CRUD for Super Admin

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
        $fullName = sanitize($_POST['full_name'] ?? '');
        $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
        $phone = sanitize($_POST['phone'] ?? '');
        $altPhone = sanitize($_POST['alt_phone'] ?? '');
        $class = sanitize($_POST['class'] ?? '');
        $homeLocation = sanitize($_POST['home_location'] ?? '');
        
        $pickupLat = !empty($_POST['pickup_lat']) ? (float)$_POST['pickup_lat'] : null;
        $pickupLng = !empty($_POST['pickup_lng']) ? (float)$_POST['pickup_lng'] : null;
        $dropoffLat = !empty($_POST['dropoff_lat']) ? (float)$_POST['dropoff_lat'] : null;
        $dropoffLng = !empty($_POST['dropoff_lng']) ? (float)$_POST['dropoff_lng'] : null;
        
        $busId = filter_var($_POST['bus_id'] ?? 0, FILTER_VALIDATE_INT);
        $status = $_POST['status'] ?? 'Active';
        $password = $_POST['password'] ?? '';

        if (empty($fullName) || empty($email) || empty($phone) || empty($class) || empty($homeLocation)) {
            $error = 'Please fill in all required fields.';
        } elseif ($_POST['submit_type'] === 'add' && empty($password)) {
            $error = 'Password is required for new students.';
        } else {
            try {
                $pdo->beginTransaction();

                // Check if email already exists
                $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmtCheck->execute([$email, $editId]);
                if ($stmtCheck->fetch()) {
                    throw new Exception("Email address is already in use by another account.");
                }

                // Handle Profile Photo Upload
                $photoPath = null;
                if (isset($_FILES['profile_photo']) && $_FILES['profile_photo']['error'] === UPLOAD_ERR_OK) {
                    $fileTmpPath = $_FILES['profile_photo']['tmp_name'];
                    $fileName = $_FILES['profile_photo']['name'];
                    $fileExtension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                    
                    $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif'];
                    if (in_array($fileExtension, $allowedExtensions)) {
                        $newFileName = 'student_' . time() . '_' . rand(100, 999) . '.' . $fileExtension;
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
                    // Create main user record
                    $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                    $stmtUser = $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, alt_phone, status) VALUES (?, ?, 4, ?, ?, ?, ?)");
                    $stmtUser->execute([$email, $hashedPass, $fullName, $phone, $altPhone, $status]);
                    $newUserId = $pdo->lastInsertId();

                    // Auto generate unique Student ID
                    $studentIdCode = generate_student_id($pdo);

                    // Insert student specifics
                    $stmtStudent = $pdo->prepare("INSERT INTO students (user_id, student_id, class, home_location, pickup_lat, pickup_lng, dropoff_lat, dropoff_lng, profile_photo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmtStudent->execute([$newUserId, $studentIdCode, $class, $homeLocation, $pickupLat, $pickupLng, $dropoffLat, $dropoffLng, $photoPath]);

                    // Assign to bus if selected
                    if ($busId > 0) {
                        $stmtAssign = $pdo->prepare("INSERT INTO student_bus_assignments (student_user_id, bus_id) VALUES (?, ?)");
                        $stmtAssign->execute([$newUserId, $busId]);
                    }

                    // Insert default payment record for current month
                    $currentMonth = date('Y-m');
                    $stmtPay = $pdo->prepare("INSERT INTO payments (student_user_id, payment_month, amount, status) VALUES (?, ?, 0.00, 'Unpaid') ON DUPLICATE KEY UPDATE student_user_id = student_user_id");
                    $stmtPay->execute([$newUserId, $currentMonth]);

                    log_activity($pdo, 'Create Student', "Created student $fullName ($studentIdCode).");
                    notify_admins_and_managers($pdo, 'New Student Added', "Student $fullName ($studentIdCode) was registered successfully.");

                    $success = "Student profile created successfully with ID: $studentIdCode.";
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
                        // Delete old photo if exists
                        $stmtOld = $pdo->prepare("SELECT profile_photo FROM students WHERE user_id = ?");
                        $stmtOld->execute([$editId]);
                        $oldPhoto = $stmtOld->fetchColumn();
                        if ($oldPhoto && file_exists(__DIR__ . '/../' . $oldPhoto)) {
                            unlink(__DIR__ . '/../' . $oldPhoto);
                        }

                        $stmtStudent = $pdo->prepare("UPDATE students SET class = ?, home_location = ?, pickup_lat = ?, pickup_lng = ?, dropoff_lat = ?, dropoff_lng = ?, profile_photo = ? WHERE user_id = ?");
                        $stmtStudent->execute([$class, $homeLocation, $pickupLat, $pickupLng, $dropoffLat, $dropoffLng, $photoPath, $editId]);
                    } else {
                        $stmtStudent = $pdo->prepare("UPDATE students SET class = ?, home_location = ?, pickup_lat = ?, pickup_lng = ?, dropoff_lat = ?, dropoff_lng = ? WHERE user_id = ?");
                        $stmtStudent->execute([$class, $homeLocation, $pickupLat, $pickupLng, $dropoffLat, $dropoffLng, $editId]);
                    }

                    // Update assignment
                    $pdo->prepare("DELETE FROM student_bus_assignments WHERE student_user_id = ?")->execute([$editId]);
                    if ($busId > 0) {
                        $stmtAssign = $pdo->prepare("INSERT INTO student_bus_assignments (student_user_id, bus_id) VALUES (?, ?)");
                        $stmtAssign->execute([$editId, $busId]);
                    }

                    log_activity($pdo, 'Update Student', "Updated student ID: $editId details.");
                    $success = "Student profile updated successfully.";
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

        // Retrieve student code and name
        $stmtDetails = $pdo->prepare("SELECT u.full_name, s.student_id, s.profile_photo FROM users u JOIN students s ON u.id = s.user_id WHERE u.id = ?");
        $stmtDetails->execute([$editId]);
        $details = $stmtDetails->fetch();

        if ($details) {
            // Delete photo files
            if ($details['profile_photo'] && file_exists(__DIR__ . '/../' . $details['profile_photo'])) {
                unlink(__DIR__ . '/../' . $details['profile_photo']);
            }

            // Delete user cascades
            $stmtDel = $pdo->prepare("DELETE FROM users WHERE id = ?");
            $stmtDel->execute([$editId]);

            log_activity($pdo, 'Delete Student', "Deleted student {$details['full_name']} ({$details['student_id']}).");
            $success = "Student {$details['full_name']} removed from system.";
        }

        $pdo->commit();
        $action = 'list';
    } catch (PDOException $e) {
        $pdo->rollBack();
        $error = 'Database failed to delete student: ' . $e->getMessage();
    }
}

// Fetch all active buses for dropdown selectors
$busesList = [];
try {
    $busesList = $pdo->query("SELECT id, bus_name, plate_number FROM buses WHERE status = 'Active'")->fetchAll();
} catch (PDOException $e) {
    error_log("Failed to load active buses dropdown: " . $e->getMessage());
}

// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $ep = []; $ew = " WHERE u.role_id=4 ";
    if (!empty($searchTerm)) {
        $ew .= " AND (u.full_name LIKE ? OR s.student_id LIKE ? OR s.class LIKE ?) ";
        $ep = ["%$searchTerm%", "%$searchTerm%", "%$searchTerm%"];
    }
    $se = $pdo->prepare("SELECT u.full_name, u.email, u.phone, u.alt_phone, u.status, s.student_id, s.class, s.home_location, b.bus_name FROM users u JOIN students s ON u.id=s.user_id LEFT JOIN student_bus_assignments sba ON u.id=sba.student_user_id LEFT JOIN buses b ON sba.bus_id=b.id $ew ORDER BY s.student_id DESC");
    $se->execute($ep);
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="students_export_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student ID','Full Name','Email','Phone','Alt Phone','Class','Home Location','Assigned Bus','Status']);
    foreach ($se->fetchAll() as $row) {
        fputcsv($out, [$row['student_id'], $row['full_name'], $row['email'], $row['phone'], $row['alt_phone'] ?? '', $row['class'], $row['home_location'], $row['bus_name'] ?? 'Unassigned', $row['status']]);
    }
    fclose($out); exit;
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Students Directory</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Manage registrations, assigned transport routes, and coordinates.</p>
    </div>
    <div class="page-actions">
        <?php if ($action === 'list'): ?>
            <a href="?action=list&search=<?php echo urlencode($searchTerm); ?>&export=csv" class="btn btn-light"><i class="fas fa-file-csv"></i> Export CSV</a>
            <a href="import_students.php" class="btn btn-light"><i class="fas fa-file-import"></i> Import Excel</a>
            <a href="?action=add" class="btn btn-primary" id="add-student-toggle"><i class="fas fa-plus"></i> Add Student</a>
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
            <h3 class="card-title">All Registered Students</h3>
            
            <!-- Quick Local Filter Search -->
            <form action="students.php" method="GET" style="display: flex; gap: 0.5rem;" id="local-filter-form">
                <input type="text" name="search" id="students-search" data-live-search="students-table" class="form-control" placeholder="Type to search instantly..." value="<?php echo htmlspecialchars($searchTerm); ?>" style="width: 240px; padding: 0.4rem 0.8rem; font-size: 0.85rem;" autocomplete="off">
                <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-search"></i> Go</button>
            </form>
        </div>
        <div class="card-body" style="padding: 0;">
            <div class="table-responsive">
                <table class="table" id="students-table">
                    <thead>
                        <tr>
                            <th style="width: 70px;">Photo</th>
                            <th>Student ID</th>
                            <th>Full Name</th>
                            <th>Class</th>
                            <th>Phone</th>
                            <th>Home Location</th>
                            <th>Assigned Bus</th>
                            <th>Status</th>
                            <th style="width: 150px; text-align: right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        // Pagination logic
                        $page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
                        if ($page < 1) $page = 1;
                        $limit = 10;
                        $offset = ($page - 1) * $limit;

                        try {
                            $whereQuery = " WHERE u.role_id = 4 ";
                            $params = [];

                            if ($searchId > 0) {
                                $whereQuery .= " AND u.id = ? ";
                                $params[] = $searchId;
                            } elseif (!empty($searchTerm)) {
                                $whereQuery .= " AND (u.full_name LIKE ? OR u.phone LIKE ? OR s.student_id LIKE ? OR s.class LIKE ?) ";
                                $likeTerm = "%$searchTerm%";
                                $params = [$likeTerm, $likeTerm, $likeTerm, $likeTerm];
                            }

                            // Total count for pagination
                            $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN students s ON u.id = s.user_id" . $whereQuery);
                            $stmtCount->execute($params);
                            $totalRows = $stmtCount->fetchColumn();
                            $totalPages = ceil($totalRows / $limit);

                            // Fetch records
                            $sqlStudents = "
                                SELECT u.id, u.full_name, u.email, u.phone, u.status, s.student_id, s.class, s.home_location, s.profile_photo, b.bus_name 
                                FROM users u 
                                JOIN students s ON u.id = s.user_id 
                                LEFT JOIN student_bus_assignments sba ON u.id = sba.student_user_id
                                LEFT JOIN buses b ON sba.bus_id = b.id
                                $whereQuery
                                ORDER BY s.student_id DESC 
                                LIMIT $limit OFFSET $offset
                            ";
                            $stmtList = $pdo->prepare($sqlStudents);
                            $stmtList->execute($params);
                            $list = $stmtList->fetchAll();

                            if (empty($list)):
                        ?>
                                <tr>
                                    <td colspan="9" style="text-align: center; color: var(--text-muted); padding: 2rem;">No students found in directory.</td>
                                </tr>
                            <?php 
                            else: 
                                foreach ($list as $row):
                                    $photo = (!empty($row['profile_photo']) && file_exists(__DIR__ . '/../' . $row['profile_photo'])) ? '/buruujbus/' . htmlspecialchars($row['profile_photo']) : '/buruujbus/assets/images/default-avatar.svg';
                            ?>
                                    <tr>
                                        <td>
                                            <img src="<?php echo $photo; ?>" alt="Avatar" style="width: 38px; height: 38px; border-radius: 50%; object-fit: cover; border: 1px solid var(--border);">
                                        </td>
                                        <td><span class="status-badge active" style="font-family: monospace; font-size: 0.8rem; background-color: var(--primary-light); color: var(--primary);"><?php echo htmlspecialchars($row['student_id']); ?></span></td>
                                        <td><strong><?php echo htmlspecialchars($row['full_name']); ?></strong><br><span style="font-size:0.75rem; color:var(--text-muted);"><?php echo htmlspecialchars($row['email']); ?></span></td>
                                        <td><?php echo htmlspecialchars($row['class']); ?></td>
                                        <td><?php echo htmlspecialchars($row['phone']); ?></td>
                                        <td style="max-width: 180px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;" title="<?php echo htmlspecialchars($row['home_location']); ?>"><?php echo htmlspecialchars($row['home_location']); ?></td>
                                        <td><?php echo htmlspecialchars($row['bus_name'] ?? 'Unassigned'); ?></td>
                                        <td><span class="status-badge <?php echo strtolower($row['status']); ?>"><?php echo htmlspecialchars($row['status']); ?></span></td>
                                        <td style="text-align: right;">
                                            <a href="?action=edit&id=<?php echo $row['id']; ?>" class="btn btn-light btn-sm" title="Edit Profile"><i class="fas fa-edit"></i></a>
                                            <a href="?action=delete&id=<?php echo $row['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this student profile permanently? This cannot be undone.');" title="Delete Profile"><i class="fas fa-trash-alt"></i></a>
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
            
            <!-- Pagination Footer -->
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
        'class' => '',
        'home_location' => '',
        'pickup_lat' => '',
        'pickup_lng' => '',
        'dropoff_lat' => '',
        'dropoff_lng' => '',
        'bus_id' => 0,
        'status' => 'Active'
    ];

    if ($action === 'edit' && $editId > 0) {
        try {
            $stmt = $pdo->prepare("
                SELECT u.full_name, u.email, u.phone, u.alt_phone, u.status, s.class, s.home_location, s.pickup_lat, s.pickup_lng, s.dropoff_lat, s.dropoff_lng, sba.bus_id 
                FROM users u 
                JOIN students s ON u.id = s.user_id 
                LEFT JOIN student_bus_assignments sba ON u.id = sba.student_user_id 
                WHERE u.id = ? LIMIT 1
            ");
            $stmt->execute([$editId]);
            $fetched = $stmt->fetch();
            if ($fetched) {
                $formData = array_merge($formData, $fetched);
            }
        } catch (PDOException $e) {
            error_log("Failed to load student edit data: " . $e->getMessage());
        }
    }
?>
    <!-- ADD OR EDIT Student FORM -->
    <div class="card" style="max-width: 800px; margin: 0 auto;">
        <div class="card-header">
            <h3 class="card-title"><?php echo ($action === 'add') ? 'Register New Student' : 'Edit Student Profile'; ?></h3>
        </div>
        <div class="card-body">
            <form action="students.php?id=<?php echo $editId; ?>" method="POST" enctype="multipart/form-data" autocomplete="off" id="student-crud-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="submit_type" value="<?php echo $action; ?>">

                <div class="form-row">
                    <div class="form-group">
                        <label for="full_name" class="form-label">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" placeholder="Alex Student" required value="<?php echo htmlspecialchars($formData['full_name']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="email" class="form-label">Email Address (Username) *</label>
                        <input type="email" id="email" name="email" class="form-control" placeholder="student@example.com" required value="<?php echo htmlspecialchars($formData['email']); ?>">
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
                        <label for="class" class="form-label">Class / Grade *</label>
                        <input type="text" id="class" name="class" class="form-control" placeholder="Grade 10-A" required value="<?php echo htmlspecialchars($formData['class']); ?>">
                    </div>
                    <div class="form-group">
                        <label for="bus_id" class="form-label">Assigned Bus Route</label>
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

                <div class="form-group">
                    <label for="home_location" class="form-label">Home Address Location *</label>
                    <input type="text" id="home_location" name="home_location" class="form-control" placeholder="Street, City, Postal Code" required value="<?php echo htmlspecialchars($formData['home_location']); ?>">
                </div>

                <!-- GPS Coordinates Setup (Crucial for live tracking routing) -->
                <fieldset style="border: 1px solid var(--border); padding: 1rem; border-radius: var(--radius-md); margin-bottom: 1.25rem;">
                    <legend style="padding: 0 0.5rem; font-weight: 700; font-size: 0.85rem; color: var(--primary);">Live Route Map Coordinates</legend>
                    <div style="font-size: 0.8rem; color: var(--text-muted); margin-bottom: 0.8rem;">
                        Coordinate pairs will place specific markers on map overlays. (e.g. Center Kadikoy coordinates: 40.991, 29.027)
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="pickup_lat" class="form-label">Pickup Latitude</label>
                            <input type="number" step="any" id="pickup_lat" name="pickup_lat" class="form-control" placeholder="e.g. 40.991000" value="<?php echo htmlspecialchars($formData['pickup_lat'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="pickup_lng" class="form-label">Pickup Longitude</label>
                            <input type="number" step="any" id="pickup_lng" name="pickup_lng" class="form-control" placeholder="e.g. 29.027000" value="<?php echo htmlspecialchars($formData['pickup_lng'] ?? ''); ?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="dropoff_lat" class="form-label">School Location Latitude</label>
                            <input type="number" step="any" id="dropoff_lat" name="dropoff_lat" class="form-control" placeholder="e.g. 40.978000" value="<?php echo htmlspecialchars($formData['dropoff_lat'] ?? ''); ?>">
                        </div>
                        <div class="form-group">
                            <label for="dropoff_lng" class="form-label">School Location Longitude</label>
                            <input type="number" step="any" id="dropoff_lng" name="dropoff_lng" class="form-control" placeholder="e.g. 29.073000" value="<?php echo htmlspecialchars($formData['dropoff_lng'] ?? ''); ?>">
                        </div>
                    </div>
                </fieldset>

                <div class="form-row">
                    <div class="form-group">
                        <label for="password" class="form-label">Password <?php echo ($action === 'add') ? '*' : '(Leave blank to keep current)'; ?></label>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" <?php echo ($action === 'add') ? 'required' : ''; ?>>
                    </div>
                    <div class="form-group">
                        <label for="status" class="form-label">System Account Status</label>
                        <select id="status" name="status" class="form-control">
                            <option value="Active" <?php echo ($formData['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($formData['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="profile_photo" class="form-label">Profile Image File</label>
                    <input type="file" id="profile_photo" name="profile_photo" class="form-control" accept="image/*">
                </div>

                <button type="submit" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-save"></i> Save Student</button>
            </form>
        </div>
    </div>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
