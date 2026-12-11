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

// Idempotent upgrades for databases created before these columns existed.
$columnExists = static function (PDO $pdo, string $table, string $column): bool {
    $statement = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );
    $statement->execute([$table, $column]);
    return (int) $statement->fetchColumn() > 0;
};
try {
    if (!$columnExists($pdo, 'users', 'staff_code')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN staff_code VARCHAR(20) NULL, ADD UNIQUE KEY uq_users_staff_code (staff_code)');
    }
    if (!$columnExists($pdo, 'users', 'ic_number')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN ic_number CHAR(12) NULL, ADD UNIQUE KEY uq_users_ic_number (ic_number)');
    }
    if (!$columnExists($pdo, 'users', 'must_change_password')) {
        $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
    }
    $pdo->exec("UPDATE users SET staff_code = CONCAT('GF', LPAD(id, 4, '0')) WHERE role = 'staff' AND staff_code IS NULL");
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS password_reset_requests (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id INT UNSIGNED NOT NULL,
            status ENUM('pending', 'completed', 'dismissed') NOT NULL DEFAULT 'pending',
            requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            handled_by INT UNSIGNED NULL,
            handled_at TIMESTAMP NULL,
            PRIMARY KEY (id),
            KEY idx_reset_status (status),
            KEY idx_reset_user (user_id),
            CONSTRAINT fk_reset_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    fwrite(STDERR, "init_db: staff identity / password reset schema ready\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'init_db: upgrade failed: ' . $error->getMessage() . "\n");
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
