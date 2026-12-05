<?php
// Runs at container start: creates tables from database/schema.sql if missing,
// and creates the first admin user from ADMIN_USERNAME / ADMIN_PASSWORD.
declare(strict_types=1);

require __DIR__ . '/../config/database.php';

$exists = $pdo->query("SHOW TABLES LIKE 'users'")->fetchColumn();
if (!$exists) {
    $sql = file_get_contents(__DIR__ . '/../database/schema.sql');
    $sql = preg_replace('/^\s*CREATE DATABASE[^;]*;/ims', '', $sql);
    $sql = preg_replace('/^\s*USE\s+[^;]*;/im', '', $sql);
    $pdo->exec($sql);
    fwrite(STDERR, "init_db: schema created\n");
}

$adminUser = getenv('ADMIN_USERNAME') ?: 'admin';
$adminPass = getenv('ADMIN_PASSWORD') ?: '';
if ($adminPass !== '') {
    $count = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare("INSERT INTO users (username, password_hash, full_name, role, status) VALUES (?, ?, ?, 'admin', 'active')");
        $stmt->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT), 'Administrator']);
        fwrite(STDERR, "init_db: admin user created\n");
    }
}
