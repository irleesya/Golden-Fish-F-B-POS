<?php

declare(strict_types=1);

require __DIR__ . '/../includes/bootstrap.php';
$admin = require_role($pdo, 'admin');
$user = $admin;

$pageTitle = 'Staff Accounts';
$errors = [];
$notice = '';
$editingStaff = null;
$formFullName = '';
$formUsername = '';
$formStatus = 'active';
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
        $formStatus = $editingStaff['status'];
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
    $formStatusInput = $_POST['status'] ?? 'active';
    $formFullName = is_string($formFullNameInput) ? trim($formFullNameInput) : '';
    $formUsername = is_string($formUsernameInput) ? trim($formUsernameInput) : '';
    $formStatus = is_string($formStatusInput) ? $formStatusInput : '';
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
        $newPasswordInput = $_POST['new_password'] ?? '';
        $confirmationInput = $_POST['password_confirmation'] ?? '';
        $newPassword = is_string($newPasswordInput) ? $newPasswordInput : '';
        $confirmation = is_string($confirmationInput) ? $confirmationInput : '';
        if ($action === 'create' && (strlen($password) < 12 || strlen($password) > 72)) {
            $errors[] = 'A new staff password must be between 12 and 72 bytes.';
        }

        if ($action === 'update' && ($submittedId === null || $submittedId === (int) $admin['id'])) {
            $errors[] = 'The staff account to update is invalid.';
        }
        if ($action === 'update' && !in_array($formStatus, ['active', 'inactive'], true)) {
            $errors[] = 'Choose a valid staff account status.';
        }
        if ($action === 'update' && (!is_string($newPasswordInput) || !is_string($confirmationInput))) {
            $errors[] = 'Enter valid new password values.';
        }
        if ($action === 'update' && ($newPassword !== '' || $confirmation !== '')) {
            if (strlen($newPassword) < 12 || strlen($newPassword) > 72) {
                $errors[] = 'A new staff password must be between 12 and 72 bytes.';
            }
            if ($newPassword !== $confirmation) {
                $errors[] = 'New password confirmation does not match.';
            }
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
                    $updateFields = 'username = :username, full_name = :full_name, status = :status';
                    $updateParameters = [
                        'username' => $formUsername,
                        'full_name' => $formFullName,
                        'status' => $formStatus,
                        'id' => $submittedId,
                    ];
                    if ($newPassword !== '') {
                        $updateFields .= ', password_hash = :password_hash';
                        $updateParameters['password_hash'] = password_hash($newPassword, PASSWORD_DEFAULT);
                    }
                    $updateStatement = $pdo->prepare(
                        "UPDATE users SET $updateFields WHERE id = :id AND role = 'staff'"
                    );
                    $updateStatement->execute($updateParameters);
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
                        $_SESSION['staff_notice'] = $newPassword === ''
                            ? 'Staff account updated successfully.'
                            : 'Staff account and password updated successfully.';
                    }
                }

                if ($errors === []) {
                    header('Location: ' . app_url('admin/staff.php'));
                    exit;
                }
            } catch (PDOException $exception) {
                if (is_integrity_constraint_violation($exception)) {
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
                'status' => $formStatus,
            ];
        }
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
$activeModule = 'staff';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS System</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=7'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="home-app">
        <?php require __DIR__ . '/../includes/app_sidebar.php'; ?>
        <main class="home-main">
            <header class="home-header">
                <div>
                    <h1><?php echo escape($pageTitle); ?></h1>
                    <p class="note mb-0">Manage employee access and account status</p>
                </div>
                <div class="home-user">Administrator · <?php echo escape($admin['full_name']); ?></div>
            </header>

            <?php if ($notice !== ''): ?>
                <div class="app-message" role="status"><?php echo escape($notice); ?></div>
            <?php endif; ?>
            <?php foreach ($errors as $error): ?>
                <div class="app-message error" role="alert"><?php echo escape($error); ?></div>
            <?php endforeach; ?>

            <div class="staff-grid<?php echo $editingStaff !== null ? ' is-editing' : ''; ?>">
                <section class="box">
                    <?php if ($editingStaff !== null): ?>
                        <div class="staff-edit-heading">
                            <h2>Edit Staff Account</h2>
                            <a class="btn ghost staff-action staff-back-button"
                               href="<?php echo escape(app_url('admin/staff.php')); ?>"
                               aria-label="Back to Staff Accounts" title="Back to Staff Accounts">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                    <path d="M19 12H5M12 19l-7-7 7-7"></path>
                                </svg>
                            </a>
                        </div>
                    <?php else: ?>
                        <h2>Create Staff Account</h2>
                    <?php endif; ?>
                    <form class="staff-form" method="post" action="<?php echo escape(app_url('admin/staff.php')); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="<?php echo $editingStaff === null ? 'create' : 'update'; ?>">
                        <?php if ($editingStaff !== null): ?>
                            <input type="hidden" name="staff_id" value="<?php echo (int) $editingStaff['id']; ?>">
                        <?php endif; ?>

                        <label class="f" for="full_name">Full name</label>
                        <input class="in" id="full_name" name="full_name" type="text" maxlength="100" required
                               value="<?php echo escape($formFullName); ?>">

                        <label class="f" for="username">Username</label>
                        <input class="in" id="username" name="username" type="text" maxlength="50" autocomplete="off" required
                               value="<?php echo escape($formUsername); ?>">

                        <?php if ($editingStaff === null): ?>
                            <label class="f" for="password">Temporary password</label>
                            <input class="in" id="password" name="password" type="password" minlength="12" maxlength="72"
                                   autocomplete="new-password" required>
                            <p class="note">The staff member can change this password after signing in.</p>
                        <?php else: ?>
                            <div class="staff-edit-section">
                                <h3>Change Password</h3>
                                <p class="note">Leave both password fields blank to keep the current password.</p>
                                <label class="f" for="new_password">New password</label>
                                <input class="in" id="new_password" name="new_password" type="password"
                                       minlength="12" maxlength="72" autocomplete="new-password">
                                <label class="f" for="password_confirmation">Confirm new password</label>
                                <input class="in" id="password_confirmation" name="password_confirmation" type="password"
                                       minlength="12" maxlength="72" autocomplete="new-password">

                                <label class="f" for="staff_status">Account status</label>
                                <select class="in" id="staff_status" name="status" required>
                                    <option value="active" <?php echo $formStatus === 'active' ? 'selected' : ''; ?>>Active</option>
                                    <option value="inactive" <?php echo $formStatus === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                                </select>
                                <p class="note">Inactive accounts cannot sign in.</p>
                            </div>
                        <?php endif; ?>

                        <button class="btn" type="submit">
                            <?php echo $editingStaff === null ? 'Create Staff Account' : 'Save Changes'; ?>
                        </button>
                    </form>
                </section>

                <?php if ($editingStaff === null): ?>
                    <section class="box">
                        <h2>Search Staff</h2>
                        <form class="staff-search" method="get" action="<?php echo escape(app_url('admin/staff.php')); ?>">
                            <label class="f" for="search">Name or username</label>
                            <input class="in" id="search" name="search" type="search" value="<?php echo escape($search); ?>">
                            <button class="btn" type="submit">Search</button>
                            <?php if ($search !== ''): ?>
                                <a class="btn ghost staff-action" href="<?php echo escape(app_url('admin/staff.php')); ?>">Clear</a>
                            <?php endif; ?>
                        </form>
                    </section>
                <?php endif; ?>
            </div>

            <section class="box">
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
                                        <td><span class="tg <?php echo $staff['status'] === 'active' ? 't-ok' : 't-bd'; ?>"><?php echo escape(ucfirst($staff['status'])); ?></span></td>
                                        <td><?php echo escape($staff['created_at']); ?></td>
                                        <td>
                                            <div class="staff-actions">
                                            <a class="btn ghost staff-action" href="<?php echo escape(app_url('admin/staff.php?edit=' . (int) $staff['id'])); ?>">Edit</a>
                                            </div>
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
