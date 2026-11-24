<?php
/**
 * Global Helper Functions
 * Heritage Cottage Hotel Management System
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Escape output for safe HTML rendering (XSS prevention).
 * 
 * @param mixed $value
 * @return string
 */
function e($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Format a numeric amount as currency.
 * 
 * @param float|int|string $amount
 * @param string $currency
 * @return string
 */
function format_price($amount, string $currency = 'TZS'): string {
    $formatted = number_format((float)$amount, 0, '.', ',');
    return $currency . ' ' . $formatted;
}

/**
 * Set a one-time flash notification message.
 * 
 * @param string $type 'success', 'error', 'info', or 'warning'
 * @param string $message
 */
function set_flash(string $type, string $message): void {
    if (!isset($_SESSION['flash'])) {
        $_SESSION['flash'] = [];
    }
    $_SESSION['flash'][$type] = $message;
}

/**
 * Retrieve and clear a flash notification message.
 * 
 * @param string $type
 * @return string|null
 */
function get_flash(string $type): ?string {
    if (isset($_SESSION['flash'][$type])) {
        $msg = $_SESSION['flash'][$type];
        unset($_SESSION['flash'][$type]);
        return $msg;
    }
    return null;
}

/**
 * Check if a flash notification message exists.
 * 
 * @param string $type
 * @return bool
 */
function has_flash(string $type): bool {
    return !empty($_SESSION['flash'][$type]);
}
