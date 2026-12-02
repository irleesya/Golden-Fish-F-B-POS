<?php

declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
$admin = require_role($pdo, 'admin');

$pageTitle = 'Staff Accounts';
$errors = [];
$notice = '';
$editingStaff = null;
$formFullName = '';
$formUsername = '';
$editingId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editingId = is_int($editingId) && $editingId > 0 ? $editingId : null;

if (isset($_SESSION['staff_notice']) && is_string($_SESSION['staff_notice'])) {
    $notice = $_SESSION['staff_notice'];
    unset($_SESSION['staff_notice']);
}

if ($editingId !== null) {
    $editStatement = $pdo->prepare(
        "SELECT id, username, full_name, status
         FROM users
         WHERE id = :id AND role = 'staff'
         LIMIT 1"
    );
    $editStatement->execute(['id' => $editingId]);
    $editingStaff = $editStatement->fetch();
    if ($editingStaff !== false) {
        $formFullName = $editingStaff['full_name'];
        $formUsername = $editingStaff['username'];
    } else {
        $editingStaff = null;
        $errors[] = 'The requested staff account was not found.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionInput = $_POST['action'] ?? '';
    $action = is_string($actionInput) ? $actionInput : '';
    $formFullNameInput = $_POST['full_name'] ?? '';
    $formUsernameInput = $_POST['username'] ?? '';
    $formFullName = is_string($formFullNameInput) ? trim($formFullNameInput) : '';
    $formUsername = is_string($formUsernameInput) ? trim($formUsernameInput) : '';
    $submittedId = filter_input(INPUT_POST, 'staff_id', FILTER_VALIDATE_INT);
    $submittedId = is_int($submittedId) && $submittedId > 0 ? $submittedId : null;

    if (!csrf_token_is_valid()) {
        $errors[] = 'Your form session expired. Refresh the page and try again.';
    } elseif ($action === 'create' || $action === 'update') {
        if ($formFullName === '' || strlen($formFullName) > 100) {
            $errors[] = 'Full name is required and must be 100 characters or fewer.';
        }
        if ($formUsername === '' || strlen($formUsername) > 50) {
            $errors[] = 'Username is required and must be 50 characters or fewer.';
        }

        $passwordInput = $_POST['password'] ?? '';
        $password = is_string($passwordInput) ? $passwordInput : '';
        if ($action === 'create' && (strlen($password) < 12 || strlen($password) > 72)) {
            $errors[] = 'A new staff password must be between 12 and 72 bytes.';
        }

        if ($action === 'update' && ($submittedId === null || $submittedId === (int) $admin['id'])) {
            $errors[] = 'The staff account to update is invalid.';
        }

        if ($errors === []) {
            try {
                if ($action === 'create') {
                    $insertStatement = $pdo->prepare(
                        "INSERT INTO users (username, password_hash, full_name, role, status)
                         VALUES (:username, :password_hash, :full_name, 'staff', 'active')"
                    );
                    $insertStatement->execute([
                        'username' => $formUsername,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name' => $formFullName,
                    ]);
                    $_SESSION['staff_notice'] = 'Staff account created successfully.';
                } else {
                    $updateStatement = $pdo->prepare(
                        "UPDATE users
                         SET username = :username, full_name = :full_name
                         WHERE id = :id AND role = 'staff'"
                    );
                    $updateStatement->execute([
                        'username' => $formUsername,
                        'full_name' => $formFullName,
                        'id' => $submittedId,
                    ]);
                    if ($updateStatement->rowCount() === 0) {
                        $existsStatement = $pdo->prepare(
                            "SELECT COUNT(*) FROM users WHERE id = :id AND role = 'staff'"
                        );
                        $existsStatement->execute(['id' => $submittedId]);
                        if ((int) $existsStatement->fetchColumn() === 0) {
                            $errors[] = 'The staff account no longer exists.';
                        }
                    }
                    if ($errors === []) {
                        $_SESSION['staff_notice'] = 'Staff account updated successfully.';
                    }
                }

                if ($errors === []) {
                    header('Location: ' . app_url('admin/staff.php'));
                    exit;
                }
            } catch (PDOException $exception) {
                if ($exception->getCode() === '23000') {
                    $errors[] = 'That username is already in use. Choose another one.';
                } else {
                    error_log('Staff account save error: ' . $exception->getMessage());
                    throw new RuntimeException('The staff account could not be saved.');
                }
            }
        }

        if ($action === 'update' && $submittedId !== null) {
            $editingId = $submittedId;
            $editingStaff = [
                'id' => $submittedId,
                'username' => $formUsername,
                'full_name' => $formFullName,
                'status' => 'active',
            ];
        }
    } elseif ($action === 'toggle_status' && $submittedId !== null && $submittedId !== (int) $admin['id']) {
        $statusStatement = $pdo->prepare(
            "UPDATE users
             SET status = CASE WHEN status = 'active' THEN 'inactive' ELSE 'active' END
             WHERE id = :id AND role = 'staff'"
        );
        $statusStatement->execute(['id' => $submittedId]);
        if ($statusStatement->rowCount() === 1) {
            $_SESSION['staff_notice'] = 'Staff account status updated.';
            header('Location: ' . app_url('admin/staff.php'));
            exit;
        }
        $errors[] = 'The staff account was not found or its status did not change.';
    } else {
        $errors[] = 'The requested action is invalid.';
    }
}

$searchInput = $_GET['search'] ?? '';
$search = is_string($searchInput) ? trim($searchInput) : '';
$staffStatement = $pdo->prepare(
    "SELECT id, username, full_name, status, created_at
     FROM users
     WHERE role = 'staff'
       AND (:search = '' OR username LIKE :username_search OR full_name LIKE :name_search)
     ORDER BY full_name, id"
);
$likeSearch = '%' . $search . '%';
$staffStatement->execute([
    'search' => $search,
    'username_search' => $likeSearch,
    'name_search' => $likeSearch,
]);
$staffAccounts = $staffStatement->fetchAll();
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
                <a class="nav-link" href="<?php echo escape(app_url('admin/dashboard.php')); ?>">Dashboard</a>
                <a class="nav-link active" href="<?php echo escape(app_url('admin/staff.php')); ?>">Staff Accounts</a>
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
                <p class="user-greeting">Hello, <?php echo escape($admin['full_name']); ?></p>
            </header>

            <?php if ($notice !== ''): ?>
                <div class="alert alert-success"><?php echo escape($notice); ?></div>
            <?php endif; ?>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-error"><?php echo escape($error); ?></div>
            <?php endforeach; ?>

            <div class="content-grid">
                <section class="panel">
                    <h2><?php echo $editingStaff === null ? 'Create Staff Account' : 'Edit Staff Account'; ?></h2>
                    <form method="post" action="<?php echo escape(app_url('admin/staff.php')); ?>"
                          onsubmit="return confirm('Change this staff account status?');">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="<?php echo $editingStaff === null ? 'create' : 'update'; ?>">
                        <?php if ($editingStaff !== null): ?>
                            <input type="hidden" name="staff_id" value="<?php echo (int) $editingStaff['id']; ?>">
                        <?php endif; ?>

                        <label for="full_name">Full name</label>
                        <input id="full_name" name="full_name" type="text" maxlength="100" required
                               value="<?php echo escape($formFullName); ?>">

                        <label for="username">Username</label>
                        <input id="username" name="username" type="text" maxlength="50" autocomplete="off" required
                               value="<?php echo escape($formUsername); ?>">

                        <?php if ($editingStaff === null): ?>
                            <label for="password">Temporary password</label>
                            <input id="password" name="password" type="password" minlength="12" maxlength="72"
                                   autocomplete="new-password" required>
                            <p class="field-help">The staff member can change this password after signing in.</p>
                        <?php endif; ?>

                        <button class="button button-primary" type="submit">
                            <?php echo $editingStaff === null ? 'Create Staff Account' : 'Save Changes'; ?>
                        </button>
                        <?php if ($editingStaff !== null): ?>
                            <a class="button button-secondary" href="<?php echo escape(app_url('admin/staff.php')); ?>">Cancel</a>
                        <?php endif; ?>
                    </form>
                </section>

                <section class="panel">
                    <h2>Search Staff</h2>
                    <form class="search-form" method="get" action="<?php echo escape(app_url('admin/staff.php')); ?>">
                        <label for="search">Name or username</label>
                        <input id="search" name="search" type="search" value="<?php echo escape($search); ?>">
                        <button class="button button-primary" type="submit">Search</button>
                        <?php if ($search !== ''): ?>
                            <a class="button button-secondary" href="<?php echo escape(app_url('admin/staff.php')); ?>">Clear</a>
                        <?php endif; ?>
                    </form>
                </section>
            </div>

            <section class="panel table-panel">
                <h2>Staff Accounts (<?php echo count($staffAccounts); ?>)</h2>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Full Name</th>
                                <th>Username</th>
                                <th>Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($staffAccounts === []): ?>
                                <tr><td colspan="5" class="empty-state">No staff accounts found.</td></tr>
                            <?php else: ?>
                                <?php foreach ($staffAccounts as $staff): ?>
                                    <tr>
                                        <td><?php echo escape($staff['full_name']); ?></td>
                                        <td><?php echo escape($staff['username']); ?></td>
                                        <td><span class="status-badge status-<?php echo escape($staff['status']); ?>"><?php echo escape(ucfirst($staff['status'])); ?></span></td>
                                        <td><?php echo escape($staff['created_at']); ?></td>
                                        <td class="table-actions">
                                            <a class="text-link" href="<?php echo escape(app_url('admin/staff.php?edit=' . (int) $staff['id'])); ?>">Edit</a>
                                            <form method="post" action="<?php echo escape(app_url('admin/staff.php')); ?>">
                                                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                                <input type="hidden" name="action" value="toggle_status">
                                                <input type="hidden" name="staff_id" value="<?php echo (int) $staff['id']; ?>">
                                                <button class="text-button" type="submit">
                                                    <?php echo $staff['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
