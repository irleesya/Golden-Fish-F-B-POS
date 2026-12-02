<?php

declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
$user = require_role($pdo, 'admin');
$pageTitle = 'Administrator Dashboard';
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
            <nav aria-label="Administrator navigation">
                <a class="nav-link active" href="<?php echo escape(app_url('admin/dashboard.php')); ?>">Dashboard</a>
                <a class="nav-link" href="<?php echo escape(app_url('admin/staff.php')); ?>">Staff Accounts</a>
                <a class="nav-link" href="<?php echo escape(app_url('members.php')); ?>">Member Registration</a>
                <a class="nav-link" href="<?php echo escape(app_url('change_password.php')); ?>">Change Password</a>
            </nav>
            <form class="logout-form" method="post" action="<?php echo escape(app_url('logout.php')); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                <button class="nav-link logout-button" type="submit">Sign out</button>
            </form>
        </aside>
        <main class="main-content">
            <header class="page-header">
                <div>
                    <p class="eyebrow">Administrator</p>
                    <h1><?php echo escape($pageTitle); ?></h1>
                </div>
                <p class="user-greeting">Hello, <?php echo escape($user['full_name']); ?></p>
            </header>
            <section class="welcome-card">
                <h2>Authentication is working</h2>
                <p>You are signed in with Administrator access. This lightweight page is reserved for your assigned modules.</p>
            </section>
        </main>
    </div>
</body>
</html>
