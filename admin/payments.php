<?php
// Student Payments - Logs & Matrix for Super Admin
require_once __DIR__ . '/../includes/auth.php';
check_role([1]);

$error = '';
$success = '';
$csrf_token = generate_csrf_token();

// Active tab: 'matrix' or 'logs'
$tab = ($_GET['tab'] ?? 'matrix') === 'logs' ? 'logs' : 'matrix';

// Selected Year
$selectedYear = filter_var($_GET['year'] ?? date('Y'), FILTER_VALIDATE_INT);
if ($selectedYear < 2020 || $selectedYear > 2030) $selectedYear = date('Y');

// Auto-generate missing payment records for current month
try {
    $currentMonth = date('Y-m');
    $stmtCheck = $pdo->prepare("
        SELECT u.id FROM users u JOIN students s ON u.id = s.user_id 
        WHERE u.status = 'Active' AND u.id NOT IN (
            SELECT student_user_id FROM payments WHERE payment_month = ?
        )
    ");
    $stmtCheck->execute([$currentMonth]);
    $missingStudents = $stmtCheck->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($missingStudents)) {
        $stmtInsert = $pdo->prepare("INSERT INTO payments (student_user_id, payment_month, amount, status) VALUES (?, ?, 0.00, 'Unpaid') ON DUPLICATE KEY UPDATE student_user_id = student_user_id");
        foreach ($missingStudents as $sid) $stmtInsert->execute([$sid, $currentMonth]);
    }
} catch (PDOException $e) { error_log("Payment auto-gen: " . $e->getMessage()); }

// Handle Edit Payment POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_token = $_POST['csrf_token'] ?? '';
    if (!validate_csrf_token($post_token)) {
        $error = 'Security check failed.';
    } else {
        $studentUserId = filter_var($_POST['student_user_id'] ?? 0, FILTER_VALIDATE_INT);
        $paymentMonth  = sanitize($_POST['payment_month'] ?? '');
        $status        = sanitize($_POST['status'] ?? 'Unpaid');
        $amount        = (float)($_POST['amount'] ?? 0);
        $paymentDate   = !empty($_POST['payment_date'])   ? sanitize($_POST['payment_date'])   : null;
        $paymentMethod = !empty($_POST['payment_method']) ? sanitize($_POST['payment_method']) : null;
        $transactionId = !empty($_POST['transaction_id']) ? sanitize($_POST['transaction_id']) : null;
        $notes         = !empty($_POST['notes'])          ? sanitize($_POST['notes'])          : null;

        if ($studentUserId <= 0 || empty($paymentMonth)) {
            $error = 'Invalid payment parameters.';
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO payments (student_user_id, payment_month, amount, status, payment_date, payment_method, transaction_id, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE amount=VALUES(amount), status=VALUES(status), payment_date=VALUES(payment_date),
                    payment_method=VALUES(payment_method), transaction_id=VALUES(transaction_id), notes=VALUES(notes)
                ");
                $stmt->execute([$studentUserId, $paymentMonth, $amount, $status, $paymentDate, $paymentMethod, $transactionId, $notes]);
                log_activity($pdo, 'Edit Payment', "Updated payment for student ID $studentUserId month $paymentMonth → $status");
                $success = 'Payment record updated successfully.';
            } catch (PDOException $e) {
                $error = 'Failed to save: ' . $e->getMessage();
            }
        }
    }
}

// Month labels
$months = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Aug','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dec'];

// ---- DATA FOR MATRIX ----
$students = [];
$matrix   = [];
$matrixSearch = sanitize($_GET['msearch'] ?? '');
if ($tab === 'matrix') {
    try {
        $mWhere = " WHERE u.status = 'Active' ";
        $mParams = [];
        if (!empty($matrixSearch)) {
            $mWhere .= " AND (u.full_name LIKE ? OR s.student_id LIKE ? OR s.class LIKE ?) ";
            $mParams[] = "%$matrixSearch%";
            $mParams[] = "%$matrixSearch%";
            $mParams[] = "%$matrixSearch%";
        }
        $stmtStudents = $pdo->prepare("SELECT u.id, u.full_name, s.student_id, s.class, u.phone FROM users u JOIN students s ON u.id = s.user_id $mWhere ORDER BY s.class ASC, u.full_name ASC");
        $stmtStudents->execute($mParams);
        $students = $stmtStudents->fetchAll();

        $stmtPayments = $pdo->prepare("SELECT * FROM payments WHERE payment_month LIKE ?");
        $stmtPayments->execute([$selectedYear . '-%']);
        foreach ($stmtPayments->fetchAll() as $p) {
            $matrix[$p['student_user_id']][$p['payment_month']] = $p;
        }
    } catch (PDOException $e) { $error = 'Failed to load matrix: ' . $e->getMessage(); }
}

// ---- DATA FOR LOGS ----
$logs = [];
$logTotal = 0;
$logPage = filter_var($_GET['lpage'] ?? 1, FILTER_VALIDATE_INT);
if ($logPage < 1) $logPage = 1;
$logLimit = 20;
$logOffset = ($logPage - 1) * $logLimit;
$logSearch  = sanitize($_GET['lsearch'] ?? '');
$logStatus  = sanitize($_GET['lstatus'] ?? '');
$logMonth   = sanitize($_GET['lmonth'] ?? '');

if ($tab === 'logs') {
    try {
        $where = " WHERE 1=1 ";
        $params = [];
        if (!empty($logSearch)) {
            $where .= " AND (u.full_name LIKE ? OR s.student_id LIKE ?) ";
            $params[] = "%$logSearch%";
            $params[] = "%$logSearch%";
        }
        if (!empty($logStatus)) {
            $where .= " AND p.status = ? ";
            $params[] = $logStatus;
        }
        if (!empty($logMonth)) {
            $where .= " AND p.payment_month = ? ";
            $params[] = $logMonth;
        }

        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM payments p JOIN users u ON p.student_user_id = u.id JOIN students s ON u.id = s.user_id $where");
        $stmtCount->execute($params);
        $logTotal = $stmtCount->fetchColumn();

        $stmtLogs = $pdo->prepare("
            SELECT p.*, u.full_name, s.student_id, s.class 
            FROM payments p 
            JOIN users u ON p.student_user_id = u.id 
            JOIN students s ON u.id = s.user_id 
            $where ORDER BY p.updated_at DESC, p.payment_month DESC 
            LIMIT $logLimit OFFSET $logOffset
        ");
        $stmtLogs->execute($params);
        $logs = $stmtLogs->fetchAll();
    } catch (PDOException $e) { $error = 'Failed to load logs: ' . $e->getMessage(); }
}

// Summary stats
$stats = [];
try {
    $stmtStats = $pdo->query("
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status='Paid' THEN 1 ELSE 0 END) as paid_count,
            SUM(CASE WHEN status='Unpaid' THEN 1 ELSE 0 END) as unpaid_count,
            SUM(CASE WHEN status='Pending' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN status='Paid' THEN amount ELSE 0 END) as total_collected
        FROM payments WHERE payment_month LIKE '" . $selectedYear . "-%'
    ");
    $stats = $stmtStats->fetch();
} catch (PDOException $e) {}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Payments Management</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Track, record, and verify monthly transportation fees across all students.</p>
    </div>
    <div class="page-actions">
        <a href="?tab=<?php echo $tab; ?>&year=<?php echo $selectedYear; ?>&export=csv" class="btn btn-light">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<?php
// CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="payments_' . $selectedYear . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    if ($tab === 'logs') {
        fputcsv($out, ['Student Name', 'Student ID', 'Class', 'Month', 'Amount', 'Status', 'Payment Date', 'Method', 'Transaction ID', 'Notes']);
        foreach ($logs as $l) {
            fputcsv($out, [$l['full_name'], $l['student_id'], $l['class'], $l['payment_month'], $l['amount'], $l['status'], $l['payment_date'], $l['payment_method'], $l['transaction_id'], $l['notes']]);
        }
    } else {
        $header = ['Student Name', 'Student ID', 'Class'];
        foreach ($months as $lbl) $header[] = $lbl;
        fputcsv($out, $header);
        foreach ($students as $row) {
            $line = [$row['full_name'], $row['student_id'], $row['class']];
            foreach ($months as $num => $lbl) {
                $monthStr = $selectedYear . '-' . $num;
                $line[] = $matrix[$row['id']][$monthStr]['status'] ?? 'Unpaid';
            }
            fputcsv($out, $line);
        }
    }
    fclose($out);
    exit;
}
?>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div>
<?php endif; ?>
<?php if (!empty($success)): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo htmlspecialchars($success); ?></span></div>
<?php endif; ?>

<!-- Stats Row -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="padding: 1.25rem; text-align: center;">
        <div style="font-size: 1.6rem; font-weight: 800; color: var(--success);">$<?php echo number_format($stats['total_collected'] ?? 0, 0); ?></div>
        <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.3rem;"><?php echo $selectedYear; ?> Collected</div>
    </div>
    <div class="card" style="padding: 1.25rem; text-align: center;">
        <div style="font-size: 1.6rem; font-weight: 800; color: var(--success);"><?php echo $stats['paid_count'] ?? 0; ?></div>
        <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.3rem;">Paid Records</div>
    </div>
    <div class="card" style="padding: 1.25rem; text-align: center;">
        <div style="font-size: 1.6rem; font-weight: 800; color: var(--danger);"><?php echo $stats['unpaid_count'] ?? 0; ?></div>
        <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.3rem;">Unpaid Records</div>
    </div>
    <div class="card" style="padding: 1.25rem; text-align: center;">
        <div style="font-size: 1.6rem; font-weight: 800; color: var(--warning);"><?php echo $stats['pending_count'] ?? 0; ?></div>
        <div style="font-size: 0.78rem; color: var(--text-muted); margin-top: 0.3rem;">Pending</div>
    </div>
</div>

<!-- Tab Navigation -->
<div style="display: flex; gap: 0; border-bottom: 2px solid var(--border); margin-bottom: 1.5rem;">
    <a href="?tab=matrix&year=<?php echo $selectedYear; ?>" 
       style="padding: 0.75rem 1.5rem; text-decoration: none; font-weight: 600; font-size: 0.9rem; border-bottom: 3px solid <?php echo $tab === 'matrix' ? 'var(--primary)' : 'transparent'; ?>; color: <?php echo $tab === 'matrix' ? 'var(--primary)' : 'var(--text-muted)'; ?>; margin-bottom: -2px; transition: all 0.2s;">
        <i class="fas fa-table"></i> Payment Matrix
    </a>
    <a href="?tab=logs&year=<?php echo $selectedYear; ?>" 
       style="padding: 0.75rem 1.5rem; text-decoration: none; font-weight: 600; font-size: 0.9rem; border-bottom: 3px solid <?php echo $tab === 'logs' ? 'var(--primary)' : 'transparent'; ?>; color: <?php echo $tab === 'logs' ? 'var(--primary)' : 'var(--text-muted)'; ?>; margin-bottom: -2px; transition: all 0.2s;">
        <i class="fas fa-list-alt"></i> Payment Logs
    </a>
</div>

<?php if ($tab === 'matrix'): ?>
<!-- ============== MATRIX TAB ============== -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title">
            <i class="fas fa-money-check-alt" style="color: var(--primary);"></i>
            Tuition Payment Board — Year <?php echo $selectedYear; ?>
        </h3>
        <form method="GET" action="payments.php" style="display: flex; gap: 0.5rem; align-items: center;">
            <input type="hidden" name="tab" value="matrix">
            <input type="text" name="msearch" id="matrix-search" data-live-search="payment-matrix-table" class="form-control" placeholder="Type to search instantly..." value="<?php echo htmlspecialchars($matrixSearch); ?>" style="width: 220px; padding: 0.4rem 0.8rem; font-size: 0.85rem;" autocomplete="off">
            <label style="font-weight: 600; font-size: 0.9rem; margin-left: 0.5rem;">Year:</label>
            <select name="year" class="form-control" onchange="this.form.submit()" style="width: 100px; padding: 0.4rem 0.8rem; font-size: 0.9rem;">
                <?php for ($y = date('Y') - 3; $y <= date('Y') + 1; $y++): ?>
                    <option value="<?php echo $y; ?>" <?php echo $selectedYear == $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-search"></i></button>
            <?php if (!empty($matrixSearch)): ?>
                <a href="?tab=matrix&year=<?php echo $selectedYear; ?>" class="btn btn-light btn-sm"><i class="fas fa-times"></i></a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body" style="padding: 0;">
        <div class="table-responsive">
            <table class="table" id="payment-matrix-table" style="font-size: 0.84rem; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="text-align: left; position: sticky; left: 0; background: var(--primary-light); z-index: 5; border-right: 1px solid var(--border);">Student</th>
                        <th>Class</th>
                        <?php foreach ($months as $lbl): ?>
                            <th style="text-align: center; border-left: 1px solid var(--border);"><?php echo $lbl; ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="14" style="text-align:center; padding:3rem; color:var(--text-muted);">No active students.</td></tr>
                    <?php else: ?>
                        <?php foreach ($students as $row): ?>
                            <tr>
                                <td style="position: sticky; left: 0; background: var(--bg-card); z-index: 5; border-right: 1px solid var(--border); font-weight: 700;">
                                    <?php echo htmlspecialchars($row['full_name']); ?><br>
                                    <small style="font-family: monospace; font-size: 0.7rem; color: var(--text-muted);"><?php echo htmlspecialchars($row['student_id']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($row['class']); ?></td>
                                <?php foreach ($months as $num => $lbl):
                                    $monthStr = $selectedYear . '-' . $num;
                                    $pay = $matrix[$row['id']][$monthStr] ?? null;
                                    $pStatus = $pay['status'] ?? 'Unpaid';
                                    $amt = $pay['amount'] ?? 0;
                                    $cellClass = 'status-badge ';
                                    if ($pStatus === 'Paid') $cellClass .= 'active';
                                    elseif ($pStatus === 'Pending') $cellClass .= 'warning';
                                    else $cellClass .= 'inactive';
                                ?>
                                    <td style="text-align: center; border-left: 1px solid var(--border); cursor: pointer;"
                                        onclick="triggerPaymentEdit(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['full_name']); ?>', '<?php echo $monthStr; ?>', <?php echo htmlspecialchars(json_encode($pay)); ?>)">
                                        <span class="<?php echo $cellClass; ?>" style="padding: 0.3rem 0.55rem; min-width: 62px; display: inline-block; font-size:0.75rem;">
                                            <?php if ($pStatus === 'Paid'): ?>
                                                <i class="fas fa-check"></i> $<?php echo number_format($amt, 0); ?>
                                            <?php elseif ($pStatus === 'Pending'): ?>
                                                <i class="fas fa-clock"></i> Pend
                                            <?php else: ?>
                                                <i class="fas fa-times"></i> Unpaid
                                            <?php endif; ?>
                                        </span>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php else: ?>
<!-- ============== LOGS TAB ============== -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-list-alt" style="color:var(--primary);"></i> Payment Transaction Logs</h3>
    </div>
    <div class="card-body" style="padding: 1rem 1.5rem; border-bottom: 1px solid var(--border);">
        <form method="GET" action="payments.php" style="display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: flex-end;">
            <input type="hidden" name="tab" value="logs">
            <div>
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:0.25rem;">Search Student</label>
                <input type="text" name="lsearch" id="logs-search" data-live-search="payment-logs-table" class="form-control" placeholder="Type to search instantly..." value="<?php echo htmlspecialchars($logSearch); ?>" style="width:220px; padding:0.4rem 0.8rem; font-size:0.85rem;" autocomplete="off">
            </div>
            <div>
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:0.25rem;">Status</label>
                <select name="lstatus" class="form-control" style="padding:0.4rem 0.8rem; font-size:0.85rem;">
                    <option value="">All Statuses</option>
                    <option value="Paid" <?php echo $logStatus==='Paid'?'selected':''; ?>>Paid</option>
                    <option value="Unpaid" <?php echo $logStatus==='Unpaid'?'selected':''; ?>>Unpaid</option>
                    <option value="Pending" <?php echo $logStatus==='Pending'?'selected':''; ?>>Pending</option>
                </select>
            </div>
            <div>
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:0.25rem;">Month</label>
                <input type="month" name="lmonth" class="form-control" value="<?php echo htmlspecialchars($logMonth); ?>" style="padding:0.4rem 0.8rem; font-size:0.85rem;">
            </div>
            <button type="submit" class="btn btn-primary" style="padding:0.4rem 1rem;"><i class="fas fa-filter"></i> Filter</button>
            <a href="?tab=logs" class="btn btn-light" style="padding:0.4rem 0.8rem;">Clear</a>
        </form>
    </div>
    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table class="table" id="payment-logs-table" style="font-size:0.87rem;">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Student</th>
                        <th>Class</th>
                        <th>Month</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Payment Date</th>
                        <th>Method</th>
                        <th>Transaction ID</th>
                        <th>Notes</th>
                        <th style="width:80px; text-align:right;">Edit</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="11" style="text-align:center; padding:3rem; color:var(--text-muted);">No payment records found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($logs as $l): 
                            $sc = 'status-badge ';
                            if ($l['status']==='Paid') $sc .= 'active';
                            elseif ($l['status']==='Pending') $sc .= 'warning';
                            else $sc .= 'inactive';
                        ?>
                            <tr>
                                <td style="color:var(--text-muted); font-size:0.75rem;"><?php echo $l['id']; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($l['full_name']); ?></strong><br>
                                    <small style="font-family:monospace; color:var(--text-muted);"><?php echo htmlspecialchars($l['student_id']); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($l['class']); ?></td>
                                <td><span style="font-family:monospace; font-weight:700;"><?php echo htmlspecialchars($l['payment_month']); ?></span></td>
                                <td><strong>$<?php echo number_format($l['amount'], 2); ?></strong></td>
                                <td><span class="<?php echo $sc; ?>"><?php echo htmlspecialchars($l['status']); ?></span></td>
                                <td><?php echo $l['payment_date'] ? date('d M Y', strtotime($l['payment_date'])) : '<span style="color:var(--text-muted)">—</span>'; ?></td>
                                <td><?php echo htmlspecialchars($l['payment_method'] ?? '—'); ?></td>
                                <td style="font-family:monospace; font-size:0.78rem;"><?php echo htmlspecialchars($l['transaction_id'] ?? '—'); ?></td>
                                <td style="max-width:140px; font-size:0.78rem; color:var(--text-muted);"><?php echo htmlspecialchars($l['notes'] ?? '—'); ?></td>
                                <td style="text-align:right;">
                                    <button class="btn btn-light btn-sm" onclick="triggerPaymentEdit(<?php echo $l['student_user_id']; ?>, '<?php echo htmlspecialchars($l['full_name']); ?>', '<?php echo $l['payment_month']; ?>', <?php echo htmlspecialchars(json_encode($l)); ?>)" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Logs Pagination -->
        <?php $logTotalPages = ceil($logTotal / $logLimit); if ($logTotalPages > 1): ?>
            <div class="pagination-container" style="padding:1rem 1.5rem;">
                <div class="pagination-info">Showing <?php echo min($logOffset + $logLimit, $logTotal); ?> of <?php echo $logTotal; ?> records</div>
                <ul class="pagination-list">
                    <?php for ($i = 1; $i <= $logTotalPages; $i++): ?>
                        <li class="pagination-item <?php echo $i === $logPage ? 'active' : ''; ?>">
                            <a href="?tab=logs&lpage=<?php echo $i; ?>&lsearch=<?php echo urlencode($logSearch); ?>&lstatus=<?php echo urlencode($logStatus); ?>&lmonth=<?php echo urlencode($logMonth); ?>"><?php echo $i; ?></a>
                        </li>
                    <?php endfor; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Edit Payment Modal -->
<div id="payment-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
    <div class="card" style="width:100%; max-width:500px; margin:1rem;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-hand-holding-usd" style="color:var(--primary);"></i> Record Payment</h3>
            <button onclick="closePaymentModal()" style="background:none; border:none; font-size:1.25rem; color:var(--text-muted); cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        <div class="card-body">
            <form action="payments.php?tab=<?php echo $tab; ?>&year=<?php echo $selectedYear; ?>" method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" id="modal-student-id" name="student_user_id" value="">
                <input type="hidden" id="modal-payment-month" name="payment_month" value="">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Student</label>
                        <input type="text" id="modal-student-name" class="form-control" readonly style="background:var(--primary-light);">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Billing Month</label>
                        <input type="text" id="modal-billing-month" class="form-control" readonly style="background:var(--primary-light);">
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Status *</label>
                        <select id="modal-status" name="status" class="form-control" required>
                            <option value="Unpaid">Unpaid</option>
                            <option value="Pending">Pending</option>
                            <option value="Paid">Paid</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Amount ($) *</label>
                        <input type="number" step="0.01" min="0" id="modal-amount" name="amount" class="form-control" required>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Payment Date</label>
                        <input type="date" id="modal-date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Method</label>
                        <select id="modal-method" name="payment_method" class="form-control">
                            <option value="">— Choose —</option>
                            <option value="Cash">Cash</option>
                            <option value="Mobile Money">Mobile Money (EVC/M-Pesa)</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                            <option value="Card">Credit/Debit Card</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Transaction ID / Reference</label>
                    <input type="text" id="modal-tx-id" name="transaction_id" class="form-control" placeholder="e.g. TXN10293">
                </div>
                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <textarea id="modal-notes" name="notes" class="form-control" rows="2" placeholder="Scholarship, partial payment…"></textarea>
                </div>
                <div style="display:flex; gap:0.75rem; margin-top:1.25rem; justify-content:flex-end;">
                    <button type="button" class="btn btn-light" onclick="closePaymentModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Payment</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function triggerPaymentEdit(studentId, studentName, monthStr, paymentData) {
    document.getElementById('modal-student-id').value = studentId;
    document.getElementById('modal-student-name').value = studentName;
    document.getElementById('modal-payment-month').value = monthStr;
    document.getElementById('modal-billing-month').value = monthStr;
    if (paymentData) {
        document.getElementById('modal-status').value = paymentData.status || 'Unpaid';
        document.getElementById('modal-amount').value = paymentData.amount || '0.00';
        document.getElementById('modal-date').value = paymentData.payment_date || '<?php echo date('Y-m-d'); ?>';
        document.getElementById('modal-method').value = paymentData.payment_method || '';
        document.getElementById('modal-tx-id').value = paymentData.transaction_id || '';
        document.getElementById('modal-notes').value = paymentData.notes || '';
    } else {
        document.getElementById('modal-status').value = 'Unpaid';
        document.getElementById('modal-amount').value = '0.00';
        document.getElementById('modal-date').value = '<?php echo date('Y-m-d'); ?>';
        document.getElementById('modal-method').value = '';
        document.getElementById('modal-tx-id').value = '';
        document.getElementById('modal-notes').value = '';
    }
    document.getElementById('payment-modal').style.display = 'flex';
}
function closePaymentModal() {
    document.getElementById('payment-modal').style.display = 'none';
}
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
