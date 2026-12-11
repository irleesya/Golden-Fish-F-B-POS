<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff_ordering();
require_once __DIR__ . '/../product_management/product_options_helper.php';

$user = $currentUser;
$activeModule = 'ordering';

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function returnToOrdering(string $message, string $type = 'danger'): void
{
    $_SESSION['ordering_flash'] = [
        'type' => $type,
        'message' => $message
    ];
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['ordering_csrf_token'])) {
    $_SESSION['ordering_csrf_token'] = bin2hex(random_bytes(32));
}
if (!isset($_SESSION['ordering_cart']) || !is_array($_SESSION['ordering_cart'])) {
    $_SESSION['ordering_cart'] = [];
}

$productIdValue = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['product_id'] ?? null)
    : ($_GET['product_id'] ?? null);
$productId = filter_var($productIdValue, FILTER_VALIDATE_INT);
$searchValue = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['return_search'] ?? '')
    : ($_GET['search'] ?? '');
$categoryValue = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['return_category'] ?? '')
    : ($_GET['category'] ?? '');
$returnSearch = is_string($searchValue) ? trim($searchValue) : '';
$returnCategory = is_string($categoryValue) ? trim($categoryValue) : '';
if (!in_array($returnCategory, ['Milk Tea', 'Waffle', 'Popcorn', 'Other'], true)) {
    $returnCategory = '';
}

if (!$productId || $productId < 1) {
    returnToOrdering('Please select a valid product.');
}

$productStatement = $pdo->prepare(
    "SELECT product_id, product_name, category, price
     FROM products
     WHERE product_id = ? AND status = 'Available'"
);
$productStatement->execute([$productId]);
$product = $productStatement->fetch();

if (!$product) {
    returnToOrdering('This product is no longer available.');
}

$groups = loadProductOptionGroups($pdo, (int) $productId);
$errors = [];
$selectedOptions = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken)
        || !hash_equals($_SESSION['ordering_csrf_token'], $submittedToken)
    ) {
        returnToOrdering('Your session expired. Please try again.');
    }

    $submittedOptions = $_POST['options'] ?? [];
    if (!is_array($submittedOptions)) {
        $submittedOptions = [];
        $errors[] = 'Please select valid product options.';
    }

    $validGroupIds = [];
    foreach ($groups as $group) {
        $groupId = (int) $group['product_option_group_id'];
        $validGroupIds[$groupId] = true;
        $rawSelection = $submittedOptions[$groupId] ?? [];
        if ($group['selection_type'] === 'single') {
            if ($rawSelection === '' || $rawSelection === null
                || (is_array($rawSelection) && empty($rawSelection))
            ) {
                $rawSelection = [];
            } elseif (is_scalar($rawSelection)) {
                $rawSelection = [$rawSelection];
            } else {
                $rawSelection = [];
                $errors[] = 'Please select a valid option for ' . $group['group_name'] . '.';
            }
        } elseif (!is_array($rawSelection)) {
            $rawSelection = [];
            $errors[] = 'Please select valid product options.';
        }

        $selectedIds = [];
        foreach ($rawSelection as $rawValueId) {
            $valueId = filter_var($rawValueId, FILTER_VALIDATE_INT);
            if (!$valueId || !isset($group['valid_value_ids'][$valueId])) {
                $errors[] = 'Please select valid options for ' . $group['group_name'] . '.';
                continue;
            }
            $selectedIds[] = (int) $valueId;
        }
        $selectedIds = array_values(array_unique($selectedIds));

        if (!empty($group['is_required']) && empty($selectedIds)) {
            $errors[] = 'Please choose an option for ' . $group['group_name'] . '.';
        }
        if ($group['selection_type'] === 'single' && count($selectedIds) > 1) {
            $errors[] = 'Choose only one option for ' . $group['group_name'] . '.';
        }

        sort($selectedIds);
        $selectedOptions[$groupId] = $selectedIds;
    }

    foreach ($submittedOptions as $submittedGroupId => $unusedSelection) {
        if (!isset($validGroupIds[(int) $submittedGroupId])) {
            $errors[] = 'The submitted options do not belong to this product.';
            break;
        }
    }

    if (empty($errors)) {
        $canonicalOptions = [];
        foreach ($selectedOptions as $groupId => $valueIds) {
            if (!empty($valueIds)) {
                $canonicalOptions[$groupId] = $valueIds;
            }
        }
        ksort($canonicalOptions);
        $cartKey = hash('sha256', $productId . ':' . json_encode($canonicalOptions));

        if (!isset($_SESSION['ordering_cart'][$cartKey])) {
            $_SESSION['ordering_cart'][$cartKey] = [
                'product_id' => (int) $productId,
                'quantity' => 0,
                'options' => $canonicalOptions
            ];
        }

        $_SESSION['ordering_cart'][$cartKey]['quantity']++;
        $_SESSION['ordering_flash'] = [
            'type' => 'success',
            'message' => 'Product added to cart.'
        ];
        $returnQuery = [];
        if ($returnSearch !== '') {
            $returnQuery['search'] = $returnSearch;
        }
        if ($returnCategory !== '') {
            $returnQuery['category'] = $returnCategory;
        }
        header('Location: index.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : ''));
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Choose Options | Golden Fish F&amp;B POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/golden-fish-brand.css?v=2" rel="stylesheet">
    <style>
        body { min-height: 100vh; }
        .option-card { max-width: 720px; margin: 36px auto; border: 1px solid var(--gold-fish-border); border-radius: 16px; background: #fff; }
        .option-group + .option-group { border-top: 1px solid var(--gold-fish-border); }
    </style>
    <link rel="stylesheet" href="<?php echo escapeOutput(project_url('theme.css') . '?v=11'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <div class="staff-page">
        <?php require __DIR__ . '/../../Golden Fish POS system/includes/staff_topbar.php'; ?>
        <main class="home-main ordering-main">
        <div class="container px-3">
        <section class="option-card p-4 p-md-5">
            <a href="index.php<?php echo $returnSearch !== '' || $returnCategory !== '' ? '?' . http_build_query(array_filter(['search' => $returnSearch, 'category' => $returnCategory])) : ''; ?>" class="text-decoration-none text-secondary">&larr; Back to Order</a>
            <h1 class="h3 fw-bold mt-3 mb-1"><?php echo escapeOutput((string) $product['product_name']); ?></h1>
            <p class="text-secondary mb-4">
                <?php echo escapeOutput((string) $product['category']); ?>
                · RM <?php echo number_format((float) $product['price'], 2); ?>
            </p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger" role="alert">
                    <ul class="mb-0">
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo escapeOutput($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="configure_product.php">
                <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                <input type="hidden" name="product_id" value="<?php echo (int) $productId; ?>">
                <input type="hidden" name="return_search" value="<?php echo escapeOutput($returnSearch); ?>">
                <input type="hidden" name="return_category" value="<?php echo escapeOutput($returnCategory); ?>">

                <?php foreach ($groups as $group): ?>
                    <?php
                    $groupId = (int) $group['product_option_group_id'];
                    $selectedIds = $selectedOptions[$groupId] ?? [];
                    $isRequired = !empty($group['is_required']);
                    ?>
                    <fieldset class="option-group py-3">
                        <legend class="fs-6 fw-bold">
                            <?php echo escapeOutput((string) $group['group_name']); ?>
                            <span class="text-secondary fw-normal small">
                                (<?php echo $isRequired ? 'Required' : 'Optional'; ?>)
                            </span>
                        </legend>
                        <?php foreach ($group['values'] as $value): ?>
                            <?php
                            $valueId = (int) $value['product_option_value_id'];
                            $inputType = $group['selection_type'] === 'multiple' ? 'checkbox' : 'radio';
                            $inputName = 'options[' . $groupId . ']'
                                . ($inputType === 'checkbox' ? '[]' : '');
                            $checked = in_array($valueId, $selectedIds, true);
                            ?>
                            <label class="form-check py-1">
                                <input
                                    class="form-check-input"
                                    type="<?php echo $inputType; ?>"
                                    name="<?php echo escapeOutput($inputName); ?>"
                                    value="<?php echo $valueId; ?>"
                                    <?php echo $checked ? 'checked' : ''; ?>
                                    <?php echo $inputType === 'radio' && $isRequired ? 'required' : ''; ?>
                                >
                                <span class="form-check-label">
                                    <?php echo escapeOutput((string) $value['option_value']); ?>
                                    <?php if ((float) $value['price_adjustment'] > 0): ?>
                                        <span class="text-secondary">(+ RM <?php echo number_format((float) $value['price_adjustment'], 2); ?>)</span>
                                    <?php endif; ?>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>

                <div class="d-flex justify-content-between align-items-center border-top pt-4 mt-2">
                    <a href="index.php" class="btn btn-fish-secondary">Cancel</a>
                    <button type="submit" class="btn btn-fish-primary px-4">Add to Order</button>
                </div>
            </form>
        </section>
        </div>
        </main>
    </div>
</body>
</html>
