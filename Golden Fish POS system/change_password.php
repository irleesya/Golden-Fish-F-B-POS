<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$user = require_authenticated_user($pdo);

$pageTitle = 'Change Password';
$errors = [];
$successMessage = '';
$mustChange = (int) $user['must_change_password'] === 1;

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
                'UPDATE users SET password_hash = :password_hash, must_change_password = 0
                 WHERE id = :id AND status = :status'
            );
            $updateStatement->execute([
                'password_hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id' => (int) $user['id'],
                'status' => 'active',
            ]);

            session_regenerate_id(true);
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $successMessage = 'Your password has been changed successfully.';
            $mustChange = false;
        }
    }
}

$activeModule = 'password';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS System</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=2'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="home-app">
        <?php require __DIR__ . '/includes/app_sidebar.php'; ?>
        <main class="home-main">
            <header class="home-header">
                <div>
                    <h1><?php echo escape($pageTitle); ?></h1>
                    <p class="note mb-0">Update your account password securely</p>
                </div>
                <div class="home-user"><?php echo escape(ucfirst($user['role'])); ?> · <?php echo escape($user['full_name']); ?></div>
            </header>

            <section class="box password-box">
                <?php if ($successMessage !== ''): ?>
                    <div class="app-message" role="status"><?php echo escape($successMessage); ?></div>
                <?php endif; ?>
                <?php if ($mustChange): ?>
                    <div class="app-message" role="status">Your password was reset by an administrator. Choose a new password to continue.</div>
                <?php endif; ?>
                <?php foreach ($errors as $error): ?>
                    <div class="app-message error" role="alert"><?php echo escape($error); ?></div>
                <?php endforeach; ?>
                <p class="note">Use a password between 12 and 72 bytes. Your current password is required to confirm this change.</p>
                <form class="password-form" method="post" action="<?php echo escape(app_url('change_password.php')); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                    <label class="f" for="current_password">Current password</label>
                    <input class="in" id="current_password" name="current_password" type="password"
                           autocomplete="current-password" required>
                    <label class="f" for="new_password">New password</label>
                    <input class="in" id="new_password" name="new_password" type="password" minlength="12" maxlength="72"
                           autocomplete="new-password" required>
                    <label class="f" for="password_confirmation">Confirm new password</label>
                    <input class="in" id="password_confirmation" name="password_confirmation" type="password"
                           minlength="12" maxlength="72" autocomplete="new-password" required>
                    <label class="f" style="display:flex;gap:8px;align-items:center;font-weight:600">
                        <input type="checkbox" id="show-passwords" style="width:auto;min-height:0"> Show passwords
                    </label>
                    <button class="btn" type="submit">Change Password</button>
                </form>
            </section>
        </main>
    </div>
<script>
document.getElementById('show-passwords').addEventListener('change', function () {
    document.querySelectorAll('.password-form input[type=password], .password-form input[data-pw]').forEach(function (input) {
        input.type = this.checked ? 'text' : 'password';
        input.setAttribute('data-pw', '1');
    }, this);
});
</script>
</body>
</html>
