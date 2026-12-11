<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';

$pageTitle = 'Sign in';
$errorMessage = '';
$username = '';
$adminExistsStatement = $pdo->query("SELECT EXISTS(SELECT 1 FROM users WHERE role = 'admin')");
$initialSetupAvailable = (int) $adminExistsStatement->fetchColumn() === 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $usernameInput = $_POST['username'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $username = is_string($usernameInput) ? trim($usernameInput) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';

    if (!csrf_token_is_valid()) {
        $errorMessage = 'Your form session expired. Refresh the page and try again.';
    } elseif ($username === '' || $password === '') {
        $errorMessage = 'Enter your username and password.';
    } else {
        $statement = $pdo->prepare(
            'SELECT id, username, password_hash, full_name, role
             FROM users
             WHERE username = :username AND status = :status
             LIMIT 1'
        );
        $statement->execute([
            'username' => $username,
            'status' => 'active',
        ]);
        $user = $statement->fetch();

        if ($user !== false && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['username'] = $user['username'];
            $_SESSION['full_name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $landingPath = $user['role'] === 'staff'
                ? project_url('ProdManage&odering/ordering/index.php')
                : dashboard_path();
            header('Location: ' . $landingPath);
            exit;
        }

        $errorMessage = 'Invalid username or password.';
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
        <p class="muted">Sign in with your Administrator or Staff account.</p>

        <?php if ($errorMessage !== ''): ?>
            <div class="alert alert-error"><?php echo escape($errorMessage); ?></div>
        <?php endif; ?>

        <form method="post" action="<?php echo escape(app_url('login.php')); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">

            <label for="username">Username</label>
            <input id="username" name="username" type="text" maxlength="50"
                   autocomplete="username" required value="<?php echo escape($username); ?>">

            <label for="password">Password</label>
            <input id="password" name="password" type="password"
                   autocomplete="current-password" required>

            <button class="button button-primary button-full" type="submit">Sign in</button>
        </form>

        <?php if ($initialSetupAvailable): ?>
            <p class="setup-link">
                First time here?
                <a href="<?php echo escape(app_url('setup_admin.php')); ?>">Set up the first Administrator</a>
            </p>
        <?php endif; ?>
    </main>
</body>
</html>
