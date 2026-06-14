<?php
// Attendance Management for Admin & Manager
require_once __DIR__ . '/../includes/auth.php';
check_role([1]);

$error = '';
$success = '';
$csrf_token = generate_csrf_token();

// Date selection (default today)
$selectedDate = isset($_GET['date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['date']) ? $_GET['date'] : date('Y-m-d');
$searchTerm = sanitize($_GET['search'] ?? '');
$filterBusId = filter_var($_GET['bus_id'] ?? 0, FILTER_VALIDATE_INT);

// Handle bulk attendance submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_submit'])) {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed.';
    } else {
        $attendanceDate = sanitize($_POST['attendance_date'] ?? $selectedDate);
        $attendanceData = $_POST['attendance'] ?? [];

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO attendance (student_user_id, attendance_date, status, notes, recorded_by)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE status=VALUES(status), notes=VALUES(notes), recorded_by=VALUES(recorded_by)
            ");
            $count = 0;
            foreach ($attendanceData as $studentId => $data) {
                $status = in_array($data['status'] ?? '', ['Present','Absent','Late','Excused']) ? $data['status'] : 'Present';
                $notes  = sanitize($data['notes'] ?? '');
                $stmt->execute([$studentId, $attendanceDate, $status, $notes, $_SESSION['user_id']]);
                $count++;
            }
            $pdo->commit();
            log_activity($pdo, 'Record Attendance', "Recorded attendance for $count students on $attendanceDate.");
            $success = "Attendance recorded for $count students on $attendanceDate.";
        } catch (PDOException $e) {
            $pdo->rollBack();
            $error = 'Failed to save attendance: ' . $e->getMessage();
        }
    }
}

// Fetch all active students with bus info
$students = [];
try {
    $where = " WHERE u.status='Active' AND u.role_id=4 ";
    $params = [];
    if (!empty($searchTerm)) {
        $where .= " AND (u.full_name LIKE ? OR s.student_id LIKE ?) ";
        $params[] = "%$searchTerm%";
        $params[] = "%$searchTerm%";
    }
    if ($filterBusId > 0) {
        $where .= " AND sba.bus_id = ? ";
        $params[] = $filterBusId;
    }
    $stmt = $pdo->prepare("
        SELECT u.id, u.full_name, s.student_id, s.class, b.bus_name,
               a.status as att_status, a.notes as att_notes
        FROM users u
        JOIN students s ON u.id = s.user_id
        LEFT JOIN student_bus_assignments sba ON u.id = sba.student_user_id
        LEFT JOIN buses b ON sba.bus_id = b.id
        LEFT JOIN attendance a ON u.id = a.student_user_id AND a.attendance_date = ?
        $where
        ORDER BY s.class ASC, u.full_name ASC
    ");
    $params = array_merge([$selectedDate], $params);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Failed to load students: ' . $e->getMessage();
}

// Buses list for filter
$buses = [];
try {
    $buses = $pdo->query("SELECT id, bus_name FROM buses WHERE status='Active' ORDER BY bus_name")->fetchAll();
} catch (PDOException $e) {}

// Attendance summary for selected date
$attSummary = [];
try {
    $smStmt = $pdo->prepare("SELECT status, COUNT(*) as cnt FROM attendance WHERE attendance_date=? GROUP BY status");
    $smStmt->execute([$selectedDate]);
    foreach ($smStmt->fetchAll() as $sm) $attSummary[$sm['status']] = $sm['cnt'];
} catch (PDOException $e) {}

// Recent attendance history (last 7 days) - summary
$history = [];
try {
    $histStmt = $pdo->query("
        SELECT attendance_date, 
               SUM(CASE WHEN status='Present' THEN 1 ELSE 0 END) as present,
               SUM(CASE WHEN status='Absent' THEN 1 ELSE 0 END) as absent,
               COUNT(*) as total
        FROM attendance 
        WHERE attendance_date >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
        GROUP BY attendance_date
        ORDER BY attendance_date DESC
        LIMIT 7
    ");
    $history = $histStmt->fetchAll();
} catch (PDOException $e) {}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Attendance Management</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Track daily student attendance for bus transportation.</p>
    </div>
    <div class="page-actions">
        <a href="attendance.php?export=csv&date=<?php echo $selectedDate; ?>" class="btn btn-light">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<?php
// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="attendance_' . $selectedDate . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student Name', 'Student ID', 'Class', 'Bus', 'Date', 'Status', 'Notes']);
    foreach ($students as $row) {
        fputcsv($out, [$row['full_name'], $row['student_id'], $row['class'], $row['bus_name'] ?? 'Unassigned', $selectedDate, $row['att_status'] ?? 'Not Recorded', $row['att_notes'] ?? '']);
    }
    fclose($out); exit;
}
?>

<?php if (!empty($error)): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo htmlspecialchars($success); ?></span></div><?php endif; ?>

<!-- Stats for selected date -->
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap:1rem; margin-bottom:1.5rem;">
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800;"><?php echo count($students); ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Total Students</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--success);"><?php echo $attSummary['Present'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Present</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--danger);"><?php echo $attSummary['Absent'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Absent</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--warning);"><?php echo $attSummary['Late'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Late</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--text-muted);"><?php echo $attSummary['Excused'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Excused</div>
    </div>
</div>

<div style="display:grid; grid-template-columns: 1fr 300px; gap:1.5rem;">
    <!-- Main Attendance Form -->
    <div>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"><i class="fas fa-clipboard-check" style="color:var(--primary);"></i> Daily Attendance Sheet</h3>
                <!-- Date & Filter Controls -->
                <form method="GET" style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                    <input type="date" name="date" value="<?php echo $selectedDate; ?>" class="form-control" onchange="this.form.submit()" style="padding:0.4rem 0.8rem; font-size:0.85rem;">
                    <input type="text" name="search" placeholder="Search student..." value="<?php echo htmlspecialchars($searchTerm); ?>" class="form-control" style="width:160px; padding:0.4rem 0.8rem; font-size:0.85rem;">
                    <select name="bus_id" class="form-control" style="padding:0.4rem 0.8rem; font-size:0.85rem;" onchange="this.form.submit()">
                        <option value="0">All Buses</option>
                        <?php foreach ($buses as $bus): ?>
                            <option value="<?php echo $bus['id']; ?>" <?php echo $filterBusId==$bus['id']?'selected':''; ?>><?php echo htmlspecialchars($bus['bus_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-filter"></i></button>
                </form>
            </div>
            <div class="card-body" style="padding:0;">
                <form method="POST" action="attendance.php?date=<?php echo $selectedDate; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                    <input type="hidden" name="bulk_submit" value="1">
                    <input type="hidden" name="attendance_date" value="<?php echo $selectedDate; ?>">

                    <!-- Bulk actions bar -->
                    <div style="padding:0.75rem 1.5rem; background:var(--bg-sidebar); display:flex; gap:0.75rem; align-items:center; border-bottom:1px solid var(--border); flex-wrap:wrap;">
                        <span style="font-size:0.83rem; font-weight:600; color:var(--text-muted);">Mark All:</span>
                        <button type="button" class="btn btn-light btn-sm" onclick="markAll('Present')" style="color:var(--success); border-color:var(--success);"><i class="fas fa-check"></i> Present</button>
                        <button type="button" class="btn btn-light btn-sm" onclick="markAll('Absent')" style="color:var(--danger); border-color:var(--danger);"><i class="fas fa-times"></i> Absent</button>
                        <button type="button" class="btn btn-light btn-sm" onclick="markAll('Late')" style="color:var(--warning); border-color:var(--warning);"><i class="fas fa-clock"></i> Late</button>
                    </div>

                    <div class="table-responsive">
                        <table class="table" style="font-size:0.87rem;">
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Class</th>
                                    <th>Bus</th>
                                    <th style="width:200px;">Status</th>
                                    <th>Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($students)): ?>
                                    <tr><td colspan="5" style="text-align:center; padding:3rem; color:var(--text-muted);">No students found.</td></tr>
                                <?php else: foreach ($students as $row):
                                    $currentStatus = $row['att_status'] ?? 'Present';
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($row['full_name']); ?></strong><br>
                                            <small style="font-family:monospace; color:var(--text-muted);"><?php echo htmlspecialchars($row['student_id']); ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['class']); ?></td>
                                        <td style="font-size:0.78rem;"><?php echo htmlspecialchars($row['bus_name'] ?? 'Unassigned'); ?></td>
                                        <td>
                                            <div class="att-status-group" style="display:flex; gap:0.3rem; flex-wrap:wrap;">
                                                <?php foreach (['Present','Absent','Late','Excused'] as $s): 
                                                    $colors = ['Present'=>'var(--success)','Absent'=>'var(--danger)','Late'=>'var(--warning)','Excused'=>'var(--text-muted)'];
                                                ?>
                                                    <label style="cursor:pointer; display:flex; align-items:center; gap:0.25rem; font-size:0.78rem; font-weight:600; color:<?php echo $colors[$s]; ?>;">
                                                        <input type="radio" name="attendance[<?php echo $row['id']; ?>][status]" value="<?php echo $s; ?>" <?php echo $currentStatus===$s?'checked':''; ?> class="att-radio" data-status="<?php echo $s; ?>">
                                                        <?php echo $s; ?>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <input type="text" name="attendance[<?php echo $row['id']; ?>][notes]" 
                                                   class="form-control" style="padding:0.25rem 0.5rem; font-size:0.78rem;" 
                                                   placeholder="Optional note..." 
                                                   value="<?php echo htmlspecialchars($row['att_notes'] ?? ''); ?>">
                                        </td>
                                    </tr>
                                <?php endforeach; endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($students)): ?>
                        <div style="padding:1rem 1.5rem; border-top:1px solid var(--border); display:flex; justify-content:flex-end; gap:0.75rem;">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Attendance for <?php echo date('d M Y', strtotime($selectedDate)); ?></button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

    <!-- Right sidebar: 7-day history -->
    <div>
        <div class="card">
            <div class="card-header">
                <h3 class="card-title" style="font-size:0.9rem;"><i class="fas fa-history" style="color:var(--primary);"></i> Last 7 Days</h3>
            </div>
            <div class="card-body" style="padding:0;">
                <?php if (empty($history)): ?>
                    <div style="padding:1.5rem; text-align:center; color:var(--text-muted); font-size:0.85rem;">No history yet.</div>
                <?php else: foreach ($history as $h): 
                    $rate = $h['total'] > 0 ? round(($h['present'] / $h['total']) * 100) : 0;
                ?>
                    <a href="?date=<?php echo $h['attendance_date']; ?>" style="display:block; padding:0.85rem 1.25rem; border-bottom:1px solid var(--border); text-decoration:none; color:inherit; transition:background 0.15s;" onmouseover="this.style.background='var(--primary-light)'" onmouseout="this.style.background=''">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:0.4rem;">
                            <span style="font-weight:600; font-size:0.85rem;"><?php echo date('D d M', strtotime($h['attendance_date'])); ?></span>
                            <span style="font-size:0.75rem; color:var(--text-muted);"><?php echo $rate; ?>%</span>
                        </div>
                        <div style="background:var(--border); border-radius:99px; height:5px;">
                            <div style="background:var(--primary); width:<?php echo $rate; ?>%; height:100%; border-radius:99px;"></div>
                        </div>
                        <div style="display:flex; gap:0.75rem; margin-top:0.4rem; font-size:0.73rem; color:var(--text-muted);">
                            <span style="color:var(--success);"><i class="fas fa-check"></i> <?php echo $h['present']; ?></span>
                            <span style="color:var(--danger);"><i class="fas fa-times"></i> <?php echo $h['absent']; ?></span>
                            <span>/ <?php echo $h['total']; ?> total</span>
                        </div>
                    </a>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function markAll(status) {
    document.querySelectorAll('.att-radio[data-status="' + status + '"]').forEach(r => r.checked = true);
}
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
