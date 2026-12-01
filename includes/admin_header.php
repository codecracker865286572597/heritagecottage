<?php
/**
 * Shared Administrator Header (Sidebar Layout)
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

// Every page including this header is strictly protected
require_admin_login();

$currentAdmin = get_current_admin();
$currentPage  = basename($_SERVER['PHP_SELF']);
$adminRole    = $currentAdmin['role'] ?? 'receptionist';

// Check for payments awaiting verification & pending staff sign-ups for navigation badges
$navPendingPaymentsCount = 0;
$navPendingStaffCount    = 0;
try {
    $navPendingPaymentsCount = (int)$pdo->query('SELECT COUNT(*) FROM payments WHERE payment_status = "pending"')->fetchColumn();
    if ($adminRole === 'admin') {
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
    <link rel="stylesheet" href="../styles.css?v=2">
    <style>
        :root {
            --admin-bg: #F5F2EA;
            --admin-card: #FFFEFA;
            --admin-border: rgba(41, 43, 37, 0.09);
            --admin-primary: #294A36;
            --admin-primary-dark: #1F392A;
            --admin-accent: #B58A43;
            --admin-text: #292B25;
            --admin-danger: #B42318;
            --admin-success: #027A48;
            --sidebar-width: 256px;
            --sidebar-tablet-width: 76px;
        }

        *, *::before, *::after {
            box-sizing: border-box;
        }

        html, body {
            margin: 0;
            padding: 0;
            background-color: var(--admin-bg);
            color: var(--admin-text);
            font-family: 'Inter', sans-serif;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* ==========================================
           LEFT SIDEBAR NAVIGATION
           ========================================== */
        .admin-sidebar {
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            width: var(--sidebar-width);
            background-color: var(--admin-primary);
            color: #FFFFFF;
            z-index: 120;
            display: flex;
            flex-direction: column;
            box-shadow: 4px 0 20px rgba(0, 0, 0, 0.08);
            transition: transform 0.25s ease, width 0.2s ease;
        }

        .admin-sidebar-brand {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 20px 20px 18px;
            text-decoration: none;
            color: #FFFFFF;
            border-bottom: 1px solid rgba(255, 255, 255, 0.14);
            flex-shrink: 0;
        }

        .admin-brand-title {
            font-family: 'Playfair Display', serif;
            font-size: 1.25rem;
            font-weight: 700;
            line-height: 1.15;
            color: #FFFFFF;
            white-space: nowrap;
        }

        .admin-brand-badge {
            background: var(--admin-accent);
            color: #FFFFFF;
            font-family: 'Inter', sans-serif;
            font-size: 0.68rem;
            font-weight: 700;
            padding: 3px 7px;
            border-radius: 4px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            flex-shrink: 0;
        }

        .admin-sidebar-nav {
            flex: 1;
            overflow-y: auto;
            padding: 14px 12px;
            margin: 0;
            list-style: none;
        }

        .admin-sidebar-nav li {
            margin-bottom: 4px;
        }

        .admin-sidebar-nav a.nav-link {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 14px;
            border-radius: 8px;
            color: rgba(255, 255, 255, 0.82);
            text-decoration: none;
            font-size: 0.9rem;
            font-weight: 500;
            line-height: 1.2;
            white-space: nowrap;
            transition: background-color 0.18s ease, color 0.18s ease;
        }

        .admin-sidebar-nav a.nav-link:hover {
            background-color: rgba(255, 255, 255, 0.1);
            color: #FFFFFF;
        }

        .admin-sidebar-nav a.nav-link.active {
            background-color: rgba(255, 255, 255, 0.16);
            color: #FFFFFF;
            font-weight: 600;
            box-shadow: inset 3px 0 0 var(--admin-accent);
        }

        .admin-sidebar-nav a.nav-link .nav-icon {
            width: 18px;
            height: 18px;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            opacity: 0.9;
        }

        .admin-sidebar-nav a.nav-link.active .nav-icon {
            color: #F3D08A;
            opacity: 1;
        }

        .nav-badge {
            margin-left: auto;
            background: var(--admin-accent);
            color: #FFFFFF;
            font-size: 0.7rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 999px;
            line-height: 1.2;
        }

        .admin-sidebar-divider {
            height: 1px;
            background: rgba(255, 255, 255, 0.14);
            margin: 10px 14px;
            border: none;
        }

        .admin-sidebar-footer {
            padding: 14px 16px 18px;
            border-top: 1px solid rgba(255, 255, 255, 0.14);
            flex-shrink: 0;
        }

        .admin-sidebar-user {
            margin-bottom: 10px;
        }

        .admin-sidebar-user-name {
            font-weight: 600;
            color: #FFFFFF;
            font-size: 0.86rem;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .admin-sidebar-user-role {
            color: rgba(255, 255, 255, 0.7);
            font-size: 0.74rem;
            text-transform: capitalize;
        }

        .admin-sidebar-logout {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            width: 100%;
            background: rgba(255, 255, 255, 0.1);
            color: #FFFFFF;
            border: 1px solid rgba(255, 255, 255, 0.18);
            padding: 8px 12px;
            border-radius: 7px;
            font-size: 0.84rem;
            font-weight: 500;
            text-decoration: none;
            transition: background-color 0.18s ease, border-color 0.18s ease;
        }

        .admin-sidebar-logout:hover {
            background: rgba(180, 35, 24, 0.88);
            border-color: rgba(180, 35, 24, 0.88);
        }

        /* ==========================================
           RIGHT SHELL (TOPBAR + MAIN + FOOTER)
           ========================================== */
        .admin-shell {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            min-width: 0;
            transition: margin-left 0.2s ease;
        }

        .admin-topbar {
            background: var(--admin-card);
            border-bottom: 1px solid var(--admin-border);
            padding: 12px 28px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            position: sticky;
            top: 0;
            z-index: 90;
        }

        .admin-topbar-left {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .mobile-sidebar-toggle {
            display: none;
            position: relative;
            z-index: 105;
            align-items: center;
            gap: 6px;
            background: var(--admin-primary);
            color: #FFFFFF;
            border: none;
            border-radius: 7px;
            padding: 7px 12px;
            font-size: 0.86rem;
            font-weight: 600;
            cursor: pointer;
            flex-shrink: 0;
            pointer-events: auto;
            touch-action: manipulation;
        }

        .admin-topbar-context {
            font-size: 0.86rem;
            color: var(--muted);
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .admin-topbar-context strong {
            color: var(--admin-primary);
        }

        .admin-topbar-right {
            display: flex;
            align-items: center;
            gap: 12px;
            flex-shrink: 0;
        }

        .admin-role-pill {
            background: #EFECE6;
            color: var(--admin-primary);
            font-size: 0.74rem;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 999px;
            text-transform: capitalize;
        }

        .admin-container {
            width: 100%;
            max-width: 1440px;
            margin: 0 auto;
            padding: 24px 28px;
            flex: 1;
            min-width: 0;
        }

        .admin-footer {
            margin-top: auto;
            background: var(--admin-card);
            border-top: 1px solid var(--admin-border);
            padding: 16px 28px;
            text-align: center;
            font-size: 0.84rem;
            color: var(--muted);
        }

        /* ==========================================
           SHARED CARDS, BUTTONS, BADGES & ALERTS
           ========================================== */
        .flash-alert {
            padding: 14px 18px;
            border-radius: 8px;
            font-size: 0.92rem;
            margin-bottom: 22px;
            display: flex;
            align-items: center;
            gap: 10px;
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
            font-size: 1.38rem;
            color: var(--admin-primary);
            margin: 0;
        }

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
            color: var(--admin-text);
            padding: 9px 16px;
            border-radius: 7px;
            border: 1px solid rgba(0, 0, 0, 0.1);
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

        .badge-status {
            display: inline-block;
            padding: 3px 9px;
            border-radius: 12px;
            font-size: 0.78rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .badge-active { background: #DEF7EC; color: #03543F; }
        .badge-inactive { background: #FDE8E8; color: #9B1C1C; }
        .badge-maintenance { background: #FEF08A; color: #854D0E; }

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

        .admin-sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.45);
            z-index: 115;
            backdrop-filter: blur(2px);
        }

        .admin-sidebar-overlay.is-open {
            display: block;
        }

        /* ==========================================
           TABLET COMPACT ICON RAIL (769px - 1024px)
           ========================================== */
        @media (max-width: 1024px) and (min-width: 769px) {
            .admin-sidebar {
                width: var(--sidebar-tablet-width);
            }
            .admin-sidebar-brand {
                justify-content: center;
                padding: 18px 8px;
            }
            .admin-brand-title,
            .admin-brand-badge,
            .admin-sidebar-nav .nav-label,
            .admin-sidebar-nav .nav-badge,
            .admin-sidebar-user,
            .admin-sidebar-logout .logout-label {
                display: none;
            }
            .admin-sidebar-brand::before {
                content: "HC";
                font-family: 'Playfair Display', serif;
                font-size: 1.15rem;
                font-weight: 700;
                color: #F3D08A;
            }
            .admin-sidebar-nav {
                padding: 12px 8px;
            }
            .admin-sidebar-nav a.nav-link {
                justify-content: center;
                padding: 11px 0;
            }
            .admin-sidebar-footer {
                padding: 12px 10px;
            }
            .admin-shell {
                margin-left: var(--sidebar-tablet-width);
            }
            .admin-container {
                padding: 20px;
            }
        }

        @media (max-width: 960px) {
            .admin-two-col {
                grid-template-columns: 1fr;
            }
        }

        /* ==========================================
           MOBILE SLIDE-OUT DRAWER (<= 768px)
           ========================================== */
        @media (max-width: 768px) {
            .admin-sidebar {
                width: var(--sidebar-width);
                transform: translateX(-100%);
            }
            .admin-sidebar.is-open {
                transform: translateX(0);
            }
            .admin-shell {
                margin-left: 0;
            }
            .admin-topbar {
                padding: 10px 16px;
            }
            .mobile-sidebar-toggle {
                display: inline-flex !important;
            }
            .admin-container {
                padding: 16px;
            }
        }

        @media (max-width: 640px) {
            .admin-container {
                padding: 14px 12px;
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

    <!-- Left Sidebar Navigation -->
    <aside class="admin-sidebar" id="adminSidebar" aria-label="Admin Navigation">
        <a href="dashboard.php" class="admin-sidebar-brand" title="Heritage Cottage Portal">
            <span class="admin-brand-title">Heritage Cottage</span>
            <span class="admin-brand-badge">Portal</span>
        </a>

        <ul class="admin-sidebar-nav">
            <li>
                <a href="dashboard.php" title="Dashboard" class="nav-link <?= $currentPage === 'dashboard.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg>
                    </span>
                    <span class="nav-label">Dashboard</span>
                </a>
            </li>
            <li>
                <a href="operations.php" title="Operations" class="nav-link <?= $currentPage === 'operations.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg>
                    </span>
                    <span class="nav-label">Operations</span>
                </a>
            </li>
            <li>
                <a href="rooms.php" title="Rooms" class="nav-link <?= in_array($currentPage, ['rooms.php', 'room-photos.php'], true) ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7v11"/><path d="M21 18v-5a2 2 0 0 0-2-2H3"/><path d="M3 18h18"/><path d="M7 11V9a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2v2"/></svg>
                    </span>
                    <span class="nav-label">Rooms</span>
                </a>
            </li>
            <li>
                <a href="bookings.php" title="Bookings" class="nav-link <?= in_array($currentPage, ['bookings.php', 'booking-details.php'], true) ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    </span>
                    <span class="nav-label">Bookings</span>
                </a>
            </li>
            <li>
                <a href="guests.php" title="Guests" class="nav-link <?= $currentPage === 'guests.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                    </span>
                    <span class="nav-label">Guests</span>
                </a>
            </li>
            <li>
                <a href="payments.php" title="Payments" class="nav-link <?= $currentPage === 'payments.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
                    </span>
                    <span class="nav-label">Payments</span>
                    <?php if ($navPendingPaymentsCount > 0): ?>
                        <span class="nav-badge"><?= $navPendingPaymentsCount ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <?php if (in_array($adminRole, ['admin', 'manager'], true)): ?>
                <li>
                    <a href="reports.php" title="Reports" class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>">
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/></svg>
                        </span>
                        <span class="nav-label">Reports</span>
                    </a>
                </li>
            <?php endif; ?>
            <?php if ($adminRole === 'admin'): ?>
                <li>
                    <a href="staff.php" title="Staff" class="nav-link <?= $currentPage === 'staff.php' ? 'active' : '' ?>">
                        <span class="nav-icon" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                        </span>
                        <span class="nav-label">Staff</span>
                        <?php if ($navPendingStaffCount > 0): ?>
                            <span class="nav-badge"><?= $navPendingStaffCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endif; ?>
            <li>
                <a href="payment-methods.php" title="Payment Settings" class="nav-link <?= $currentPage === 'payment-methods.php' ? 'active' : '' ?>">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                    </span>
                    <span class="nav-label">Payment Settings</span>
                </a>
            </li>

            <li><hr class="admin-sidebar-divider"></li>

            <li>
                <a href="../rooms.php" target="_blank" rel="noopener" title="Preview Website" class="nav-link">
                    <span class="nav-icon" aria-hidden="true">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    </span>
                    <span class="nav-label">Preview Website</span>
                </a>
            </li>
        </ul>

        <div class="admin-sidebar-footer">
            <div class="admin-sidebar-user">
                <div class="admin-sidebar-user-name"><?= e($currentAdmin['full_name'] ?? 'Staff') ?></div>
                <div class="admin-sidebar-user-role"><?= e($adminRole) ?></div>
            </div>
            <a href="logout.php" class="admin-sidebar-logout" title="Log Out">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                <span class="logout-label">Log Out</span>
            </a>
        </div>
    </aside>

    <!-- Mobile Backdrop Overlay -->
    <div class="admin-sidebar-overlay" id="adminSidebarOverlay"></div>

    <!-- Right Content Shell -->
    <div class="admin-shell">
        <header class="admin-topbar">
            <div class="admin-topbar-left">
                <button type="button" class="mobile-sidebar-toggle" id="mobileSidebarToggle" aria-label="Open navigation menu" aria-controls="adminSidebar" aria-expanded="false">
                    &#9776; Menu
                </button>
                <div class="admin-topbar-context">
                    Signed in as: <strong><?= e($currentAdmin['full_name'] ?? 'Staff') ?></strong>
                </div>
            </div>
            <div class="admin-topbar-right">
                <span class="admin-role-pill"><?= e($adminRole) ?></span>
            </div>
        </header>

        <main class="admin-container">

            <?php if ($flashSuccess = get_flash('success')): ?>
                <div class="flash-alert success">
                    <span class="flash-icon" aria-hidden="true">&#10003;</span>
                    <span><?= e($flashSuccess) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($flashError = get_flash('error')): ?>
                <div class="flash-alert error">
                    <span class="flash-icon" aria-hidden="true">&#10007;</span>
                    <span><?= e($flashError) ?></span>
                </div>
            <?php endif; ?>

            <!-- Toast notification container (populated by JS) -->
            <div class="toast-container" aria-live="polite" aria-atomic="true"></div>
