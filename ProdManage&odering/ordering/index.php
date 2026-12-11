<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff_ordering();

$user = $currentUser;
$activeModule = 'ordering';

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function redirectToCatalog(?string $memberSearch = null): void
{
    $searchValue = $_POST['return_search'] ?? '';
    $categoryValue = $_POST['return_category'] ?? '';
    $search = is_string($searchValue) ? trim($searchValue) : '';
    $category = is_string($categoryValue) ? trim($categoryValue) : '';
    $query = [];

    if ($search !== '') {
        $query['search'] = $search;
    }

    if (in_array($category, ['Milk Tea', 'Waffle', 'Popcorn', 'Other'], true)) {
        $query['category'] = $category;
    }

    if ($memberSearch !== null && $memberSearch !== '') {
        $query['member_search'] = $memberSearch;
    }

    $url = 'index.php';
    if (!empty($query)) {
        $url .= '?' . http_build_query($query);
    }

    header('Location: ' . $url);
    exit;
}

if (!isset($_SESSION['ordering_cart']) || !is_array($_SESSION['ordering_cart'])) {
    $_SESSION['ordering_cart'] = [];
}

$normalizedCart = [];
foreach ($_SESSION['ordering_cart'] as $cartKey => $cartEntry) {
    if (is_array($cartEntry) && isset($cartEntry['product_id'], $cartEntry['quantity'])) {
        $productId = (int) $cartEntry['product_id'];
        $quantity = (int) $cartEntry['quantity'];
        $options = is_array($cartEntry['options'] ?? null) ? $cartEntry['options'] : [];
        $normalizedKey = is_string($cartKey) && preg_match('/^[a-f0-9]{64}$/', $cartKey)
            ? $cartKey
            : hash('sha256', $productId . ':' . json_encode($options));
    } else {
        $productId = filter_var((string) $cartKey, FILTER_VALIDATE_INT);
        $quantity = filter_var($cartEntry, FILTER_VALIDATE_INT);
        $options = [];
        $normalizedKey = hash('sha256', (int) $productId . ':[]');
    }

    if ($productId && $productId > 0 && $quantity !== false && $quantity > 0) {
        $normalizedCart[$normalizedKey] = [
            'product_id' => (int) $productId,
            'quantity' => (int) $quantity,
            'options' => $options
        ];
    }
}
$_SESSION['ordering_cart'] = $normalizedCart;

if (!isset($_SESSION['ordering_csrf_token'])) {
    $_SESSION['ordering_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (!is_string($submittedToken) || !hash_equals($_SESSION['ordering_csrf_token'], $submittedToken)) {
        $_SESSION['ordering_flash'] = [
            'type' => 'danger',
            'message' => 'Your session expired. Please try again.'
        ];
        redirectToCatalog();
    }

    $actionValue = $_POST['action'] ?? '';
    $action = is_string($actionValue) ? $actionValue : '';
    $cartKeyValue = $_POST['cart_key'] ?? '';
    $cartKey = is_string($cartKeyValue) ? $cartKeyValue : '';
    $message = '';

    if ($action === 'find_member') {
        $memberSearchValue = $_POST['member_search'] ?? '';
        $memberSearch = is_string($memberSearchValue) ? trim($memberSearchValue) : '';
        $normalizedPhone = normalize_malaysian_mobile($memberSearch);

        if ($normalizedPhone !== null) {
            $memberStatement = $pdo->prepare(
                "SELECT id FROM members
                 WHERE phone_number = ? AND status = 'active'
                 LIMIT 1"
            );
            $memberStatement->execute([$normalizedPhone]);
            $memberId = $memberStatement->fetchColumn();

            if ($memberId !== false) {
                $_SESSION['ordering_member_id'] = (int) $memberId;
                $_SESSION['ordering_flash'] = [
                    'type' => 'success',
                    'message' => 'Member linked to this order.'
                ];
                redirectToCatalog($memberSearch);
            }
        }

        redirectToCatalog($memberSearch);
    } elseif ($action === 'select_member') {
        $memberId = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$memberId || $memberId < 1) {
            $_SESSION['ordering_flash'] = [
                'type' => 'danger',
                'message' => 'Please select a valid member.'
            ];
        } else {
            $memberStatement = $pdo->prepare(
                "SELECT id FROM members WHERE id = ? AND status = 'active'"
            );
            $memberStatement->execute([$memberId]);
            if (!$memberStatement->fetchColumn()) {
                $_SESSION['ordering_flash'] = [
                    'type' => 'danger',
                    'message' => 'This member is no longer active.'
                ];
            } else {
                $_SESSION['ordering_member_id'] = (int) $memberId;
                $_SESSION['ordering_flash'] = [
                    'type' => 'success',
                    'message' => 'Member selected for this order.'
                ];
            }
        }
        redirectToCatalog();
    } elseif ($action === 'clear_member') {
        unset($_SESSION['ordering_member_id']);
        $_SESSION['ordering_flash'] = [
            'type' => 'success',
            'message' => 'Member removed from this order.'
        ];
        redirectToCatalog();
    } elseif ($action === 'clear') {
        $_SESSION['ordering_cart'] = [];
        $_SESSION['ordering_flash'] = [
            'type' => 'success',
            'message' => 'Cart cleared.'
        ];
        redirectToCatalog();
    } elseif (!in_array($action, ['update', 'remove'], true)) {
        $message = 'Invalid cart action.';
    } elseif (!preg_match('/^[a-f0-9]{64}$/', $cartKey)
        || !isset($_SESSION['ordering_cart'][$cartKey])
    ) {
        $message = 'This order item is no longer in the cart.';
    } elseif ($action === 'remove') {
        unset($_SESSION['ordering_cart'][$cartKey]);
        $_SESSION['ordering_flash'] = [
            'type' => 'success',
            'message' => 'Product removed from cart.'
        ];
        redirectToCatalog();
    } else {
        $productId = (int) $_SESSION['ordering_cart'][$cartKey]['product_id'];
        $productStatement = $pdo->prepare(
            "SELECT product_id FROM products WHERE product_id = ? AND status = 'Available'"
        );
        $productStatement->execute([$productId]);
        $availableProductId = $productStatement->fetchColumn();

        if (!$availableProductId) {
            $message = 'This product is no longer available.';
        } else {
            $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT);

            if ($quantity === false || $quantity < 1 || $quantity > 4294967295) {
                $message = 'Quantity must be greater than zero.';
            } else {
                $_SESSION['ordering_cart'][$cartKey]['quantity'] = $quantity;
                $_SESSION['ordering_flash'] = [
                    'type' => 'success',
                    'message' => 'Cart quantity updated.'
                ];
                redirectToCatalog();
            }
        }
    }

    $_SESSION['ordering_flash'] = [
        'type' => 'danger',
        'message' => $message
    ];
    redirectToCatalog();
}

$flash = $_SESSION['ordering_flash'] ?? null;
unset($_SESSION['ordering_flash']);

$searchValue = $_GET['search'] ?? '';
$categoryValue = $_GET['category'] ?? '';
$search = is_string($searchValue) ? trim($searchValue) : '';
$category = is_string($categoryValue) ? trim($categoryValue) : '';
$memberSearchValue = $_GET['member_search'] ?? '';
$memberSearch = is_string($memberSearchValue) ? trim($memberSearchValue) : '';
$categories = [
    '' => 'All',
    'Milk Tea' => 'Milk Tea',
    'Waffle' => 'Waffles',
    'Popcorn' => 'Popcorn',
    'Other' => 'Other'
];

$memberLookupResults = [];
if ($memberSearch !== '') {
    $memberSearchStatement = $pdo->prepare(
        "SELECT id, full_name, phone_number
         FROM members
         WHERE status = 'active'
           AND (phone_number LIKE ? OR full_name LIKE ?)
         ORDER BY full_name, phone_number
         LIMIT 20"
    );
    $memberSearchTerm = '%' . $memberSearch . '%';
    $memberSearchStatement->execute([$memberSearchTerm, $memberSearchTerm]);
    $memberLookupResults = $memberSearchStatement->fetchAll();
}

$selectedMember = false;
$selectedMemberId = filter_var($_SESSION['ordering_member_id'] ?? null, FILTER_VALIDATE_INT);
if ($selectedMemberId && $selectedMemberId > 0) {
    $selectedMemberStatement = $pdo->prepare(
        "SELECT m.id, m.full_name, m.phone_number,
                COALESCE((
                    SELECT SUM(lt.points_changed)
                    FROM loyalty_transactions lt
                    WHERE lt.member_id = m.id
                ), 0) AS points_balance,
                COALESCE((
                    SELECT SUM(o.loyalty_points_redeemed)
                    FROM orders o
                    WHERE o.member_id = m.id AND o.order_status = 'Pending'
                ), 0) AS reserved_points
         FROM members m
         WHERE m.id = ? AND m.status = 'active'"
    );
    $selectedMemberStatement->execute([$selectedMemberId]);
    $selectedMember = $selectedMemberStatement->fetch();
    if ($selectedMember === false) {
        unset($_SESSION['ordering_member_id']);
    }
}

$sql = "SELECT product_id, product_name, category, price, description, image_path
        FROM products
        WHERE status = ?";
$parameters = ['Available'];

if ($search !== '') {
    $sql .= " AND (product_name LIKE ? OR description LIKE ?)";
    $searchTerm = '%' . $search . '%';
    $parameters[] = $searchTerm;
    $parameters[] = $searchTerm;
}

if ($category !== '' && in_array($category, array_keys($categories), true)) {
    $sql .= " AND category = ?";
    $parameters[] = $category;
} else {
    $category = '';
}

$sql .= " ORDER BY category ASC, product_name ASC";

$statement = $pdo->prepare($sql);
$statement->execute($parameters);
$products = $statement->fetchAll();

$cart = $_SESSION['ordering_cart'];
$cartProducts = [];
$cartSubtotalCents = 0;
$cartItemCount = array_sum(array_map(
    static function (array $cartEntry): int {
        return (int) $cartEntry['quantity'];
    },
    $cart
));

if (!empty($cart)) {
    $cartProductIds = array_values(array_unique(array_map(
        static function (array $cartEntry): int {
            return (int) $cartEntry['product_id'];
        },
        $cart
    )));
    $placeholders = implode(',', array_fill(0, count($cartProductIds), '?'));
    $cartStatement = $pdo->prepare(
        "SELECT product_id, product_name, price, image_path, status
         FROM products
         WHERE product_id IN ($placeholders)"
    );
    $cartStatement->execute($cartProductIds);
    $cartRows = $cartStatement->fetchAll();

    $productsById = [];
    foreach ($cartRows as $cartRow) {
        $productsById[(int) $cartRow['product_id']] = $cartRow;
    }

    foreach ($cart as $cartKey => $cartEntry) {
        $productId = (int) $cartEntry['product_id'];
        $quantity = (int) $cartEntry['quantity'];
        $cartRow = $productsById[$productId] ?? null;
        $isAvailable = $cartRow && $cartRow['status'] === 'Available';
        $statusNote = !$cartRow
            ? 'Product no longer exists.'
            : ($cartRow['status'] !== 'Available' ? 'Product is no longer available.' : '');
        $optionsValid = true;
        $optionLabels = [];
        $unitPriceCents = $cartRow ? (int) round((float) $cartRow['price'] * 100) : 0;

        $groupStatement = $pdo->prepare(
            'SELECT product_option_group_id, selection_type, is_required
             FROM product_option_groups
             WHERE product_id = ?'
        );
        $groupStatement->execute([$productId]);
        $productGroups = [];
        foreach ($groupStatement->fetchAll() as $productGroup) {
            $productGroups[(int) $productGroup['product_option_group_id']] = [
                'selection_type' => $productGroup['selection_type'],
                'is_required' => (bool) $productGroup['is_required']
            ];
        }

        $selectedCounts = [];
        $selectedValueIds = [];
        foreach (($cartEntry['options'] ?? []) as $groupId => $selectedIds) {
            $groupId = (int) $groupId;
            if (!isset($productGroups[$groupId]) || !is_array($selectedIds)) {
                $optionsValid = false;
                continue;
            }
            $selectedCounts[$groupId] = count($selectedIds);
            if ($productGroups[$groupId]['selection_type'] === 'single' && count($selectedIds) > 1) {
                $optionsValid = false;
            }
            if (is_array($selectedIds)) {
                foreach ($selectedIds as $selectedId) {
                    $selectedValueIds[] = (int) $selectedId;
                }
            }
        }
        foreach ($productGroups as $groupId => $productGroup) {
            if ($productGroup['is_required'] && empty($selectedCounts[$groupId])) {
                $optionsValid = false;
            }
        }

        if ($isAvailable && !empty($selectedValueIds)) {
            $valuePlaceholders = implode(',', array_fill(0, count($selectedValueIds), '?'));
            $optionStatement = $pdo->prepare(
                "SELECT pov.product_option_value_id, pov.option_value, pov.price_adjustment,
                        pog.group_name, pog.product_id, pog.product_option_group_id
                 FROM product_option_values pov
                 JOIN product_option_groups pog
                   ON pog.product_option_group_id = pov.product_option_group_id
                 WHERE pov.product_option_value_id IN ($valuePlaceholders)"
            );
            $optionStatement->execute($selectedValueIds);
            $foundOptions = $optionStatement->fetchAll();

            foreach ($foundOptions as $selectedOption) {
                if ((int) $selectedOption['product_id'] !== $productId) {
                    $optionsValid = false;
                    continue;
                }
                $unitPriceCents += (int) round((float) $selectedOption['price_adjustment'] * 100);
                $optionLabels[] = $selectedOption['group_name'] . ': ' . $selectedOption['option_value'];
            }
            if (count($foundOptions) !== count(array_unique($selectedValueIds))) {
                $optionsValid = false;
            }
        }
        if (!$optionsValid && $cartRow && $cartRow['status'] === 'Available') {
            $statusNote = 'Product options changed. Remove and add this item again.';
        }
        if (!$optionsValid) {
            $isAvailable = false;
        }

        if (!$cartRow) {
            $cartProducts[$cartKey] = [
                'cart_key' => $cartKey,
                'product_id' => $productId,
                'product_name' => 'Product no longer exists',
                'price' => null,
                'quantity' => $quantity,
                'available' => false,
                'status_note' => 'Product no longer exists.',
                'options' => []
            ];
            continue;
        }

        if ($isAvailable) {
            $cartSubtotalCents += $unitPriceCents * $quantity;
        }

        $cartProducts[$cartKey] = [
            'cart_key' => $cartKey,
            'product_id' => $productId,
            'product_name' => $cartRow['product_name'],
            'price' => $unitPriceCents / 100,
            'quantity' => $quantity,
            'available' => $isAvailable,
            'status_note' => $statusNote,
            'options' => $optionLabels
        ];
    }
}

$hasUnavailableCartItems = false;
foreach ($cartProducts as $cartProduct) {
    if (!$cartProduct['available']) {
        $hasUnavailableCartItems = true;
        break;
    }
}
$availableLoyaltyPoints = $selectedMember !== false
    ? max(0, (int) $selectedMember['points_balance'] - (int) $selectedMember['reserved_points'])
    : 0;
$maximumRedeemablePoints = min(
    intdiv($availableLoyaltyPoints, 100) * 100,
    intdiv(max(0, $cartSubtotalCents - 1), 200) * 100
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ordering | Golden Fish F&amp;B POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --gold-fish-red: #a50f2a;
            --gold-fish-dark: #1f1410;
            --gold-fish-cream: #fffaf0;
            --gold-fish-border: #e6d5b8;
            --gold-fish-muted: #7a6556;
        }

        body {
            min-height: 100vh;
            color: var(--gold-fish-dark);
        }

        .page-shell {
            max-width: 1280px;
        }

        .ordering-layout {
            align-items: flex-start;
        }

        .page-title {
            font-size: 24px;
            font-weight: 800;
            letter-spacing: -.5px;
        }

        .page-subtitle {
            color: var(--gold-fish-muted);
            font-size: 13px;
        }

        .filter-panel,
        .product-card {
            border: 1px solid var(--gold-fish-border);
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 8px 26px rgba(38, 42, 53, .05);
        }

        .filter-panel {
            padding: 12px;
        }

        .category-nav {
            display: flex;
            gap: 8px;
            overflow-x: auto;
            padding: 2px 2px 6px;
            scrollbar-width: thin;
        }

        .category-link {
            min-height: 38px;
            padding: 8px 14px;
            border: 1px solid var(--gold-fish-border);
            border-radius: 999px;
            background: #fff;
            color: #68675f;
            font-size: 13px;
            font-weight: 800;
            text-decoration: none;
            white-space: nowrap;
        }

        .category-link:hover,
        .category-link.active {
            border-color: var(--gold-fish-red);
            background: var(--gold-fish-red);
            color: #fff;
        }

        .form-control,
        .form-select {
            min-height: 48px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            font-size: 14px;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: #c75a50;
            box-shadow: 0 0 0 3px rgba(183, 58, 47, .10);
        }

        .search-wrap {
            position: relative;
        }

        .search-wrap i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #97958c;
        }

        .search-wrap input {
            padding-left: 43px;
        }

        .btn-fish-primary {
            min-height: 48px;
            border: 1px solid var(--gold-fish-red);
            border-radius: 10px;
            background: var(--gold-fish-red);
            color: #fff;
            font-weight: 800;
        }

        .btn-fish-primary:hover {
            border-color: #9f3027;
            background: #9f3027;
            color: #fff;
        }

        .btn-fish-secondary {
            min-height: 48px;
            border: 1px solid #ddd8cd;
            border-radius: 10px;
            color: #68675f;
            font-weight: 800;
        }

        .btn-fish-secondary:hover {
            background: #f7f5ef;
            color: var(--gold-fish-dark);
        }

        .product-card {
            height: 100%;
            overflow: hidden;
            transition: border-color .15s ease, box-shadow .15s ease;
        }

        .product-select-form {
            width: 100%;
            height: 100%;
        }

        .product-card {
            position: relative;
        }

        .product-hit-area {
            position: absolute;
            inset: 0;
            z-index: 2;
            width: 100%;
            height: 100%;
            border: 0;
            background: transparent;
            cursor: pointer;
        }

        .product-select-form.is-submitting .product-card::after {
            position: absolute;
            inset: 0;
            z-index: 3;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, .86);
            color: var(--gold-fish-red);
            content: "Adding...";
            font-weight: 800;
        }

        .product-select-form:hover .product-card {
            border-color: #d3a29d;
            box-shadow: 0 10px 24px rgba(38, 42, 53, .09);
        }

        .product-hit-area:focus-visible {
            outline: 3px solid rgba(183, 58, 47, .35);
            outline-offset: 2px;
            border-radius: 16px;
        }

        .product-image {
            height: 148px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #ebe6dc;
            color: #aaa69b;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .product-content {
            padding: 13px 14px;
        }

        .product-name {
            min-height: 38px;
            margin: 0;
            font-size: 15px;
            font-weight: 800;
            line-height: 1.3;
        }

        .product-category {
            color: var(--gold-fish-muted);
            font-size: 12px;
        }

        .product-price {
            color: var(--gold-fish-red);
            font-size: 17px;
            font-weight: 900;
        }

        .product-add-hint {
            color: var(--gold-fish-red);
            font-size: 12px;
            font-weight: 800;
            white-space: nowrap;
        }

        .cart-panel {
            display: flex;
            flex-direction: column;
            min-height: 0;
            overflow: hidden;
            border: 1px solid var(--gold-fish-border);
            border-radius: 16px;
            background: #fff;
            box-shadow: 0 8px 26px rgba(38, 42, 53, .05);
        }

        @media (min-width: 992px) {
            .cart-panel {
                position: sticky;
                top: 16px;
                height: calc(100vh - 170px);
                max-height: calc(100vh - 170px);
            }
        }

        .cart-heading {
            padding: 15px 16px;
            border-bottom: 1px solid var(--gold-fish-border);
        }

        .cart-heading h2 {
            font-size: 16px;
        }

        .cart-count {
            min-width: 28px;
            height: 28px;
            padding: 0 8px;
            border-radius: 999px;
            background: #fff1ef;
            color: var(--gold-fish-red);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 900;
        }

        .cart-items {
            overflow-y: auto;
            flex: 1;
        }

        .cart-line {
            padding: 12px 16px;
            border-bottom: 1px solid #f0eee8;
        }

        .cart-line:last-child {
            border-bottom: 0;
        }

        .cart-product-name {
            font-size: 12px;
            font-weight: 800;
            line-height: 1.35;
        }

        .cart-unit-price {
            color: var(--gold-fish-muted);
            font-size: 12px;
        }

        .cart-line-total {
            font-size: 13px;
            font-weight: 900;
            white-space: nowrap;
        }

        .quantity-stepper {
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .quantity-value {
            min-width: 20px;
            text-align: center;
            font-size: 13px;
            font-weight: 800;
        }

        .cart-action {
            width: 30px;
            height: 30px;
            border: 1px solid #ddd8cd;
            border-radius: 8px;
            background: #fff;
            color: #68675f;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .cart-action:hover {
            background: #f7f5ef;
        }

        .cart-action:disabled {
            background: #f7f5ef;
            color: #aaa69b;
            cursor: not-allowed;
        }

        .cart-action.remove {
            border-color: transparent;
            color: #a33a31;
        }

        .cart-empty {
            display: flex;
            flex: 1;
            flex-direction: column;
            justify-content: center;
            min-height: 100px;
            padding: 22px 20px;
            color: var(--gold-fish-muted);
            text-align: center;
        }

        .cart-empty i {
            display: block;
            margin-bottom: 8px;
            color: #bbb7aa;
            font-size: 32px;
        }

        .cart-summary {
            padding: 15px 16px;
            border-top: 1px solid var(--gold-fish-border);
            background: #fcfbf8;
        }

        .cart-total {
            color: var(--gold-fish-red);
            font-size: 23px;
            font-weight: 900;
        }

        .unavailable-note {
            color: #a33a31;
            font-size: 12px;
            font-weight: 700;
        }

        .empty-state {
            border: 1px solid var(--gold-fish-border);
            border-radius: 16px;
            background: #fff;
            padding: 64px 20px;
            color: var(--gold-fish-muted);
            text-align: center;
        }

        .empty-state i {
            display: block;
            margin-bottom: 10px;
            color: #bbb7aa;
            font-size: 38px;
        }

        .product-options-modal .modal-content {
            border: 1px solid var(--border-warm);
            border-radius: 16px;
            background: var(--surface-ivory);
        }

        .product-options-modal .modal-header {
            border-bottom: 1px solid var(--border-warm);
        }

        .product-options-modal .modal-title {
            color: var(--ink-primary);
            font-weight: 800;
        }

        .product-options-modal .modal-subtitle {
            color: var(--ink-muted);
        }

        .product-options-modal .option-group + .option-group {
            border-top: 1px solid var(--border-warm);
        }

        .product-options-modal .form-check-input:checked {
            border-color: var(--brand-red);
            background-color: var(--brand-red);
        }

        @media (max-width: 575.98px) {
            .page-title {
                font-size: 21px;
            }

            .cart-panel {
                position: static;
                min-height: 0;
            }

            .product-image {
                height: 132px;
            }
        }
    </style>
    <link href="../assets/css/golden-fish-brand.css?v=2" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo escapeOutput(project_url('theme.css') . '?v=11'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="staff-page">
        <?php require __DIR__ . '/../../Golden Fish POS system/includes/staff_topbar.php'; ?>
        <main class="home-main ordering-main">
        <div class="container page-shell py-3 py-lg-4">
        <header class="home-header">
            <div>
                <h1 class="page-title mb-1">New Order</h1>
                <p class="page-subtitle mb-0">Select products to add them to the current order.</p>
            </div>
        </header>

        <div id="ordering-feedback" aria-live="polite">
            <?php if ($flash): ?>
                <div class="alert alert-<?php echo escapeOutput((string) $flash['type']); ?> alert-dismissible fade show" role="alert">
                    <?php echo escapeOutput((string) $flash['message']); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
        </div>

        <div class="row g-4 ordering-layout">
            <section class="col-lg-8" aria-label="Available products">
                <div class="filter-panel mb-3">
                    <div class="border-bottom pb-3 mb-3">
                        <h2 class="h6 fw-bold mb-1">Member for this Order</h2>
                        <?php if ($selectedMember !== false): ?>
                            <div class="alert alert-success d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 mb-2">
                                <span>
                                    Selected:
                                    <?php echo $selectedMember['full_name'] !== null && trim((string) $selectedMember['full_name']) !== ''
                                        ? escapeOutput((string) $selectedMember['full_name']) . ' · '
                                        : ''; ?>
                                    <?php echo escapeOutput((string) $selectedMember['phone_number']); ?>
                                    <small class="d-block">
                                        Available Loyalty Points: <?php echo number_format($availableLoyaltyPoints); ?>
                                    </small>
                                </span>
                                <form action="index.php" method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <input type="hidden" name="action" value="clear_member">
                                    <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                    <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                    <button type="submit" class="btn btn-fish-secondary btn-sm">Remove Member</button>
                                </form>
                            </div>
                        <?php else: ?>
                            <p class="small text-secondary mb-2">Optional: find a registered member to link to this order.</p>
                        <?php endif; ?>

                        <form action="index.php" method="POST" class="row g-2 align-items-end">
                            <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                            <input type="hidden" name="action" value="find_member">
                            <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                            <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                            <div class="col">
                                <label for="member_search" class="form-label small fw-semibold">Search by name or phone number</label>
                                <input id="member_search" type="search" class="form-control" name="member_search"
                                       value="<?php echo escapeOutput($memberSearch); ?>" placeholder="Enter member name or phone number">
                            </div>
                            <div class="col-auto d-grid">
                                <button type="submit" class="btn btn-fish-secondary">Find Member</button>
                            </div>
                        </form>
                        <?php if ($memberSearch !== ''): ?>
                            <?php if ($memberLookupResults === []): ?>
                                <p class="small text-secondary mt-2 mb-0">No active members matched that search.</p>
                            <?php else: ?>
                                <form action="index.php" method="POST" class="row g-2 align-items-end mt-1">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <input type="hidden" name="action" value="select_member">
                                    <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                    <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                    <div class="col">
                                        <label for="member_id" class="form-label small fw-semibold">Matching Members</label>
                                        <select id="member_id" name="member_id" class="form-select" required>
                                            <option value="">Select a member</option>
                                            <?php foreach ($memberLookupResults as $member): ?>
                                                <?php
                                                $memberName = trim((string) ($member['full_name'] ?? ''));
                                                $memberLabel = ($memberName !== '' ? $memberName . ' · ' : '')
                                                    . $member['phone_number']
                                                    . ' · MEM-' . str_pad((string) $member['id'], 6, '0', STR_PAD_LEFT);
                                                ?>
                                                <option value="<?php echo (int) $member['id']; ?>"><?php echo escapeOutput($memberLabel); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-auto d-grid">
                                        <button type="submit" class="btn btn-fish-primary">Select Member</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>

                    </div>

                    <form action="index.php" method="GET" class="row g-2 mb-3">
                        <input type="hidden" name="category" value="<?php echo escapeOutput($category); ?>">
                        <div class="col">
                            <div class="search-wrap">
                                <i class="bi bi-search"></i>
                                <input
                                    type="search"
                                    class="form-control"
                                    name="search"
                                    value="<?php echo escapeOutput($search); ?>"
                                    placeholder="Search products"
                                >
                            </div>
                        </div>
                        <div class="col-auto d-grid">
                            <button type="submit" class="btn btn-fish-secondary px-3" aria-label="Search products">
                                <i class="bi bi-search"></i>
                            </button>
                        </div>
                    </form>

                    <nav class="category-nav" aria-label="Product categories">
                        <?php foreach ($categories as $categoryValue => $categoryLabel): ?>
                            <?php
                            $categoryQuery = [];
                            if ($search !== '') {
                                $categoryQuery['search'] = $search;
                            }
                            if ($categoryValue !== '') {
                                $categoryQuery['category'] = $categoryValue;
                            }
                            $categoryUrl = 'index.php';
                            if (!empty($categoryQuery)) {
                                $categoryUrl .= '?' . http_build_query($categoryQuery);
                            }
                            ?>
                            <a
                                href="<?php echo escapeOutput($categoryUrl); ?>"
                                class="category-link <?php echo $category === $categoryValue ? 'active' : ''; ?>"
                                <?php echo $category === $categoryValue ? 'aria-current="page"' : ''; ?>
                            >
                                <?php echo escapeOutput($categoryLabel); ?>
                            </a>
                        <?php endforeach; ?>
                    </nav>
                </div>

                <div class="d-flex align-items-center justify-content-between mb-2">
                    <h2 class="h6 fw-bold mb-0">Products</h2>
                    <span class="small text-secondary"><?php echo count($products); ?> available</span>
                </div>

                <?php if (empty($products)): ?>
                    <div class="empty-state">
                        <i class="bi bi-cup-hot"></i>
                        <h2 class="h5 fw-bold">No available products found</h2>
                        <p class="mb-0">Try another search or category.</p>
                    </div>
                <?php else: ?>
                    <div class="row g-3">
                        <?php foreach ($products as $product): ?>
                            <?php
                            $imagePath = trim((string) ($product['image_path'] ?? ''));
                            $productId = (int) $product['product_id'];
                            ?>
                            <div class="col-sm-6 col-xl-4">
                                <form action="configure_product.php" method="POST" class="product-select-form">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <input type="hidden" name="product_id" value="<?php echo $productId; ?>">
                                    <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                    <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">

                                    <article class="product-card">
                                        <button
                                            type="submit"
                                            class="product-hit-area"
                                            aria-label="Add <?php echo escapeOutput((string) $product['product_name']); ?> to order"
                                        ></button>
                                        <div class="product-image">
                                            <?php if ($imagePath !== ''): ?>
                                                <img
                                                    src="../<?php echo escapeOutput($imagePath); ?>"
                                                    alt=""
                                                >
                                            <?php else: ?>
                                                <i class="bi bi-image fs-1"></i>
                                            <?php endif; ?>
                                        </div>

                                        <div class="product-content">
                                            <h3 class="product-name">
                                                <?php echo escapeOutput((string) $product['product_name']); ?>
                                            </h3>
                                            <div class="product-category">
                                                <?php echo escapeOutput((string) $product['category']); ?>
                                            </div>

                                            <div class="d-flex align-items-center justify-content-between gap-2 mt-3">
                                                <div class="product-price">
                                                    RM <?php echo number_format((float) $product['price'], 2); ?>
                                                </div>
                                                <span class="product-add-hint">
                                                    <i class="bi bi-plus-circle me-1"></i>Add
                                                </span>
                                            </div>
                                        </div>
                                    </article>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <aside id="shopping-cart" class="col-lg-4" aria-label="Shopping cart"
                   data-subtotal-cents="<?php echo (int) $cartSubtotalCents; ?>">
                <section class="cart-panel">
                    <div class="cart-heading d-flex align-items-center justify-content-between">
                        <div>
                            <h2 class="fw-bold mb-1">
                                <i class="bi bi-receipt me-2"></i>Current Order
                            </h2>
                            <span class="small text-secondary">
                                <?php echo (int) $cartItemCount; ?> item<?php echo $cartItemCount === 1 ? '' : 's'; ?>
                            </span>
                        </div>
                        <span class="cart-count"><?php echo (int) count($cartProducts); ?></span>
                    </div>

                    <?php if (empty($cart)): ?>
                        <div class="cart-empty">
                            <i class="bi bi-cart3"></i>
                            <div class="fw-bold">No items in this order</div>
                            <small>Select a product to get started.</small>
                        </div>
                    <?php else: ?>
                        <div class="cart-items">
                            <?php foreach ($cartProducts as $cartProduct): ?>
                                <?php
                                $cartKey = (string) $cartProduct['cart_key'];
                                $cartQuantity = (int) $cartProduct['quantity'];
                                $cartAvailable = $cartProduct['available'];
                                ?>
                                <div class="cart-line">
                                    <div class="d-flex align-items-start justify-content-between gap-2">
                                        <div>
                                            <div class="cart-product-name">
                                                <?php echo escapeOutput((string) $cartProduct['product_name']); ?>
                                            </div>
                                            <?php if ($cartAvailable): ?>
                                                <div class="cart-unit-price">
                                                    RM <?php echo number_format((float) $cartProduct['price'], 2); ?> each
                                                </div>
                                                <?php if (!empty($cartProduct['options'])): ?>
                                                    <div class="cart-unit-price">
                                                        <?php echo escapeOutput(implode(' · ', $cartProduct['options'])); ?>
                                                    </div>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <div class="unavailable-note">
                                                    <?php echo escapeOutput((string) $cartProduct['status_note']); ?> Excluded from total.
                                                </div>
                                            <?php endif; ?>
                                        </div>

                                        <?php if ($cartAvailable): ?>
                                            <div class="cart-line-total">
                                                RM <?php echo number_format((float) $cartProduct['price'] * $cartQuantity, 2); ?>
                                            </div>
                                        <?php endif; ?>
                                    </div>

                                    <div class="d-flex align-items-center justify-content-between mt-2">
                                        <?php if ($cartAvailable): ?>
                                            <div class="quantity-stepper">
                                                <form action="index.php" method="POST">
                                                <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                                <input type="hidden" name="cart_key" value="<?php echo escapeOutput($cartKey); ?>">
                                                <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                                <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                                <?php if ($cartQuantity === 1): ?>
                                                    <input type="hidden" name="action" value="remove">
                                                <?php else: ?>
                                                    <input type="hidden" name="action" value="update">
                                                    <input type="hidden" name="quantity" value="<?php echo $cartQuantity - 1; ?>">
                                                <?php endif; ?>
                                                    <button
                                                        type="submit"
                                                        class="cart-action"
                                                        title="<?php echo $cartQuantity === 1 ? 'Remove item' : 'Decrease quantity'; ?>"
                                                        aria-label="<?php echo $cartQuantity === 1 ? 'Remove item' : 'Decrease quantity'; ?>"
                                                    >
                                                        <i class="bi bi-dash-lg"></i>
                                                    </button>
                                                </form>
                                                <span class="quantity-value"><?php echo $cartQuantity; ?></span>
                                                <form action="index.php" method="POST">
                                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                                    <input type="hidden" name="action" value="update">
                                                    <input type="hidden" name="cart_key" value="<?php echo escapeOutput($cartKey); ?>">
                                                    <input type="hidden" name="quantity" value="<?php echo $cartQuantity + 1; ?>">
                                                    <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                                    <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                                    <button type="submit" class="cart-action" title="Increase quantity" aria-label="Increase quantity">
                                                        <i class="bi bi-plus-lg"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Quantity: <?php echo $cartQuantity; ?></span>
                                        <?php endif; ?>

                                        <form action="index.php" method="POST">
                                            <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                            <input type="hidden" name="action" value="remove">
                                            <input type="hidden" name="cart_key" value="<?php echo escapeOutput($cartKey); ?>">
                                            <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                            <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                            <button type="submit" class="cart-action remove" title="Remove item" aria-label="Remove item">
                                                <i class="bi bi-trash3"></i>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="cart-summary">
                        <?php if ($hasUnavailableCartItems): ?>
                            <div class="unavailable-note mb-3">
                                Remove unavailable products before confirming this order.
                            </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-secondary">Subtotal</span>
                            <span class="fw-semibold">RM <?php echo number_format($cartSubtotalCents / 100, 2); ?></span>
                        </div>
                        <div class="d-flex justify-content-between mb-2">
                            <span class="text-secondary">Discount</span>
                            <span class="fw-semibold" id="cart-discount">RM 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span class="text-secondary">Tax</span>
                            <span class="fw-semibold">RM 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3">
                            <span class="fw-bold">Total</span>
                            <span class="cart-total" id="cart-total">RM <?php echo number_format($cartSubtotalCents / 100, 2); ?></span>
                        </div>
                        <small class="d-block text-secondary mb-3">Tax is not configured.</small>

                        <div class="row g-2">
                            <div class="col-5">
                                <form action="index.php" method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <input type="hidden" name="action" value="clear">
                                    <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                    <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                    <button type="submit" class="btn btn-fish-secondary w-100"
                                            onclick="return confirm('Clear this order?');"
                                            <?php echo empty($cart) ? 'disabled' : ''; ?>>
                                        Clear Order
                                    </button>
                                </form>
                            </div>
                            <div class="col-7">
                                <form action="process_order.php" method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <?php if ($selectedMember !== false && $maximumRedeemablePoints >= 100): ?>
                                        <label for="redeem_points" class="form-label small fw-semibold mb-1">Redeem Loyalty Points</label>
                                        <input id="redeem_points" class="form-control mb-1" type="number" name="redeem_points"
                                               min="0" max="<?php echo $maximumRedeemablePoints; ?>" step="100" value="0">
                                        <small class="d-block text-secondary mb-2">
                                            100 points = RM 2.00 · Up to <?php echo number_format($maximumRedeemablePoints); ?> points
                                        </small>
                                    <?php elseif ($selectedMember !== false): ?>
                                        <input type="hidden" name="redeem_points" value="0">
                                    <?php endif; ?>
                                    <button
                                        type="submit"
                                        class="btn btn-fish-primary w-100"
                                        <?php echo empty($cart) || $hasUnavailableCartItems ? 'disabled' : ''; ?>
                                    >
                                        Proceed to Payment
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
        </div>
        </main>
        <div class="modal fade product-options-modal" id="product-options-modal" tabindex="-1"
             aria-labelledby="product-options-title" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <div>
                            <h2 class="modal-title fs-5" id="product-options-title"></h2>
                            <p class="modal-subtitle small mb-0" id="product-options-subtitle"></p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body" id="product-options-modal-body"></div>
                </div>
            </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        (function () {
            function bindRedemptionCalculator() {
                const pointsInput = document.getElementById('redeem_points');
                const cartPanel = document.getElementById('shopping-cart');
                if (!pointsInput || !cartPanel) return;

                const discountOutput = document.getElementById('cart-discount');
                const totalOutput = document.getElementById('cart-total');
                const subtotalCents = Number(cartPanel.dataset.subtotalCents);

                pointsInput.addEventListener('input', function () {
                    const points = Number(pointsInput.value);
                    const valid = Number.isInteger(points)
                        && points >= 0
                        && points % 100 === 0
                        && points <= Number(pointsInput.max);
                    const discountCents = valid ? points * 2 : 0;
                    discountOutput.textContent = 'RM ' + (discountCents / 100).toFixed(2);
                    totalOutput.textContent = 'RM ' + ((subtotalCents - discountCents) / 100).toFixed(2);
                });
            }

            bindRedemptionCalculator();

            const optionsModalElement = document.getElementById('product-options-modal');
            const optionsModalBody = document.getElementById('product-options-modal-body');
            const optionsModalTitle = document.getElementById('product-options-title');
            const optionsModalSubtitle = document.getElementById('product-options-subtitle');
            const optionsModal = bootstrap.Modal.getOrCreateInstance(optionsModalElement);

            function showFeedback(message) {
                const feedback = document.getElementById('ordering-feedback');
                const alert = document.createElement('div');
                alert.className = 'alert alert-danger';
                alert.setAttribute('role', 'alert');
                alert.textContent = message;
                feedback.replaceChildren(alert);
            }

            function showProductOptions(responseDocument) {
                const optionCard = responseDocument.querySelector('.option-card');
                const sourceForm = optionCard ? optionCard.querySelector('form') : null;
                if (!optionCard || !sourceForm) return false;

                const title = optionCard.querySelector('h1');
                const subtitle = optionCard.querySelector('p');
                const errorMessage = optionCard.querySelector('.alert-danger');
                const form = sourceForm.cloneNode(true);
                const cancelLink = form.querySelector('a');

                optionsModalTitle.textContent = title ? title.textContent.trim() : 'Product Options';
                optionsModalSubtitle.textContent = subtitle ? subtitle.textContent.trim() : '';
                optionsModalBody.replaceChildren();

                if (errorMessage) {
                    optionsModalBody.append(errorMessage.cloneNode(true));
                }

                if (cancelLink) {
                    const cancelButton = document.createElement('button');
                    cancelButton.type = 'button';
                    cancelButton.className = cancelLink.className;
                    cancelButton.setAttribute('data-bs-dismiss', 'modal');
                    cancelButton.textContent = cancelLink.textContent.trim();
                    cancelLink.replaceWith(cancelButton);
                }

                form.classList.add('product-options-form');
                optionsModalBody.append(form);
                optionsModal.show();
                return true;
            }

            function updateOrderingPage(responseDocument) {
                const updatedCart = responseDocument.getElementById('shopping-cart');
                const currentCart = document.getElementById('shopping-cart');
                const updatedFeedback = responseDocument.getElementById('ordering-feedback');
                const currentFeedback = document.getElementById('ordering-feedback');
                if (!updatedCart || !currentCart || !updatedFeedback || !currentFeedback) return false;

                currentCart.replaceWith(updatedCart);
                currentFeedback.replaceWith(updatedFeedback);
                bindRedemptionCalculator();
                return true;
            }

            async function submitOrderingForm(form) {
                const actionUrl = form.getAttribute('action') || window.location.href;
                const response = await fetch(actionUrl, {
                    method: 'POST',
                    body: new FormData(form),
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                });
                const responseHtml = await response.text();
                const responseDocument = new DOMParser().parseFromString(responseHtml, 'text/html');

                if (showProductOptions(responseDocument)) return 'options';
                if (updateOrderingPage(responseDocument)) return 'updated';

                const serverMessage = responseDocument.querySelector('.alert');
                throw new Error(serverMessage
                    ? serverMessage.textContent.trim()
                    : 'Could not update the order. Please try again.');
            }

            function setBusy(form, busy) {
                form.dataset.submitting = busy ? 'true' : 'false';
                form.classList.toggle('is-submitting', busy);
                const button = form.querySelector('button[type="submit"]');
                if (button) {
                    button.disabled = busy;
                    if (busy) {
                        button.setAttribute('aria-busy', 'true');
                    } else {
                        button.removeAttribute('aria-busy');
                    }
                }
            }

            document.querySelectorAll('.product-select-form').forEach(function (form) {
                form.addEventListener('submit', async function (event) {
                    event.preventDefault();
                    if (form.dataset.submitting === 'true') return;

                    setBusy(form, true);
                    try {
                        await submitOrderingForm(form);
                    } catch (error) {
                        showFeedback(error instanceof Error
                            ? error.message
                            : 'Could not update the order. Please try again.');
                    } finally {
                        setBusy(form, false);
                    }
                });
            });

            optionsModalBody.addEventListener('submit', async function (event) {
                const form = event.target.closest('form');
                if (!form) return;
                event.preventDefault();
                if (form.dataset.submitting === 'true') return;

                setBusy(form, true);
                try {
                    const result = await submitOrderingForm(form);
                    if (result === 'updated') optionsModal.hide();
                } catch (error) {
                    showFeedback(error instanceof Error
                        ? error.message
                        : 'Could not update the order. Please try again.');
                } finally {
                    setBusy(form, false);
                }
            });

            document.addEventListener('submit', async function (event) {
                const form = event.target;
                if (!(form instanceof HTMLFormElement)) return;

                const actionInput = form.querySelector('input[name="action"]');
                const action = actionInput ? actionInput.value : '';
                if (!['clear', 'update', 'remove'].includes(action)) return;

                event.preventDefault();
                if (form.dataset.submitting === 'true') return;

                const button = form.querySelector('button[type="submit"]');
                const buttonLabel = button ? button.textContent : '';
                const isClearAction = action === 'clear';
                setBusy(form, true);
                if (isClearAction && button) button.textContent = 'Clearing...';

                try {
                    await submitOrderingForm(form);
                } catch (error) {
                    showFeedback(error instanceof Error
                        ? error.message
                        : isClearAction
                            ? 'Could not clear the order. Please try again.'
                            : 'Could not update the order. Please try again.');
                } finally {
                    setBusy(form, false);
                    if (isClearAction && button) button.textContent = buttonLabel;
                }
            });
        })();
    </script>
</body>
</html>
