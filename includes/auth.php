<?php
/**
 * Administrator Authentication & Session Security Helper
 * Heritage Cottage Hotel Management System
 * 
 * Enforces session security, prevents fixation, and provides role guards.
 */

// Configure secure session cookie settings before starting session
if (session_status() === PHP_SESSION_NONE) {
    // Start output buffering as a defense against premature header transmission
    if (!ob_get_level()) {
        ob_start();
    }

    $cookieParams = [
        'lifetime' => 0, // Session cookie expires on browser close
        'path'     => '/',
        'domain'   => '',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true, // Mitigate XSS cookie theft
        'samesite' => 'Lax'  // Mitigate cross-site request forgery
    ];
    session_set_cookie_params($cookieParams);
    session_start();

    // Always initialize the CSRF token at session start so it exists from the
    // beginning of a session, independent of when csrf_field() is first called.
    // This prevents token mismatch when a form is rendered before any CSRF field
    // is emitted, or when admin_login() regenerates the token after a form is open.
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    // Apply production security headers (defense in depth). Only when headers
    // have not already been sent, and only on non-API/non-AJAX HTML responses.
    if (!headers_sent() && strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') === false) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('X-XSS-Protection: 1; mode=block');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        if ($isHttps) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/csrf.php';

/**
 * Check if an administrator is currently logged in.
 * 
 * @return bool
 */
function is_admin_logged_in(): bool {
    return !empty($_SESSION['admin_user']) && !empty($_SESSION['admin_user']['admin_id']);
}

/**
 * Retrieve current logged in administrator data from session.
 * 
 * @return array|null
 */
function get_current_admin(): ?array {
    return $_SESSION['admin_user'] ?? null;
}

/**
 * Enforce that the current visitor is an authenticated administrator.
 * Redirects to the login page if not authenticated.
 * 
 * @param array $allowedRoles Optional list of roles permitted to view the page.
 */
function require_admin_login(array $allowedRoles = []): void {
    if (!is_admin_logged_in()) {
        set_flash('error', 'Please log in to access the administration panel.');
        header('Location: login.php');
        exit;
    }

    $admin = get_current_admin();

    // Verify role permissions if specified
    if (!empty($allowedRoles) && !in_array($admin['role'], $allowedRoles, true)) {
        http_response_code(403);
        set_flash('error', 'Access denied. You do not have permission for this resource.');
        header('Location: dashboard.php');
        exit;
    }
}

/**
 * Enforce role-based authorization for a specific operation.
 * Returns true if the current admin is authorized, false otherwise.
 * Does not redirect — intended for fine-grained operation-level checks.
 * 
 * @param array $allowedRoles Roles permitted to perform the operation
 * @return bool
 */
function is_authorized(array $allowedRoles): bool {
    $admin = get_current_admin();
    if (!$admin) {
        return false;
    }
    return in_array($admin['role'] ?? '', $allowedRoles, true);
}

/**
 * Establish an authenticated session for an administrator.
 * Regenerates the session ID to defend against session fixation attacks.
 * 
 * @param array $admin Record from database table admin_users
 */
function admin_login(array $admin): void {
    // Regenerate session ID and delete old session file on server
    session_regenerate_id(true);

    $_SESSION['admin_user'] = [
        'admin_id'   => (int)$admin['admin_id'],
        'full_name'  => $admin['full_name'],
        'email'      => $admin['email'],
        'role'       => $admin['role']
    ];

    // Refresh CSRF token for the new authenticated session
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Safely destroy the administrative session and clear session cookie.
 */
function admin_logout(): void {
    $_SESSION = [];

    // Delete session cookie
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
