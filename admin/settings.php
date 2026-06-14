<?php
// Settings Panel & Staff Management for Super Admin
require_once __DIR__ . '/../includes/auth.php';
check_role([1]);

$error = '';
$success = '';
$userId = $_SESSION['user_id'];
$csrf_token = generate_csrf_token();

$tab = ($_GET['tab'] ?? 'profile') === 'staff' ? 'staff' : 'profile';
$action = $_GET['action'] ?? 'list';
$editStaffId = filter_var($_GET['id'] ?? 0, FILTER_VALIDATE_INT);

// Handle Profile Form Submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_profile'])) {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed. Please try again.';
    } else {
        $fullName = sanitize($_POST['full_name'] ?? '');
        $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
        $phone = sanitize($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        if (empty($fullName) || empty($email) || empty($phone)) {
            $error = 'Please fill in all required fields.';
        } else {
            try {
                $pdo->beginTransaction();

                // Validate unique email
                $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmtCheck->execute([$email, $userId]);
                if ($stmtCheck->fetch()) {
                    throw new Exception("Email address is already in use by another account.");
                }

                if (!empty($password)) {
                    if (strlen($password) < 6) {
                        throw new Exception("New password must be at least 6 characters long.");
                    }
                    if ($password !== $confirm) {
                        throw new Exception("Passwords do not match.");
                    }
                    $hashed = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ?, password = ? WHERE id = ?");
                    $stmt->execute([$fullName, $email, $phone, $hashed, $userId]);
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
                    $stmt->execute([$fullName, $email, $phone, $userId]);
                }

                $_SESSION['email'] = $email;
                $_SESSION['full_name'] = $fullName;

                log_activity($pdo, 'Update Profile Settings', 'Super Admin updated profile credentials.');
                $success = 'Your profile settings have been updated successfully!';
                $pdo->commit();
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = $e->getMessage();
            }
        }
    }
}

// Handle Staff CRUD Forms
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_staff'])) {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed.';
    } else {
        $sName = sanitize($_POST['s_full_name'] ?? '');
        $sEmail = filter_var($_POST['s_email'] ?? '', FILTER_SANITIZE_EMAIL);
        $sPhone = sanitize($_POST['s_phone'] ?? '');
        $sRole = filter_var($_POST['s_role_id'] ?? 0, FILTER_VALIDATE_INT);
        $sStatus = sanitize($_POST['s_status'] ?? 'Active');
        $sPassword = $_POST['s_password'] ?? '';

        if (empty($sName) || empty($sEmail) || empty($sPhone) || !$sRole) {
            $error = 'All fields except password are required.';
        } else {
            try {
                $pdo->beginTransaction();

                // Check unique email
                $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
                $stmtCheck->execute([$sEmail, $editStaffId]);
                if ($stmtCheck->fetch()) {
                    throw new Exception("Email address is already registered.");
                }

                if ($editStaffId > 0) {
                    // Edit Staff
                    if (!empty($sPassword)) {
                        $hash = password_hash($sPassword, PASSWORD_DEFAULT);
                        $stmt = $pdo->prepare("UPDATE users SET email = ?, password = ?, role_id = ?, full_name = ?, phone = ?, status = ? WHERE id = ?");
                        $stmt->execute([$sEmail, $hash, $sRole, $sName, $sPhone, $sStatus, $editStaffId]);
                    } else {
                        $stmt = $pdo->prepare("UPDATE users SET email = ?, role_id = ?, full_name = ?, phone = ?, status = ? WHERE id = ?");
                        $stmt->execute([$sEmail, $sRole, $sName, $sPhone, $sStatus, $editStaffId]);
                    }
                    log_activity($pdo, 'Update Staff Profile', "Admin updated staff ID: $editStaffId ($sEmail)");
                    $success = 'Staff account updated successfully.';
                } else {
                    // Add Staff
                    if (empty($sPassword)) {
                        throw new Exception("Password is required for new accounts.");
                    }
                    $hash = password_hash($sPassword, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO users (email, password, role_id, full_name, phone, status) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$sEmail, $hash, $sRole, $sName, $sPhone, $sStatus]);
                    log_activity($pdo, 'Create Staff Profile', "Admin created staff account ($sEmail)");
                    $success = 'Staff account created successfully.';
                }

                $pdo->commit();
                $action = 'list';
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = $e->getMessage();
            }
        }
    }
}

// Handle Delete Staff
if ($tab === 'staff' && $action === 'delete' && $editStaffId > 0) {
    if ($editStaffId == $userId) {
        $error = "You cannot delete your own admin account here.";
    } else {
        try {
            $pdo->beginTransaction();
            $stmtDel = $pdo->prepare("DELETE FROM users WHERE id = ? AND role_id IN (1, 2, 5)");
            $stmtDel->execute([$editStaffId]);
            log_activity($pdo, 'Delete Staff Profile', "Admin deleted staff user ID: $editStaffId");
            $success = 'Staff account deleted successfully.';
            $pdo->commit();
            $action = 'list';
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Failed to delete staff: ' . $e->getMessage();
        }
    }
}

// Fetch current user details
$user = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
} catch (PDOException $e) {}

// Fetch staff list for tab=staff
$staffList = [];
if ($tab === 'staff') {
    try {
        $staffList = $pdo->query("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.role_id IN (1, 2, 5) ORDER BY u.role_id ASC, u.full_name ASC")->fetchAll();
    } catch (PDOException $e) {}
}

// Fetch single staff details if editing
$staffData = ['full_name' => '', 'email' => '', 'phone' => '', 'role_id' => 5, 'status' => 'Active'];
if ($tab === 'staff' && $action === 'edit' && $editStaffId > 0) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$editStaffId]);
        $fetched = $stmt->fetch();
        if ($fetched) $staffData = $fetched;
    } catch (PDOException $e) {}
}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Settings Panel</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Manage your system credentials and add/edit administrative staff accounts.</p>
    </div>
</div>

<?php if (!empty($error)): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo htmlspecialchars($success); ?></span></div><?php endif; ?>

<!-- Tabs Navigation -->
<div style="display: flex; gap: 0; border-bottom: 2px solid var(--border); margin-bottom: 1.5rem;">
    <a href="?tab=profile" 
       style="padding: 0.75rem 1.5rem; text-decoration: none; font-weight: 600; font-size: 0.9rem; border-bottom: 3px solid <?php echo $tab === 'profile' ? 'var(--primary)' : 'transparent'; ?>; color: <?php echo $tab === 'profile' ? 'var(--primary)' : 'var(--text-muted)'; ?>; margin-bottom: -2px; transition: all 0.2s;">
        <i class="fas fa-user-cog"></i> My Profile
    </a>
    <a href="?tab=staff" 
       style="padding: 0.75rem 1.5rem; text-decoration: none; font-weight: 600; font-size: 0.9rem; border-bottom: 3px solid <?php echo $tab === 'staff' ? 'var(--primary)' : 'transparent'; ?>; color: <?php echo $tab === 'staff' ? 'var(--primary)' : 'var(--text-muted)'; ?>; margin-bottom: -2px; transition: all 0.2s;">
        <i class="fas fa-users-cog"></i> Staff Accounts
    </a>
</div>

<?php if ($tab === 'profile'): ?>
    <!-- MY PROFILE SETTINGS -->
    <div class="card" style="max-width: 600px; margin: 0 auto;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-user-circle" style="color: var(--primary);"></i> Edit Personal Credentials</h3>
        </div>
        <div class="card-body">
            <?php if ($user): ?>
                <form action="settings.php?tab=profile" method="POST" autocomplete="off" id="settings-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="submit_profile" value="1">

                    <div class="form-group">
                        <label for="full_name" class="form-label">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="email" class="form-label">Email Address *</label>
                        <input type="email" id="email" name="email" class="form-control" value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>

                    <div class="form-group">
                        <label for="phone" class="form-label">Phone Number *</label>
                        <input type="text" id="phone" name="phone" class="form-control" value="<?php echo htmlspecialchars($user['phone']); ?>" required>
                    </div>

                    <hr style="border: 0; border-top: 1px solid var(--border); margin: 1.5rem 0;">

                    <div class="form-group">
                        <label for="password" class="form-label">New Password (Leave blank to keep current)</label>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••">
                    </div>

                    <div class="form-group">
                        <label for="confirm_password" class="form-label">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="••••••••">
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-save"></i> Save Profile Settings</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

<?php else: ?>
    <!-- STAFF ACCOUNTS MANAGEMENT -->
    <?php if ($action === 'list'): ?>
        <div class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h3 class="card-title"><i class="fas fa-users" style="color: var(--primary);"></i> Administrative Staff Users</h3>
                <a href="?tab=staff&action=add" class="btn btn-primary btn-sm"><i class="fas fa-user-plus"></i> Add Staff User</a>
            </div>
            <div class="card-body" style="padding: 0;">
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email (Username)</th>
                                <th>Phone</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th style="width: 150px; text-align: right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($staffList)): ?>
                                <tr>
                                    <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 2rem;">No staff users found.</td>
                                </tr>
                            <?php else: foreach ($staffList as $s): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong></td>
                                    <td><?php echo htmlspecialchars($s['email']); ?></td>
                                    <td><?php echo htmlspecialchars($s['phone']); ?></td>
                                    <td>
                                        <span class="status-badge active" style="font-size:0.75rem; background-color: var(--primary-light); color: var(--primary);">
                                            <?php echo htmlspecialchars($s['role_name']); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo strtolower($s['status']) === 'active' ? 'active' : 'inactive'; ?>">
                                            <?php echo htmlspecialchars($s['status']); ?>
                                        </span>
                                    </td>
                                    <td style="text-align: right; display: flex; gap: 0.5rem; justify-content: flex-end;">
                                        <a href="?tab=staff&action=edit&id=<?php echo $s['id']; ?>" class="btn btn-light btn-sm"><i class="fas fa-edit"></i> Edit</a>
                                        <?php if ($s['id'] != $userId): ?>
                                            <a href="?tab=staff&action=delete&id=<?php echo $s['id']; ?>" class="btn btn-danger btn-sm" onclick="return confirm('Are you sure you want to delete this staff user? This cannot be undone.');"><i class="fas fa-trash-alt"></i></a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- ADD OR EDIT STAFF ACCOUNT FORM -->
        <div class="card" style="max-width: 600px; margin: 0 auto;">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <h3 class="card-title"><?php echo ($action === 'add') ? 'Create Staff User Account' : 'Edit Staff User Account'; ?></h3>
                <a href="?tab=staff" class="btn btn-light btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
            <div class="card-body">
                <form action="settings.php?tab=staff&action=<?php echo $action; ?>&id=<?php echo $editStaffId; ?>" method="POST" autocomplete="off">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="submit_staff" value="1">

                    <div class="form-group">
                        <label for="s_full_name" class="form-label">Full Name *</label>
                        <input type="text" id="s_full_name" name="s_full_name" class="form-control" value="<?php echo htmlspecialchars($staffData['full_name']); ?>" required placeholder="e.g. John Doe">
                    </div>

                    <div class="form-group">
                        <label for="s_email" class="form-label">Email Address *</label>
                        <input type="email" id="s_email" name="s_email" class="form-control" value="<?php echo htmlspecialchars($staffData['email']); ?>" required placeholder="e.g. finance@school.com">
                    </div>

                    <div class="form-group">
                        <label for="s_phone" class="form-label">Phone Number *</label>
                        <input type="text" id="s_phone" name="s_phone" class="form-control" value="<?php echo htmlspecialchars($staffData['phone'] ?? ''); ?>" required placeholder="e.g. +12345678">
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="s_role_id" class="form-label">System Role *</label>
                            <select id="s_role_id" name="s_role_id" class="form-control" required>
                                <option value="5" <?php echo ($staffData['role_id'] == 5) ? 'selected' : ''; ?>>Financial Officer</option>
                                <option value="2" <?php echo ($staffData['role_id'] == 2) ? 'selected' : ''; ?>>Manager</option>
                                <option value="1" <?php echo ($staffData['role_id'] == 1) ? 'selected' : ''; ?>>Super Admin</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="s_status" class="form-label">Account Status</label>
                            <select id="s_status" name="s_status" class="form-control">
                                <option value="Active" <?php echo ($staffData['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                                <option value="Inactive" <?php echo ($staffData['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="s_password" class="form-label">Password <?php echo ($action === 'add') ? '*' : '(Leave blank to keep current)'; ?></label>
                        <input type="password" id="s_password" name="s_password" class="form-control" placeholder="••••••••" <?php echo ($action === 'add') ? 'required' : ''; ?>>
                    </div>

                    <button type="submit" class="btn btn-primary" style="margin-top: 1rem;"><i class="fas fa-save"></i> Save Account</button>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
