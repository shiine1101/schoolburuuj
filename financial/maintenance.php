<?php
// Financial Officer - Maintenance Overview (read-only view)
require_once __DIR__ . '/../includes/auth.php';
check_role([5]);

$error = '';
$statusFilter = sanitize($_GET['status'] ?? '');

$reports = [];
try {
    $where = " WHERE 1=1 ";
    $params = [];
    if (!empty($statusFilter)) {
        $where .= " AND mr.status = ? ";
        $params[] = $statusFilter;
    }
    $stmt = $pdo->prepare("
        SELECT mr.*, b.bus_name, b.plate_number, u.full_name as driver_name
        FROM maintenance_reports mr
        JOIN buses b ON mr.bus_id = b.id
        LEFT JOIN users u ON mr.driver_user_id = u.id
        $where
        ORDER BY mr.status ASC, mr.reported_at DESC
    ");
    $stmt->execute($params);
    $reports = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = 'Failed to load records: ' . $e->getMessage();
}

// Summary stats
$mStats = [];
try {
    $ms = $pdo->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status='Reported' THEN 1 ELSE 0 END) as reported,
        SUM(CASE WHEN status='In Progress' THEN 1 ELSE 0 END) as in_progress,
        SUM(CASE WHEN status='Resolved' THEN 1 ELSE 0 END) as resolved
        FROM maintenance_reports");
    $mStats = $ms->fetch();
} catch (PDOException $e) {}

include_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Fleet Maintenance Overview</h1>
        <p style="color: var(--text-muted); font-size: 0.95rem;">View all reported breakdowns and maintenance issues across the fleet.</p>
    </div>
    <div class="page-actions">
        <form method="GET" style="display:flex; gap:0.5rem;">
            <select name="status" class="form-control" onchange="this.form.submit()" style="padding:0.4rem 0.8rem; font-size:0.85rem;">
                <option value="">All Status</option>
                <option value="Reported" <?php echo $statusFilter==='Reported'?'selected':''; ?>>Reported</option>
                <option value="In Progress" <?php echo $statusFilter==='In Progress'?'selected':''; ?>>In Progress</option>
                <option value="Resolved" <?php echo $statusFilter==='Resolved'?'selected':''; ?>>Resolved</option>
            </select>
        </form>
    </div>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle"></i> <span><?php echo htmlspecialchars($error); ?></span></div>
<?php endif; ?>

<!-- Stats -->
<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
    <div class="card" style="padding:1.25rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800;"><?php echo $mStats['total'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Total Reports</div>
    </div>
    <div class="card" style="padding:1.25rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--danger);"><?php echo $mStats['reported'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Reported</div>
    </div>
    <div class="card" style="padding:1.25rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--warning);"><?php echo $mStats['in_progress'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">In Progress</div>
    </div>
    <div class="card" style="padding:1.25rem; text-align:center;">
        <div style="font-size:1.6rem; font-weight:800; color:var(--success);"><?php echo $mStats['resolved'] ?? 0; ?></div>
        <div style="font-size:0.78rem; color:var(--text-muted);">Resolved</div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-clipboard-list" style="color:var(--primary);"></i> Maintenance Reports</h3>
    </div>
    <div class="card-body" style="padding:0;">
        <div class="table-responsive">
            <table class="table" style="font-size:0.86rem;">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Bus</th>
                        <th>Driver</th>
                        <th>Type</th>
                        <th>Priority</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Resolved</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($reports)): ?>
                        <tr>
                            <td colspan="8" style="text-align:center; padding:3rem; color:var(--text-muted);">
                                <i class="fas fa-check-circle" style="font-size:2rem; display:block; margin-bottom:0.75rem; color:var(--success);"></i>
                                No maintenance issues found.
                            </td>
                        </tr>
                    <?php else: foreach ($reports as $r):
                        $statusCls = $r['status']==='Resolved' ? 'active' : ($r['status']==='In Progress' ? 'warning' : 'inactive');
                        $prioCls = $r['priority']==='Low' ? 'active' : ($r['priority']==='Medium' ? 'warning' : 'inactive');
                    ?>
                        <tr>
                            <td style="white-space:nowrap; font-size:0.78rem;"><?php echo date('d M Y H:i', strtotime($r['reported_at'])); ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($r['bus_name']); ?></strong><br>
                                <span style="font-family:monospace; font-size:0.72rem; color:var(--text-muted);"><?php echo htmlspecialchars($r['plate_number']); ?></span>
                            </td>
                            <td><?php echo htmlspecialchars($r['driver_name'] ?? '—'); ?></td>
                            <td><span class="status-badge" style="background:var(--primary-light); color:var(--primary);"><?php echo htmlspecialchars($r['report_type']); ?></span></td>
                            <td><span class="status-badge <?php echo $prioCls; ?>"><?php echo htmlspecialchars($r['priority']); ?></span></td>
                            <td style="max-width:200px; text-overflow:ellipsis; overflow:hidden; white-space:nowrap;" title="<?php echo htmlspecialchars($r['description']); ?>">
                                <?php echo htmlspecialchars($r['description']); ?>
                            </td>
                            <td><span class="status-badge <?php echo $statusCls; ?>"><?php echo htmlspecialchars($r['status']); ?></span></td>
                            <td style="font-size:0.78rem; color:var(--text-muted);">
                                <?php echo $r['resolved_at'] ? date('d M Y', strtotime($r['resolved_at'])) : '—'; ?>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include_once __DIR__ . '/../includes/footer.php'; ?>
