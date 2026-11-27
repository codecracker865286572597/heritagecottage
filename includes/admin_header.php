<?php
/**
 * Shared Administrator Header
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Every page including this header is strictly protected
require_admin_login();

$currentAdmin = get_current_admin();
$currentPage = basename($_SERVER['PHP_SELF']);

// Check for payments awaiting verification & pending staff sign-ups for navigation badges
$navPendingPaymentsCount = 0;
$navPendingStaffCount = 0;
try {
    $navPendingPaymentsCount = (int)$pdo->query('SELECT COUNT(*) FROM payments WHERE payment_status = "pending"')->fetchColumn();
    if (($currentAdmin['role'] ?? '') === 'admin') {
        $navPendingStaffCount = (int)$pdo->query('SELECT COUNT(*) FROM admin_users WHERE is_active = 0')->fetchColumn();
    }
} catch (Exception $e) {
    // Graceful fallback if table not yet initialized
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($pageTitle) ? e($pageTitle) . ' — ' : '' ?>Heritage Cottage Admin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Playfair+Display:wght@500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../styles.css">
    <style>
        :root {
            --admin-bg: #F4F1E8;
            --admin-card: #FFFFFF;
            --admin-border: rgba(0, 0, 0, 0.08);
            --admin-primary: #294A36;
            --admin-accent: #B58A43;
            --admin-danger: #B42318;
            --admin-success: #027A48;
        }

        body {
            background-color: var(--admin-bg);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .admin-nav {
            background-color: var(--admin-primary);
            color: #FFFFFF;
            position: sticky;
            top: 0;
            z-index: 100;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .admin-nav-inner {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 12px 24px;
            max-width: 1300px;
            margin: 0 auto;
        }

        .admin-brand {
            font-family: 'Playfair Display', serif;
            font-size: 1.3rem;
            font-weight: 700;
            color: #FFFFFF;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .admin-brand span.badge {
            background: var(--admin-accent);
            font-family: 'Inter', sans-serif;
            font-size: 0.72rem;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .admin-links {
            display: flex;
            align-items: center;
            gap: 8px;
            list-style: none;
            margin: 0;
            padding: 0;
        }

        .admin-links a {
            color: rgba(255, 255, 255, 0.85);
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 500;
            padding: 7px 14px;
            border-radius: 6px;
            transition: all 0.2s ease;
        }

        .admin-links a:hover,
        .admin-links a.active {
            color: #FFFFFF;
            background: rgba(255, 255, 255, 0.15);
        }

        .admin-user-menu {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .admin-user-info {
            text-align: right;
            font-size: 0.85rem;
            line-height: 1.25;
        }

        .admin-user-name {
            font-weight: 600;
            color: #FFFFFF;
        }

        .admin-user-role {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.75rem;
            text-transform: capitalize;
        }

        .btn-logout {
            background: rgba(255, 255, 255, 0.12);
            color: #FFFFFF;
            font-size: 0.82rem;
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            border: 1px solid rgba(255, 255, 255, 0.2);
            transition: all 0.2s;
        }

        .btn-logout:hover {
            background: rgba(217, 45, 32, 0.9);
            border-color: rgba(217, 45, 32, 0.9);
        }

        .admin-container {
            max-width: 1300px;
            margin: 28px auto;
            padding: 0 24px;
            flex: 1;
            width: 100%;
        }

        /* Flash message alerts */
        .flash-alert {
            padding: 14px 18px;
            border-radius: 8px;
            font-size: 0.92rem;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .flash-alert.success {
            background: #EDF7ED;
            color: #1E6B24;
            border: 1px solid #C4E8C6;
        }

        .flash-alert.error {
            background: #FDEDED;
            color: #A31B1B;
            border: 1px solid #F5C2C2;
        }

        /* Common Admin Card UI */
        .card {
            background: var(--admin-card);
            border: 1px solid var(--admin-border);
            border-radius: 12px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.04);
            padding: 24px;
            margin-bottom: 24px;
        }

        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid var(--admin-border);
            padding-bottom: 16px;
            margin-bottom: 20px;
        }

        .card-header h2 {
            font-family: 'Playfair Display', serif;
            font-size: 1.4rem;
            color: var(--admin-primary);
            margin: 0;
        }

        /* Buttons */
        .btn-primary {
            background: var(--admin-primary);
            color: #FFFFFF;
            padding: 9px 18px;
            border-radius: 7px;
            border: none;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }

        .btn-primary:hover {
            background: var(--admin-accent);
            transform: translateY(-1px);
        }

        .btn-secondary {
            background: #EFECE6;
            color: var(--text);
            padding: 9px 16px;
            border-radius: 7px;
            border: 1px solid rgba(0,0,0,0.1);
            font-size: 0.9rem;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }

        .btn-secondary:hover {
            background: #E4E0D8;
        }

        .btn-sm {
            padding: 5px 10px;
            font-size: 0.82rem;
            border-radius: 5px;
        }

        .btn-danger {
            background: var(--admin-danger);
            color: #FFFFFF;
        }

        .btn-danger:hover {
            background: #912018;
        }

        /* Status Pills */
        .badge-status {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 12px;
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-active {
            background: #DEF7EC;
            color: #03543F;
        }

        .badge-inactive {
            background: #FDE8E8;
            color: #9B1C1C;
        }

        .badge-maintenance {
            background: #FEF08A;
            color: #854D0E;
        }

        .admin-two-col {
            display: grid;
            grid-template-columns: 1.35fr 1fr;
            gap: 24px;
            align-items: start;
        }

        .detail-two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px;
        }

        .mobile-menu-toggle {
            display: none;
            background: rgba(255, 255, 255, 0.14);
            color: #FFFFFF;
            border: 1px solid rgba(255, 255, 255, 0.25);
            border-radius: 6px;
            padding: 6px 12px;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
        }

        /* Responsive */
        @media (max-width: 960px) {
            .admin-two-col {
                grid-template-columns: 1fr;
            }
            .admin-nav-inner {
                flex-wrap: wrap;
                gap: 10px;
                padding: 12px 16px;
            }
            .mobile-menu-toggle {
                display: inline-flex;
                align-items: center;
                gap: 6px;
            }
            .admin-links {
                display: none;
                flex-direction: column;
                align-items: stretch;
                width: 100%;
                gap: 4px;
                padding-top: 8px;
                border-top: 1px solid rgba(255, 255, 255, 0.12);
            }
            .admin-links.is-open {
                display: flex;
            }
            .admin-links a {
                display: block;
                padding: 9px 12px;
            }
            .admin-user-menu {
                width: 100%;
                justify-content: space-between;
                border-top: 1px solid rgba(255,255,255,0.1);
                padding-top: 10px;
            }
        }

        @media (max-width: 640px) {
            .admin-container {
                margin: 16px auto;
                padding: 0 12px;
            }
            .card {
                padding: 16px;
                margin-bottom: 16px;
            }
            .card-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
                padding-bottom: 12px;
                margin-bottom: 14px;
            }
            .detail-two-col {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>

    <nav class="admin-nav">
        <div class="admin-nav-inner">
            <a href="dashboard.php" class="admin-brand">
                Heritage Cottage
                <span class="badge">Portal</span>
            </a>

            <button type="button" class="mobile-menu-toggle" onclick="document.getElementById('adminNavLinks').classList.toggle('is-open')">
                &#9776; Menu
            </button>

            <ul class="admin-links" id="adminNavLinks">
                <li><a href="dashboard.php" class="<?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">Dashboard</a></li>
                <li><a href="operations.php" class="<?= $currentPage === 'operations.php' ? 'active' : '' ?>">Operations</a></li>
                <li><a href="rooms.php" class="<?= in_array($currentPage, ['rooms.php', 'room-photos.php']) ? 'active' : '' ?>">Rooms</a></li>
                <li><a href="bookings.php" class="<?= in_array($currentPage, ['bookings.php', 'booking-details.php']) ? 'active' : '' ?>">Bookings</a></li>
                <li><a href="guests.php" class="<?= $currentPage === 'guests.php' ? 'active' : '' ?>">Guests</a></li>
                <li><a href="payments.php" class="<?= $currentPage === 'payments.php' ? 'active' : '' ?>">Payments<?= $navPendingPaymentsCount > 0 ? ' <span style="background:#D97706; color:#FFF; font-size:0.72rem; padding:1px 6px; border-radius:10px; font-weight:700;">' . $navPendingPaymentsCount . '</span>' : '' ?></a></li>
                <?php if (in_array($currentAdmin['role'] ?? '', ['admin', 'manager'], true)): ?>
                    <li><a href="reports.php" class="<?= $currentPage === 'reports.php' ? 'active' : '' ?>">Reports</a></li>
                <?php endif; ?>
                <?php if (($currentAdmin['role'] ?? '') === 'admin'): ?>
                    <li><a href="staff.php" class="<?= $currentPage === 'staff.php' ? 'active' : '' ?>">Staff<?= $navPendingStaffCount > 0 ? ' <span style="background:#D97706; color:#FFF; font-size:0.72rem; padding:1px 6px; border-radius:10px; font-weight:700;">' . $navPendingStaffCount . '</span>' : '' ?></a></li>
                <?php endif; ?>
                <li><a href="payment-methods.php" class="<?= $currentPage === 'payment-methods.php' ? 'active' : '' ?>">Payment Settings</a></li>
                <li><a href="../rooms.php" target="_blank" rel="noopener">Preview Website &nearr;</a></li>            </ul>

            <div class="admin-user-menu">
                <div class="admin-user-info">
                    <div class="admin-user-name"><?= e($currentAdmin['full_name'] ?? 'Staff') ?></div>
                    <div class="admin-user-role"><?= e($currentAdmin['role'] ?? 'Admin') ?></div>
                </div>
                <a href="logout.php" class="btn-logout">Log Out</a>
            </div>
        </div>
    </nav>

    <main class="admin-container">

        <?php if ($flashSuccess = get_flash('success')): ?>
            <div class="flash-alert success">
                <span><?= e($flashSuccess) ?></span>
            </div>
        <?php endif; ?>

        <?php if ($flashError = get_flash('error')): ?>
            <div class="flash-alert error">
                <span><?= e($flashError) ?></span>
            </div>
        <?php endif; ?>
