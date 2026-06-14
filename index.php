<?php
// Root router for Buruuj Technical School

require_once __DIR__ . '/includes/auth.php';

// If logged in, redirect to correct dashboard
if (!empty($_SESSION['user_id'])) {
    redirect_to_dashboard();
} else {
    // If not logged in, show login page
    header("Location: /buruujbus/login.php");
    exit();
}
?>
