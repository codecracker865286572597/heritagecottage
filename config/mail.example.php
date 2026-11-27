<?php
/**
 * SMTP Mail Configuration Template
 * Heritage Cottage Hotel Management System
 *
 * Copy this file to config/mail.php and fill in your credentials, OR
 * set the corresponding environment variables (SMTP_HOST, SMTP_PORT, etc.).
 *
 * IMPORTANT:
 * - config/mail.php is excluded from Git via .gitignore.
 * - For Gmail SMTP, NEVER use your normal Gmail password.
 *   Generate a 16-character Google App Password under:
 *   Google Account -> Security -> 2-Step Verification -> App passwords.
 */

return [
    'host'       => getenv('SMTP_HOST') ?: 'smtp.gmail.com',
    'port'       => (int)(getenv('SMTP_PORT') ?: 587),
    'encryption' => getenv('SMTP_ENCRYPTION') ?: 'tls', // 'tls' = STARTTLS (port 587)
    'username'   => getenv('SMTP_USERNAME') ?: '',       // e.g. yourhotel@gmail.com
    'password'   => getenv('SMTP_PASSWORD') ?: '',       // 16-char Gmail App Password
    'from_email' => getenv('SMTP_FROM_EMAIL') ?: 'Hyerafrancis9@gmail.com',
    'from_name'  => getenv('SMTP_FROM_NAME') ?: 'Heritage Cottage Hotel',
];
