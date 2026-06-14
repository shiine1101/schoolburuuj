<?php
// Financial Officer Dashboard
require_once __DIR__ . '/../includes/auth.php';
check_role([5]);

// Stats
$stats = [];
try {
    $currentMonth = date('Y-m');
    $stmtStats = $pdo->query("
        SELECT 
            (SELECT COUNT(*) FROM users WHERE role_id=4 AND status='Active') as total_students,
            (SELECT COUNT(*) FROM payments WHERE payment_month='$currentMonth' AND status='Paid') as paid_this_month,
            (SELECT COUNT(*) FROM payments WHERE payment_month='$currentMonth' AND status='Unpaid') as unpaid_this_month,
            (SELECT SUM(amount) FROM payments WHERE payment_month='$currentMonth' AND status='Paid') as collected_this_month,
            (SELECT COUNT(*) FROM maintenance_reports WHERE status != 'Resolved') as open_maintenance
    ");
    $stats = $stmtStats->fetch();
} catch (PDOException $e) {}

// Recent payment logs
$recentPayments = [];
try {
    $stmtRecent = $pdo->query("
        SELECT p.*, u.full_name, s.student_id
        FROM payments p 
        JOIN users u ON p.student_user_id = u.id
        JOIN students s ON u.id = s.user_id
        WHERE p.status = 'Paid'
        ORDER BY p.updated_at DESC LIMIT 8
    ");
    $recentPayments = $stmtRecent->fetchAll();
} catch (PDOException $e) {}

// Unpaid this month
$unpaidStudents = [];
try {
    $stmtUnpaid = $pdo->query("
        SELECT u.full_name, s.student_id, s.class, p.payment_month, p.amount
        FROM payments p
        JOIN users u ON p.student_user_id = u.id
        JOIN students s ON u.id = s.user_id
        WHERE p.payment_month = '$currentMonth' AND p.status = 'Unpaid'
        ORDER BY u.full_name ASC LIMIT 8
    ");
    $unpaidStudents = $stmtUnpaid->fetchAll();
} catch (PDOException $e) {}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Financial Dashboard</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">Overview of payments, collections, and financial health for <?php echo date('F Y'); ?>.</p>
    </div>
    <div class="page-actions">
        <span style="font-size:0.85rem; color:var(--text-muted);">
            <i class="fas fa-calendar-alt"></i> <?php echo date('D, d M Y'); ?>
        </span>
    </div>
</div>

<!-- Stats Cards -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="padding: 1.4rem; display: flex; align-items: center; gap: 1rem;">
        <div style="width:48px; height:48px; border-radius:12px; background:var(--primary-light); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-user-graduate" style="color:var(--primary); font-size:1.2rem;"></i>
        </div>
        <div>
            <div style="font-size:1.7rem; font-weight:800; line-height:1;"><?php echo $stats['total_students'] ?? 0; ?></div>
            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;">Active Students</div>
        </div>
    </div>
    <div class="card" style="padding: 1.4rem; display: flex; align-items: center; gap: 1rem;">
        <div style="width:48px; height:48px; border-radius:12px; background:rgba(74,222,128,0.15); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-check-circle" style="color:var(--success); font-size:1.2rem;"></i>
        </div>
        <div>
            <div style="font-size:1.7rem; font-weight:800; line-height:1; color:var(--success);"><?php echo $stats['paid_this_month'] ?? 0; ?></div>
            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;">Paid This Month</div>
        </div>
    </div>
    <div class="card" style="padding: 1.4rem; display: flex; align-items: center; gap: 1rem;">
        <div style="width:48px; height:48px; border-radius:12px; background:rgba(248,113,113,0.15); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-times-circle" style="color:var(--danger); font-size:1.2rem;"></i>
        </div>
        <div>
            <div style="font-size:1.7rem; font-weight:800; line-height:1; color:var(--danger);"><?php echo $stats['unpaid_this_month'] ?? 0; ?></div>
            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;">Unpaid This Month</div>
        </div>
    </div>
    <div class="card" style="padding: 1.4rem; display: flex; align-items: center; gap: 1rem;">
        <div style="width:48px; height:48px; border-radius:12px; background:rgba(74,222,128,0.15); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-dollar-sign" style="color:var(--success); font-size:1.2rem;"></i>
        </div>
        <div>
            <div style="font-size:1.7rem; font-weight:800; line-height:1; color:var(--success);">$<?php echo number_format($stats['collected_this_month'] ?? 0, 0); ?></div>
            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;">Collected This Month</div>
        </div>
    </div>
    <div class="card" style="padding: 1.4rem; display: flex; align-items: center; gap: 1rem;">
        <div style="width:48px; height:48px; border-radius:12px; background:rgba(251,191,36,0.15); display:flex; align-items:center; justify-content:center; flex-shrink:0;">
            <i class="fas fa-tools" style="color:var(--warning); font-size:1.2rem;"></i>
        </div>
        <div>
            <div style="font-size:1.7rem; font-weight:800; line-height:1; color:var(--warning);"><?php echo $stats['open_maintenance'] ?? 0; ?></div>
            <div style="font-size:0.78rem; color:var(--text-muted); margin-top:0.2rem;">Open Maintenance</div>
        </div>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem;">
    <!-- Recent Payments -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-check-circle" style="color:var(--success);"></i> Recent Payments</h3>
            <a href="/buruujbus/financial/payments.php?tab=logs" class="btn btn-light btn-sm">View All</a>
        </div>
        <div class="card-body" style="padding:0;">
            <table class="table" style="font-size:0.85rem;">
                <thead><tr><th>Student</th><th>Month</th><th>Amount</th><th>Date</th></tr></thead>
                <tbody>
                    <?php if (empty($recentPayments)): ?>
                        <tr><td colspan="4" style="text-align:center; padding:1.5rem; color:var(--text-muted);">No payments recorded yet.</td></tr>
                    <?php else: foreach ($recentPayments as $p): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($p['full_name']); ?></strong><br><small style="font-family:monospace; color:var(--text-muted);"><?php echo htmlspecialchars($p['student_id']); ?></small></td>
                            <td><span style="font-family:monospace; font-weight:700;"><?php echo htmlspecialchars($p['payment_month']); ?></span></td>
                            <td><strong style="color:var(--success);">$<?php echo number_format($p['amount'],2); ?></strong></td>
                            <td style="font-size:0.78rem; color:var(--text-muted);"><?php echo $p['payment_date'] ? date('d M', strtotime($p['payment_date'])) : '—'; ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Unpaid This Month -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-exclamation-triangle" style="color:var(--danger);"></i> Unpaid — <?php echo date('M Y'); ?></h3>
            <a href="/buruujbus/financial/payments.php?tab=logs&lstatus=Unpaid&lmonth=<?php echo date('Y-m'); ?>" class="btn btn-light btn-sm">View All</a>
        </div>
        <div class="card-body" style="padding:0;">
            <table class="table" style="font-size:0.85rem;">
                <thead><tr><th>Student</th><th>Class</th><th>Action</th></tr></thead>
                <tbody>
                    <?php if (empty($unpaidStudents)): ?>
                        <tr><td colspan="3" style="text-align:center; padding:1.5rem; color:var(--success);">✓ All students paid this month!</td></tr>
                    <?php else: foreach ($unpaidStudents as $s): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($s['full_name']); ?></strong><br><small style="font-family:monospace; color:var(--text-muted);"><?php echo htmlspecialchars($s['student_id']); ?></small></td>
                            <td><?php echo htmlspecialchars($s['class']); ?></td>
                            <td><span class="status-badge inactive">Unpaid</span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
