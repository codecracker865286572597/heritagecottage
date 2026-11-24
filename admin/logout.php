<?php
/**
 * Administrator Logout
 * Heritage Cottage Hotel Management System
 */

require_once __DIR__ . '/../includes/auth.php';

admin_logout();

// Start a fresh, unauthenticated session solely to store the logout confirmation notice
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

set_flash('success', 'You have been logged out securely.');
header('Location: login.php');
exit;
