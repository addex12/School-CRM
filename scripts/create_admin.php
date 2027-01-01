<?php
/**
 * School CRM — create (or reset) the first administrator account.
 *
 * Usage:
 *   php scripts/create_admin.php <username> <email> <password>
 *
 * The account is created with the "admin" role and marked active so you can
 * sign in immediately. Run once after importing db.sql on a fresh install.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script must be run from the command line.\n");
}

$cliArgs = $_SERVER['argv'] ?? [];
if (count($cliArgs) < 4) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <username> <email> <password>\n");
    exit(1);
}

[, $username, $email, $password] = $cliArgs;
$username = trim($username);
$email = trim($email);

if ($username === '' || $email === '' || $password === '') {
    fwrite(STDERR, "Username, email and password are all required.\n");
    exit(1);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid email address.\n");
    exit(1);
}
if (strlen($password) < 8) {
    fwrite(STDERR, "Password must be at least 8 characters.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/config.php';

$pdo = db();
try {
    $roleStmt = $pdo->prepare("SELECT id FROM roles WHERE role_name = ?");
    $roleStmt->execute(['admin']);
    $roleId = $roleStmt->fetchColumn();
    if (!$roleId) {
        $pdo->exec("INSERT INTO roles (role_name, description) VALUES ('admin', 'System Administrator')");
        $roleId = (int)$pdo->lastInsertId();
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $check = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1");
    $check->execute([$username, $email]);
    $existingId = $check->fetchColumn();

    if ($existingId) {
        $update = $pdo->prepare("UPDATE users SET password = ?, role_id = ?, active = 1 WHERE id = ?");
        $update->execute([$hash, $roleId, $existingId]);
        echo "Updated existing account #{$existingId} ({$username}) as an active administrator.\n";
    } else {
        $insert = $pdo->prepare("INSERT INTO users (username, email, password, role_id, active, first_name, last_name) VALUES (?, ?, ?, ?, 1, 'System', 'Administrator')");
        $insert->execute([$username, $email, $hash, $roleId]);
        echo "Created administrator account #{$pdo->lastInsertId()} ({$username}).\n";
    }
    echo "You can now sign in at login.php with username '{$username}'.\n";
} catch (Exception $e) {
    fwrite(STDERR, "Failed to create administrator: " . $e->getMessage() . "\n");
    exit(1);
}
