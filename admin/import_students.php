<?php
// Student Import via CSV / Excel (exported as CSV) for Admin & Manager
require_once __DIR__ . '/../includes/auth.php';
check_role([1, 2]);

$error = '';
$success = '';
$importResults = [];
$csrf_token = generate_csrf_token();

// Fetch all buses for mapping
$busesList = [];
try {
    $busesList = $pdo->query("SELECT id, bus_name, plate_number FROM buses WHERE status='Active'")->fetchAll();
} catch (PDOException $e) {}

// Handle CSV Upload
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed.';
    } elseif (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
        $error = 'Please select a valid CSV or Excel file to upload.';
    } else {
        $fileTmp  = $_FILES['csv_file']['tmp_name'];
        $fileName = $_FILES['csv_file']['name'];
        $fileExt  = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));

        if (!in_array($fileExt, ['csv', 'txt'])) {
            $error = 'Only CSV (.csv) files are supported. Please save your Excel file as CSV and re-upload.';
        } else {
            $handle = fopen($fileTmp, 'r');
            if ($handle === false) {
                $error = 'Could not read file.';
            } else {
                // Read header row
                $header = fgetcsv($handle, 0, ',');
                if (!$header) {
                    $error = 'File appears to be empty or invalid.';
                } else {
                    // Normalize headers
                    $header = array_map('strtolower', array_map('trim', $header));
                    
                    // Required columns
                    $requiredCols = ['full_name', 'email', 'password', 'phone', 'class', 'home_location'];
                    $missingCols = array_diff($requiredCols, $header);
                    if (!empty($missingCols)) {
                        $error = 'Missing required columns: ' . implode(', ', $missingCols) . '. Please check the template.';
                    } else {
                        $imported = 0;
                        $skipped  = 0;
                        $row_num  = 1;

                        try {
                            while (($row = fgetcsv($handle, 0, ',')) !== false) {
                                $row_num++;
                                if (count($row) < count($requiredCols)) {
                                    $importResults[] = ['row' => $row_num, 'status' => 'skipped', 'msg' => 'Insufficient columns.'];
                                    $skipped++;
                                    continue;
                                }

                                $data = array_combine($header, array_pad($row, count($header), ''));
                                
                                $fullName     = trim($data['full_name'] ?? '');
                                $email        = strtolower(trim($data['email'] ?? ''));
                                $password     = trim($data['password'] ?? '');
                                $phone        = trim($data['phone'] ?? '');
                                $altPhone     = trim($data['alt_phone'] ?? '');
                                $class        = trim($data['class'] ?? '');
                                $homeLocation = trim($data['home_location'] ?? '');
                                $busId        = 0;
                                
                                // Match bus by name or ID
                                if (!empty($data['bus_name'] ?? '')) {
                                    foreach ($busesList as $b) {
                                        if (stripos($b['bus_name'], $data['bus_name']) !== false || $b['plate_number'] === $data['bus_name']) {
                                            $busId = $b['id'];
                                            break;
                                        }
                                    }
                                }
                                if (!empty($data['bus_id'] ?? '')) {
                                    $busId = (int)$data['bus_id'];
                                }

                                if (empty($fullName) || empty($email) || empty($phone) || empty($class) || empty($homeLocation)) {
                                    $importResults[] = ['row' => $row_num, 'status' => 'skipped', 'msg' => "Row $row_num: Missing required fields (name=$fullName email=$email)."];
                                    $skipped++;
                                    continue;
                                }

                                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                                    $importResults[] = ['row' => $row_num, 'status' => 'skipped', 'msg' => "Row $row_num: Invalid email format '$email'."];
                                    $skipped++;
                                    continue;
                                }

                                // Check if email already exists
                                $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                                $stmtCheck->execute([$email]);
                                if ($stmtCheck->fetch()) {
                                    $importResults[] = ['row' => $row_num, 'status' => 'skipped', 'msg' => "Row $row_num: Email '$email' already registered."];
                                    $skipped++;
                                    continue;
                                }

                                // Use default password if not provided
                                if (empty($password)) $password = 'student123';

                                try {
                                    $pdo->beginTransaction();

                                    // Create user
                                    $hashedPass = password_hash($password, PASSWORD_DEFAULT);
                                    $stmtUser = $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, alt_phone, status) VALUES (?, ?, 4, ?, ?, ?, 'Active')");
                                    $stmtUser->execute([$email, $hashedPass, $fullName, $phone, $altPhone ?: null]);
                                    $newUserId = $pdo->lastInsertId();

                                    // Generate student ID
                                    $stmtMax = $pdo->query("SELECT MAX(CAST(SUBSTRING(student_id, 5) AS UNSIGNED)) as maxId FROM students");
                                    $maxId = $stmtMax->fetchColumn();
                                    $studentIdCode = 'STU-' . str_pad(($maxId ?? 10000) + 1, 5, '0', STR_PAD_LEFT);

                                    // Create student profile
                                    $stmtStudent = $pdo->prepare("INSERT INTO students (user_id, student_id, class, home_location) VALUES (?, ?, ?, ?)");
                                    $stmtStudent->execute([$newUserId, $studentIdCode, $class, $homeLocation]);

                                    // Assign bus
                                    if ($busId > 0) {
                                        $stmtAssign = $pdo->prepare("INSERT IGNORE INTO student_bus_assignments (student_user_id, bus_id) VALUES (?, ?)");
                                        $stmtAssign->execute([$newUserId, $busId]);
                                    }

                                    // Create current month payment record
                                    $pdo->prepare("INSERT IGNORE INTO payments (student_user_id, payment_month, amount, status) VALUES (?, ?, 0.00, 'Unpaid')")->execute([$newUserId, date('Y-m')]);

                                    $pdo->commit();
                                    $importResults[] = ['row' => $row_num, 'status' => 'ok', 'msg' => "Row $row_num: Imported '$fullName' as $studentIdCode."];
                                    $imported++;
                                } catch (Exception $e) {
                                    $pdo->rollBack();
                                    $importResults[] = ['row' => $row_num, 'status' => 'error', 'msg' => "Row $row_num: DB error - " . $e->getMessage()];
                                    $skipped++;
                                }
                            }
                        } catch (Exception $e) {
                            $error = 'Parse error: ' . $e->getMessage();
                        }

                        fclose($handle);

                        if ($imported > 0) {
                            log_activity($pdo, 'Bulk Student Import', "Imported $imported students from CSV file '$fileName'.");
                            $success = "Import complete: $imported students imported, $skipped skipped/errored.";
                        } elseif (empty($error)) {
                            $error = "No students were imported. $skipped rows were skipped. Please check the results below.";
                        }
                    }
                }
            }
        }
    }
}

$backUrl = ($_SESSION['role_id'] === 2) ? '/buruujbus/manager/students.php' : 'students.php';

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Import Students from CSV</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Bulk-register students by uploading a CSV (comma-separated) file. Works with files exported from Excel.</p>
    </div>
    <div class="page-actions">
        <a href="<?php echo htmlspecialchars($backUrl); ?>" class="btn btn-light"><i class="fas fa-arrow-left"></i> Back to Students</a>
    </div>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo htmlspecialchars($success); ?></span></div><?php endif; ?>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
    <!-- Upload Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-file-upload" style="color:var(--primary);"></i> Upload CSV File</h3>
        </div>
        <div class="card-body">
            <form action="import_students.php" method="POST" enctype="multipart/form-data" id="import-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                <div class="form-group">
                    <label class="form-label">Select CSV File *</label>
                    <div id="drop-zone" style="border: 2px dashed var(--border); border-radius: var(--radius); padding: 2rem; text-align: center; cursor: pointer; transition: all 0.2s; background: var(--bg-sidebar);" onclick="document.getElementById('csv_file').click()" ondragover="handleDragOver(event)" ondrop="handleDrop(event)">
                        <i class="fas fa-cloud-upload-alt" style="font-size: 2.5rem; color: var(--primary); margin-bottom: 0.75rem; display: block;"></i>
                        <p id="drop-text" style="font-weight: 600; margin: 0; color: var(--text-muted);">Drag & drop your CSV file here, or click to browse</p>
                        <small id="file-name-display" style="color: var(--primary); font-weight: 600;"></small>
                    </div>
                    <input type="file" id="csv_file" name="csv_file" accept=".csv,.txt" required style="display:none;" onchange="updateFileName(this)">
                </div>

                <button type="submit" class="btn btn-primary" style="width:100%; margin-top:0.5rem;">
                    <i class="fas fa-cloud-upload-alt"></i> Import Students
                </button>
            </form>
        </div>
    </div>

    <!-- Template & Instructions -->
    <div>
        <div class="card" style="margin-bottom: 1rem;">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-info-circle" style="color:var(--primary);"></i> Required CSV Format</h3>
                <a href="import_students.php?download_template=1" class="btn btn-light btn-sm"><i class="fas fa-download"></i> Download Template</a>
            </div>
            <div class="card-body" style="padding: 1rem 1.5rem;">
                <p style="font-size:0.85rem; color:var(--text-muted); margin-bottom:0.75rem;">Your CSV file must have a header row with these column names:</p>
                <div class="table-responsive">
                    <table class="table" style="font-size:0.82rem;">
                        <thead><tr><th>Column</th><th>Required</th><th>Example</th></tr></thead>
                        <tbody>
                            <tr><td><code>full_name</code></td><td><span class="status-badge inactive">Required</span></td><td>Ahmed Ali Mohamed</td></tr>
                            <tr><td><code>email</code></td><td><span class="status-badge inactive">Required</span></td><td>ahmed@example.com</td></tr>
                            <tr><td><code>phone</code></td><td><span class="status-badge inactive">Required</span></td><td>0615000000</td></tr>
                            <tr><td><code>class</code></td><td><span class="status-badge inactive">Required</span></td><td>Grade 10-A</td></tr>
                            <tr><td><code>home_location</code></td><td><span class="status-badge inactive">Required</span></td><td>Hodan, Mogadishu</td></tr>
                            <tr><td><code>password</code></td><td><span class="status-badge warning">Optional</span></td><td>mysecret (default: student123)</td></tr>
                            <tr><td><code>alt_phone</code></td><td><span class="status-badge warning">Optional</span></td><td>0617000000</td></tr>
                            <tr><td><code>bus_name</code></td><td><span class="status-badge warning">Optional</span></td><td>Yellow Falcon</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="alert alert-success" style="margin-top:0.75rem; font-size:0.82rem;">
                    <i class="fas fa-lightbulb"></i>
                    <span>In Excel: File → Save As → CSV (Comma delimited) (.csv). Each student = one row. First row must be the headers above.</span>
                </div>
            </div>
        </div>

        <!-- Available Buses Reference -->
        <?php if (!empty($busesList)): ?>
        <div class="card">
            <div class="card-header"><h3 class="card-title" style="font-size:0.85rem;"><i class="fas fa-bus" style="color:var(--primary);"></i> Available Buses (for bus_name column)</h3></div>
            <div class="card-body" style="padding:0;">
                <table class="table" style="font-size:0.82rem;">
                    <thead><tr><th>Bus ID</th><th>Bus Name</th><th>Plate</th></tr></thead>
                    <tbody>
                        <?php foreach ($busesList as $b): ?>
                            <tr>
                                <td><code><?php echo $b['id']; ?></code></td>
                                <td><?php echo htmlspecialchars($b['bus_name']); ?></td>
                                <td style="font-family:monospace;"><?php echo htmlspecialchars($b['plate_number']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
// Download Template CSV
if (isset($_GET['download_template'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="student_import_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['full_name','email','phone','class','home_location','password','alt_phone','bus_name']);
    fputcsv($out, ['Ahmed Ali Mohamed','ahmed@example.com','0615000000','Grade 10-A','Hodan, Mogadishu','student123','0617000000','Yellow Falcon']);
    fputcsv($out, ['Fatuma Hassan Omar','fatuma@example.com','0618000000','Grade 11-B','Medina, Mogadishu','student123','','']);
    fclose($out); exit;
}
?>

<!-- Import Results -->
<?php if (!empty($importResults)): ?>
    <div class="card" style="margin-top: 1.5rem;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-list-check" style="color:var(--primary);"></i> Import Results</h3>
        </div>
        <div class="card-body" style="padding: 0; max-height: 400px; overflow-y: auto;">
            <table class="table" style="font-size: 0.84rem;">
                <thead><tr><th>Row</th><th>Status</th><th>Message</th></tr></thead>
                <tbody>
                    <?php foreach ($importResults as $r): 
                        $cls = $r['status']==='ok' ? 'active' : ($r['status']==='skipped' ? 'warning' : 'inactive');
                    ?>
                        <tr>
                            <td style="font-family:monospace;">#<?php echo $r['row']; ?></td>
                            <td><span class="status-badge <?php echo $cls; ?>"><?php echo ucfirst($r['status']); ?></span></td>
                            <td style="font-size:0.78rem;"><?php echo htmlspecialchars($r['msg']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<script>
function updateFileName(input) {
    const display = document.getElementById('file-name-display');
    const zone = document.getElementById('drop-zone');
    if (input.files.length > 0) {
        display.textContent = '✓ ' + input.files[0].name;
        zone.style.borderColor = 'var(--primary)';
        zone.style.background = 'var(--primary-light)';
    }
}
function handleDragOver(e) {
    e.preventDefault();
    e.currentTarget.style.borderColor = 'var(--primary)';
    e.currentTarget.style.background = 'var(--primary-light)';
}
function handleDrop(e) {
    e.preventDefault();
    const files = e.dataTransfer.files;
    if (files.length > 0) {
        const fileInput = document.getElementById('csv_file');
        const dt = new DataTransfer();
        dt.items.add(files[0]);
        fileInput.files = dt.files;
        updateFileName(fileInput);
    }
}
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
