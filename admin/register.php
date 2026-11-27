<?php
/**
 * Staff Sign-Up / Account Request
 * Heritage Cottage Hotel Management System
 *
 * Allows new receptionists and managers to register an account.
 * Accounts are created with is_active = 0 (pending approval) and must be
 * activated by an existing administrator in Staff Management before signing in.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

if (is_admin_logged_in()) {
    header('Location: dashboard.php');
    exit;
}

$errorMessage   = '';
$successMessage = '';
$fullNameInput  = '';
$emailInput     = '';
$roleInput      = 'receptionist';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        $errorMessage = 'Security validation failed (invalid CSRF token). Please try again.';
    } else {
        $fullNameInput = trim($_POST['full_name'] ?? '');
        $emailInput    = trim($_POST['email'] ?? '');
        $roleInput     = trim($_POST['role'] ?? 'receptionist');
        $password      = $_POST['password'] ?? '';
        $confirmPass   = $_POST['confirm_password'] ?? '';

        $allowedRoles = ['receptionist', 'manager'];

        if ($fullNameInput === '') {
            $errorMessage = 'Please enter your full name.';
        } elseif (!filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
            $errorMessage = 'Please enter a valid email address.';
        } elseif (!in_array($roleInput, $allowedRoles, true)) {
            $errorMessage = 'Please select a valid staff role (Receptionist or Manager).';
        } elseif (strlen($password) < 8) {
            $errorMessage = 'Password must be at least 8 characters long.';
        } elseif ($password !== $confirmPass) {
            $errorMessage = 'Passwords do not match.';
        } else {
            try {
                $chk = $pdo->prepare('SELECT COUNT(*) FROM admin_users WHERE email = :email');
                $chk->execute([':email' => $emailInput]);
                if ((int)$chk->fetchColumn() > 0) {
                    $errorMessage = 'An account with this email address already exists. Please sign in or contact an administrator.';
                } else {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $ins = $pdo->prepare('
                        INSERT INTO admin_users (full_name, email, password_hash, role, is_active)
                        VALUES (:name, :email, :hash, :role, 0)
                    ');
                    $ins->execute([
                        ':name'  => $fullNameInput,
                        ':email' => $emailInput,
                        ':hash'  => $hash,
                        ':role'  => $roleInput,
                    ]);

                    $successMessage = 'Your staff account has been registered and is pending administrator approval. Once activated, you can sign in with your email and password.';
                    $fullNameInput = '';
                    $emailInput    = '';
                    $roleInput     = 'receptionist';
                }
            } catch (PDOException $e) {
                error_log('Staff register error: ' . $e->getMessage());
                $errorMessage = 'A database error occurred. Please try again.';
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
    <title>Staff Sign Up — Heritage Cottage Hotel</title>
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
            padding: 24px 16px;
        }
        .login-card {
            background: var(--surface);
            border: 1px solid rgba(0,0,0,0.08);
            border-radius: 14px;
            box-shadow: 0 15px 35px rgba(0,0,0,0.07);
            width: 100%;
            max-width: 460px;
            padding: 34px 28px;
        }
        .login-header { text-align: center; margin-bottom: 24px; }
        .login-header h1 { font-family: 'Playfair Display', serif; font-size: 1.7rem; color: var(--primary); margin-bottom: 6px; }
        .login-header p { color: var(--muted); font-size: 0.9rem; }
        .form-group { margin-bottom: 16px; }
        .form-group label { display: block; font-size: 0.85rem; font-weight: 600; color: var(--text); margin-bottom: 6px; }
        .form-control {
            width: 100%;
            padding: 11px 13px;
            font-size: 0.95rem;
            font-family: inherit;
            color: var(--text);
            background: #FAFAF8;
            border: 1.5px solid rgba(0,0,0,0.12);
            border-radius: 8px;
        }
        .form-control:focus { outline: none; background: #FFF; border-color: var(--primary); }
        .btn-login {
            width: 100%;
            padding: 13px 20px;
            background: var(--primary);
            color: #FFF;
            font-family: inherit;
            font-size: 1rem;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            margin-top: 6px;
        }
        .btn-login:hover { background: var(--accent); }
        .alert-box { padding: 12px 14px; border-radius: 8px; font-size: 0.88rem; margin-bottom: 18px; line-height: 1.45; }
        .alert-error { background: #FDEDED; color: #A31B1B; border: 1px solid #F5C2C2; }
        .alert-success { background: #EDF7ED; color: #1E6B24; border: 1px solid #C4E8C6; }
        .login-footer { margin-top: 22px; text-align: center; font-size: 0.88rem; color: var(--muted); }
        .login-footer a { color: var(--primary); text-decoration: none; font-weight: 600; }
    </style>
</head>
<body class="login-page">
    <div class="login-card">
        <div class="login-header">
            <h1>Staff Sign Up</h1>
            <p>Request access to Heritage Cottage Hotel Portal</p>
        </div>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert-box alert-error"><?= e($errorMessage) ?></div>
        <?php endif; ?>

        <?php if ($successMessage !== ''): ?>
            <div class="alert-box alert-success">
                <?= e($successMessage) ?>
                <div style="margin-top: 10px;"><a href="login.php" style="color: #1E6B24; font-weight: 700;">Go to Sign In &rarr;</a></div>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" autocomplete="off">
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="full_name">Full Name *</label>
                <input type="text" id="full_name" name="full_name" class="form-control" required value="<?= e($fullNameInput) ?>" placeholder="e.g. Jane Doe">
            </div>

            <div class="form-group">
                <label for="email">Staff Email Address *</label>
                <input type="email" id="email" name="email" class="form-control" required value="<?= e($emailInput) ?>" placeholder="e.g. jane@heritagecottage.com">
            </div>

            <div class="form-group">
                <label for="role">Role *</label>
                <select id="role" name="role" class="form-control" required>
                    <option value="receptionist" <?= $roleInput === 'receptionist' ? 'selected' : '' ?>>Receptionist (Bookings, Check-In/Out, Payments)</option>
                    <option value="manager" <?= $roleInput === 'manager' ? 'selected' : '' ?>>Manager (Operations, Bookings, Payments, Reports)</option>
                </select>
            </div>

            <div class="form-group">
                <label for="password">Password (min 8 characters) *</label>
                <input type="password" id="password" name="password" class="form-control" required minlength="8" placeholder="Create a strong password">
            </div>

            <div class="form-group">
                <label for="confirm_password">Confirm Password *</label>
                <input type="password" id="confirm_password" name="confirm_password" class="form-control" required minlength="8" placeholder="Re-enter password">
            </div>

            <button type="submit" class="btn-login">Register Staff Account</button>
        </form>

        <div class="login-footer">
            Already have an active account? <a href="login.php">Sign In &rarr;</a>
        </div>
    </div>
</body>
</html>
