<?php
/**
 * Admin User CLI Utility
 * Heritage Cottage Hotel Management System
 * 
 * Usage from command line (PowerShell or Terminal):
 * php admin/add_admin.php "Full Name" "email@example.com" "password" "role"
 * Roles: admin, manager, receptionist (default: admin)
 */

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit('This administrative script may only be executed from the CLI command line for security.');
}

require_once __DIR__ . '/../config/database.php';

$name = $argv[1] ?? null;
$email = $argv[2] ?? null;
$password = $argv[3] ?? null;
$role = $argv[4] ?? 'admin';

if (empty($name) || empty($email) || empty($password)) {
    echo "\n=======================================================\n";
    echo "  Heritage Cottage Hotel — Admin Account CLI Tool\n";
    echo "=======================================================\n";
    echo "Usage:\n";
    echo "  php admin/add_admin.php \"<Full Name>\" \"<Email>\" \"<Password>\" [role]\n\n";
    echo "Example:\n";
    echo "  php admin/add_admin.php \"Reception Staff\" \"reception@heritagecottage.com\" \"HeritagePass123!\" receptionist\n\n";
    echo "Permitted roles: admin, manager, receptionist\n";
    echo "=======================================================\n\n";
    exit(1);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    echo "Error: Invalid email address '$email'.\n";
    exit(1);
}

$validRoles = ['admin', 'manager', 'receptionist'];
if (!in_array($role, $validRoles, true)) {
    echo "Error: Invalid role '$role'. Must be one of: " . implode(', ', $validRoles) . "\n";
    exit(1);
}

try {
    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare('
        INSERT INTO admin_users (full_name, email, password_hash, role, is_active)
        VALUES (:name, :email, :hash, :role, 1)
        ON DUPLICATE KEY UPDATE
            full_name = VALUES(full_name),
            password_hash = VALUES(password_hash),
            role = VALUES(role),
            is_active = 1
    ');

    $stmt->execute([
        ':name'  => $name,
        ':email' => $email,
        ':hash'  => $hash,
        ':role'  => $role
    ]);

    echo "\n[SUCCESS] Administrator account created/updated successfully!\n";
    echo "- Name: $name\n";
    echo "- Email: $email\n";
    echo "- Role: $role\n";
    echo "- Password: (hashed and stored securely)\n\n";
} catch (PDOException $e) {
    echo "[ERROR] Database failure: " . $e->getMessage() . "\n";
    exit(1);
}
