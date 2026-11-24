<?php
/**
 * CSRF Protection Helper
 * Heritage Cottage Hotel Management System
 * 
 * Provides cryptographically secure anti-CSRF token generation and verification.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate or retrieve an existing CSRF token for the current session.
 * 
 * @return string 64-character hexadecimal token
 */
function get_csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Render a hidden HTML input containing the CSRF token.
 * 
 * @return string HTML input element
 */
function csrf_field(): string {
    $token = htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Verify that the submitted CSRF token matches the session token.
 * Uses hash_equals to prevent timing attacks.
 * 
 * @param string|null $token Submitted token from POST or headers
 * @return bool True if valid, false otherwise
 */
function verify_csrf_token(?string $token): bool {
    if (empty($token) || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}
