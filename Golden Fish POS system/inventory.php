<?php

declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
$user = require_role($pdo, 'admin');
$isManager = true;
$wastageTypes = ['Expired', 'Spoiled', 'Damaged', 'Spillage'];

function inventory_redirect(string $message, string $type = 'success'): void
{
    $_SESSION['inventory_flash'] = ['message' => $message, 'type' => $type];
    header('Location: ' . project_url('Golden Fish POS system/inventory.php'));
    exit;
}

function inventory_post_text(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new RuntimeException('Please submit valid inventory details.');
    }
    return trim($value);
}

function inventory_decimal(string $value, string $label, bool $allowZero = true): float
{
    if (!preg_match('/^\d+(?:\.\d{1,4})?$/D', $value)) {
        throw new RuntimeException('Enter a valid ' . $label . ' using up to four decimal places.');
    }
    $number = (float) $value;
    if (($allowZero && $number < 0) || (!$allowZero && $number <= 0) || $number > 99999999) {
        throw new RuntimeException('Enter a valid ' . $label . '.');
    }
    return $number;
}

function inventory_money(string $value): float
{
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $value) || (float) $value > 99999999) {
        throw new RuntimeException('Enter a valid unit cost with up to two decimal places.');
    }
    return (float) $value;
}

function inventory_date(string $value): ?string
{
    if ($value === '') {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    if ($date === false || $date->format('Y-m-d') !== $value) {
        throw new RuntimeException('Enter a valid expiry date.');
    }
    return $value;
}

function inventory_record_restock(
    PDO $pdo,
    int $inventoryItemId,
    int $userId,
    string $quantity,
    string $unitCost,
    string $batchCode,
    ?string $expiryDate,
    string $reason
): void {
    $batchStatement = $pdo->prepare(
        'INSERT INTO inventory_batches
            (inventory_item_id, batch_code, expiry_date, quantity, unit_cost)
         VALUES (?, ?, ?, ?, ?)'
    );
    $batchStatement->execute([
        $inventoryItemId,
        $batchCode !== '' ? $batchCode : null,
        $expiryDate,
        $quantity,
        $unitCost,
    ]);
    $batchId = (int) $pdo->lastInsertId();

    $movementStatement = $pdo->prepare(
        "INSERT INTO inventory_movements
            (inventory_item_id, inventory_batch_id, user_id, movement_type,
             quantity_change, unit_cost, reason)
         VALUES (?, ?, ?, 'Restock', ?, ?, ?)"
    );
    $movementStatement->execute([
        $inventoryItemId,
        $batchId,
        $userId,
        $quantity,
        $unitCost,
        $reason,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid()) {
        inventory_redirect('Your form session expired. Refresh the page and try again.', 'danger');
    }

    $action = inventory_post_text('action');
    $managerActions = ['add_item', 'update_item', 'restock', 'save_recipe', 'delete_recipe'];
    if (in_array($action, $managerActions, true) && !$isManager) {
        http_response_code(403);
        exit('Administrator access is required for this inventory action.');
    }

    try {
        $pdo->beginTransaction();

        if ($action === 'add_item') {
            $name = inventory_post_text('item_name');
            $category = inventory_post_text('category');
            $unit = inventory_post_text('unit');
            if ($name === '' || strlen($name) > 100 || $category === '' || strlen($category) > 60
                || $unit === '' || strlen($unit) > 20
            ) {
                throw new RuntimeException('Enter an item name, category and unit within the allowed lengths.');
            }
            $reorderLevel = inventory_decimal(inventory_post_text('reorder_level'), 'reorder level');
            $initialQuantityValue = inventory_post_text('initial_quantity');
            $initialQuantity = $initialQuantityValue === ''
                ? 0.0
                : inventory_decimal($initialQuantityValue, 'initial quantity');
            $unitCost = inventory_money(inventory_post_text('unit_cost'));
            $batchCode = inventory_post_text('batch_code');
            if (strlen($batchCode) > 80) {
                throw new RuntimeException('Batch code must be 80 characters or fewer.');
            }
            $expiryDate = inventory_date(inventory_post_text('expiry_date'));

            $itemStatement = $pdo->prepare(
                'INSERT INTO inventory_items
                    (item_name, category, unit, reorder_level, created_by)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $itemStatement->execute([
                $name,
                $category,
                $unit,
                number_format($reorderLevel, 4, '.', ''),
                (int) $user['id'],
            ]);
            $inventoryItemId = (int) $pdo->lastInsertId();
            if ($initialQuantity > 0) {
                inventory_record_restock(
                    $pdo,
                    $inventoryItemId,
                    (int) $user['id'],
                    number_format($initialQuantity, 4, '.', ''),
                    number_format($unitCost, 2, '.', ''),
                    $batchCode,
                    $expiryDate,
                    'Initial stock received'
                );
            }
            $pdo->commit();
            inventory_redirect('Inventory item added successfully.');
        }

        if ($action === 'update_item') {
            $itemId = filter_var(inventory_post_text('inventory_item_id'), FILTER_VALIDATE_INT);
            if (!$itemId || $itemId < 1) {
                throw new RuntimeException('Select a valid inventory item.');
            }
            $name = inventory_post_text('item_name');
            $category = inventory_post_text('category');
            $unit = inventory_post_text('unit');
            $activeValue = inventory_post_text('is_active');
            if ($name === '' || strlen($name) > 100 || $category === '' || strlen($category) > 60
                || $unit === '' || strlen($unit) > 20 || !in_array($activeValue, ['0', '1'], true)
            ) {
                throw new RuntimeException('Enter valid inventory item details.');
            }
            $reorderLevel = inventory_decimal(inventory_post_text('reorder_level'), 'reorder level');
            $updateStatement = $pdo->prepare(
                'UPDATE inventory_items
                 SET item_name = ?, category = ?, unit = ?, reorder_level = ?, is_active = ?
                 WHERE inventory_item_id = ?'
            );
            $updateStatement->execute([
                $name,
                $category,
                $unit,
                number_format($reorderLevel, 4, '.', ''),
                (int) $activeValue,
                (int) $itemId,
            ]);
            if ($updateStatement->rowCount() === 0) {
                $existsStatement = $pdo->prepare(
                    'SELECT inventory_item_id FROM inventory_items WHERE inventory_item_id = ?'
                );
                $existsStatement->execute([(int) $itemId]);
                if (!$existsStatement->fetchColumn()) {
                    throw new RuntimeException('Inventory item not found.');
                }
            }
            $pdo->commit();
            inventory_redirect('Inventory item updated successfully.');
        }

        if ($action === 'restock') {
            $itemId = filter_var(inventory_post_text('inventory_item_id'), FILTER_VALIDATE_INT);
            if (!$itemId || $itemId < 1) {
                throw new RuntimeException('Select a valid inventory item.');
            }
            $itemLock = $pdo->prepare(
                'SELECT inventory_item_id FROM inventory_items
                 WHERE inventory_item_id = ? AND is_active = 1 FOR UPDATE'
            );
            $itemLock->execute([(int) $itemId]);
            if (!$itemLock->fetchColumn()) {
                throw new RuntimeException('This inventory item is inactive or no longer exists.');
            }
            $quantity = inventory_decimal(inventory_post_text('quantity'), 'restock quantity', false);
            $unitCost = inventory_money(inventory_post_text('unit_cost'));
            $batchCode = inventory_post_text('batch_code');
            if (strlen($batchCode) > 80) {
                throw new RuntimeException('Batch code must be 80 characters or fewer.');
            }
            $expiryDate = inventory_date(inventory_post_text('expiry_date'));
            inventory_record_restock(
                $pdo,
                (int) $itemId,
                (int) $user['id'],
                number_format($quantity, 4, '.', ''),
                number_format($unitCost, 2, '.', ''),
                $batchCode,
                $expiryDate,
                'Stock restock received'
            );
            $pdo->commit();
            inventory_redirect('Stock restocked successfully.');
        }

        if ($action === 'wastage') {
            $itemId = filter_var(inventory_post_text('inventory_item_id'), FILTER_VALIDATE_INT);
            if (!$itemId || $itemId < 1) {
                throw new RuntimeException('Select a valid inventory item.');
            }
            $quantity = inventory_decimal(inventory_post_text('quantity'), 'wastage quantity', false);
            $wastageType = inventory_post_text('wastage_type');
            if (!in_array($wastageType, $wastageTypes, true)) {
                throw new RuntimeException('Select a valid wastage type.');
            }
            $reason = inventory_post_text('reason');
            if ($reason === '' || strlen($reason) > 450) {
                throw new RuntimeException('Enter a reason of 450 characters or fewer.');
            }
            $orderIdValue = inventory_post_text('order_id');
            $orderId = null;
            if ($orderIdValue !== '') {
                $orderId = filter_var($orderIdValue, FILTER_VALIDATE_INT);
                if (!$orderId || $orderId < 1) {
                    throw new RuntimeException('Enter a valid numeric order ID or leave it blank.');
                }
                $orderStatement = $pdo->prepare('SELECT order_id FROM orders WHERE order_id = ?');
                $orderStatement->execute([(int) $orderId]);
                if (!$orderStatement->fetchColumn()) {
                    throw new RuntimeException('The linked order could not be found.');
                }
            }

            $itemStatement = $pdo->prepare(
                'SELECT inventory_item_id, is_active FROM inventory_items
                 WHERE inventory_item_id = ? FOR UPDATE'
            );
            $itemStatement->execute([(int) $itemId]);
            $inventoryItem = $itemStatement->fetch();
            if (!$inventoryItem || !(bool) $inventoryItem['is_active']) {
                throw new RuntimeException('This inventory item is inactive or no longer exists.');
            }
            $batchStatement = $pdo->prepare(
                'SELECT inventory_batch_id, quantity, unit_cost
                 FROM inventory_batches
                 WHERE inventory_item_id = ? AND quantity > 0
                 ORDER BY (expiry_date IS NULL), expiry_date, received_at, inventory_batch_id
                 FOR UPDATE'
            );
            $batchStatement->execute([(int) $itemId]);
            $batches = $batchStatement->fetchAll();
            $availableQuantity = array_sum(array_map(
                static function (array $batch): float {
                    return (float) $batch['quantity'];
                },
                $batches
            ));
            if ($availableQuantity + 0.0000001 < $quantity) {
                throw new RuntimeException(
                    'Not enough stock. Current on-hand quantity: ' . number_format($availableQuantity, 4)
                );
            }

            $remainingQuantity = round($quantity, 4);
            $updateBatch = $pdo->prepare(
                'UPDATE inventory_batches
                 SET quantity = quantity - ?
                 WHERE inventory_batch_id = ? AND quantity >= ?'
            );
            $movement = $pdo->prepare(
                "INSERT INTO inventory_movements
                    (inventory_item_id, inventory_batch_id, order_id, user_id, movement_type,
                     wastage_type, quantity_change, unit_cost, reason)
                 VALUES (?, ?, ?, ?, 'Wastage', ?, ?, ?, ?)"
            );
            foreach ($batches as $batch) {
                if ($remainingQuantity <= 0.0000001) {
                    break;
                }
                $deducted = round(min($remainingQuantity, (float) $batch['quantity']), 4);
                $deductedValue = number_format($deducted, 4, '.', '');
                $batchId = (int) $batch['inventory_batch_id'];
                $updateBatch->execute([$deductedValue, $batchId, $deductedValue]);
                if ($updateBatch->rowCount() !== 1) {
                    throw new RuntimeException('Inventory changed while recording wastage. Please try again.');
                }
                $movement->execute([
                    (int) $itemId,
                    $batchId,
                    $orderId,
                    (int) $user['id'],
                    $wastageType,
                    '-' . $deductedValue,
                    number_format((float) $batch['unit_cost'], 2, '.', ''),
                    $reason,
                ]);
                $remainingQuantity = round($remainingQuantity - $deducted, 4);
            }
            $pdo->commit();
            inventory_redirect('Wastage recorded and stock updated successfully.');
        }

        if ($action === 'save_recipe') {
            $productId = filter_var(inventory_post_text('product_id'), FILTER_VALIDATE_INT);
            $itemId = filter_var(inventory_post_text('inventory_item_id'), FILTER_VALIDATE_INT);
            if (!$productId || $productId < 1 || !$itemId || $itemId < 1) {
                throw new RuntimeException('Select a valid product and inventory item.');
            }
            $quantityPerProduct = inventory_decimal(
                inventory_post_text('quantity_per_product'),
                'quantity per product',
                false
            );
            $recipeStatement = $pdo->prepare(
                'INSERT INTO product_inventory_recipes
                    (product_id, inventory_item_id, quantity_per_product)
                 SELECT p.product_id, i.inventory_item_id, ?
                 FROM products p
                 JOIN inventory_items i ON i.inventory_item_id = ? AND i.is_active = 1
                 WHERE p.product_id = ?
                 ON DUPLICATE KEY UPDATE quantity_per_product = VALUES(quantity_per_product)'
            );
            $recipeStatement->execute([
                number_format($quantityPerProduct, 4, '.', ''),
                (int) $itemId,
                (int) $productId,
            ]);
            if ($recipeStatement->rowCount() === 0) {
                $existsStatement = $pdo->prepare(
                    'SELECT product_id FROM products WHERE product_id = ?'
                );
                $existsStatement->execute([(int) $productId]);
                if (!$existsStatement->fetchColumn()) {
                    throw new RuntimeException('Product not found.');
                }
                $itemExists = $pdo->prepare(
                    'SELECT inventory_item_id FROM inventory_items
                     WHERE inventory_item_id = ? AND is_active = 1'
                );
                $itemExists->execute([(int) $itemId]);
                if (!$itemExists->fetchColumn()) {
                    throw new RuntimeException('Select an active inventory item.');
                }
            }
            $pdo->commit();
            inventory_redirect('Product inventory recipe saved successfully.');
        }

        if ($action === 'delete_recipe') {
            $productId = filter_var(inventory_post_text('product_id'), FILTER_VALIDATE_INT);
            $itemId = filter_var(inventory_post_text('inventory_item_id'), FILTER_VALIDATE_INT);
            if (!$productId || $productId < 1 || !$itemId || $itemId < 1) {
                throw new RuntimeException('Select a valid product recipe.');
            }
            $deleteStatement = $pdo->prepare(
                'DELETE FROM product_inventory_recipes
                 WHERE product_id = ? AND inventory_item_id = ?'
            );
            $deleteStatement->execute([(int) $productId, (int) $itemId]);
            if ($deleteStatement->rowCount() !== 1) {
                throw new RuntimeException('Product inventory recipe not found.');
            }
            $pdo->commit();
            inventory_redirect('Product inventory recipe removed.');
        }

        throw new RuntimeException('Invalid inventory action.');
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Inventory operation failed: ' . $error->getMessage());
        inventory_redirect(
            is_integrity_constraint_violation($error)
                ? 'An item with that name and unit already exists, or a referenced record is invalid.'
                : 'Unable to save the inventory change. Please try again.',
            'danger'
        );
    } catch (RuntimeException $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        inventory_redirect($error->getMessage(), 'danger');
    }
}

$itemsStatement = $pdo->query(
    'SELECT i.inventory_item_id, i.item_name, i.category, i.unit, i.reorder_level,
            i.is_active,
            COALESCE(SUM(b.quantity), 0) AS on_hand,
            COALESCE(SUM(CASE
                WHEN b.expiry_date IS NULL OR b.expiry_date >= CURRENT_DATE()
                THEN b.quantity ELSE 0 END), 0) AS usable_stock,
            COALESCE(SUM(CASE
                WHEN b.expiry_date < CURRENT_DATE() THEN b.quantity ELSE 0 END), 0) AS expired_stock,
            MIN(CASE WHEN b.quantity > 0 THEN b.expiry_date ELSE NULL END) AS next_expiry,
            COALESCE(SUM(b.quantity * b.unit_cost), 0) AS stock_value,
            COUNT(DISTINCT b.inventory_batch_id) AS batch_count
     FROM inventory_items i
     LEFT JOIN inventory_batches b ON b.inventory_item_id = i.inventory_item_id
     GROUP BY i.inventory_item_id, i.item_name, i.category, i.unit, i.reorder_level, i.is_active
     ORDER BY i.is_active DESC, i.category, i.item_name'
);
$items = $itemsStatement->fetchAll();
$products = $pdo->query(
    'SELECT product_id, product_name, category, status FROM products ORDER BY product_name'
)->fetchAll();
$activeItems = array_values(array_filter(
    $items,
    static function (array $item): bool {
        return (bool) $item['is_active'];
    }
));
$missingRecipeStatement = $pdo->query(
    "SELECT p.product_id, p.product_name
     FROM products p
     WHERE p.status = 'Available'
       AND NOT EXISTS (
           SELECT 1
           FROM product_inventory_recipes r
           JOIN inventory_items i ON i.inventory_item_id = r.inventory_item_id
           WHERE r.product_id = p.product_id AND i.is_active = 1
       )
     ORDER BY p.product_name"
);
$missingRecipes = $missingRecipeStatement->fetchAll();
$recipesStatement = $pdo->query(
    'SELECT r.product_id, r.inventory_item_id, r.quantity_per_product,
            p.product_name, i.item_name, i.unit, i.is_active
     FROM product_inventory_recipes r
     JOIN products p ON p.product_id = r.product_id
     JOIN inventory_items i ON i.inventory_item_id = r.inventory_item_id
     ORDER BY p.product_name, i.item_name'
);
$recipes = $recipesStatement->fetchAll();
$movementsStatement = $pdo->query(
    'SELECT m.inventory_movement_id, m.created_at, m.movement_type, m.wastage_type,
            m.quantity_change, m.unit_cost, m.reason, m.order_id,
            i.item_name, i.unit, b.batch_code, u.full_name AS staff_name
     FROM inventory_movements m
     JOIN inventory_items i ON i.inventory_item_id = m.inventory_item_id
     JOIN inventory_batches b ON b.inventory_batch_id = m.inventory_batch_id
     LEFT JOIN users u ON u.id = m.user_id
     ORDER BY m.inventory_movement_id DESC
     LIMIT 100'
);
$movements = $movementsStatement->fetchAll();
$flash = $_SESSION['inventory_flash'] ?? null;
unset($_SESSION['inventory_flash']);
$totalItems = count($activeItems);
$lowStockCount = count(array_filter(
    $activeItems,
    static function (array $item): bool {
        return (float) $item['usable_stock'] <= (float) $item['reorder_level'];
    }
));
$pageTitle = 'Inventory Management';
$activeModule = 'inventory';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css')); ?>">
    <style>
        .inv-app { display:flex; min-height:100vh; height:100vh; }
        .inv-main { flex:1; min-width:0; overflow:auto; padding:28px 34px 44px; }
        .inv-head { display:flex; justify-content:space-between; align-items:center; gap:16px; margin-bottom:22px; }
        .inv-head h1 { margin:0; font-size:32px; }
        .inv-user { color:var(--ink-muted); text-align:right; }
        .inv-stats { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:14px; margin-bottom:20px; }
        .inv-stat { background:var(--surface-card); border:1px solid var(--border-warm); border-radius:16px; padding:16px; }
        .inv-stat b { display:block; font-size:24px; color:var(--brand-red-dark); }
        .inv-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(310px,1fr)); gap:18px; align-items:start; }
        .inv-main .box { margin-bottom:20px; }
        .inv-main input, .inv-main select, .inv-main textarea { font:inherit; }
        .inv-main .button-row { display:flex; flex-wrap:wrap; gap:8px; margin-top:12px; }
        .inv-main .button-row .btn { min-height:42px; }
        .inv-main details { margin-top:10px; }
        .inv-main summary { cursor:pointer; color:var(--brand-red-dark); font-weight:700; padding:6px 0; }
        .inv-main .subform { border-top:1px solid var(--border-warm); margin-top:10px; padding-top:10px; }
        .inv-main .status-chip { display:inline-block; padding:4px 10px; border-radius:99px; font-size:13px; font-weight:700; }
        .inv-main .status-ok { color:var(--status-ok-text); background:var(--status-ok-bg); }
        .inv-main .status-warn { color:var(--status-warn-text); background:var(--status-warn-bg); }
        .inv-main .status-bad { color:var(--status-danger-text); background:var(--status-danger-bg); }
        .inv-main .table-wrap { overflow:auto; }
        .inv-main td, .inv-main th { vertical-align:top; }
        .inv-main .small-note { color:var(--ink-muted); font-size:13px; }
        .inv-main .alert-note { border-left:4px solid var(--brand-orange); background:#fff4dc; padding:12px 14px; border-radius:8px; margin-bottom:16px; }
        @media(max-width:900px) { .inv-main { padding:18px 16px 40px; } .inv-head { align-items:flex-start; flex-direction:column; } .inv-user { text-align:left; } }
    </style>
</head>
<body>
<div class="inv-app">
    <?php require __DIR__ . '/includes/app_sidebar.php'; ?>
    <main class="inv-main">
        <header class="inv-head">
            <div>
                <h1><?php echo escape($pageTitle); ?></h1>
                <p class="note mb-0">Manage stock batches, recipes, restocks and wastage for this branch.</p>
            </div>
            <div class="inv-user"><?php echo escape(ucfirst($user['role'])); ?> · <?php echo escape($user['full_name']); ?></div>
        </header>

        <?php if (is_array($flash)): ?>
            <div class="alert-note" role="status"><?php echo escape((string) $flash['message']); ?></div>
        <?php endif; ?>

        <?php if ($missingRecipes !== []): ?>
            <div class="alert-note">
                <strong>Recipe setup needed:</strong>
                <?php echo count($missingRecipes); ?> available product(s) have no active inventory recipe.
                Their sales will not deduct stock until a recipe is configured.
                <div class="small-note"><?php echo escape(implode(', ', array_column($missingRecipes, 'product_name'))); ?></div>
            </div>
        <?php endif; ?>

        <div class="inv-stats">
            <div class="inv-stat"><span class="note">Active inventory items</span><b><?php echo number_format($totalItems); ?></b></div>
            <div class="inv-stat"><span class="note">Low or out of usable stock</span><b><?php echo number_format($lowStockCount); ?></b></div>
            <div class="inv-stat"><span class="note">Available products missing recipes</span><b><?php echo number_format(count($missingRecipes)); ?></b></div>
        </div>

        <div class="inv-grid">
            <?php if ($isManager): ?>
                <section class="box">
                    <h2>Add Inventory Item</h2>
                    <p class="small-note">Items start at zero unless you enter an initial batch.</p>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="add_item">
                        <label class="f" for="item_name">Item name</label>
                        <input class="in" id="item_name" name="item_name" maxlength="100" required>
                        <div class="r2">
                            <div>
                                <label class="f" for="category">Category</label>
                                <input class="in" id="category" name="category" maxlength="60" required>
                            </div>
                            <div>
                                <label class="f" for="unit">Unit</label>
                                <input class="in" id="unit" name="unit" maxlength="20" placeholder="kg, L, units" required>
                            </div>
                        </div>
                        <div class="r2">
                            <div>
                                <label class="f" for="reorder_level">Low-stock threshold</label>
                                <input class="in" id="reorder_level" name="reorder_level" type="number" min="0" step="0.0001" value="0" required>
                            </div>
                            <div>
                                <label class="f" for="initial_quantity">Initial quantity (optional)</label>
                                <input class="in" id="initial_quantity" name="initial_quantity" type="number" min="0" step="0.0001" value="0">
                            </div>
                        </div>
                        <div class="r2">
                            <div>
                                <label class="f" for="unit_cost">Unit cost (RM)</label>
                                <input class="in" id="unit_cost" name="unit_cost" type="number" min="0" step="0.01" value="0" required>
                            </div>
                            <div>
                                <label class="f" for="batch_code">Batch code</label>
                                <input class="in" id="batch_code" name="batch_code" maxlength="80">
                            </div>
                        </div>
                        <label class="f" for="expiry_date">Expiry date (optional)</label>
                        <input class="in" id="expiry_date" name="expiry_date" type="date">
                        <div class="button-row"><button class="btn" type="submit">Add Inventory Item</button></div>
                    </form>
                </section>
            <?php endif; ?>

            <section class="box">
                <h2>Log Wastage</h2>
                <p class="small-note">Stock is reduced from the earliest-expiring available batches first.</p>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                    <input type="hidden" name="action" value="wastage">
                    <label class="f" for="wastage_item">Inventory item</label>
                    <select class="in" id="wastage_item" name="inventory_item_id" required>
                        <option value="">Select an item</option>
                        <?php foreach ($activeItems as $item): ?>
                            <option value="<?php echo (int) $item['inventory_item_id']; ?>">
                                <?php echo escape((string) $item['item_name']); ?> (<?php echo escape((string) $item['unit']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="r2">
                        <div>
                            <label class="f" for="wastage_quantity">Quantity</label>
                            <input class="in" id="wastage_quantity" name="quantity" type="number" min="0.0001" step="0.0001" required>
                        </div>
                        <div>
                            <label class="f" for="wastage_type">Type</label>
                            <select class="in" id="wastage_type" name="wastage_type" required>
                                <?php foreach ($wastageTypes as $type): ?>
                                    <option value="<?php echo escape($type); ?>"><?php echo escape($type); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <label class="f" for="wastage_reason">Reason</label>
                    <textarea class="in" id="wastage_reason" name="reason" maxlength="450" rows="2" required></textarea>
                    <label class="f" for="wastage_order_id">Related order ID (optional)</label>
                    <input class="in" id="wastage_order_id" name="order_id" inputmode="numeric">
                    <div class="button-row"><button class="btn dk" type="submit">Record Wastage</button></div>
                </form>
            </section>
        </div>

        <?php if ($isManager): ?>
            <section class="box">
                <h2>Product Recipes</h2>
                <p class="small-note">Set the quantity of each inventory item used by one product. Recipes drive stock deduction when an order is paid.</p>
                <?php if ($products === [] || $activeItems === []): ?>
                    <p class="note">Add products and active inventory items before configuring recipes.</p>
                <?php else: ?>
                    <form method="post" class="inv-grid">
                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                        <input type="hidden" name="action" value="save_recipe">
                        <div>
                            <label class="f" for="recipe_product">Product</label>
                            <select class="in" id="recipe_product" name="product_id" required>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?php echo (int) $product['product_id']; ?>">
                                        <?php echo escape((string) $product['product_name']); ?> · <?php echo escape((string) $product['category']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="f" for="recipe_item">Inventory item</label>
                            <select class="in" id="recipe_item" name="inventory_item_id" required>
                                <?php foreach ($activeItems as $item): ?>
                                    <option value="<?php echo (int) $item['inventory_item_id']; ?>">
                                        <?php echo escape((string) $item['item_name']); ?> (<?php echo escape((string) $item['unit']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label class="f" for="quantity_per_product">Quantity used per product</label>
                            <input class="in" id="quantity_per_product" name="quantity_per_product" type="number" min="0.0001" step="0.0001" required>
                        </div>
                        <div class="button-row"><button class="btn" type="submit">Save Recipe Line</button></div>
                    </form>
                <?php endif; ?>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Product</th><th>Inventory Item</th><th>Usage per product</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($recipes as $recipe): ?>
                            <tr>
                                <td><?php echo escape((string) $recipe['product_name']); ?></td>
                                <td><?php echo escape((string) $recipe['item_name']); ?></td>
                                <td><?php echo number_format((float) $recipe['quantity_per_product'], 4); ?> <?php echo escape((string) $recipe['unit']); ?></td>
                                <td><?php echo (bool) $recipe['is_active'] ? 'Active' : 'Inactive item'; ?></td>
                                <td>
                                    <form method="post">
                                        <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                        <input type="hidden" name="action" value="delete_recipe">
                                        <input type="hidden" name="product_id" value="<?php echo (int) $recipe['product_id']; ?>">
                                        <input type="hidden" name="inventory_item_id" value="<?php echo (int) $recipe['inventory_item_id']; ?>">
                                        <button class="btn alt" type="submit" style="min-height:38px;padding:0 12px">Remove</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if ($recipes === []): ?>
                            <tr><td colspan="5" class="note">No product recipes configured.</td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        <?php endif; ?>

        <section class="box">
            <h2>Inventory Items</h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Item</th><th>Category</th><th>On Hand</th><th>Usable</th><th>Reorder At</th><th>Next Expiry</th><th>Status</th><?php if ($isManager): ?><th>Actions</th><?php endif; ?></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php
                        $onHand = (float) $item['on_hand'];
                        $usable = (float) $item['usable_stock'];
                        $reorder = (float) $item['reorder_level'];
                        $isActive = (bool) $item['is_active'];
                        $isLow = $usable <= $reorder;
                        $statusClass = !$isActive || $usable <= 0 ? 'status-bad' : ($isLow ? 'status-warn' : 'status-ok');
                        $statusText = !$isActive ? 'Inactive' : ($usable <= 0 ? 'Out of Stock' : ($isLow ? 'Low Stock' : 'In Stock'));
                        ?>
                        <tr>
                            <td><strong><?php echo escape((string) $item['item_name']); ?></strong><div class="small-note"><?php echo (int) $item['batch_count']; ?> batch(es) · RM <?php echo number_format((float) $item['stock_value'], 2); ?> stock value</div></td>
                            <td><?php echo escape((string) $item['category']); ?></td>
                            <td><?php echo number_format($onHand, 4); ?> <?php echo escape((string) $item['unit']); ?><?php if ((float) $item['expired_stock'] > 0): ?><div class="small-note"><?php echo number_format((float) $item['expired_stock'], 4); ?> expired</div><?php endif; ?></td>
                            <td><?php echo number_format($usable, 4); ?> <?php echo escape((string) $item['unit']); ?></td>
                            <td><?php echo number_format($reorder, 4); ?> <?php echo escape((string) $item['unit']); ?></td>
                            <td><?php echo $item['next_expiry'] !== null ? escape((string) $item['next_expiry']) : 'N/A'; ?></td>
                            <td><span class="status-chip <?php echo $statusClass; ?>"><?php echo $statusText; ?></span></td>
                            <?php if ($isManager): ?>
                                <td>
                                    <?php if ($isActive): ?>
                                        <details>
                                            <summary>Restock</summary>
                                            <form method="post" class="subform">
                                                <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                                <input type="hidden" name="action" value="restock">
                                                <input type="hidden" name="inventory_item_id" value="<?php echo (int) $item['inventory_item_id']; ?>">
                                                <label class="f">Quantity (<?php echo escape((string) $item['unit']); ?>)</label>
                                                <input class="in" name="quantity" type="number" min="0.0001" step="0.0001" required>
                                                <label class="f">Unit cost (RM)</label>
                                                <input class="in" name="unit_cost" type="number" min="0" step="0.01" required>
                                                <label class="f">Batch code</label>
                                                <input class="in" name="batch_code" maxlength="80">
                                                <label class="f">Expiry date</label>
                                                <input class="in" name="expiry_date" type="date">
                                                <div class="button-row"><button class="btn" type="submit">Receive Stock</button></div>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                    <details>
                                        <summary>Edit</summary>
                                        <form method="post" class="subform">
                                            <input type="hidden" name="csrf_token" value="<?php echo escape(csrf_token()); ?>">
                                            <input type="hidden" name="action" value="update_item">
                                            <input type="hidden" name="inventory_item_id" value="<?php echo (int) $item['inventory_item_id']; ?>">
                                            <label class="f">Item name</label>
                                            <input class="in" name="item_name" maxlength="100" value="<?php echo escape((string) $item['item_name']); ?>" required>
                                            <label class="f">Category</label>
                                            <input class="in" name="category" maxlength="60" value="<?php echo escape((string) $item['category']); ?>" required>
                                            <label class="f">Unit</label>
                                            <input class="in" name="unit" maxlength="20" value="<?php echo escape((string) $item['unit']); ?>" required>
                                            <label class="f">Low-stock threshold</label>
                                            <input class="in" name="reorder_level" type="number" min="0" step="0.0001" value="<?php echo number_format($reorder, 4, '.', ''); ?>" required>
                                            <label class="f">Status</label>
                                            <select class="in" name="is_active">
                                                <option value="1"<?php echo $isActive ? ' selected' : ''; ?>>Active</option>
                                                <option value="0"<?php echo !$isActive ? ' selected' : ''; ?>>Inactive</option>
                                            </select>
                                            <div class="button-row"><button class="btn" type="submit">Save Changes</button></div>
                                        </form>
                                    </details>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($items === []): ?>
                        <tr><td colspan="<?php echo $isManager ? 8 : 7; ?>" class="note">No inventory records yet. Add real stock items to begin tracking inventory.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="box">
            <h2>Stock Movement History</h2>
            <p class="small-note">The latest 100 restock, sale, void-reversal and wastage movements.</p>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Date</th><th>Item / Batch</th><th>Movement</th><th>Quantity</th><th>Cost</th><th>Reference / Reason</th><th>Staff</th></tr></thead>
                    <tbody>
                    <?php foreach ($movements as $movement): ?>
                        <?php $movementCost = abs((float) $movement['quantity_change']) * (float) $movement['unit_cost']; ?>
                        <tr>
                            <td><?php echo escape((string) $movement['created_at']); ?></td>
                            <td><?php echo escape((string) $movement['item_name']); ?><div class="small-note"><?php echo $movement['batch_code'] !== null ? escape((string) $movement['batch_code']) : 'No batch code'; ?></div></td>
                            <td><?php echo escape((string) $movement['wastage_type'] ?: $movement['movement_type']); ?></td>
                            <td><?php echo number_format((float) $movement['quantity_change'], 4); ?> <?php echo escape((string) $movement['unit']); ?></td>
                            <td>RM <?php echo number_format($movementCost, 2); ?></td>
                            <td><?php if ($movement['order_id'] !== null): ?>Order #<?php echo (int) $movement['order_id']; ?> · <?php endif; ?><?php echo escape((string) $movement['reason']); ?></td>
                            <td><?php echo $movement['staff_name'] !== null ? escape((string) $movement['staff_name']) : 'Unknown'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($movements === []): ?>
                        <tr><td colspan="7" class="note">No stock movements have been recorded.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
