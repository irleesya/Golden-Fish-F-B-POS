<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$user = require_authenticated_user($pdo);
$pageTitle = 'Member Registration';
$errors = [];
$notice = '';
$lookupNumber = '';
$normalizedPhone = null;
$existingMember = null;
$showConsent = false;

if (isset($_SESSION['member_notice']) && is_string($_SESSION['member_notice'])) {
    $notice = $_SESSION['member_notice'];
    unset($_SESSION['member_notice']);
}

$findMemberByPhone = function (string $phoneNumber) use ($pdo): array|false {
    $statement = $pdo->prepare(
        'SELECT id, phone_number, registered_at, registered_by
         FROM members
         WHERE phone_number = :phone_number
         LIMIT 1'
    );
    $statement->execute(['phone_number' => $phoneNumber]);
    return $statement->fetch();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $actionInput = $_POST['action'] ?? '';
    $action = is_string($actionInput) ? $actionInput : '';
    $phoneInput = $_POST['phone_number'] ?? '';
    $lookupNumber = is_string($phoneInput) ? trim($phoneInput) : '';

    if (!csrf_token_is_valid()) {
        $errors[] = 'Your form session expired. Refresh the page and try again.';
    } elseif ($action !== 'lookup' && $action !== 'register') {
        $errors[] = 'The requested action is invalid.';
    } else {
        $normalizedPhone = normalize_malaysian_mobile($lookupNumber);
        if ($normalizedPhone === null) {
            $errors[] = 'Enter a valid Malaysian mobile phone number in 01 or +60 format.';
        }
    }

    if ($errors === [] && $normalizedPhone !== null) {
        $existingMember = $findMemberByPhone($normalizedPhone);

        if ($action === 'lookup') {
            if ($existingMember !== false) {
                $notice = 'This customer is already a registered member.';
            } else {
                $showConsent = true;
                $notice = 'This phone number is not registered. Confirm the customer\'s consent before registering.';
            }
        } elseif ($action === 'register') {
            $consentInput = $_POST['customer_consent'] ?? '';

            if ($existingMember !== false) {
                $notice = 'This customer is already a registered member. Duplicate registration was prevented.';
            } elseif (!is_string($consentInput) || $consentInput !== 'yes') {
                $errors[] = 'Customer consent is required before registration.';
            } else {
                try {
                    $insertStatement = $pdo->prepare(
                        'INSERT INTO members (phone_number, registered_by)
                         VALUES (:phone_number, :registered_by)'
                    );
                    $insertStatement->execute([
                        'phone_number' => $normalizedPhone,
                        'registered_by' => (int) $user['id'],
                    ]);
                    $memberId = (int) $pdo->lastInsertId();

                    $_SESSION['member_notice'] =
                        'Member registered successfully. Member ID: '
                        . member_display_id($memberId);
                    header('Location: ' . app_url('members.php'));
                    exit;
                } catch (PDOException $exception) {
                    if ($exception->getCode() === '23000') {
                        $existingMember = $findMemberByPhone($normalizedPhone);
                        $notice = 'This customer is already a registered member. Duplicate registration was prevented.';
                    } else {
                        error_log('Member registration error: ' . $exception->getMessage());
                        throw new RuntimeException('Member registration could not be completed.');
                    }
                }
            }
        }
    }
}

$searchInput = $_GET['search'] ?? '';
$search = is_string($searchInput) ? trim($searchInput) : '';
$members = [];

if ($search !== '') {
    $memberId = null;
    if (preg_match('/^MEM-(\d+)$/i', $search, $matches) === 1) {
        $memberId = (int) $matches[1];
    } elseif (ctype_digit($search)) {
        $memberId = strlen($search) < 8 ? (int) $search : null;
    }

    $normalizedSearch = normalize_malaysian_mobile($search);
    $searchStatement = $pdo->prepare(
        'SELECT id, phone_number, registered_at, registered_by
         FROM members
         WHERE (:member_id_check IS NOT NULL AND id = :member_id)
            OR (:phone_number_check IS NOT NULL AND phone_number = :phone_number)
         ORDER BY registered_at DESC, id DESC
         LIMIT 100'
    );
    $searchStatement->execute([
        'member_id_check' => $memberId,
        'member_id' => $memberId,
        'phone_number_check' => $normalizedSearch,
        'phone_number' => $normalizedSearch,
    ]);
    $members = $searchStatement->fetchAll();
}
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
                <a class="nav-link" href="<?php echo escape(dashboard_path_for_role($user['role'])); ?>">Dashboard</a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="nav-link" href="<?php echo escape(app_url('admin/staff.php')); ?>">Staff Accounts</a>
                <?php endif; ?>
                <a class="nav-link active" href="<?php echo escape(app_url('members.php')); ?>">Member Registration</a>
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
                    <p class="eyebrow"><?php echo escape(ucfirst($user['role'])); ?></p>
                    <h1><?php echo escape($pageTitle); ?></h1>
                </div>
                <p class="user-greeting">Hello, <?php echo escape($user['full_name']); ?></p>
            </header>

            <?php if ($notice !== ''): ?>
                <div class="alert alert-success"><?php echo escape($notice); ?></div>
            <?php endif; ?>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-error"><?php echo escape($error); ?></div>
            <?php endforeach; ?>

            <section class="panel narrow-panel">
                <h2>Customer Phone Number</h2>
                <form method="post" action="<?php echo escape(app_url('members.php')); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                    <input type="hidden" name="action" value="lookup">
                    <label for="phone_number">Customer Phone Number</label>
                    <input id="phone_number" name="phone_number" type="tel" maxlength="30"
                           autocomplete="tel" required value="<?php echo escape($lookupNumber); ?>"
                           placeholder="012-3456789 or +60123456789">
                    <button class="button button-primary" type="submit">Search Member</button>
                </form>
            </section>

            <?php if ($existingMember !== false): ?>
                <section class="panel narrow-panel result-panel">
                    <h2>Existing Member</h2>
                    <p><strong>Member ID:</strong> <?php echo escape(member_display_id((int) $existingMember['id'])); ?></p>
                    <p><strong>Phone Number:</strong> <?php echo escape($existingMember['phone_number']); ?></p>
                    <p><strong>Registered:</strong> <?php echo escape($existingMember['registered_at']); ?></p>
                </section>
            <?php elseif ($showConsent && $normalizedPhone !== null): ?>
                <section class="panel narrow-panel result-panel">
                    <h2>New Member</h2>
                    <p>The customer voluntarily agrees to become a member?</p>
                    <form method="post" action="<?php echo escape(app_url('members.php')); ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="register">
                        <input type="hidden" name="phone_number" value="<?php echo escape($normalizedPhone); ?>">
                        <label class="consent-label">
                            <input class="consent-checkbox" type="checkbox" name="customer_consent" value="yes" required>
                            Customer confirmed consent
                        </label>
                        <button class="button button-primary" type="submit">Register Member</button>
                    </form>
                </section>
            <?php endif; ?>

            <section class="panel table-panel">
                <h2>Search Registered Members</h2>
                <form class="search-form" method="get" action="<?php echo escape(app_url('members.php')); ?>">
                    <label for="search">Member ID or phone number</label>
                    <input id="search" name="search" type="search"
                           value="<?php echo escape($search); ?>"
                           placeholder="MEM-000002 or 012-3456789">
                    <button class="button button-primary" type="submit">Search</button>
                    <?php if ($search !== ''): ?>
                        <a class="button button-secondary" href="<?php echo escape(app_url('members.php')); ?>">Clear</a>
                    <?php endif; ?>
                </form>

                <?php if ($search !== '' && $members !== []): ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Member ID</th>
                                    <th>Phone Number</th>
                                    <th>Registered</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $member): ?>
                                    <tr>
                                        <td><?php echo escape(member_display_id((int) $member['id'])); ?></td>
                                        <td><?php echo escape($member['phone_number']); ?></td>
                                        <td><?php echo escape($member['registered_at']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php elseif ($search !== ''): ?>
                    <p class="empty-state">No registered member found.</p>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
</html>
