<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
$user = require_role($pdo, 'admin');
$isManager = true;
$wastageTypes = ['Expired', 'Spoiled', 'Damaged', 'Spillage'];

$inventoryRedirectPage = 'inventory.php';
$defaultCategories = [
    'Meat', 'Seafood', 'Vegetables', 'Fruits', 'Dairy & Eggs', 'Dry Goods',
    'Sauces & Condiments', 'Beverages', 'Packaging', 'Cleaning Supplies', 'Others',
];

function inventory_redirect(string $message, string $type = 'success'): void
{
    global $inventoryRedirectPage;
    $_SESSION['inventory_flash'] = ['message' => $message, 'type' => $type];
    header('Location: ' . project_url('Golden Fish POS system/' . $inventoryRedirectPage));
    exit;
}

/** Batch codes are unique identifiers: reject a code that any batch already uses. */
function inventory_require_unique_batch_code(PDO $pdo, string $batchCode): void
{
    if ($batchCode === '') {
        throw new RuntimeException('Enter a batch code. Format: ItemFirstLetter-InitialQty-DateAdded (e.g. T-50-20261212).');
    }
    if (strlen($batchCode) > 80) {
        throw new RuntimeException('Batch code must be 80 characters or fewer.');
    }
    $check = $pdo->prepare('SELECT 1 FROM inventory_batches WHERE batch_code = ? LIMIT 1 FOR UPDATE');
    $check->execute([$batchCode]);
    if ($check->fetchColumn()) {
        throw new RuntimeException('Batch code "' . $batchCode . '" already exists. Batch codes must be unique.');
    }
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

$categoryOptions = $defaultCategories;
foreach ($pdo->query('SELECT DISTINCT category FROM inventory_items ORDER BY category')->fetchAll(PDO::FETCH_COLUMN) as $existingCategory) {
    if (!in_array($existingCategory, $categoryOptions, true)) {
        $categoryOptions[] = (string) $existingCategory;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid()) {
        inventory_redirect('Your form session expired. Refresh the page and try again.', 'danger');
    }

    $action = inventory_post_text('action');
    $inventoryRedirectPage = [
        'add_item' => 'inventory_add.php',
        'wastage' => 'inventory_wastage.php',
        'save_recipe' => 'inventory_recipes.php',
        'delete_recipe' => 'inventory_recipes.php',
    ][$action] ?? 'inventory.php';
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
            if ($name === '' || strlen($name) > 100 || strlen($unit) > 20 || $unit === '') {
                throw new RuntimeException('Enter an item name and unit within the allowed lengths.');
            }
            if (!in_array($category, $categoryOptions, true)) {
                throw new RuntimeException('Select a category from the list.');
            }
            $reorderLevel = inventory_decimal(inventory_post_text('reorder_level'), 'reorder level');
            $initialQuantityValue = inventory_post_text('initial_quantity');
            $initialQuantity = $initialQuantityValue === ''
                ? 0.0
                : inventory_decimal($initialQuantityValue, 'initial quantity');
            $unitCost = inventory_money(inventory_post_text('unit_cost'));
            $batchCode = inventory_post_text('batch_code');
            if ($initialQuantity > 0) {
                inventory_require_unique_batch_code($pdo, $batchCode);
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
            inventory_redirect(
                'Added "' . $name . '" (' . $category . ', ' . $unit . ')'
                . ($initialQuantity > 0
                    ? ' with ' . number_format($initialQuantity, 4) . ' ' . $unit . ' in batch ' . $batchCode
                      . '. Recorded in Stock Movement History.'
                    : ' with no stock yet.')
            );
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
            if ($name === '' || strlen($name) > 100 || !in_array($category, $categoryOptions, true)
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
            inventory_require_unique_batch_code($pdo, $batchCode);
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
            inventory_redirect('Restocked ' . number_format($quantity, 4) . ' in batch ' . $batchCode . '. Recorded in Stock Movement History.');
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
                'SELECT inventory_item_id, item_name, unit, is_active FROM inventory_items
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
            inventory_redirect(
                'Wastage logged: ' . number_format($quantity, 4) . ' ' . $inventoryItem['unit'] . ' of '
                . $inventoryItem['item_name'] . ' (' . $wastageType . '). Remaining stock: '
                . number_format(max(0.0, $availableQuantity - $quantity), 4) . ' ' . $inventoryItem['unit']
                . '. Recorded in Stock Movement History.'
            );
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
$batchesByItem = [];
foreach ($pdo->query(
    'SELECT inventory_batch_id, inventory_item_id, batch_code, quantity, expiry_date
     FROM inventory_batches
     ORDER BY (expiry_date IS NULL), expiry_date, inventory_batch_id'
)->fetchAll() as $batchRow) {
    $batchesByItem[(int) $batchRow['inventory_item_id']][] = $batchRow;
}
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
     LIMIT 300'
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
$activeModule = 'inventory';
