<?php
/**
 * Payment Methods Configuration
 * Heritage Cottage Hotel Management System
 * 
 * Allows administrators to configure hotel payment instructions (M-Pesa, Bank, Cash).
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Strictly enforce administrative session
require_admin_login();

$action = $_GET['action'] ?? 'list';
$error = '';
$methodId = (int)($_GET['id'] ?? 0);

// ==========================================
// HANDLE MUTATIONS (POST)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!verify_csrf_token($submittedToken)) {
        set_flash('error', 'Security validation failed (invalid CSRF token). Action cancelled.');
        header('Location: payment-methods.php');
        exit;
    }

    $postAction = $_POST['action'] ?? '';

    // ------------------------------------------
    // ACTION: CREATE PAYMENT METHOD
    // ------------------------------------------
    if ($postAction === 'create_method') {
        $name         = trim($_POST['method_name'] ?? '');
        $type         = $_POST['method_type'] ?? 'cash';
        $accountName  = trim($_POST['account_name'] ?? '');
        $accountNum   = trim($_POST['account_number'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $order        = (int)($_POST['display_order'] ?? 0);
        $isActive     = isset($_POST['is_active']) ? 1 : 0;

        $validTypes = ['cash', 'mobile_money', 'bank_transfer'];

        if (empty($name)) {
            $error = 'Payment method name is required.';
        } elseif (!in_array($type, $validTypes, true)) {
            $error = 'Invalid payment method type selected.';
        } else {
            try {
                $stmt = $pdo->prepare('
                    INSERT INTO payment_methods (
                        method_name, method_type, account_name, account_number, 
                        instructions, display_order, is_active
                    ) VALUES (
                        :name, :type, :acc_name, :acc_num, 
                        :instructions, :order, :is_active
                    )
                ');
                $stmt->execute([
                    ':name'         => $name,
                    ':type'         => $type,
                    ':acc_name'     => $accountName,
                    ':acc_num'      => $accountNum,
                    ':instructions' => $instructions,
                    ':order'        => $order,
                    ':is_active'    => $isActive
                ]);

                set_flash('success', 'Payment method "' . $name . '" added successfully.');
                header('Location: payment-methods.php');
                exit;
            } catch (PDOException $e) {
                error_log('Create payment method error: ' . $e->getMessage());
                $error = 'Database error while saving payment method.';
            }
        }
    }

    // ------------------------------------------
    // ACTION: UPDATE PAYMENT METHOD
    // ------------------------------------------
    elseif ($postAction === 'update_method') {
        $targetId     = (int)($_POST['payment_method_id'] ?? 0);
        $name         = trim($_POST['method_name'] ?? '');
        $type         = $_POST['method_type'] ?? 'cash';
        $accountName  = trim($_POST['account_name'] ?? '');
        $accountNum   = trim($_POST['account_number'] ?? '');
        $instructions = trim($_POST['instructions'] ?? '');
        $order        = (int)($_POST['display_order'] ?? 0);
        $isActive     = isset($_POST['is_active']) ? 1 : 0;

        $validTypes = ['cash', 'mobile_money', 'bank_transfer'];

        if ($targetId <= 0 || empty($name)) {
            $error = 'Valid ID and method name are required.';
        } elseif (!in_array($type, $validTypes, true)) {
            $error = 'Invalid payment method type.';
        } else {
            try {
                $stmt = $pdo->prepare('
                    UPDATE payment_methods SET
                        method_name = :name,
                        method_type = :type,
                        account_name = :acc_name,
                        account_number = :acc_num,
                        instructions = :instructions,
                        display_order = :order,
                        is_active = :is_active
                    WHERE payment_method_id = :id
                ');
                $stmt->execute([
                    ':name'         => $name,
                    ':type'         => $type,
                    ':acc_name'     => $accountName,
                    ':acc_num'      => $accountNum,
                    ':instructions' => $instructions,
                    ':order'        => $order,
                    ':is_active'    => $isActive,
                    ':id'           => $targetId
                ]);

                set_flash('success', 'Payment method "' . $name . '" updated successfully.');
                header('Location: payment-methods.php');
                exit;
            } catch (PDOException $e) {
                error_log('Update payment method error: ' . $e->getMessage());
                $error = 'Database error while updating payment method.';
            }
        }
    }

    // ------------------------------------------
    // ACTION: TOGGLE ACTIVE STATUS
    // ------------------------------------------
    elseif ($postAction === 'toggle_status') {
        $targetId = (int)($_POST['payment_method_id'] ?? 0);
        if ($targetId > 0) {
            try {
                $stmt = $pdo->prepare('UPDATE payment_methods SET is_active = IF(is_active = 1, 0, 1) WHERE payment_method_id = :id');
                $stmt->execute([':id' => $targetId]);
                set_flash('success', 'Payment method status toggled.');
            } catch (PDOException $e) {
                set_flash('error', 'Failed to toggle status.');
            }
        }
        header('Location: payment-methods.php');
        exit;
    }

    // ------------------------------------------
    // ACTION: DELETE PAYMENT METHOD (WITH SAFELOCK)
    // ------------------------------------------
    elseif ($postAction === 'delete_method') {
        $targetId = (int)($_POST['payment_method_id'] ?? 0);
        if ($targetId > 0) {
            try {
                // Safeguard: Check if any recorded payments reference this method
                $chk = $pdo->prepare('SELECT COUNT(*) FROM payments WHERE payment_method_id = :id');
                $chk->execute([':id' => $targetId]);
                $linkedCount = (int)$chk->fetchColumn();

                if ($linkedCount > 0) {
                    set_flash('error', 'Cannot delete this payment method because ' . $linkedCount . ' payment record(s) are linked to it. Please deactivate it instead.');
                } else {
                    $stmt = $pdo->prepare('DELETE FROM payment_methods WHERE payment_method_id = :id');
                    $stmt->execute([':id' => $targetId]);
                    set_flash('success', 'Payment method deleted successfully.');
                }
            } catch (PDOException $e) {
                set_flash('error', 'Cannot delete payment method.');
            }
        }
        header('Location: payment-methods.php');
        exit;
    }
}

// ==========================================
// RENDER SPECIFIC ACTION VIEWS
// ==========================================

$pageTitle = 'Payment Settings';
require_once __DIR__ . '/../includes/admin_header.php';

// ------------------------------------------
// VIEW: NEW OR EDIT FORM
// ------------------------------------------
if ($action === 'new' || $action === 'edit'):
    $editMethod = [
        'payment_method_id' => 0,
        'method_name' => '',
        'method_type' => 'mobile_money',
        'account_name' => '',
        'account_number' => '',
        'instructions' => '',
        'display_order' => 0,
        'is_active' => 1
    ];

    if ($action === 'edit') {
        if ($methodId <= 0) {
            set_flash('error', 'Invalid payment method ID.');
            header('Location: payment-methods.php');
            exit;
        }

        $stmt = $pdo->prepare('SELECT * FROM payment_methods WHERE payment_method_id = :id');
        $stmt->execute([':id' => $methodId]);
        $fetched = $stmt->fetch();
        if (!$fetched) {
            set_flash('error', 'Payment method not found.');
            header('Location: payment-methods.php');
            exit;
        }
        $editMethod = $fetched;
    }
?>

    <div class="card" style="max-width: 800px; margin: 0 auto;">
        <div class="card-header">
            <h2><?= $action === 'edit' ? 'Edit Payment Method: ' . e($editMethod['method_name']) : 'Configure New Payment Method' ?></h2>
            <a href="payment-methods.php" class="btn-secondary btn-sm">&larr; Back to Payment Methods</a>
        </div>

        <?php if (!empty($error)): ?>
            <div class="flash-alert error"><?= e($error) ?></div>
        <?php endif; ?>

        <form action="payment-methods.php" method="POST">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $action === 'edit' ? 'update_method' : 'create_method' ?>">
            <?php if ($action === 'edit'): ?>
                <input type="hidden" name="payment_method_id" value="<?= (int)$editMethod['payment_method_id'] ?>">
            <?php endif; ?>

            <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Method Name *</label>
                    <input 
                        type="text" 
                        name="method_name" 
                        required 
                        value="<?= e($_POST['method_name'] ?? $editMethod['method_name']) ?>" 
                        placeholder="e.g. Lipa na M-Pesa (Till), CRDB Bank Transfer, Pay Cash at Hotel"
                        style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;"
                    >
                </div>

                <div>
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Method Type *</label>
                    <select name="method_type" style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;">
                        <option value="mobile_money" <?= ($editMethod['method_type'] === 'mobile_money') ? 'selected' : '' ?>>Mobile Money (M-Pesa/Tigo)</option>
                        <option value="bank_transfer" <?= ($editMethod['method_type'] === 'bank_transfer') ? 'selected' : '' ?>>Bank Transfer</option>
                        <option value="cash" <?= ($editMethod['method_type'] === 'cash') ? 'selected' : '' ?>>Cash / Front Desk</option>
                    </select>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
                <div>
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Account / Till / Phone Number</label>
                    <input 
                        type="text" 
                        name="account_number" 
                        value="<?= e($_POST['account_number'] ?? $editMethod['account_number']) ?>" 
                        placeholder="e.g. Till: 5544332 or Acc: 01502444333"
                        style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;"
                    >
                </div>

                <div>
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Account Holder Name</label>
                    <input 
                        type="text" 
                        name="account_name" 
                        value="<?= e($_POST['account_name'] ?? $editMethod['account_name']) ?>" 
                        placeholder="e.g. Heritage Cottage Hotel Ltd"
                        style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem;"
                    >
                </div>
            </div>

            <div style="margin-bottom: 20px;">
                <label style="display:block; font-weight:600; margin-bottom: 6px;">Instructions for Guests</label>
                <textarea 
                    name="instructions" 
                    rows="3" 
                    placeholder="e.g. Dial *150*00#, select Lipa na M-Pesa, enter Till 5544332, enter stay amount, use your Booking Reference as account name."
                    style="width: 100%; padding: 11px 14px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-family: inherit; font-size: 0.95rem; line-height: 1.5;"
                ><?= e($_POST['instructions'] ?? $editMethod['instructions']) ?></textarea>
                <small style="color: var(--muted); font-size: 0.8rem;">These instructions are shown to guests upon completing their online booking.</small>
            </div>

            <div style="display: flex; gap: 20px; align-items: center; margin-bottom: 28px;">
                <div style="width: 160px;">
                    <label style="display:block; font-weight:600; margin-bottom: 6px;">Display Order</label>
                    <input 
                        type="number" 
                        name="display_order" 
                        value="<?= (int)($editMethod['display_order']) ?>" 
                        style="width: 100%; padding: 10px 12px; border: 1.5px solid rgba(0,0,0,0.12); border-radius: 8px; font-size: 0.95rem;"
                    >
                </div>

                <label style="display: flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 500; margin-top: 24px;">
                    <input 
                        type="checkbox" 
                        name="is_active" 
                        value="1" 
                        style="width: 18px; height: 18px; accent-color: var(--admin-primary);"
                        <?= $editMethod['is_active'] ? 'checked' : '' ?>
                    >
                    <span><strong>Active</strong> — Show this payment instruction to guests online.</span>
                </label>
            </div>

            <div style="display: flex; gap: 12px; align-items: center;">
                <button type="submit" class="btn-primary">
                    <?= $action === 'edit' ? 'Save Changes' : 'Create Payment Method' ?>
                </button>
                <a href="payment-methods.php" class="btn-secondary">Cancel</a>
            </div>
        </form>
    </div>

<?php
// ------------------------------------------
// DEFAULT VIEW: LIST ALL PAYMENT METHODS
// ------------------------------------------
else:
    $stmt = $pdo->query('
        SELECT 
            pm.*,
            COUNT(p.payment_id) as linked_payments_count
        FROM payment_methods pm
        LEFT JOIN payments p ON p.payment_method_id = pm.payment_method_id
        GROUP BY pm.payment_method_id
        ORDER BY pm.display_order ASC, pm.created_at DESC
    ');
    $methods = $stmt->fetchAll();
?>

    <div class="card">
        <div class="card-header">
            <div>
                <h2>Configured Payment Methods & Instructions</h2>
                <p style="color: var(--muted); font-size: 0.9rem; margin-top: 4px;">
                    Configure official payment channels shown to guests on booking confirmations (M-Pesa, Bank Transfer, Reception Cash).
                </p>
            </div>
            <a href="payment-methods.php?action=new" class="btn-primary">+ Add Payment Method</a>
        </div>

        <?php if (empty($methods)): ?>
            <div style="text-align: center; padding: 50px 20px;">
                <p style="font-size: 1.05rem; color: var(--muted); margin-bottom: 8px;">
                    No payment methods have been configured yet.
                </p>
                <p style="font-size: 0.9rem; color: var(--muted); max-width: 520px; margin: 0 auto 24px;">
                    Add your hotel's payment options (e.g. M-Pesa Till Number, Tigo Pesa, Bank Account, or Cash at Reception) so guests receive clear payment instructions.
                </p>
                <a href="payment-methods.php?action=new" class="btn-primary">+ Add First Payment Method</a>
            </div>
        <?php else: ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: 0.92rem; text-align: left;">
                    <thead>
                        <tr style="border-bottom: 2px solid var(--admin-border); color: var(--muted);">
                            <th style="padding: 12px 14px;">Method Name</th>
                            <th style="padding: 12px 14px;">Type</th>
                            <th style="padding: 12px 14px;">Account / Number</th>
                            <th style="padding: 12px 14px;">Instructions</th>
                            <th style="padding: 12px 14px;">Usage</th>
                            <th style="padding: 12px 14px;">Status</th>
                            <th style="padding: 12px 14px; text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($methods as $m): ?>
                            <tr style="border-bottom: 1px solid var(--admin-border); vertical-align: middle;">
                                <td style="padding: 14px; font-weight: 600; color: var(--text);">
                                    <?= e($m['method_name']) ?>
                                    <div style="font-size: 0.75rem; color: var(--muted); font-weight: normal;">
                                        Order: <?= (int)$m['display_order'] ?>
                                    </div>
                                </td>

                                <td style="padding: 14px;">
                                    <?php if ($m['method_type'] === 'mobile_money'): ?>
                                        <span class="badge-status badge-active" style="background:#E0E7FF; color:#3730A3;">Mobile Money</span>
                                    <?php elseif ($m['method_type'] === 'bank_transfer'): ?>
                                        <span class="badge-status badge-active" style="background:#FEF3C7; color:#92400E;">Bank Transfer</span>
                                    <?php else: ?>
                                        <span class="badge-status badge-active">Cash / Reception</span>
                                    <?php endif; ?>
                                </td>

                                <td style="padding: 14px;">
                                    <strong><?= !empty($m['account_number']) ? e($m['account_number']) : '—' ?></strong>
                                    <?php if (!empty($m['account_name'])): ?>
                                        <div style="font-size: 0.8rem; color: var(--muted);"><?= e($m['account_name']) ?></div>
                                    <?php endif; ?>
                                </td>

                                <td style="padding: 14px; max-width: 280px; color: var(--muted); font-size: 0.85rem; line-height: 1.4;">
                                    <?= !empty($m['instructions']) ? e($m['instructions']) : '—' ?>
                                </td>

                                <td style="padding: 14px; font-size: 0.85rem; color: var(--muted);">
                                    <?= (int)$m['linked_payments_count'] ?> payment(s)
                                </td>

                                <td style="padding: 14px;">
                                    <form action="payment-methods.php" method="POST" style="display: inline-block;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="toggle_status">
                                        <input type="hidden" name="payment_method_id" value="<?= (int)$m['payment_method_id'] ?>">
                                        <button 
                                            type="submit" 
                                            class="badge-status <?= $m['is_active'] ? 'badge-active' : 'badge-inactive' ?>"
                                            style="border: none; cursor: pointer;"
                                            title="Click to toggle active status"
                                        >
                                            <?= $m['is_active'] ? '● Active' : '○ Inactive' ?>
                                        </button>
                                    </form>
                                </td>

                                <td style="padding: 14px; text-align: right; white-space: nowrap;">
                                    <a href="payment-methods.php?action=edit&id=<?= (int)$m['payment_method_id'] ?>" class="btn-secondary btn-sm">Edit</a>
                                    
                                    <?php if ((int)$m['linked_payments_count'] === 0): ?>
                                        <form action="payment-methods.php" method="POST" onsubmit="return confirm('Delete this payment method?');" style="display: inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_method">
                                            <input type="hidden" name="payment_method_id" value="<?= (int)$m['payment_method_id'] ?>">
                                            <button type="submit" class="btn-secondary btn-sm btn-danger">Delete</button>
                                        </form>
                                    <?php else: ?>
                                        <span title="Method has linked payments; cannot be deleted." style="display: inline-block;">
                                            <button type="button" class="btn-secondary btn-sm" disabled style="opacity: 0.5; cursor: not-allowed;">Delete</button>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/admin_footer.php'; ?>
