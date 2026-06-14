<?php
// Financial Officer - Payments (Logs + Matrix) - EDIT ONLY
require_once __DIR__ . '/../includes/auth.php';
check_role([5]);

$error = '';
$success = '';
$csrf_token = generate_csrf_token();

$tab = ($_GET['tab'] ?? 'matrix') === 'logs' ? 'logs' : 'matrix';
$selectedYear = filter_var($_GET['year'] ?? date('Y'), FILTER_VALIDATE_INT);
if ($selectedYear < 2020 || $selectedYear > 2030) $selectedYear = date('Y');

// Auto-generate missing payment records
try {
    $currentMonth = date('Y-m');
    $stmtCheck = $pdo->prepare("SELECT u.id FROM users u JOIN students s ON u.id = s.user_id WHERE u.status='Active' AND u.id NOT IN (SELECT student_user_id FROM payments WHERE payment_month=?)");
    $stmtCheck->execute([$currentMonth]);
    $missing = $stmtCheck->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($missing)) {
        $stmtIns = $pdo->prepare("INSERT IGNORE INTO payments (student_user_id, payment_month, amount, status) VALUES (?, ?, 0.00, 'Unpaid')");
        foreach ($missing as $sid) $stmtIns->execute([$sid, $currentMonth]);
    }
} catch (PDOException $e) {}

// Handle Edit POST (Financial can edit)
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
                log_activity($pdo, 'Edit Payment (Finance)', "Finance officer updated payment for student ID $studentUserId month $paymentMonth → $status");
                $success = 'Payment record updated successfully.';
            } catch (PDOException $e) {
                $error = 'Failed to save: ' . $e->getMessage();
            }
        }
    }
}

$months = ['01'=>'Jan','02'=>'Feb','03'=>'Mar','04'=>'Apr','05'=>'May','06'=>'Jun','07'=>'Jul','08'=>'Aug','09'=>'Sep','10'=>'Oct','11'=>'Nov','12'=>'Dec'];

// Matrix data
$students = []; $matrix = [];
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
        $stmtStudents = $pdo->prepare("SELECT u.id, u.full_name, s.student_id, s.class FROM users u JOIN students s ON u.id = s.user_id $mWhere ORDER BY s.class ASC, u.full_name ASC");
        $stmtStudents->execute($mParams);
        $students = $stmtStudents->fetchAll();

        $sp = $pdo->prepare("SELECT * FROM payments WHERE payment_month LIKE ?");
        $sp->execute([$selectedYear . '-%']);
        foreach ($sp->fetchAll() as $p) $matrix[$p['student_user_id']][$p['payment_month']] = $p;
    } catch (PDOException $e) { $error = $e->getMessage(); }
}

// Logs data
$logs = []; $logTotal = 0;
$logPage = filter_var($_GET['lpage'] ?? 1, FILTER_VALIDATE_INT); if ($logPage < 1) $logPage = 1;
$logLimit = 20; $logOffset = ($logPage - 1) * $logLimit;
$logSearch = sanitize($_GET['lsearch'] ?? '');
$logStatus = sanitize($_GET['lstatus'] ?? '');
$logMonth  = sanitize($_GET['lmonth'] ?? '');

if ($tab === 'logs') {
    try {
        $where = " WHERE 1=1 ";
        $params = [];
        if (!empty($logSearch)) { $where .= " AND (u.full_name LIKE ? OR s.student_id LIKE ?) "; $params[] = "%$logSearch%"; $params[] = "%$logSearch%"; }
        if (!empty($logStatus)) { $where .= " AND p.status = ? "; $params[] = $logStatus; }
        if (!empty($logMonth))  { $where .= " AND p.payment_month = ? "; $params[] = $logMonth; }

        $sc = $pdo->prepare("SELECT COUNT(*) FROM payments p JOIN users u ON p.student_user_id=u.id JOIN students s ON u.id=s.user_id $where");
        $sc->execute($params); $logTotal = $sc->fetchColumn();
        $sl = $pdo->prepare("SELECT p.*, u.full_name, s.student_id, s.class FROM payments p JOIN users u ON p.student_user_id=u.id JOIN students s ON u.id=s.user_id $where ORDER BY p.updated_at DESC LIMIT $logLimit OFFSET $logOffset");
        $sl->execute($params); $logs = $sl->fetchAll();
    } catch (PDOException $e) { $error = $e->getMessage(); }
}

// Stats
$stats = [];
try {
    $sm = $pdo->query("SELECT SUM(CASE WHEN status='Paid' THEN 1 ELSE 0 END) as paid, SUM(CASE WHEN status='Unpaid' THEN 1 ELSE 0 END) as unpaid, SUM(CASE WHEN status='Pending' THEN 1 ELSE 0 END) as pending, SUM(CASE WHEN status='Paid' THEN amount ELSE 0 END) as collected FROM payments WHERE payment_month LIKE '" . date('Y') . "-%'");
    $stats = $sm->fetch();
} catch (PDOException $e) {}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Payments Management</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">View and record student payment transactions.</p>
    </div>
    <div class="page-actions">
        <a href="?tab=<?php echo $tab; ?>&year=<?php echo $selectedYear; ?>&export=csv" class="btn btn-light">
            <i class="fas fa-file-csv"></i> Export CSV
        </a>
    </div>
</div>

<?php
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="payments_export_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Student Name','Student ID','Class','Month','Amount','Status','Date','Method','Ref']);
    $src = $tab === 'logs' ? $logs : [];
    if ($tab === 'matrix') {
        foreach ($students as $row) {
            foreach ($months as $num => $lbl) {
                $ms = $selectedYear . '-' . $num;
                $pay = $matrix[$row['id']][$ms] ?? null;
                fputcsv($out, [$row['full_name'], $row['student_id'], $row['class'], $ms, $pay['amount'] ?? 0, $pay['status'] ?? 'Unpaid', $pay['payment_date'] ?? '', $pay['payment_method'] ?? '', $pay['transaction_id'] ?? '']);
            }
        }
    } else {
        foreach ($logs as $l) fputcsv($out, [$l['full_name'], $l['student_id'], $l['class'], $l['payment_month'], $l['amount'], $l['status'], $l['payment_date'], $l['payment_method'], $l['transaction_id']]);
    }
    fclose($out); exit;
}
?>

<?php if (!empty($error)): ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div><?php endif; ?>
<?php if (!empty($success)): ?><div class="alert alert-success"><i class="fas fa-check-circle"></i> <span><?php echo htmlspecialchars($success); ?></span></div><?php endif; ?>

<!-- Stats -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.5rem; font-weight:800; color:var(--success);">$<?php echo number_format($stats['collected'] ?? 0, 0); ?></div>
        <div style="font-size:0.75rem; color:var(--text-muted);"><?php echo date('Y'); ?> Collected</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.5rem; font-weight:800; color:var(--success);"><?php echo $stats['paid'] ?? 0; ?></div>
        <div style="font-size:0.75rem; color:var(--text-muted);">Paid</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.5rem; font-weight:800; color:var(--danger);"><?php echo $stats['unpaid'] ?? 0; ?></div>
        <div style="font-size:0.75rem; color:var(--text-muted);">Unpaid</div>
    </div>
    <div class="card" style="padding:1.2rem; text-align:center;">
        <div style="font-size:1.5rem; font-weight:800; color:var(--warning);"><?php echo $stats['pending'] ?? 0; ?></div>
        <div style="font-size:0.75rem; color:var(--text-muted);">Pending</div>
    </div>
</div>

<!-- Tabs -->
<div style="display:flex; border-bottom:2px solid var(--border); margin-bottom:1.5rem;">
    <a href="?tab=matrix&year=<?php echo $selectedYear; ?>" style="padding:0.75rem 1.5rem; text-decoration:none; font-weight:600; font-size:0.9rem; border-bottom:3px solid <?php echo $tab==='matrix'?'var(--primary)':'transparent'; ?>; color:<?php echo $tab==='matrix'?'var(--primary)':'var(--text-muted)'; ?>; margin-bottom:-2px;">
        <i class="fas fa-table"></i> Payment Matrix
    </a>
    <a href="?tab=logs&year=<?php echo $selectedYear; ?>" style="padding:0.75rem 1.5rem; text-decoration:none; font-weight:600; font-size:0.9rem; border-bottom:3px solid <?php echo $tab==='logs'?'var(--primary)':'transparent'; ?>; color:<?php echo $tab==='logs'?'var(--primary)':'var(--text-muted)'; ?>; margin-bottom:-2px;">
        <i class="fas fa-list-alt"></i> Payment Logs
    </a>
</div>

<?php if ($tab === 'matrix'): ?>
<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-money-check-alt" style="color:var(--primary);"></i> Tuition Board — <?php echo $selectedYear; ?></h3>
        <form method="GET" action="payments.php" style="display:flex; gap:0.5rem; align-items:center;">
            <input type="hidden" name="tab" value="matrix">
            <input type="text" name="msearch" class="form-control" placeholder="Search student/class/ID..." value="<?php echo htmlspecialchars($matrixSearch); ?>" style="width: 200px; padding: 0.4rem 0.8rem; font-size: 0.85rem;">
            <label style="font-weight: 600; font-size: 0.9rem; margin-left: 0.5rem;">Year:</label>
            <select name="year" class="form-control" onchange="this.form.submit()" style="width:100px; padding:0.4rem 0.8rem; font-size:0.9rem;">
                <?php for ($y = date('Y') - 3; $y <= date('Y') + 1; $y++): ?>
                    <option value="<?php echo $y; ?>" <?php echo $selectedYear==$y?'selected':''; ?>><?php echo $y; ?></option>
                <?php endfor; ?>
            </select>
            <button type="submit" class="btn btn-light btn-sm"><i class="fas fa-search"></i></button>
            <?php if (!empty($matrixSearch)): ?>
                <a href="?tab=matrix&year=<?php echo $selectedYear; ?>" class="btn btn-light btn-sm"><i class="fas fa-times"></i></a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table class="table" style="font-size:0.84rem; border-collapse:collapse;">
                <thead>
                    <tr>
                        <th style="position:sticky; left:0; background:var(--primary-light); z-index:5; border-right:1px solid var(--border);">Student</th>
                        <th>Class</th>
                        <?php foreach ($months as $lbl): ?><th style="text-align:center; border-left:1px solid var(--border);"><?php echo $lbl; ?></th><?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($students)): ?>
                        <tr><td colspan="14" style="text-align:center; padding:3rem; color:var(--text-muted);">No active students.</td></tr>
                    <?php else: foreach ($students as $row): ?>
                        <tr>
                            <td style="position:sticky; left:0; background:var(--bg-card); z-index:5; border-right:1px solid var(--border); font-weight:700;">
                                <?php echo htmlspecialchars($row['full_name']); ?><br>
                                <small style="font-family:monospace; font-size:0.7rem; color:var(--text-muted);"><?php echo htmlspecialchars($row['student_id']); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($row['class']); ?></td>
                            <?php foreach ($months as $num => $lbl):
                                $ms = $selectedYear . '-' . $num;
                                $pay = $matrix[$row['id']][$ms] ?? null;
                                $ps = $pay['status'] ?? 'Unpaid';
                                $amt = $pay['amount'] ?? 0;
                                $cls = 'status-badge ' . ($ps==='Paid'?'active':($ps==='Pending'?'warning':'inactive'));
                            ?>
                                <td style="text-align:center; border-left:1px solid var(--border); cursor:pointer;" 
                                    onclick="triggerPaymentEdit(<?php echo $row['id']; ?>, '<?php echo htmlspecialchars($row['full_name']); ?>', '<?php echo $ms; ?>', <?php echo htmlspecialchars(json_encode($pay)); ?>)">
                                    <span class="<?php echo $cls; ?>" style="padding:0.3rem 0.5rem; min-width:60px; display:inline-block; font-size:0.74rem;">
                                        <?php if ($ps==='Paid'): ?><i class="fas fa-check"></i> $<?php echo number_format($amt,0); ?>
                                        <?php elseif ($ps==='Pending'): ?><i class="fas fa-clock"></i> Pend
                                        <?php else: ?><i class="fas fa-times"></i> —<?php endif; ?>
                                    </span>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php else: ?>
<!-- Logs Tab -->
<div class="card">
    <div class="card-header"><h3 class="card-title"><i class="fas fa-list-alt" style="color:var(--primary);"></i> Payment Logs</h3></div>
    <div class="card-body" style="padding:1rem 1.5rem; border-bottom:1px solid var(--border);">
        <form method="GET" style="display:flex; flex-wrap:wrap; gap:0.75rem; align-items:flex-end;">
            <input type="hidden" name="tab" value="logs">
            <div>
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:0.2rem;">Student</label>
                <input type="text" name="lsearch" class="form-control" placeholder="Name or ID..." value="<?php echo htmlspecialchars($logSearch); ?>" style="width:200px; font-size:0.85rem; padding:0.4rem 0.8rem;">
            </div>
            <div>
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:0.2rem;">Status</label>
                <select name="lstatus" class="form-control" style="padding:0.4rem 0.8rem; font-size:0.85rem;">
                    <option value="">All</option>
                    <option value="Paid" <?php echo $logStatus==='Paid'?'selected':''; ?>>Paid</option>
                    <option value="Unpaid" <?php echo $logStatus==='Unpaid'?'selected':''; ?>>Unpaid</option>
                    <option value="Pending" <?php echo $logStatus==='Pending'?'selected':''; ?>>Pending</option>
                </select>
            </div>
            <div>
                <label style="font-size:0.8rem; font-weight:600; display:block; margin-bottom:0.2rem;">Month</label>
                <input type="month" name="lmonth" class="form-control" value="<?php echo htmlspecialchars($logMonth); ?>" style="padding:0.4rem 0.8rem; font-size:0.85rem;">
            </div>
            <button type="submit" class="btn btn-primary" style="padding:0.4rem 1rem;"><i class="fas fa-filter"></i> Filter</button>
            <a href="?tab=logs" class="btn btn-light" style="padding:0.4rem 0.8rem;">Clear</a>
        </form>
    </div>
    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table class="table" style="font-size:0.86rem;">
                <thead><tr><th>Student</th><th>Class</th><th>Month</th><th>Amount</th><th>Status</th><th>Date</th><th>Method</th><th>Ref#</th><th>Edit</th></tr></thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="9" style="text-align:center; padding:2rem; color:var(--text-muted);">No records found.</td></tr>
                    <?php else: foreach ($logs as $l): 
                        $sc = 'status-badge '.($l['status']==='Paid'?'active':($l['status']==='Pending'?'warning':'inactive')); ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($l['full_name']); ?></strong><br><small style="font-family:monospace; color:var(--text-muted);"><?php echo htmlspecialchars($l['student_id']); ?></small></td>
                            <td><?php echo htmlspecialchars($l['class']); ?></td>
                            <td><span style="font-family:monospace; font-weight:700;"><?php echo $l['payment_month']; ?></span></td>
                            <td><strong>$<?php echo number_format($l['amount'],2); ?></strong></td>
                            <td><span class="<?php echo $sc; ?>"><?php echo $l['status']; ?></span></td>
                            <td style="font-size:0.78rem;"><?php echo $l['payment_date'] ? date('d M Y', strtotime($l['payment_date'])) : '—'; ?></td>
                            <td style="font-size:0.78rem;"><?php echo htmlspecialchars($l['payment_method'] ?? '—'); ?></td>
                            <td style="font-family:monospace; font-size:0.76rem;"><?php echo htmlspecialchars($l['transaction_id'] ?? '—'); ?></td>
                            <td><button class="btn btn-light btn-sm" onclick="triggerPaymentEdit(<?php echo $l['student_user_id']; ?>, '<?php echo htmlspecialchars($l['full_name']); ?>', '<?php echo $l['payment_month']; ?>', <?php echo htmlspecialchars(json_encode($l)); ?>)"><i class="fas fa-edit"></i></button></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php $ltp = ceil($logTotal / $logLimit); if ($ltp > 1): ?>
            <div class="pagination-container" style="padding:1rem 1.5rem;">
                <div class="pagination-info"><?php echo min($logOffset+$logLimit, $logTotal); ?> of <?php echo $logTotal; ?> records</div>
                <ul class="pagination-list">
                    <?php for ($i=1;$i<=$ltp;$i++): ?>
                        <li class="pagination-item <?php echo $i===$logPage?'active':''; ?>"><a href="?tab=logs&lpage=<?php echo $i; ?>&lsearch=<?php echo urlencode($logSearch); ?>&lstatus=<?php echo urlencode($logStatus); ?>&lmonth=<?php echo urlencode($logMonth); ?>"><?php echo $i; ?></a></li>
                    <?php endfor; ?>
                </ul>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Payment Edit Modal -->
<div id="payment-modal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); z-index:999; align-items:center; justify-content:center; backdrop-filter:blur(4px);">
    <div class="card" style="width:100%; max-width:500px; margin:1rem;">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-hand-holding-usd" style="color:var(--primary);"></i> Edit Payment</h3>
            <button onclick="closePaymentModal()" style="background:none; border:none; font-size:1.25rem; color:var(--text-muted); cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
        <div class="card-body">
            <form action="payments.php?tab=<?php echo $tab; ?>&year=<?php echo $selectedYear; ?>" method="POST" autocomplete="off">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" id="modal-student-id" name="student_user_id" value="">
                <input type="hidden" id="modal-payment-month" name="payment_month" value="">
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Student</label><input type="text" id="modal-student-name" class="form-control" readonly style="background:var(--primary-light);"></div>
                    <div class="form-group"><label class="form-label">Month</label><input type="text" id="modal-billing-month" class="form-control" readonly style="background:var(--primary-light);"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Status *</label>
                        <select id="modal-status" name="status" class="form-control" required>
                            <option value="Unpaid">Unpaid</option><option value="Pending">Pending</option><option value="Paid">Paid</option>
                        </select>
                    </div>
                    <div class="form-group"><label class="form-label">Amount ($)</label><input type="number" step="0.01" min="0" id="modal-amount" name="amount" class="form-control"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Date</label><input type="date" id="modal-date" name="payment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>"></div>
                    <div class="form-group"><label class="form-label">Method</label>
                        <select id="modal-method" name="payment_method" class="form-control">
                            <option value="">— Method —</option>
                            <option value="Cash">Cash</option><option value="Mobile Money">Mobile Money</option><option value="Bank Transfer">Bank Transfer</option><option value="Card">Card</option>
                        </select>
                    </div>
                </div>
                <div class="form-group"><label class="form-label">Transaction ID</label><input type="text" id="modal-tx-id" name="transaction_id" class="form-control" placeholder="TXN…"></div>
                <div class="form-group"><label class="form-label">Notes</label><textarea id="modal-notes" name="notes" class="form-control" rows="2"></textarea></div>
                <div style="display:flex; gap:0.75rem; margin-top:1.25rem; justify-content:flex-end;">
                    <button type="button" class="btn btn-light" onclick="closePaymentModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function triggerPaymentEdit(sid, sname, month, data) {
    document.getElementById('modal-student-id').value = sid;
    document.getElementById('modal-student-name').value = sname;
    document.getElementById('modal-payment-month').value = month;
    document.getElementById('modal-billing-month').value = month;
    if (data) {
        document.getElementById('modal-status').value = data.status || 'Unpaid';
        document.getElementById('modal-amount').value = data.amount || '0.00';
        document.getElementById('modal-date').value = data.payment_date || '<?php echo date('Y-m-d'); ?>';
        document.getElementById('modal-method').value = data.payment_method || '';
        document.getElementById('modal-tx-id').value = data.transaction_id || '';
        document.getElementById('modal-notes').value = data.notes || '';
    } else {
        document.getElementById('modal-status').value = 'Unpaid';
        document.getElementById('modal-amount').value = '0.00';
        document.getElementById('modal-date').value = '<?php echo date('Y-m-d'); ?>';
        document.getElementById('modal-method').value = ''; document.getElementById('modal-tx-id').value = ''; document.getElementById('modal-notes').value = '';
    }
    document.getElementById('payment-modal').style.display = 'flex';
}
function closePaymentModal() { document.getElementById('payment-modal').style.display = 'none'; }
</script>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
