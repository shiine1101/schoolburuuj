<?php
// Layout Header for Buruuj Technical School
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/../config/maps.php';

// Prevent direct script execution without session
check_login();

// Current user details
$currentUserEmail = $_SESSION['email'] ?? '';
$currentUserRole = $_SESSION['role_id'] ?? 4;
$currentUserRoleName = $_SESSION['role_name'] ?? 'Student';
$currentUserName = $_SESSION['full_name'] ?? 'User';

// We can fetch user's profile photo depending on their role
$profilePhoto = '/buruujbus/assets/images/default-avatar.svg'; // default fallback
try {
    if ($currentUserRole === 4) { // Student
        $stmtPhoto = $pdo->prepare("SELECT profile_photo FROM students WHERE user_id = ? LIMIT 1");
        $stmtPhoto->execute([$_SESSION['user_id']]);
        $photo = $stmtPhoto->fetchColumn();
        if ($photo && file_exists(__DIR__ . '/../' . $photo)) {
            $profilePhoto = '/buruujbus/' . $photo;
        }
    } elseif ($currentUserRole === 3) { // Driver
        $stmtPhoto = $pdo->prepare("SELECT driver_photo FROM drivers WHERE user_id = ? LIMIT 1");
        $stmtPhoto->execute([$_SESSION['user_id']]);
        $photo = $stmtPhoto->fetchColumn();
        if ($photo && file_exists(__DIR__ . '/../' . $photo)) {
            $profilePhoto = '/buruujbus/' . $photo;
        }
    }
} catch (PDOException $e) {
    error_log("Failed to load header avatar: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Buruuj Technical School</title>
    
    <!-- CSS Dependencies -->
    <link rel="icon" type="image/png" sizes="32x32" href="/buruujbus/assets/images/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/buruujbus/assets/images/favicon-16.png">
    <link rel="shortcut icon" href="/buruujbus/assets/images/favicon.ico">
    <link rel="apple-touch-icon" href="/buruujbus/assets/images/buruuj-logo.png">
    <link rel="stylesheet" href="/buruujbus/assets/css/style.css?v=<?php echo filemtime(__DIR__ . '/../assets/css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Leaflet.js Mapping Library (OpenStreetMap) -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet.draw/1.0.4/leaflet.draw.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet.draw/1.0.4/leaflet.draw.js"></script>
    <script>
        window.BURUUG_GOOGLE_MAPS_ENABLED = <?php echo GOOGLE_MAPS_API_KEY !== '' ? 'true' : 'false'; ?>;
        window.BURUUG_SCHOOL_LOCATION = {
            name: <?php echo json_encode(SCHOOL_NAME); ?>,
            latitude: <?php echo json_encode(SCHOOL_LATITUDE); ?>,
            longitude: <?php echo json_encode(SCHOOL_LONGITUDE); ?>
        };
    </script>
    <?php if (GOOGLE_MAPS_API_KEY !== ''): ?>
        <script src="https://maps.googleapis.com/maps/api/js?key=<?php echo urlencode(GOOGLE_MAPS_API_KEY); ?>&libraries=places,drawing,geometry"></script>
    <?php endif; ?>
</head>
<body>
    <div class="app-container">
        
        <!-- Sidebar Navigation -->
        <?php include_once __DIR__ . '/sidebar.php'; ?>
        
        <div class="main-wrapper">
            
            <!-- Navbar Header -->
            <header class="app-header">
                <div class="header-left">
                    <button class="menu-toggle" id="menu-toggle" aria-label="Toggle Navigation Menu">
                        <i class="fas fa-bars"></i>
                    </button>
                    
                    <?php if (in_array($currentUserRole, [1, 2])): // Only Admin and Manager see global search ?>
                        <div class="search-container">
                            <span class="search-icon"><i class="fas fa-search"></i></span>
                            <input type="text" id="global-search" class="search-input" placeholder="Search students, drivers, buses..." autocomplete="off">
                            <div class="search-results-box" id="search-results"></div>
                        </div>
                    <?php endif; ?>
                </div>
                
                <div class="header-right">
                    <!-- Dark Mode Switcher -->
                    <button class="icon-btn" id="dark-mode-toggle" title="Toggle Dark/Light Mode" aria-label="Toggle Dark Mode">
                        <i class="fas fa-moon"></i>
                    </button>
                    
                    <!-- Notification Bell -->
                    <div style="position: relative;">
                        <button class="icon-btn" id="notification-btn" title="View Notifications" aria-label="View Notifications">
                            <i class="fas fa-bell"></i>
                            <span class="badge" id="notification-badge" style="display: none;">0</span>
                        </button>
                        
                        <!-- Notification Dropdown Menu -->
                        <div class="dropdown-menu" id="notification-dropdown">
                            <div class="dropdown-header">
                                <strong style="font-weight: 700; color: var(--primary);">Notifications</strong>
                            </div>
                            <ul class="dropdown-list" id="notification-list">
                                <!-- Loaded dynamically via AJAX -->
                            </ul>
                            <div class="dropdown-footer">
                                <!-- Standard anchor link style inside dropdown footer -->
                                <a href="#">Notifications Log</a>
                            </div>
                        </div>
                    </div>
                    
                    <!-- User Profile Trigger -->
                    <div style="position: relative;">
                        <div class="user-menu" id="user-menu-trigger">
                            <img src="<?php echo $profilePhoto; ?>" alt="Profile avatar" class="user-avatar">
                            <div class="user-details" style="display: flex; flex-direction: column;">
                                <span class="user-name"><?php echo htmlspecialchars($currentUserName); ?></span>
                                <span class="user-role"><?php echo htmlspecialchars($currentUserRoleName); ?></span>
                            </div>
                            <i class="fas fa-chevron-down" style="font-size: 0.8rem; color: var(--text-muted);"></i>
                        </div>
                        
                        <!-- User Action Dropdown -->
                        <div class="dropdown-menu" id="user-dropdown" style="width: 200px;">
                            <a href="<?php
                                if ($currentUserRole === 1) echo '/buruujbus/admin/settings.php';
                                elseif ($currentUserRole === 2) echo '/buruujbus/manager/settings.php';
                                elseif ($currentUserRole === 3) echo '/buruujbus/driver/dashboard.php';
                                elseif ($currentUserRole === 5) echo '/buruujbus/financial/settings.php';
                                else echo '/buruujbus/student/dashboard.php';
                            ?>" class="dropdown-item-link" style="border-bottom: 1px solid var(--border); padding: 0.8rem 1rem;">
                                <span><i class="fas fa-user-cog" style="margin-right: 0.5rem; color: var(--primary);"></i> Settings</span>
                            </a>
                            <a href="/buruujbus/logout.php" class="dropdown-item-link" style="padding: 0.8rem 1rem; color: var(--danger);">
                                <span><i class="fas fa-sign-out-alt" style="margin-right: 0.5rem;"></i> Log Out</span>
                            </a>
                        </div>
                    </div>
                </div>
            </header>
            
            <!-- Main Content Container -->
            <main class="app-content">
