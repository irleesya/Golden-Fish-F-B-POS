<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$userId = $_SESSION['user_id'] ?? null;
if (is_int($userId) && $userId > 0) {
    $statement = $pdo->prepare(
        'SELECT role, status FROM users WHERE id = :id LIMIT 1'
    );
    $statement->execute(['id' => $userId]);
    $user = $statement->fetch();

    if ($user !== false && $user['status'] === 'active') {
        header('Location: ' . dashboard_path_for_role($user['role']));
        exit;
    }

    clear_session();
}

header('Location: ' . app_url('login.php'));
exit;
