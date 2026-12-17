<?php
/**
 * Create or update an application user from the command line.
 *
 * Usage (run from the project root):
 *   /opt/lampp/bin/php scripts/create_admin.php <email> <password> [name] [ADMIN|ORGANIZER]
 *
 * Example:
 *   /opt/lampp/bin/php scripts/create_admin.php admin@cricket.local "StrongPass@123" "Admin User" ADMIN
 *
 * Passwords are stored as bcrypt hashes via password_hash().
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script can only be run from the command line.');
}

require_once __DIR__ . '/../config/database.php';

if ($argc < 3) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <email> <password> [name] [ADMIN|ORGANIZER]\n");
    exit(1);
}

$email = trim((string)$argv[1]);
$password = (string)$argv[2];
$name = trim((string)($argv[3] ?? 'Administrator'));
$role = strtoupper(trim((string)($argv[4] ?? 'ADMIN')));

if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
    fwrite(STDERR, "Error: enter a valid email address (max 150 characters).\n");
    exit(1);
}
if (strlen($password) < 8) {
    fwrite(STDERR, "Error: password must be at least 8 characters long.\n");
    exit(1);
}
if ($name === '' || mb_strlen($name) > 100) {
    fwrite(STDERR, "Error: name is required and may not exceed 100 characters.\n");
    exit(1);
}
if (!in_array($role, ['ADMIN', 'ORGANIZER'], true)) {
    fwrite(STDERR, "Error: role must be ADMIN or ORGANIZER.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $pdo = db();
    $existing = $pdo->prepare('SELECT user_id FROM app_user WHERE email = ? LIMIT 1');
    $existing->execute([$email]);
    $row = $existing->fetch();

    if ($row) {
        $update = $pdo->prepare('UPDATE app_user SET name = ?, password_hash = ?, role = ? WHERE user_id = ?');
        $update->execute([$name, $hash, $role, $row['user_id']]);
        echo "Updated existing user #{$row['user_id']} ({$email}) with role {$role}.\n";
    } else {
        $insert = $pdo->prepare('INSERT INTO app_user (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $insert->execute([$name, $email, $hash, $role]);
        echo 'Created user #' . $pdo->lastInsertId() . " ({$email}) with role {$role}.\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Database error: ' . $e->getMessage() . "\n");
    exit(1);
}
