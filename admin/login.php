<?php
/**
 * Administrator Login
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// If already authenticated, redirect directly to the dashboard
if (is_admin_logged_in()) {
    header('Location: dashboard.php');
    exit;
}

$errorMessage = '';
$emailInput = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!verify_csrf_token($submittedToken)) {
        $errorMessage = 'Security validation failed (invalid CSRF token). Please try submitting the form again.';
    } else {
        $emailInput = trim($_POST['email'] ?? '');
        $passwordInput = $_POST['password'] ?? '';

        if (empty($emailInput) || empty($passwordInput)) {
            $errorMessage = 'Please enter both your email address and password.';
        } elseif (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Please enter a valid email address.';
        } else {
            try {
                // Look up admin account using prepared statement
                $stmt = $pdo->prepare('
                    SELECT admin_id, full_name, email, password_hash, role, is_active
                    FROM admin_users
                    WHERE email = :email
                    LIMIT 1
                ');
                $stmt->execute([':email' => $emailInput]);
                $admin = $stmt->fetch();

                // Prevent user enumeration by giving identical generic message for wrong user or wrong password
                if ($admin && password_verify($passwordInput, $admin['password_hash'])) {
                    if ((int)$admin['is_active'] !== 1) {
                        $errorMessage = 'Your account is pending approval or deactivated. Please ask an administrator to activate it in Staff Management.';
                    } else {
                        // Successful login
                        admin_login($admin);
                        set_flash('success', 'Welcome back, ' . $admin['full_name'] . '!');
                        header('Location: dashboard.php');
                        exit;
                    }
                } else {
                    $errorMessage = 'Invalid email address or password.';
                }
            } catch (PDOException $e) {
                error_log('Login DB error: ' . $e->getMessage());
                $errorMessage = 'A database error occurred. Please try again later.';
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
    <title>Staff Login — Heritage Cottage Hotel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../styles.css">
    <style>
        .login-page {
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, rgba(41,74,54,0.06) 0%, rgba(181,138,67,0.06) 100%), var(--bg);
            padding: 30px 20px;
        }
        .login-card {
            background: var(--surface);
            border: 1px solid rgba(0,0,0,0.08);
            border-radius: 14px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.07);
            width: 100%;
            max-width: 440px;
            padding: 40px;
        }
        .login-header {
            text-align: center;
            margin-bottom: 30px;
        }
        .login-header h1 {
            font-family: 'Playfair Display', serif;
            font-size: 1.75rem;
            color: var(--primary);
            margin-bottom: 6px;
        }
        .login-header p {
            color: var(--muted);
            font-size: 0.92rem;
        }
        .form-group {
            margin-bottom: 22px;
        }
        .form-group label {
            display: block;
            font-size: 0.88rem;
            font-weight: 600;
            color: var(--text);
            margin-bottom: 8px;
        }
        .form-control {
            width: 100%;
            padding: 12px 14px;
            font-size: 0.95rem;
            font-family: inherit;
            color: var(--text);
            background: #FAFAF8;
            border: 1.5px solid rgba(0,0,0,0.12);
            border-radius: 8px;
            transition: all 0.2s ease;
        }
        .form-control:focus {
            outline: none;
            background: #FFFFFF;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(41,74,54,0.15);
        }
        .btn-login {
            width: 100%;
            padding: 13px 20px;
            background: var(--primary);
            color: #FFFFFF;
            font-family: inherit;
            font-size: 1rem;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            margin-top: 10px;
        }
        .btn-login:hover {
            background: var(--accent);
            transform: translateY(-1px);
            box-shadow: 0 6px 16px rgba(181,138,67,0.25);
        }
        .alert-box {
            padding: 12px 16px;
            border-radius: 8px;
            font-size: 0.9rem;
            margin-bottom: 22px;
            line-height: 1.4;
        }
        .alert-error {
            background: #FDEDED;
            color: #A31B1B;
            border: 1px solid #F5C2C2;
        }
        .alert-success {
            background: #EDF7ED;
            color: #1E6B24;
            border: 1px solid #C4E8C6;
        }
        .login-footer {
            margin-top: 25px;
            text-align: center;
            font-size: 0.88rem;
            color: var(--muted);
        }
        .login-footer a {
            color: var(--primary);
            text-decoration: none;
            font-weight: 500;
        }
        .login-footer a:hover {
            text-decoration: underline;
        }
    </style>
</head>
<body class="login-page">

    <div class="login-card">
        <div class="login-header">
            <h1>Heritage Cottage</h1>
            <p>Hotel Management & Staff Portal</p>
        </div>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert-box alert-error">
                <?= e($errorMessage) ?>
            </div>
        <?php endif; ?>

        <?php if ($flashSuccess = get_flash('success')): ?>
            <div class="alert-box alert-success">
                <?= e($flashSuccess) ?>
            </div>
        <?php endif; ?>

        <?php if ($flashError = get_flash('error')): ?>
            <div class="alert-box alert-error">
                <?= e($flashError) ?>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" autocomplete="on">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">Staff Email Address</label>
                <input 
                    type="email" 
                    id="email" 
                    name="email" 
                    class="form-control" 
                    required 
                    autofocus 
                    value="<?= e($emailInput) ?>" 
                    placeholder="e.g. staff@heritagecottage.com"
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input 
                    type="password" 
                    id="password" 
                    name="password" 
                    class="form-control" 
                    required 
                    placeholder="Enter your password"
                >
            </div>

            <button type="submit" class="btn-login">Sign In</button>
        </form>

        <div class="login-footer">
            <div style="margin-bottom: 10px;">
                New staff member? <a href="register.php" style="font-weight: 600;">Request a Staff Account &rarr;</a>
            </div>
            <a href="../index.html">&larr; Return to Heritage Cottage Website</a>
        </div>
    </div>

</body>
</html>
