<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$user = require_authenticated_user($pdo);
$activeModule = 'members';
$pageTitle = 'Member Registration';
$errors = [];
$notice = '';
$lookupNumber = '';
$normalizedPhone = null;
$existingMember = null;

if (isset($_SESSION['member_notice']) && is_string($_SESSION['member_notice'])) {
    $notice = $_SESSION['member_notice'];
    unset($_SESSION['member_notice']);
}

$findMemberByPhone = function (string $phoneNumber) use ($pdo): array|false {
    $statement = $pdo->prepare(
        'SELECT m.id, m.phone_number, m.registered_at, m.registered_by,
                COALESCE((
                    SELECT SUM(lt.points_changed)
                    FROM loyalty_transactions lt
                    WHERE lt.member_id = m.id
                ), 0) AS points_balance,
                COALESCE((
                    SELECT SUM(o.loyalty_points_redeemed)
                    FROM orders o
                    WHERE o.member_id = m.id AND o.order_status = \'Pending\'
                ), 0) AS reserved_points
         FROM members m
         WHERE m.phone_number = :phone_number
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
    } elseif ($action !== 'register') {
        $errors[] = 'The requested action is invalid.';
    } else {
        $normalizedPhone = normalize_malaysian_mobile($lookupNumber);
        if ($normalizedPhone === null) {
            $errors[] = 'Enter a valid Malaysian mobile phone number in 01 or +60 format.';
        }
    }

    if ($errors === [] && $normalizedPhone !== null) {
        $existingMember = $findMemberByPhone($normalizedPhone);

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
                header('Location: ' . app_url('members.php') . '?register=1');
                exit;
            } catch (PDOException $exception) {
                if (is_integrity_constraint_violation($exception)) {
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
        'SELECT m.id, m.phone_number, m.registered_at, m.registered_by,
                COALESCE((
                    SELECT SUM(lt.points_changed)
                    FROM loyalty_transactions lt
                    WHERE lt.member_id = m.id
                ), 0) AS points_balance,
                COALESCE((
                    SELECT SUM(o.loyalty_points_redeemed)
                    FROM orders o
                    WHERE o.member_id = m.id AND o.order_status = \'Pending\'
                ), 0) AS reserved_points
         FROM members m
         WHERE (:member_id_check IS NOT NULL AND m.id = :member_id)
            OR (:phone_number_check IS NOT NULL AND m.phone_number = :phone_number)
         ORDER BY m.registered_at DESC, m.id DESC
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

$registerSectionOpen = ($_GET['register'] ?? '') === '1'
    || ($_SERVER['REQUEST_METHOD'] === 'POST'
        && ($_POST['action'] ?? '') === 'register');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS System</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=10'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <?php if ($user['role'] === 'staff'): ?>
    <div class="staff-page">
        <?php require __DIR__ . '/includes/staff_topbar.php'; ?>
    <?php else: ?>
    <div class="home-app">
        <?php require __DIR__ . '/includes/app_sidebar.php'; ?>
    <?php endif; ?>
        <main class="home-main members-main">
            <header class="home-header">
                <div>
                    <h1><?php echo escape($pageTitle); ?></h1>
                    <p class="note mb-0">Find members, confirm consent, and review loyalty points</p>
                </div>
                <?php if ($user['role'] !== 'staff'): ?>
                    <div class="home-user"><?php echo escape(ucfirst($user['role'])); ?> · <?php echo escape($user['full_name']); ?></div>
                <?php endif; ?>
            </header>

            <?php if ($notice !== ''): ?>
                <div class="app-message" role="status"><?php echo escape($notice); ?></div>
            <?php endif; ?>
            <?php foreach ($errors as $error): ?>
                <div class="app-message error" role="alert"><?php echo escape($error); ?></div>
            <?php endforeach; ?>

            <div class="home-grid member-grid">
                <section class="box">
                    <details class="member-registration-dropdown" id="member-registration"<?php echo $registerSectionOpen ? ' open' : ''; ?>>
                        <summary>Register New Member</summary>
                        <div class="member-registration-fields">
                            <h2>New Member Details</h2>
                            <form class="member-form" method="post" action="<?php echo escape(app_url('members.php')); ?>">
                                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                <input type="hidden" name="action" value="register">
                                <label class="f" for="phone_number">Customer Phone Number</label>
                                <input class="in" id="phone_number" name="phone_number" type="tel" maxlength="30"
                                       autocomplete="tel" required value="<?php echo escape($lookupNumber); ?>"
                                       placeholder="012-3456789 or +60123456789">
                                <label class="member-consent">
                                    <input type="checkbox" name="customer_consent" value="yes" required>
                                    Customer confirmed consent
                                </label>
                                <button class="btn" type="submit">Register Member</button>
                            </form>
                        </div>
                    </details>
                </section>

                <section class="box">
                    <h2>Search Registered Members</h2>
                    <form class="member-search-form" method="get" action="<?php echo escape(app_url('members.php')); ?>">
                        <label class="f" for="search">Member ID or phone number</label>
                        <input class="in" id="search" name="search" type="search"
                               value="<?php echo escape($search); ?>"
                               placeholder="MEM-000002 or 012-3456789">
                        <button class="btn" type="submit">Search</button>
                        <?php if ($search !== ''): ?>
                            <a class="btn ghost member-action" href="<?php echo escape(app_url('members.php')); ?>">Clear</a>
                        <?php endif; ?>
                    </form>

                    <?php if ($search !== '' && $members === []): ?>
                        <p class="note">No registered member found.</p>
                    <?php endif; ?>
                </section>
            </div>

            <?php if (is_array($existingMember)): ?>
                <section class="box member-result">
                    <h2>Existing Member</h2>
                    <p><strong>Member ID:</strong> <?php echo escape(member_display_id((int) $existingMember['id'])); ?></p>
                    <p><strong>Phone Number:</strong> <?php echo escape($existingMember['phone_number']); ?></p>
                    <p><strong>Registered:</strong> <?php echo escape($existingMember['registered_at']); ?></p>
                    <p><strong>Available Loyalty Points:</strong>
                        <?php echo number_format(max(
                            0,
                            (int) $existingMember['points_balance'] - (int) $existingMember['reserved_points']
                        )); ?>
                    </p>
                </section>
            <?php endif; ?>

            <?php if ($search !== '' && $members !== []): ?>
                <section class="box">
                    <h2>Member Search Results</h2>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Member ID</th>
                                    <th>Phone Number</th>
                                    <th>Available Points</th>
                                    <th>Registered</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $member): ?>
                                    <tr>
                                        <td><?php echo escape(member_display_id((int) $member['id'])); ?></td>
                                        <td><?php echo escape($member['phone_number']); ?></td>
                                        <td><?php echo number_format(max(
                                            0,
                                            (int) $member['points_balance'] - (int) $member['reserved_points']
                                        )); ?></td>
                                        <td><?php echo escape($member['registered_at']); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        </main>
    </div>
<?php if ($user['role'] === 'staff'): ?>
<script>
    const memberRegistrationToggle = document.getElementById('member-registration-toggle');
    const memberRegistrationPanel = document.getElementById('member-registration');

    if (memberRegistrationToggle && memberRegistrationPanel) {
        memberRegistrationToggle.addEventListener('click', () => {
            memberRegistrationPanel.open = !memberRegistrationPanel.open;
        });
        memberRegistrationPanel.addEventListener('toggle', () => {
            memberRegistrationToggle.setAttribute('aria-expanded', memberRegistrationPanel.open ? 'true' : 'false');
        });
    }
</script>
<?php endif; ?>
</body>
</html>
