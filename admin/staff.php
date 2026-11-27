<?php
/**
 * Staff & Administrator Account Management
 * Heritage Cottage Hotel Management System
 *
 * Allows administrators to approve pending staff sign-ups, create new staff accounts,
 * change roles (receptionist, manager, admin), and activate/deactivate access.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

require_admin_login(['admin']);
$currentAdmin = get_current_admin();
$currentAdminId = (int)$currentAdmin['admin_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Security validation failed (invalid CSRF token).');
        header('Location: staff.php');
        exit;
    }

    $action   = $_POST['action'] ?? '';
    $targetId = (int)($_POST['admin_id'] ?? 0);

    if ($action === 'create_staff') {
        $name     = trim($_POST['full_name'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $role     = trim($_POST['role'] ?? 'receptionist');
        $password = $_POST['password'] ?? '';

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('error', 'Please provide a valid full name and email address.');
        } elseif (!in_array($role, ['receptionist', 'manager', 'admin'], true)) {
            set_flash('error', 'Invalid role selected.');
        } elseif (strlen($password) < 8) {
            set_flash('error', 'Password must be at least 8 characters long.');
        } else {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM admin_users WHERE email = :email');
            $chk->execute([':email' => $email]);
            if ((int)$chk->fetchColumn() > 0) {
                set_flash('error', 'An account with this email already exists.');
            } else {
                $ins = $pdo->prepare('
                    INSERT INTO admin_users (full_name, email, password_hash, role, is_active)
                    VALUES (:name, :email, :hash, :role, 1)
                ');
                $ins->execute([
                    ':name'  => $name,
                    ':email' => $email,
                    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
                    ':role'  => $role,
                ]);
                set_flash('success', 'Staff account for "' . $name . '" created and activated.');
            }
        }
    } elseif ($action === 'toggle_active' && $targetId > 0) {
        if ($targetId === $currentAdminId) {
            set_flash('error', 'You cannot deactivate your own active administrator account.');
        } else {
            $pdo->prepare('UPDATE admin_users SET is_active = IF(is_active = 1, 0, 1) WHERE admin_id = :id')
                ->execute([':id' => $targetId]);
            set_flash('success', 'Staff account status updated.');
        }
    } elseif ($action === 'change_role' && $targetId > 0) {
        $newRole = $_POST['role'] ?? '';
        if ($targetId === $currentAdminId && $newRole !== 'admin') {
            set_flash('error', 'You cannot demote your own active administrator account.');
        } elseif (in_array($newRole, ['receptionist', 'manager', 'admin'], true)) {
            $pdo->prepare('UPDATE admin_users SET role = :role WHERE admin_id = :id')
                ->execute([':role' => $newRole, ':id' => $targetId]);
            set_flash('success', 'Staff role updated to ' . ucfirst($newRole) . '.');
        }
    }

    header('Location: staff.php');
    exit;
}

$staffList = $pdo->query('SELECT admin_id, full_name, email, role, is_active, created_at FROM admin_users ORDER BY is_active ASC, created_at DESC')->fetchAll();

$pageTitle = 'Staff Management';
require_once __DIR__ . '/../includes/admin_header.php';
?>

<div style="margin-bottom: 20px; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
    <div>
        <h1 style="font-family:'Playfair Display', serif; font-size:1.75rem; color:var(--admin-primary); margin:0;">
            Staff & Admin Accounts
        </h1>
        <p style="color:var(--muted); font-size:0.9rem; margin-top:4px;">
            Approve new staff sign-ups, assign roles (Receptionist, Manager, Admin), or create accounts directly.
        </p>
    </div>
</div>

<div class="admin-two-col">
    <!-- Staff Directory -->
    <div class="card">
        <div class="card-header">
            <h2>Registered Staff (<?= count($staffList) ?>)</h2>
        </div>

        <div style="overflow-x:auto;">
            <table style="width:100%; border-collapse:collapse; font-size:0.9rem; text-align:left;">
                <thead>
                    <tr style="border-bottom:2px solid var(--admin-border); color:var(--muted);">
                        <th style="padding:10px 12px;">Name & Email</th>
                        <th style="padding:10px 12px;">Role</th>
                        <th style="padding:10px 12px;">Status</th>
                        <th style="padding:10px 12px; text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($staffList as $st): ?>
                        <tr style="border-bottom:1px solid var(--admin-border); vertical-align:middle;">
                            <td style="padding:10px 12px;">
                                <strong><?= e($st['full_name']) ?></strong>
                                <?php if ((int)$st['admin_id'] === $currentAdminId): ?>
                                    <span style="font-size:0.72rem; color:var(--admin-accent); font-weight:600;">(You)</span>
                                <?php endif; ?>
                                <div style="font-size:0.8rem; color:var(--muted);"><?= e($st['email']) ?></div>
                            </td>
                            <td style="padding:10px 12px;">
                                <form action="staff.php" method="POST" style="display:inline;">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="change_role">
                                    <input type="hidden" name="admin_id" value="<?= (int)$st['admin_id'] ?>">
                                    <select name="role" onchange="this.form.submit()" <?= (int)$st['admin_id'] === $currentAdminId ? 'disabled' : '' ?> style="padding:5px 8px; border-radius:6px; border:1px solid rgba(0,0,0,0.15); font-size:0.84rem;">
                                        <option value="receptionist" <?= $st['role'] === 'receptionist' ? 'selected' : '' ?>>Receptionist</option>
                                        <option value="manager" <?= $st['role'] === 'manager' ? 'selected' : '' ?>>Manager</option>
                                        <option value="admin" <?= $st['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                    </select>
                                </form>
                            </td>
                            <td style="padding:10px 12px;">
                                <?php if ((int)$st['is_active'] === 1): ?>
                                    <span class="badge-status badge-active">Active</span>
                                <?php else: ?>
                                    <span class="badge-status badge-maintenance">Pending / Inactive</span>
                                <?php endif; ?>
                            </td>
                            <td style="padding:10px 12px; text-align:right; white-space:nowrap;">
                                <?php if ((int)$st['admin_id'] !== $currentAdminId): ?>
                                    <form action="staff.php" method="POST" style="display:inline;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_active">
                                        <input type="hidden" name="admin_id" value="<?= (int)$st['admin_id'] ?>">
                                        <button type="submit" class="<?= (int)$st['is_active'] === 1 ? 'btn-secondary' : 'btn-primary' ?> btn-sm">
                                            <?= (int)$st['is_active'] === 1 ? 'Deactivate' : 'Approve & Activate' ?>
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <span style="font-size:0.78rem; color:var(--muted);">Active Session</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Add New Staff Form -->
    <div class="card" style="background:#FAFAF8; border:1.5px dashed rgba(41,74,54,0.25);">
        <div class="card-header">
            <h2>Add Active Staff Account</h2>
        </div>

        <form action="staff.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_staff">

            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:0.84rem; font-weight:600; margin-bottom:4px;">Full Name *</label>
                <input type="text" name="full_name" required placeholder="e.g. Mary John" style="width:100%; padding:9px 11px; border:1.5px solid rgba(0,0,0,0.15); border-radius:7px; font-size:0.92rem;">
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:0.84rem; font-weight:600; margin-bottom:4px;">Email Address *</label>
                <input type="email" name="email" required placeholder="staff@heritagecottage.com" style="width:100%; padding:9px 11px; border:1.5px solid rgba(0,0,0,0.15); border-radius:7px; font-size:0.92rem;">
            </div>

            <div style="margin-bottom:12px;">
                <label style="display:block; font-size:0.84rem; font-weight:600; margin-bottom:4px;">Role *</label>
                <select name="role" style="width:100%; padding:9px 11px; border:1.5px solid rgba(0,0,0,0.15); border-radius:7px; font-size:0.92rem;">
                    <option value="receptionist">Receptionist</option>
                    <option value="manager">Manager</option>
                    <option value="admin">Admin</option>
                </select>
            </div>

            <div style="margin-bottom:16px;">
                <label style="display:block; font-size:0.84rem; font-weight:600; margin-bottom:4px;">Temporary Password (min 8 chars) *</label>
                <input type="password" name="password" required minlength="8" placeholder="Enter initial password" style="width:100%; padding:9px 11px; border:1.5px solid rgba(0,0,0,0.15); border-radius:7px; font-size:0.92rem;">
            </div>

            <button type="submit" class="btn-primary" style="width:100%; justify-content:center; padding:11px;">
                Create & Activate Staff Account
            </button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
