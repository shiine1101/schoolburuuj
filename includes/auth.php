<?php
// Authentication & Role-Based Access Control (RBAC) Middleware

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/functions.php';

// Try auto-login if remember_me cookie is present and session is empty
if (empty($_SESSION['user_id']) && !empty($_COOKIE['remember_me'])) {
    $token = $_COOKIE['remember_me'];
    try {
        $stmt = $pdo->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.remember_token = ? AND u.status = 'Active' LIMIT 1");
        $stmt->execute([$token]);
        $user = $stmt->fetch();

        if ($user) {
            // Restore Session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role_id'] = (int)$user['role_id'];
            $_SESSION['role_name'] = $user['role_name'];
            $_SESSION['full_name'] = $user['full_name'];

            // Log activity
            log_activity($pdo, 'Auto Login', 'User logged in via Remember Me cookie.');
        } else {
            // Invalid token, delete cookie
            setcookie('remember_me', '', time() - 3600, '/', '', false, true);
        }
    } catch (PDOException $e) {
        error_log("Remember me database query failed: " . $e->getMessage());
    }
}

/**
 * Check if the user is authenticated
 */
function check_login() {
    if (empty($_SESSION['user_id'])) {
        header("Location: /buruujbus/login.php");
        exit();
    }
}

/**
 * Enforce specific roles. If not authorized, redirect or terminate.
 * Allowed roles: array of integers (e.g. [1, 2] for Super Admin and Manager)
 */
function check_role($allowed_roles) {
    check_login();
    
    if (!in_array($_SESSION['role_id'], $allowed_roles)) {
        // Log unauthorized attempt
        global $pdo;
        log_activity($pdo, 'Unauthorized Access Attempt', 'Attempted to access restricted page. User role ID: ' . $_SESSION['role_id']);
        
        // Show permission denied message
        http_response_code(403);
        echo "<!DOCTYPE html>
        <html>
        <head>
            <title>Permission Denied - Buruuj Technical School</title>
            <link rel='icon' type='image/png' sizes='32x32' href='/buruujbus/assets/images/favicon-32.png'>
            <link rel='shortcut icon' href='/buruujbus/assets/images/favicon.ico'>
            <style>
                body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f3f4f6; color: #1f2937; display: flex; align-items: center; justify-content: center; height: 100vh; margin: 0; }
                .card { background: white; padding: 2.5rem; border-radius: 8px; box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1); text-align: center; max-width: 450px; }
                h1 { color: #dc2626; margin-top: 0; }
                p { color: #4b5563; font-size: 1.1rem; line-height: 1.5; }
                .btn { display: inline-block; margin-top: 1.5rem; padding: 0.75rem 1.5rem; background: #43c1db; color: white; text-decoration: none; border-radius: 6px; font-weight: 600; transition: background 0.2s; }
                .btn:hover { background: #1597b3; }
            </style>
        </head>
        <body>
            <div class='card'>
                <h1>Access Denied</h1>
                <p>You do not have the required permissions to view this page. If you believe this is an error, please contact your administrator.</p>
                <a href='/buruujbus/index.php' class='btn'>Back to Dashboard</a>
            </div>
        </body>
        </html>";
        exit();
    }
}

/**
 * Redirect user to their respective dashboard based on their role
 */
function redirect_to_dashboard() {
    if (empty($_SESSION['role_id'])) {
        header("Location: /buruujbus/login.php");
        exit();
    }

    switch ($_SESSION['role_id']) {
        case 1:
            header("Location: /buruujbus/admin/dashboard.php");
            break;
        case 2:
            header("Location: /buruujbus/manager/dashboard.php");
            break;
        case 3:
            header("Location: /buruujbus/driver/dashboard.php");
            break;
        case 4:
            header("Location: /buruujbus/student/dashboard.php");
            break;
        case 5:
            header("Location: /buruujbus/financial/dashboard.php");
            break;
        default:
            header("Location: /buruujbus/login.php");
            break;
    }
    exit();
}
?>
