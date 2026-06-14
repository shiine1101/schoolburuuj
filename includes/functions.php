<?php
// Utility functions for Buruuj Technical School

// Ensure session is started where functions are used
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Sanitize input to prevent XSS
 */
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(trim($data), ENT_QUOTES, 'UTF-8');
}

/**
 * Generate CSRF Token if not present
 */
function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF Token
 */
function validate_csrf_token($token) {
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Write action to activity log
 */
function log_activity($pdo, $action, $details = null) {
    $userId = isset($_SESSION['user_id']) ? $_SESSION['user_id'] : null;
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';

    try {
        $stmt = $pdo->prepare("INSERT INTO activity_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $action, $details, $ip]);
    } catch (PDOException $e) {
        error_log("Failed to write activity log: " . $e->getMessage());
    }
}

/**
 * Add notification for a user
 */
function add_notification($pdo, $userId, $title, $message) {
    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, title, message, is_read) VALUES (?, ?, ?, 0)");
        $stmt->execute([$userId, $title, $message]);
    } catch (PDOException $e) {
        error_log("Failed to add notification: " . $e->getMessage());
    }
}

/**
 * Add notification to all Super Admins and Managers
 */
function notify_admins_and_managers($pdo, $title, $message) {
    try {
        // Roles 1 (Super Admin) and 2 (Manager)
        $stmt = $pdo->prepare("SELECT id FROM users WHERE role_id IN (1, 2) AND status = 'Active'");
        $stmt->execute();
        $admins = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $stmtNotify = $pdo->prepare("INSERT INTO notifications (user_id, title, message, is_read) VALUES (?, ?, ?, 0)");
        foreach ($admins as $adminId) {
            $stmtNotify->execute([$adminId, $title, $message]);
        }
    } catch (PDOException $e) {
        error_log("Failed to broadcast notifications: " . $e->getMessage());
    }
}

/**
 * Auto-generate next Student ID (e.g. STU-10001)
 */
function generate_student_id($pdo) {
    try {
        $stmt = $pdo->query("SELECT student_id FROM students ORDER BY student_id DESC LIMIT 1");
        $lastId = $stmt->fetchColumn();

        if ($lastId) {
            $num = (int) substr($lastId, 4); // Strip "STU-"
            $nextNum = $num + 1;
        } else {
            $nextNum = 10001;
        }
        return 'STU-' . $nextNum;
    } catch (PDOException $e) {
        return 'STU-' . rand(10000, 99999);
    }
}

/**
 * Auto-generate next Driver ID (e.g. DRV-10001)
 */
function generate_driver_id($pdo) {
    try {
        $stmt = $pdo->query("SELECT driver_id FROM drivers ORDER BY driver_id DESC LIMIT 1");
        $lastId = $stmt->fetchColumn();

        if ($lastId) {
            $num = (int) substr($lastId, 4); // Strip "DRV-"
            $nextNum = $num + 1;
        } else {
            $nextNum = 10001;
        }
        return 'DRV-' . $nextNum;
    } catch (PDOException $e) {
        return 'DRV-' . rand(10000, 99999);
    }
}
?>
