<?php
// API Endpoint to fetch and update user notifications
// Method: GET or POST

header('Content-Type: application/json');

require_once __DIR__ . '/../includes/auth.php';

// Enforce login
if (empty($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$userId = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        // Retrieve last 10 notifications for user
        $stmt = $pdo->prepare("SELECT id, title, message, is_read, DATE_FORMAT(created_at, '%b %d, %H:%i') as created_at 
                               FROM notifications 
                               WHERE user_id = ? 
                               ORDER BY created_at DESC, id DESC LIMIT 10");
        $stmt->execute([$userId]);
        $notifications = $stmt->fetchAll();
        echo json_encode($notifications);
    } catch (PDOException $e) {
        error_log("Failed to fetch notifications: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Database reading error']);
    }
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_GET['action'] ?? '';
    
    if ($action === 'mark_read') {
        try {
            // Update all as read for user
            $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
            $stmt->execute([$userId]);
            echo json_encode(['success' => true]);
        } catch (PDOException $e) {
            error_log("Failed to mark notifications read: " . $e->getMessage());
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database update failure']);
        }
    } else {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
}
?>
