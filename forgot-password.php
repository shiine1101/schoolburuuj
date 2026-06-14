<?php
// Forgot Password recovery flow for Buruuj Technical School

require_once __DIR__ . '/includes/auth.php';

$error = '';
$success = '';
$step = 1; // 1 = Email submission, 2 = Simulated Password Reset
$email = '';

// Generate CSRF token
$csrf_token = generate_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $post_token = $_POST['csrf_token'] ?? '';

    if (!validate_csrf_token($post_token)) {
        $error = 'Security validation failed. Please try again.';
    } elseif ($action === 'submit_email') {
        $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);

        if (empty($email)) {
            $error = 'Please enter your email address.';
        } else {
            try {
                // Verify email exists in DB
                $stmt = $pdo->prepare("SELECT id, full_name FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user) {
                    $step = 2; // Transition to reset form
                    $success = "User found! [DEMO MODE] Password reset email link simulated for: " . htmlspecialchars($email) . ". You can now update your password directly below.";
                    // Keep email in session for password reset authorization
                    $_SESSION['reset_email'] = $email;
                } else {
                    $error = 'No account found with that email address.';
                }
            } catch (PDOException $e) {
                error_log("Forgot password lookup failed: " . $e->getMessage());
                $error = 'System error. Please try again.';
            }
        }
    } elseif ($action === 'reset_password') {
        $email = $_SESSION['reset_email'] ?? '';
        $new_pass = $_POST['new_password'] ?? '';
        $confirm_pass = $_POST['confirm_password'] ?? '';

        if (empty($email)) {
            $error = 'Session expired. Please start over.';
            $step = 1;
        } elseif (strlen($new_pass) < 6) {
            $error = 'Password must be at least 6 characters long.';
            $step = 2;
        } elseif ($new_pass !== $confirm_pass) {
            $error = 'Passwords do not match.';
            $step = 2;
        } else {
            try {
                // Update password in DB
                $hashed = password_hash($new_pass, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ?, remember_token = NULL WHERE email = ?");
                $stmt->execute([$hashed, $email]);

                $success = 'Password has been reset successfully! You can now log in.';
                unset($_SESSION['reset_email']);
                $step = 1; // Back to step 1
                $email = '';
            } catch (PDOException $e) {
                error_log("Failed to update password: " . $e->getMessage());
                $error = 'Failed to reset password. Please try again.';
                $step = 2;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Buruuj Technical School</title>
    <link rel="icon" type="image/png" sizes="32x32" href="/buruujbus/assets/images/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/buruujbus/assets/images/favicon-16.png">
    <link rel="shortcut icon" href="/buruujbus/assets/images/favicon.ico">
    <link rel="apple-touch-icon" href="/buruujbus/assets/images/buruuj-logo.png">
    <link rel="stylesheet" href="/buruujbus/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body style="background-color: var(--bg-app); display: flex; align-items: center; justify-content: center; min-height: 100vh; padding: 1rem;">
    <div class="card" style="width: 100%; max-width: 450px; padding: 2.5rem; box-shadow: var(--shadow-lg);">
        <div style="text-align: center; margin-bottom: 2rem;">
            <a href="/buruujbus/login.php" class="reset-brand">
                <img src="/buruujbus/assets/images/buruuj-logo.png" alt="Buruuj Technical School logo">
                <span>Buruuj Technical <span class="brand-yellow">School</span></span>
            </a>
            <h3 style="margin-top: 1rem; font-size: 1.5rem; font-weight: 700;">Password Recovery</h3>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.25rem;">
                <?php echo $step === 1 ? 'Enter your email to search for your account.' : 'Set your new password.'; ?>
            </p>
        </div>

        <?php if (!empty($error)): ?>
            <div class="alert alert-danger" id="reset-error-alert">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($success)): ?>
            <div class="alert alert-success" id="reset-success-alert">
                <i class="fas fa-check-circle"></i>
                <span><?php echo htmlspecialchars($success); ?></span>
            </div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <!-- STEP 1: Enter email -->
            <form action="forgot-password.php" method="POST" autocomplete="off" id="email-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="action" value="submit_email">

                <div class="form-group">
                    <label for="email" class="form-label">Email Address</label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="name@domain.com" required value="<?php echo htmlspecialchars($email); ?>">
                </div>

                <button type="submit" class="btn btn-primary" style="width: 100%; margin-top: 1.5rem; padding: 0.85rem;" id="submit-email-btn">
                    <i class="fas fa-search"></i> Search Account
                </button>
            </form>
        <?php else: ?>
            <!-- STEP 2: Reset Password (Demo Mode) -->
            <form action="forgot-password.php" method="POST" autocomplete="off" id="reset-form">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">
                <input type="hidden" name="action" value="reset_password">

                <div class="form-group">
                    <label for="new_password" class="form-label">New Password</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" placeholder="Minimum 6 characters" required>
                </div>

                <div class="form-group">
                    <label for="confirm_password" class="form-label">Confirm Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" placeholder="Re-type password" required>
                </div>

                <button type="submit" class="btn btn-secondary" style="width: 100%; margin-top: 1.5rem; padding: 0.85rem;" id="submit-reset-btn">
                    <i class="fas fa-key"></i> Update Password
                </button>
            </form>
        <?php endif; ?>

        <div style="margin-top: 1.5rem; text-align: center; font-size: 0.85rem;">
            <a href="/buruujbus/login.php" style="color: var(--text-muted); text-decoration: none; font-weight: 600;">
                <i class="fas fa-arrow-left"></i> Back to Sign In
            </a>
        </div>
    </div>
</body>
</html>
