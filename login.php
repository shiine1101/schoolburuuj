<?php
// Unified Login System for Buruuj Technical School

require_once __DIR__ . '/includes/auth.php';

// If already logged in, redirect straight to dashboard
if (!empty($_SESSION['user_id'])) {
    redirect_to_dashboard();
}

$error = '';
$success = '';

// Generate CSRF token
$csrf_token = generate_csrf_token();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = filter_var($_POST['email'] ?? '', FILTER_SANITIZE_EMAIL);
    $password = $_POST['password'] ?? '';
    $remember = isset($_POST['remember']);
    $post_token = $_POST['csrf_token'] ?? '';

    // Verify CSRF Token
    if (!validate_csrf_token($post_token)) {
        $error = 'Security validation failed. Please refresh and try again.';
    } elseif (empty($email) || empty($password)) {
        $error = 'Please fill in all fields.';
    } else {
        try {
            // Find active user
            $stmt = $pdo->prepare("SELECT u.*, r.name as role_name FROM users u JOIN roles r ON u.role_id = r.id WHERE u.email = ? LIMIT 1");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && $user['status'] === 'Inactive') {
                $error = 'Your account has been deactivated. Please contact your administrator.';
            } elseif ($user && password_verify($password, $user['password'])) {
                // Regenerate session ID for security
                session_regenerate_id(true);

                // Set session data
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role_id'] = (int)$user['role_id'];
                $_SESSION['role_name'] = $user['role_name'];
                $_SESSION['full_name'] = $user['full_name'];

                // Handle Remember Me
                if ($remember) {
                    $token = bin2hex(random_bytes(32));
                    // Update database
                    $stmtToken = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                    $stmtToken->execute([$token, $user['id']]);

                    // Set cookie valid for 30 days
                    setcookie(
                        'remember_me',
                        $token,
                        time() + (30 * 24 * 60 * 60),
                        '/',
                        '',
                        false, // Set to true if running on HTTPS
                        true  // HttpOnly
                    );
                }

                // Log Activity
                log_activity($pdo, 'User Login', 'Successful login from IP address.');

                // Add notification
                add_notification($pdo, $user['id'], 'Login Successful', 'Welcome back to Buruuj Technical School!');

                // Redirect to dashboard
                redirect_to_dashboard();
            } else {
                // Fail - increment attempts or generic message
                $error = 'Invalid email address or password.';
                // Log failed attempt
                log_activity($pdo, 'Failed Login Attempt', "Attempted email: $email");
            }
        } catch (PDOException $e) {
            error_log("Login query error: " . $e->getMessage());
            $error = 'A system error occurred. Please try again later.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Buruuj Technical School</title>
    <!-- Stylesheets -->
    <link rel="icon" type="image/png" sizes="32x32" href="/buruujbus/assets/images/favicon-32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/buruujbus/assets/images/favicon-16.png">
    <link rel="shortcut icon" href="/buruujbus/assets/images/favicon.ico">
    <link rel="apple-touch-icon" href="/buruujbus/assets/images/buruuj-logo.png">
    <link rel="stylesheet" href="/buruujbus/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="login-container">
        <main class="login-main">
            <div class="login-card">
                <div class="login-logo-wrap">
                    <img src="/buruujbus/assets/images/buruuj-logo.png" alt="Buruuj Technical School logo" class="login-logo">
                </div>
                <h1 class="login-brand">Buruuj Technical School</h1>
                <h2 class="login-title">Login</h2>
                <p class="login-subtitle">Enter your account details to continue.</p>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger" id="login-error-alert">
                        <i class="fas fa-exclamation-circle"></i>
                        <span><?php echo htmlspecialchars($error); ?></span>
                    </div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success" id="login-success-alert">
                        <i class="fas fa-check-circle"></i>
                        <span><?php echo htmlspecialchars($success); ?></span>
                    </div>
                <?php endif; ?>

                <form action="login.php" method="POST" autocomplete="off" id="login-form">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrf_token); ?>">

                    <div class="form-group login-field">
                        <label for="email" class="form-label">Email Address</label>
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="email" name="email" class="form-control" placeholder="name@domain.com" required value="<?php echo htmlspecialchars($email ?? ''); ?>">
                    </div>

                    <div class="form-group login-field">
                        <label for="password" class="form-label">Password</label>
                        <i class="fas fa-lock"></i>
                        <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" required>
                    </div>

                    <div class="login-options">
                        <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                            <input type="checkbox" name="remember" style="accent-color: var(--primary);"> Remember Me
                        </label>
                        <a href="forgot-password.php" id="forgot-password-link">Forgot Password?</a>
                    </div>

                    <button type="submit" class="btn btn-primary login-submit" id="login-submit-btn">
                        <i class="fas fa-sign-in-alt"></i> Login
                    </button>
                </form>

                <div class="login-demo">
                    <p>Demo Accounts:</p>
                    <p style="margin-top: 0.5rem;">Admin: <strong>admin@buruug.com</strong> | admin123</p>
                    <p>Driver: <strong>driver@buruug.com</strong> | driver123</p>
                </div>
            </div>
        </main>
    </div>
</body>
</html>
