<?php
// Secure logout for Buruuj Technical School

require_once __DIR__ . '/includes/auth.php';

if (!empty($_SESSION['user_id'])) {
    $userId = $_SESSION['user_id'];

    try {
        // Clear remember token in database
        $stmt = $pdo->prepare("UPDATE users SET remember_token = NULL WHERE id = ?");
        $stmt->execute([$userId]);

        // Delete remember_me cookie
        if (isset($_COOKIE['remember_me'])) {
            setcookie('remember_me', '', time() - 3600, '/', '', false, true);
        }

        // Log logout activity before session destroy
        log_activity($pdo, 'User Logout', 'User logged out securely.');
    } catch (PDOException $e) {
        error_log("Logout database update failed: " . $e->getMessage());
    }

    // Unset all session variables
    $_SESSION = [];

    // Destroy session cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // Destroy session
    session_destroy();
}

// Redirect to login page
header("Location: /buruujbus/login.php");
exit();
?>
