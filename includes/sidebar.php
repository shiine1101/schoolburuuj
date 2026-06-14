<?php
// Layout Sidebar for Buruuj Technical School

$currentRole = $_SESSION['role_id'] ?? 4;
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));
?>
<aside class="sidebar" id="sidebar">
    <!-- Brand / Logo Area -->
    <div class="sidebar-brand">
        <a href="/buruujbus/index.php" class="brand-link">
            <span class="brand-logo">
                <img src="/buruujbus/assets/images/buruuj-logo.png" alt="Buruuj Technical School logo">
            </span>
            <span class="brand-text">Buruuj Technical <span class="brand-yellow">School</span></span>
        </a>
    </div>

    <!-- Navigation Menu Lists -->
    <ul class="sidebar-menu">
        <?php if ($currentRole === 1): // Super Admin Menu ?>
            <li class="sidebar-item <?php echo ($currentPage === 'dashboard.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/dashboard.php" class="sidebar-link">
                    <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'students.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/students.php" class="sidebar-link">
                    <i class="fas fa-user-graduate"></i> <span>Students</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'attendance.php') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/attendance.php" class="sidebar-link">
                    <i class="fas fa-clipboard-check"></i> <span>Attendance</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'drivers.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/drivers.php" class="sidebar-link">
                    <i class="fas fa-id-card"></i> <span>Drivers</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'buses.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/buses.php" class="sidebar-link">
                    <i class="fas fa-bus"></i> <span>Buses</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'tracking.php') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/tracking.php" class="sidebar-link">
                    <i class="fas fa-map-location-dot"></i> <span>Tracking</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'payments.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/payments.php" class="sidebar-link">
                    <i class="fas fa-money-bill-wave"></i> <span>Payments</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'maintenance.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/maintenance.php" class="sidebar-link">
                    <i class="fas fa-tools"></i> <span>Maintenance</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'reports.php') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/reports.php" class="sidebar-link">
                    <i class="fas fa-file-invoice"></i> <span>Reports</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'settings.php' && $currentDir === 'admin') ? 'active' : ''; ?>">
                <a href="/buruujbus/admin/settings.php" class="sidebar-link">
                    <i class="fas fa-sliders"></i> <span>Settings</span>
                </a>
            </li>

        <?php elseif ($currentRole === 2): // Manager Menu ?>
            <li class="sidebar-item <?php echo ($currentPage === 'dashboard.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/dashboard.php" class="sidebar-link">
                    <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'students.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/students.php" class="sidebar-link">
                    <i class="fas fa-user-graduate"></i> <span>Students</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'attendance.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/attendance.php" class="sidebar-link">
                    <i class="fas fa-clipboard-check"></i> <span>Attendance</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'drivers.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/drivers.php" class="sidebar-link">
                    <i class="fas fa-id-card"></i> <span>Drivers</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'buses.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/buses.php" class="sidebar-link">
                    <i class="fas fa-bus"></i> <span>Buses</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'tracking.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/tracking.php" class="sidebar-link">
                    <i class="fas fa-map-location-dot"></i> <span>Tracking</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'maintenance.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/maintenance.php" class="sidebar-link">
                    <i class="fas fa-tools"></i> <span>Maintenance</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'reports.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/reports.php" class="sidebar-link">
                    <i class="fas fa-file-invoice"></i> <span>Reports</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'settings.php' && $currentDir === 'manager') ? 'active' : ''; ?>">
                <a href="/buruujbus/manager/settings.php" class="sidebar-link">
                    <i class="fas fa-sliders"></i> <span>Settings</span>
                </a>
            </li>

        <?php elseif ($currentRole === 3): // Driver Menu ?>
            <li class="sidebar-item <?php echo ($currentPage === 'dashboard.php' && $currentDir === 'driver') ? 'active' : ''; ?>">
                <a href="/buruujbus/driver/dashboard.php" class="sidebar-link">
                    <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'bus.php') ? 'active' : ''; ?>">
                <a href="/buruujbus/driver/bus.php" class="sidebar-link">
                    <i class="fas fa-bus"></i> <span>My Bus</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'students.php' && $currentDir === 'driver') ? 'active' : ''; ?>">
                <a href="/buruujbus/driver/students.php" class="sidebar-link">
                    <i class="fas fa-user-graduate"></i> <span>Assigned Students</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'maintenance.php' && $currentDir === 'driver') ? 'active' : ''; ?>">
                <a href="/buruujbus/driver/maintenance.php" class="sidebar-link">
                    <i class="fas fa-tools"></i> <span>Maintenance Logs</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'live_tracking.php') ? 'active' : ''; ?>">
                <a href="/buruujbus/driver/live_tracking.php" class="sidebar-link">
                    <i class="fas fa-map-location-dot"></i> <span>Live Tracking</span>
                </a>
            </li>

        <?php elseif ($currentRole === 4): // Student Menu ?>
            <li class="sidebar-item <?php echo ($currentPage === 'dashboard.php' && $currentDir === 'student') ? 'active' : ''; ?>">
                <a href="/buruujbus/student/dashboard.php" class="sidebar-link">
                    <i class="fas fa-school"></i> <span>My Bus Route</span>
                </a>
            </li>

        <?php elseif ($currentRole === 5): // Financial Officer Menu ?>
            <li class="sidebar-item <?php echo ($currentPage === 'dashboard.php' && $currentDir === 'financial') ? 'active' : ''; ?>">
                <a href="/buruujbus/financial/dashboard.php" class="sidebar-link">
                    <i class="fas fa-chart-pie"></i> <span>Dashboard</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'payments.php' && $currentDir === 'financial') ? 'active' : ''; ?>">
                <a href="/buruujbus/financial/payments.php" class="sidebar-link">
                    <i class="fas fa-money-bill-wave"></i> <span>Payments</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'maintenance.php' && $currentDir === 'financial') ? 'active' : ''; ?>">
                <a href="/buruujbus/financial/maintenance.php" class="sidebar-link">
                    <i class="fas fa-tools"></i> <span>Maintenance</span>
                </a>
            </li>
            <li class="sidebar-item <?php echo ($currentPage === 'settings.php' && $currentDir === 'financial') ? 'active' : ''; ?>">
                <a href="/buruujbus/financial/settings.php" class="sidebar-link">
                    <i class="fas fa-sliders"></i> <span>Settings</span>
                </a>
            </li>
        <?php endif; ?>

    </ul>

    <!-- Footer of Sidebar -->
    <div class="sidebar-footer">
        <a href="/buruujbus/logout.php" class="sidebar-link" style="color: #fca5a5; font-weight: 600;">
            <i class="fas fa-sign-out-alt"></i> <span>Log Out</span>
        </a>
    </div>
</aside>
