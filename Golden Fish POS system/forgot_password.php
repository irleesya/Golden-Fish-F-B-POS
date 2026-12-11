<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Forgot password';
$errorMessage = '';
$submitted = false;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = $_POST['username'] ?? '';
    $icInput = $_POST['ic_number'] ?? '';
    $username = is_string($usernameInput) ? trim($usernameInput) : '';
    $icNumber = is_string($icInput) ? trim($icInput) : '';

    if (!csrf_token_is_valid()) {
        $errorMessage = 'Your form session expired. Refresh the page and try again.';
    } elseif ($username === '' || preg_match('/^\d{12}$/D', $icNumber) !== 1) {
        $errorMessage = 'Enter your username and your 12-digit IC number without dashes.';
    } else {
        $statement = $pdo->prepare(
            "SELECT id FROM users
             WHERE username = :username AND ic_number = :ic_number
               AND role = 'staff' AND status = 'active'
             LIMIT 1"
        );
        $statement->execute(['username' => $username, 'ic_number' => $icNumber]);
        $userId = $statement->fetchColumn();
        if ($userId !== false) {
            $pendingStatement = $pdo->prepare(
                "SELECT COUNT(*) FROM password_reset_requests WHERE user_id = :id AND status = 'pending'"
            );
            $pendingStatement->execute(['id' => (int) $userId]);
            if ((int) $pendingStatement->fetchColumn() === 0) {
                $insertStatement = $pdo->prepare(
                    'INSERT INTO password_reset_requests (user_id) VALUES (:id)'
                );
                $insertStatement->execute(['id' => (int) $userId]);
            }
        }
        // Same answer whether or not the details matched, so this cannot be used to probe accounts.
        $submitted = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS System</title>
    <link rel="stylesheet" href="<?php echo escape(app_url('assets/css/style.css')); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body class="auth-page">
    <main class="auth-card">
        <p class="eyebrow">Golden Fish POS System</p>
        <h1><?php echo escape($pageTitle); ?></h1>

        <?php if ($submitted): ?>
            <div class="alert alert-success">
                If your details match a staff account, an administrator has been notified and will
                give you a temporary password. You will be asked to choose a new one when you sign in.
            </div>
        <?php else: ?>
            <p class="muted">Enter your username and 12-digit IC number. An administrator will review the request and give you a temporary password.</p>
            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error"><?php echo escape($errorMessage); ?></div>
            <?php endif; ?>
            <form method="post" action="<?php echo escape(app_url('forgot_password.php')); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">

                <label for="username">Username</label>
                <input id="username" name="username" type="text" maxlength="50" autocomplete="username"
                       autocapitalize="none" spellcheck="false" autofocus required value="<?php echo escape($username); ?>">

                <label for="ic_number">IC number (12 digits, no dashes)</label>
                <input id="ic_number" name="ic_number" type="text" inputmode="numeric" pattern="\d{12}"
                       maxlength="12" autocomplete="off" required>

                <button class="button button-primary button-full" type="submit">Request password reset</button>
            </form>
        <?php endif; ?>
        <p class="back-link"><a href="<?php echo escape(app_url('login.php')); ?>">Back to sign in</a></p>
    </main>
</body>
</html>
