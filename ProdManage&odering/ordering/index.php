<?php
session_start();
require_once __DIR__ . '/../config/database.php';

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function redirectToCatalog(): void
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

    $action = $_POST['action'] ?? '';
    $cartKeyValue = $_POST['cart_key'] ?? '';
    $cartKey = is_string($cartKeyValue) ? $cartKeyValue : '';
    $message = '';

    if ($action === 'clear') {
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
$categories = [
    '' => 'All',
    'Milk Tea' => 'Milk Tea',
    'Waffle' => 'Waffles',
    'Popcorn' => 'Popcorn',
    'Other' => 'Other'
];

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
            --gold-fish-red: #b73a2f;
            --gold-fish-dark: #262a35;
            --gold-fish-cream: #faf8f4;
            --gold-fish-border: #e8e4dc;
            --gold-fish-muted: #77766f;
        }

        body {
            min-height: 100vh;
            background: #f5f4ef;
            color: var(--gold-fish-dark);
            font-family: Inter, system-ui, -apple-system, "Segoe UI", sans-serif;
        }

        .topbar {
            height: 72px;
            background: #fff;
            border-bottom: 1px solid var(--gold-fish-border);
        }

        .brand-mark {
            width: 42px;
            height: 42px;
            border-radius: 12px;
            background: var(--gold-fish-red);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            letter-spacing: -1px;
        }

        .brand-name {
            font-size: 15px;
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: .3px;
        }

        .brand-name small {
            display: block;
            color: var(--gold-fish-muted);
            font-size: 11px;
            font-weight: 600;
            margin-top: 4px;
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

        @media (max-width: 575.98px) {
            .topbar {
                height: 64px;
            }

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
    <link href="../assets/css/golden-fish-brand.css" rel="stylesheet">
</head>
<body>
    <header class="topbar d-flex align-items-center">
        <div class="container-fluid px-4 px-lg-5 d-flex align-items-center">
            <div class="d-flex align-items-center gap-3">
                <img src="../assets/brand/golden-fish-logo.png" alt="Golden Fish" class="brand-logo">
                <div class="brand-name">F&amp;B POS</div>
            </div>
        </div>
    </header>

    <main class="container page-shell py-3 py-lg-4">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
            <div>
                <h1 class="page-title mb-1">New Order</h1>
                <p class="page-subtitle mb-0">Select products to add them to the current order.</p>
            </div>
            <a href="orders.php" class="btn btn-fish-secondary btn-sm">
                <i class="bi bi-receipt me-1"></i>Order Management
            </a>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?php echo escapeOutput((string) $flash['type']); ?> alert-dismissible fade show" role="alert">
                <?php echo escapeOutput((string) $flash['message']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4 ordering-layout">
            <section class="col-lg-8" aria-label="Available products">
                <div class="filter-panel mb-3">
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

            <aside class="col-lg-4" aria-label="Shopping cart">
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
                            <span class="fw-semibold">RM 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between mb-3">
                            <span class="text-secondary">Tax</span>
                            <span class="fw-semibold">RM 0.00</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center border-top pt-3 mb-3">
                            <span class="fw-bold">Total</span>
                            <span class="cart-total">RM <?php echo number_format($cartSubtotalCents / 100, 2); ?></span>
                        </div>
                        <small class="d-block text-secondary mb-3">Discount and tax are not configured.</small>

                        <div class="row g-2">
                            <div class="col-5">
                                <form action="index.php" method="POST" onsubmit="return confirm('Clear this order?');">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <input type="hidden" name="action" value="clear">
                                    <input type="hidden" name="return_search" value="<?php echo escapeOutput($search); ?>">
                                    <input type="hidden" name="return_category" value="<?php echo escapeOutput($category); ?>">
                                    <button type="submit" class="btn btn-fish-secondary w-100" <?php echo empty($cart) ? 'disabled' : ''; ?>>
                                        Clear Order
                                    </button>
                                </form>
                            </div>
                            <div class="col-7">
                                <form action="process_order.php" method="POST">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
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
    </main>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
