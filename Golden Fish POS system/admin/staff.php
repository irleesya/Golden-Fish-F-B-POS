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
$formIc = '';
$tempPasswordNotice = null;
$editingId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editingId = is_int($editingId) && $editingId > 0 ? $editingId : null;

if (isset($_SESSION['staff_notice']) && is_string($_SESSION['staff_notice'])) {
    $notice = $_SESSION['staff_notice'];
    unset($_SESSION['staff_notice']);
}

if (isset($_SESSION['staff_temp_password']) && is_array($_SESSION['staff_temp_password'])) {
    $tempPasswordNotice = $_SESSION['staff_temp_password'];
    unset($_SESSION['staff_temp_password']);
}

if ($editingId !== null) {
    $editStatement = $pdo->prepare(
        "SELECT id, username, full_name, status, staff_code, ic_number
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
        $formIc = (string) ($editingStaff['ic_number'] ?? '');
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
    $formIcInput = $_POST['ic_number'] ?? '';
    $formIc = is_string($formIcInput) ? trim($formIcInput) : '';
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

        if ($action === 'create' || ($action === 'update' && $formIc !== '')) {
            $icError = malaysian_ic_error($formIc);
            if ($icError !== null) {
                $errors[] = $icError;
            }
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
        $createConfirmationInput = $_POST['password_confirmation'] ?? '';
        if ($action === 'create' && $password !== (is_string($createConfirmationInput) ? $createConfirmationInput : '')) {
            $errors[] = 'Password confirmation does not match.';
        }
        if ($action === 'create' && $formUsername !== '' && !preg_match('/^[A-Za-z0-9._-]+$/', $formUsername)) {
            $errors[] = 'Username can only contain letters, numbers, dots, dashes and underscores.';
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
                        "INSERT INTO users (username, password_hash, full_name, role, status, ic_number, must_change_password)
                         VALUES (:username, :password_hash, :full_name, 'staff', 'active', :ic_number, 1)"
                    );
                    $insertStatement->execute([
                        'username' => $formUsername,
                        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name' => $formFullName,
                        'ic_number' => $formIc,
                    ]);
                    $newStaffId = (int) $pdo->lastInsertId();
                    $pdo->prepare('UPDATE users SET staff_code = :code WHERE id = :id')
                        ->execute(['code' => 'GF' . str_pad((string) $newStaffId, 4, '0', STR_PAD_LEFT), 'id' => $newStaffId]);
                    $_SESSION['staff_notice'] = 'Staff account created. They must choose a new password the first time they sign in.';
                } else {
                    $updateFields = 'username = :username, full_name = :full_name, status = :status, ic_number = :ic_number';
                    $updateParameters = [
                        'ic_number' => $formIc !== '' ? $formIc : null,
                        'username' => $formUsername,
                        'full_name' => $formFullName,
                        'status' => $formStatus,
                        'id' => $submittedId,
                    ];
                    if ($newPassword !== '') {
                        $updateFields .= ', must_change_password = 1, password_hash = :password_hash';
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
                    $errors[] = 'That username or IC number is already in use by another account.';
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
                'staff_code' => '',
                'ic_number' => $formIc,
            ];
        }
    } elseif ($action === 'reset_password' || $action === 'dismiss_request') {
        if ($submittedId === null) {
            $errors[] = 'The staff account is invalid.';
        } elseif ($action === 'dismiss_request') {
            $pdo->prepare(
                "UPDATE password_reset_requests SET status = 'dismissed', handled_by = :admin, handled_at = NOW()
                 WHERE user_id = :id AND status = 'pending'"
            )->execute(['admin' => (int) $admin['id'], 'id' => $submittedId]);
            $_SESSION['staff_notice'] = 'Password reset request dismissed.';
            header('Location: ' . app_url('admin/staff.php'));
            exit;
        } else {
            $targetStatement = $pdo->prepare("SELECT full_name, username FROM users WHERE id = :id AND role = 'staff'");
            $targetStatement->execute(['id' => $submittedId]);
            $target = $targetStatement->fetch();
            if ($target === false) {
                $errors[] = 'The staff account no longer exists.';
            } else {
                $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
                $temporaryPassword = '';
                for ($i = 0; $i < 14; $i++) {
                    $temporaryPassword .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
                $pdo->prepare(
                    "UPDATE users SET password_hash = :hash, must_change_password = 1 WHERE id = :id AND role = 'staff'"
                )->execute(['hash' => password_hash($temporaryPassword, PASSWORD_DEFAULT), 'id' => $submittedId]);
                $pdo->prepare(
                    "UPDATE password_reset_requests SET status = 'completed', handled_by = :admin, handled_at = NOW()
                     WHERE user_id = :id AND status = 'pending'"
                )->execute(['admin' => (int) $admin['id'], 'id' => $submittedId]);
                $_SESSION['staff_temp_password'] = [
                    'name' => $target['full_name'],
                    'username' => $target['username'],
                    'password' => $temporaryPassword,
                ];
                header('Location: ' . app_url('admin/staff.php'));
                exit;
            }
        }
    } elseif ($action === 'set_status') {
        $newStatus = $formStatus === 'inactive' ? 'inactive' : 'active';
        if ($submittedId === null || $submittedId === (int) $admin['id']) {
            $errors[] = 'The staff account to update is invalid.';
        } else {
            $toggleStatement = $pdo->prepare(
                "UPDATE users SET status = :status WHERE id = :id AND role = 'staff'"
            );
            $toggleStatement->execute(['status' => $newStatus, 'id' => $submittedId]);
            $_SESSION['staff_notice'] = $newStatus === 'active'
                ? 'Staff account reactivated.'
                : 'Staff account deactivated. They can no longer sign in.';
            header('Location: ' . app_url('admin/staff.php'));
            exit;
        }
        $formFullName = '';
        $formUsername = '';
        $formStatus = 'active';
    } else {
        $errors[] = 'The requested action is invalid.';
    }
}

$searchInput = $_GET['search'] ?? '';
$search = is_string($searchInput) ? trim($searchInput) : '';
$statusFilterInput = $_GET['status'] ?? 'all';
$statusFilter = is_string($statusFilterInput) && in_array($statusFilterInput, ['active', 'inactive'], true)
    ? $statusFilterInput
    : 'all';
$staffStatement = $pdo->prepare(
    "SELECT u.id, u.username, u.full_name, u.status, u.created_at, u.staff_code, u.ic_number,
            COUNT(o.order_id) AS paid_orders,
            COALESCE(SUM(o.total_amount), 0) AS paid_revenue,
            MAX(o.order_date) AS last_order
     FROM users u
     LEFT JOIN orders o ON o.staff_user_id = u.id AND o.order_status = 'Paid'
     WHERE u.role = 'staff'
       AND (:search = '' OR u.username LIKE :username_search OR u.full_name LIKE :name_search
            OR u.staff_code LIKE :code_search OR u.ic_number LIKE :ic_search)
       AND (:status_filter = 'all' OR u.status = :status_value)
     GROUP BY u.id, u.username, u.full_name, u.status, u.created_at, u.staff_code, u.ic_number
     ORDER BY u.status, u.full_name, u.id"
);
$likeSearch = '%' . $search . '%';
$staffStatement->execute([
    'search' => $search,
    'username_search' => $likeSearch,
    'name_search' => $likeSearch,
    'code_search' => $likeSearch,
    'ic_search' => $likeSearch,
    'status_filter' => $statusFilter,
    'status_value' => $statusFilter,
]);
$staffAccounts = $staffStatement->fetchAll();
$resetRequests = $pdo->query(
    "SELECT r.user_id, r.requested_at, u.full_name, u.username, u.staff_code
     FROM password_reset_requests r
     JOIN users u ON u.id = r.user_id
     WHERE r.status = 'pending'
     ORDER BY r.requested_at"
)->fetchAll();
$totals = $pdo->query(
    "SELECT COUNT(*) AS total_staff,
            COALESCE(SUM(status = 'active'), 0) AS active_staff,
            COALESCE(SUM(status = 'inactive'), 0) AS inactive_staff
     FROM users WHERE role = 'staff'"
)->fetch();
$filterUrl = static function (string $status) use ($search): string {
    $query = [];
    if ($search !== '') {
        $query['search'] = $search;
    }
    if ($status !== 'all') {
        $query['status'] = $status;
    }
    return app_url('admin/staff.php') . ($query === [] ? '' : '?' . http_build_query($query));
};
$activeModule = 'staff';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS System</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=11'); ?>">
    <style>
        .staff-actions { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .btn.staff-action { display: inline-flex; align-items: center; justify-content: center; min-height: 36px; padding: 0 16px; font-size: 14px; line-height: 1; text-align: center; text-decoration: none; white-space: nowrap; }
        .btn.staff-action.danger { border: 1px solid #d9a3a0; background: #fff5f4; color: #9b1c1c; }
        .btn.staff-action.ok { border: 1px solid #a8d3b5; background: #f1faf4; color: #1f6b3a; }
        .staff-actions form { margin: 0; }
        .staff-edit-heading { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 8px; }
        .staff-edit-heading h2 { margin: 0; }
        .btn.staff-back-button { display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; min-height: 40px; padding: 0; flex: none; }
        .staff-back-button svg { width: 20px; height: 20px; fill: none; stroke: currentColor; stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; }
        .staff-filter { margin: 0 0 14px; }
        .staff-meta { color: var(--ink-muted); font-size: 13px; }
        .pw-row { display: flex; gap: 8px; align-items: stretch; }
        .pw-row .in { flex: 1; min-width: 0; margin: 0; }
        .pw-row .btn { min-height: 0; padding: 0 14px; font-size: 13px; white-space: nowrap; }
        .pw-hint { font-size: 13px; color: var(--ink-muted); margin: 6px 0 0; min-height: 18px; }
        .pw-hint.bad { color: #b42318; } .pw-hint.good { color: #1f6b3a; }
        .staff-modal { border: 0; border-radius: 16px; padding: 24px; max-width: 440px; width: 92%; box-shadow: 0 20px 60px #0004; }
        .staff-modal::backdrop { background: #0006; }
        .staff-modal h3 { margin: 0 0 8px; }
        .staff-modal .row { display: flex; gap: 8px; margin-top: 16px; }
    </style>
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
            <?php if ($tempPasswordNotice !== null): ?>
                <div class="app-message" role="status">
                    Temporary password for <strong><?php echo escape((string) $tempPasswordNotice['name']); ?></strong>
                    (<?php echo escape((string) $tempPasswordNotice['username']); ?>):
                    <code id="temp-password" style="font-size:1.1em;font-weight:800;user-select:all"><?php echo escape((string) $tempPasswordNotice['password']); ?></code>
                    <button type="button" class="btn ghost staff-action" id="copy-temp">Copy</button>
                    <div class="staff-meta">Shown once. Give it to them securely; they must choose a new password when they sign in.</div>
                </div>
            <?php endif; ?>
            <?php foreach ($errors as $error): ?>
                <div class="app-message error" role="alert"><?php echo escape($error); ?></div>
            <?php endforeach; ?>

            <?php if ($resetRequests !== []): ?>
                <section class="box" style="border-top:5px solid #e8890c">
                    <h2>Password reset requests (<?php echo count($resetRequests); ?>)</h2>
                    <div class="table-wrap"><table>
                        <thead><tr><th>Staff</th><th>Staff ID</th><th>Requested</th><th>Actions</th></tr></thead>
                        <tbody>
                        <?php foreach ($resetRequests as $request): ?>
                            <tr>
                                <td><?php echo escape((string) $request['full_name']); ?><div class="staff-meta"><?php echo escape((string) $request['username']); ?></div></td>
                                <td><?php echo escape((string) ($request['staff_code'] ?? '')); ?></td>
                                <td><?php echo escape((string) $request['requested_at']); ?></td>
                                <td><div class="staff-actions">
                                    <button type="button" class="btn staff-action reset-btn" data-id="<?php echo (int) $request['user_id']; ?>" data-name="<?php echo escape((string) $request['full_name']); ?>">Issue temporary password</button>
                                    <form method="post" action="<?php echo escape(app_url('admin/staff.php')); ?>">
                                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                        <input type="hidden" name="action" value="dismiss_request">
                                        <input type="hidden" name="staff_id" value="<?php echo (int) $request['user_id']; ?>">
                                        <button class="btn ghost staff-action" type="submit">Dismiss</button>
                                    </form>
                                </div></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                </section>
            <?php endif; ?>

            <div class="kp">
                <div class="k">Staff accounts<b><?php echo (int) $totals['total_staff']; ?></b></div>
                <div class="k">Active<b><?php echo (int) $totals['active_staff']; ?></b></div>
                <div class="k">Inactive<b><?php echo (int) $totals['inactive_staff']; ?></b></div>
            </div>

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

                        <?php if ($editingStaff !== null && !empty($editingStaff['staff_code'])): ?>
                            <label class="f">Staff ID</label>
                            <input class="in" type="text" value="<?php echo escape((string) $editingStaff['staff_code']); ?>" readonly>
                        <?php else: ?>
                            <p class="note">A Staff ID (for example GF0007) is assigned automatically.</p>
                        <?php endif; ?>

                        <label class="f" for="ic_number">IC number (12 digits, no dashes)</label>
                        <input class="in" id="ic_number" name="ic_number" type="text" inputmode="numeric" pattern="\d{12}" title="12 digits: YYMMDD, state code 01-16, then 4 digits"
                               maxlength="12" autocomplete="off" <?php echo $editingStaff === null ? 'required' : ''; ?>
                               value="<?php echo escape($formIc); ?>">
                        <p class="pw-hint" id="ic-hint">Format YYMMDD + state code + 4 digits, e.g. 051215121119.</p>

                        <label class="f" for="username">Username</label>
                        <input class="in" id="username" name="username" type="text" maxlength="50" autocomplete="off" pattern="[A-Za-z0-9._\-]+" title="Letters, numbers, dots, dashes and underscores" required
                               value="<?php echo escape($formUsername); ?>">

                        <?php if ($editingStaff === null): ?>
                            <label class="f" for="password">Temporary password</label>
                            <div class="pw-row">
                                <input class="in" id="password" name="password" type="password" minlength="12" maxlength="72"
                                       autocomplete="new-password" required>
                                <button class="btn ghost" type="button" id="pw-toggle">Show</button>
                                <button class="btn ghost" type="button" id="pw-generate">Generate</button>
                            </div>
                            <label class="f" for="password_confirmation">Confirm password</label>
                            <input class="in" id="password_confirmation" name="password_confirmation" type="password"
                                   minlength="12" maxlength="72" autocomplete="new-password" required>
                            <p class="pw-hint" id="pw-hint">At least 12 characters.</p>
                            <p class="note">Share it with the staff member securely. They can change it after signing in.</p>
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
                            <label class="f" for="search">Name, username, staff ID or IC</label>
                            <input class="in" id="search" name="search" type="search" value="<?php echo escape($search); ?>">
                            <?php if ($statusFilter !== 'all'): ?>
                                <input type="hidden" name="status" value="<?php echo escape($statusFilter); ?>">
                            <?php endif; ?>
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
                <div class="cps staff-filter" aria-label="Filter by status">
                    <a class="cp <?php echo $statusFilter === 'all' ? 'on' : ''; ?>" href="<?php echo escape($filterUrl('all')); ?>">All</a>
                    <a class="cp <?php echo $statusFilter === 'active' ? 'on' : ''; ?>" href="<?php echo escape($filterUrl('active')); ?>">Active</a>
                    <a class="cp <?php echo $statusFilter === 'inactive' ? 'on' : ''; ?>" href="<?php echo escape($filterUrl('inactive')); ?>">Inactive</a>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Staff ID</th>
                                <th>Full Name</th>
                                <th>Username</th>
                                <th>IC number</th>
                                <th>Status</th>
                                <th>Paid orders</th>
                                <th>Last order</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($staffAccounts === []): ?>
                                <tr><td colspan="9" class="empty-state"><?php echo $search !== '' || $statusFilter !== 'all' ? 'No staff accounts match your search or filter.' : 'No staff accounts yet. Create the first one above.'; ?></td></tr>
                            <?php else: ?>
                                <?php foreach ($staffAccounts as $staff): ?>
                                    <tr>
                                        <td><strong><?php echo escape((string) ($staff['staff_code'] ?? '')); ?></strong></td>
                                        <td><?php echo escape($staff['full_name']); ?></td>
                                        <td><?php echo escape($staff['username']); ?></td>
                                        <td><?php echo $staff['ic_number'] !== null ? escape(str_repeat('•', 8) . substr((string) $staff['ic_number'], -4)) : '<span class="staff-meta">Not set</span>'; ?></td>
                                        <td><span class="tg <?php echo $staff['status'] === 'active' ? 't-ok' : 't-bd'; ?>"><?php echo escape(ucfirst($staff['status'])); ?></span></td>
                                        <td><?php echo number_format((int) $staff['paid_orders']); ?><div class="staff-meta">RM <?php echo number_format((float) $staff['paid_revenue'], 2); ?></div></td>
                                        <td><?php echo $staff['last_order'] !== null ? escape((string) $staff['last_order']) : '<span class="staff-meta">No orders yet</span>'; ?></td>
                                        <td><?php echo escape(substr((string) $staff['created_at'], 0, 10)); ?></td>
                                        <td>
                                            <div class="staff-actions">
                                            <a class="btn ghost staff-action" href="<?php echo escape(app_url('admin/staff.php?edit=' . (int) $staff['id'])); ?>">Edit</a>
                                            <button type="button" class="btn ghost staff-action reset-btn" data-id="<?php echo (int) $staff['id']; ?>" data-name="<?php echo escape((string) $staff['full_name']); ?>">Reset password</button>
                                            <?php $isActiveStaff = $staff['status'] === 'active'; ?>
                                            <button type="button" class="btn staff-action <?php echo $isActiveStaff ? 'danger' : 'ok'; ?> status-btn"
                                                    data-id="<?php echo (int) $staff['id']; ?>"
                                                    data-name="<?php echo escape((string) $staff['full_name']); ?>"
                                                    data-next="<?php echo $isActiveStaff ? 'inactive' : 'active'; ?>"><?php echo $isActiveStaff ? 'Deactivate' : 'Reactivate'; ?></button>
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
    <dialog class="staff-modal" id="status-modal">
        <form method="post" action="<?php echo escape(app_url('admin/staff.php')); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
            <input type="hidden" name="action" value="set_status">
            <input type="hidden" name="staff_id" id="status-id">
            <input type="hidden" name="status" id="status-next">
            <h3 id="status-title"></h3>
            <p class="note" id="status-text"></p>
            <div class="row">
                <button class="btn" type="submit" id="status-confirm"></button>
                <button class="btn ghost" type="button" id="status-cancel">Cancel</button>
            </div>
        </form>
    </dialog>
    <dialog class="staff-modal" id="reset-modal">
        <form method="post" action="<?php echo escape(app_url('admin/staff.php')); ?>">
            <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="staff_id" id="reset-id">
            <h3 id="reset-title"></h3>
            <p class="note">This replaces their password with a temporary one, shown to you once. They must choose a new password when they next sign in.</p>
            <div class="row">
                <button class="btn" type="submit">Reset password</button>
                <button class="btn ghost" type="button" id="reset-cancel">Cancel</button>
            </div>
        </form>
    </dialog>
    <script>
    (function () {
        const resetModal = document.getElementById('reset-modal');
        document.querySelectorAll('.reset-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('reset-id').value = button.dataset.id;
                document.getElementById('reset-title').textContent = 'Reset password for ' + button.dataset.name + '?';
                resetModal.showModal();
            });
        });
        document.getElementById('reset-cancel').addEventListener('click', function () { resetModal.close(); });
        const copyButton = document.getElementById('copy-temp');
        if (copyButton) {
            copyButton.addEventListener('click', function () {
                navigator.clipboard.writeText(document.getElementById('temp-password').textContent);
                copyButton.textContent = 'Copied';
            });
        }
        const modal = document.getElementById('status-modal');
        document.querySelectorAll('.status-btn').forEach(function (button) {
            button.addEventListener('click', function () {
                const deactivate = button.dataset.next === 'inactive';
                document.getElementById('status-id').value = button.dataset.id;
                document.getElementById('status-next').value = button.dataset.next;
                document.getElementById('status-title').textContent = (deactivate ? 'Deactivate ' : 'Reactivate ') + button.dataset.name + '?';
                document.getElementById('status-text').textContent = deactivate
                    ? 'They will no longer be able to sign in. Their order history is kept.'
                    : 'They will be able to sign in again.';
                document.getElementById('status-confirm').textContent = deactivate ? 'Deactivate' : 'Reactivate';
                modal.showModal();
            });
        });
        document.getElementById('status-cancel').addEventListener('click', function () { modal.close(); });

        const pw = document.getElementById('password');
        const confirmPw = document.getElementById('password_confirmation');
        const hint = document.getElementById('pw-hint');
        if (pw && confirmPw) {
            function check() {
                if (pw.value.length === 0) { hint.textContent = 'At least 12 characters.'; hint.className = 'pw-hint'; return; }
                if (pw.value.length < 12) { hint.textContent = pw.value.length + ' / 12 characters.'; hint.className = 'pw-hint bad'; return; }
                if (confirmPw.value !== '' && confirmPw.value !== pw.value) { hint.textContent = 'Passwords do not match.'; hint.className = 'pw-hint bad'; return; }
                hint.textContent = confirmPw.value === pw.value ? 'Passwords match.' : 'Length is fine. Confirm the password.';
                hint.className = 'pw-hint good';
            }
            pw.addEventListener('input', check);
            confirmPw.addEventListener('input', check);
            document.getElementById('pw-toggle').addEventListener('click', function () {
                const show = pw.type === 'password';
                pw.type = show ? 'text' : 'password';
                confirmPw.type = pw.type;
                this.textContent = show ? 'Hide' : 'Show';
            });
            document.getElementById('pw-generate').addEventListener('click', function () {
                const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
                const bytes = new Uint32Array(16);
                crypto.getRandomValues(bytes);
                const value = Array.from(bytes, function (n) { return chars[n % chars.length]; }).join('');
                pw.value = value;
                confirmPw.value = value;
                pw.type = 'text';
                confirmPw.type = 'text';
                document.getElementById('pw-toggle').textContent = 'Hide';
                check();
            });
        }
    }());
    </script>

    <script>
    (function () {
        const states = <?php echo json_encode(malaysian_ic_states(), JSON_UNESCAPED_UNICODE); ?>;
        const input = document.getElementById('ic_number');
        if (!input) return;
        const hint = document.getElementById('ic-hint');
        const months = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
        function validate(value) {
            if (!/^\d{12}$/.test(value)) return { error: 'Enter exactly 12 digits with no dashes.' };
            const yy = +value.slice(0, 2), mm = +value.slice(2, 4), dd = +value.slice(4, 6);
            const now = new Date();
            let born = null;
            [2000 + yy, 1900 + yy].some(function (year) {
                const d = new Date(year, mm - 1, dd);
                if (d.getFullYear() === year && d.getMonth() === mm - 1 && d.getDate() === dd && d <= now) { born = d; return true; }
                return false;
            });
            if (!born) return { error: 'The first 6 digits must be a real birth date (YYMMDD), not in the future.' };
            const state = states[value.slice(6, 8)];
            if (!state) return { error: 'Digits 7-8 must be a Malaysian state code (01 to 16).' };
            return { ok: dd + ' ' + months[mm - 1] + ' ' + born.getFullYear() + ' · born in ' + state };
        }
        function check() {
            input.value = input.value.replace(/\D/g, '').slice(0, 12);
            if (input.value === '') { input.setCustomValidity(''); hint.textContent = 'Format YYMMDD + state code + 4 digits, e.g. 051215121119.'; hint.className = 'pw-hint'; return; }
            const result = validate(input.value);
            input.setCustomValidity(result.error || '');
            hint.textContent = result.error || result.ok;
            hint.className = 'pw-hint ' + (result.error ? 'bad' : 'good');
        }
        input.addEventListener('input', check);
        check();
    }());
    </script>
</body>
</html>
