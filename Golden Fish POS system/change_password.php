<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$user = require_authenticated_user($pdo);

$pageTitle = 'Change Password';
$errors = [];
$successMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $currentPasswordInput = $_POST['current_password'] ?? '';
    $newPasswordInput = $_POST['new_password'] ?? '';
    $confirmationInput = $_POST['password_confirmation'] ?? '';
    $currentPassword = is_string($currentPasswordInput) ? $currentPasswordInput : '';
    $newPassword = is_string($newPasswordInput) ? $newPasswordInput : '';
    $confirmation = is_string($confirmationInput) ? $confirmationInput : '';

    if (!csrf_token_is_valid()) {
        $errors[] = 'Your form session expired. Refresh the page and try again.';
    }
    if (strlen($newPassword) < 12 || strlen($newPassword) > 72) {
        $errors[] = 'New password must be between 12 and 72 bytes.';
    }
    if ($newPassword !== $confirmation) {
        $errors[] = 'New password confirmation does not match.';
    }

    if ($errors === []) {
        $passwordStatement = $pdo->prepare(
            'SELECT password_hash FROM users WHERE id = :id AND status = :status LIMIT 1'
        );
        $passwordStatement->execute([
            'id' => (int) $user['id'],
            'status' => 'active',
        ]);
        $passwordHash = $passwordStatement->fetchColumn();

        if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
            $errors[] = 'Current password is incorrect.';
        } elseif (password_verify($newPassword, $passwordHash)) {
            $errors[] = 'Choose a new password different from your current password.';
        } else {
            $updateStatement = $pdo->prepare(
                'UPDATE users SET password_hash = :password_hash WHERE id = :id AND status = :status'
            );
            $updateStatement->execute([
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id' => (int) $user['id'],
                'status' => 'active',
            ]);

            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $successMessage = 'Your password has been changed successfully.';
        }
    }
}

$dashboardUrl = dashboard_path_for_role($user['role']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS System</title>
    <link rel="stylesheet" href="<?php echo escape(app_url('assets/css/style.css')); ?>">
</head>
<body>
    <div class="app-shell">
        <aside class="sidebar">
            <a class="brand" href="<?php echo escape(app_url('')); ?>">Golden Fish <span>POS System</span></a>
            <p class="nav-label">MY MODULES</p>
            <nav aria-label="<?php echo escape(ucfirst($user['role'])); ?> navigation">
                <a class="nav-link" href="<?php echo escape($dashboardUrl); ?>">Dashboard</a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="nav-link" href="<?php echo escape(app_url('admin/staff.php')); ?>">Staff Accounts</a>
                <?php endif; ?>
                <a class="nav-link active" href="<?php echo escape(app_url('change_password.php')); ?>">Change Password</a>
            </nav>
            <form class="logout-form" method="post" action="<?php echo escape(app_url('logout.php')); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                <button class="nav-link logout-button" type="submit">Sign out</button>
            </form>
        </aside>
        <main class="main-content">
            <header class="page-header">
                <div>
                    <p class="eyebrow"><?php echo escape(ucfirst($user['role'])); ?></p>
                    <h1><?php echo escape($pageTitle); ?></h1>
                </div>
                <p class="user-greeting">Hello, <?php echo escape($user['full_name']); ?></p>
            </header>
            <section class="panel narrow-panel">
                <?php if ($successMessage !== ''): ?>
                    <div class="alert alert-success"><?php echo escape($successMessage); ?></div>
                <?php endif; ?>
                <?php foreach ($errors as $error): ?>
                    <div class="alert alert-error"><?php echo escape($error); ?></div>
                <?php endforeach; ?>
                <p class="field-help">Use a password between 12 and 72 bytes. Your current password is required to confirm this change.</p>
                <form method="post" action="<?php echo escape(app_url('change_password.php')); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                    <label for="current_password">Current password</label>
                    <input id="current_password" name="current_password" type="password"
                           autocomplete="current-password" required>
                    <label for="new_password">New password</label>
                    <input id="new_password" name="new_password" type="password" minlength="12" maxlength="72"
                           autocomplete="new-password" required>
                    <label for="password_confirmation">Confirm new password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password"
                           minlength="12" maxlength="72" autocomplete="new-password" required>
                    <button class="button button-primary" type="submit">Change Password</button>
                </form>
            </section>
        </main>
    </div>
</body>
</html>
