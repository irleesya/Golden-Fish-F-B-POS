<?php

declare(strict_types=1);

function consume_inventory_for_order(PDO $pdo, int $orderId, int $userId): array
{
    $itemStatement = $pdo->prepare(
        "SELECT oi.product_id, p.product_name, SUM(oi.quantity) AS quantity
         FROM order_items oi
         JOIN products p ON p.product_id = oi.product_id
         WHERE oi.order_id = ? AND oi.item_status = 'Active'
         GROUP BY oi.product_id, p.product_name
         ORDER BY oi.product_id"
    );
    $itemStatement->execute([$orderId]);
    $orderProducts = $itemStatement->fetchAll();

    $recipeStatement = $pdo->prepare(
        'SELECT r.inventory_item_id, r.quantity_per_product, i.item_name, i.unit
         FROM product_inventory_recipes r
         JOIN inventory_items i ON i.inventory_item_id = r.inventory_item_id
         WHERE r.product_id = ? AND i.is_active = 1
         ORDER BY r.inventory_item_id
         FOR UPDATE'
    );
    $requirements = [];
    $missingRecipes = [];
    foreach ($orderProducts as $orderProduct) {
        $productId = (int) $orderProduct['product_id'];
        $recipeStatement->execute([$productId]);
        $recipes = $recipeStatement->fetchAll();
        if ($recipes === []) {
            $missingRecipes[] = (string) $orderProduct['product_name'];
            continue;
        }

        foreach ($recipes as $recipe) {
            $inventoryItemId = (int) $recipe['inventory_item_id'];
            $requirements[$inventoryItemId] ??= [
                'item_name' => (string) $recipe['item_name'],
                'unit' => (string) $recipe['unit'],
                'quantity' => 0.0,
            ];
            $requirements[$inventoryItemId]['quantity'] +=
                (float) $recipe['quantity_per_product'] * (int) $orderProduct['quantity'];
        }
    }
    ksort($requirements);

    $batchStatement = $pdo->prepare(
        'SELECT inventory_batch_id, quantity, unit_cost
         FROM inventory_batches
         WHERE inventory_item_id = ?
           AND quantity > 0
           AND (expiry_date IS NULL OR expiry_date >= CURRENT_DATE())
         ORDER BY (expiry_date IS NULL), expiry_date, received_at, inventory_batch_id
         FOR UPDATE'
    );
    $updateBatchStatement = $pdo->prepare(
        'UPDATE inventory_batches
         SET quantity = quantity - ?
         WHERE inventory_batch_id = ? AND quantity >= ?'
    );
    $movementStatement = $pdo->prepare(
        "INSERT INTO inventory_movements
            (inventory_item_id, inventory_batch_id, order_id, user_id, movement_type,
             quantity_change, unit_cost, reason)
         VALUES (?, ?, ?, ?, 'Sale', ?, ?, ?)"
    );

    foreach ($requirements as $inventoryItemId => $requirement) {
        $requiredQuantity = round($requirement['quantity'], 4);
        $batchStatement->execute([$inventoryItemId]);
        $batches = $batchStatement->fetchAll();
        $availableQuantity = array_sum(array_map(
            static function (array $batch): float {
                return (float) $batch['quantity'];
            },
            $batches
        ));
        if ($availableQuantity + 0.0000001 < $requiredQuantity) {
            throw new RuntimeException(
                'Not enough usable inventory for ' . $requirement['item_name']
                . '. Required: ' . number_format($requiredQuantity, 4)
                . ' ' . $requirement['unit'] . '.'
            );
        }

        $remainingQuantity = $requiredQuantity;
        foreach ($batches as $batch) {
            if ($remainingQuantity <= 0.0000001) {
                break;
            }
            $deductedQuantity = min($remainingQuantity, (float) $batch['quantity']);
            $deductedQuantity = round($deductedQuantity, 4);
            $batchId = (int) $batch['inventory_batch_id'];
            $quantityValue = number_format($deductedQuantity, 4, '.', '');
            $updateBatchStatement->execute([$quantityValue, $batchId, $quantityValue]);
            if ($updateBatchStatement->rowCount() !== 1) {
                throw new RuntimeException('Inventory changed during checkout. Please try again.');
            }
            $movementStatement->execute([
                $inventoryItemId,
                $batchId,
                $orderId,
                $userId,
                number_format(-$deductedQuantity, 4, '.', ''),
                number_format((float) $batch['unit_cost'], 2, '.', ''),
                'Sale for order #' . $orderId,
            ]);
            $remainingQuantity = round($remainingQuantity - $deductedQuantity, 4);
        }
    }

    return $missingRecipes;
}

function restore_inventory_for_voided_order(PDO $pdo, int $orderId, int $userId): void
{
    $saleStatement = $pdo->prepare(
        "SELECT inventory_item_id, inventory_batch_id, quantity_change, unit_cost
         FROM inventory_movements
         WHERE order_id = ? AND movement_type = 'Sale'
         ORDER BY inventory_movement_id
         FOR UPDATE"
    );
    $saleStatement->execute([$orderId]);
    $sales = $saleStatement->fetchAll();
    $reversalExistsStatement = $pdo->prepare(
        "SELECT inventory_movement_id
         FROM inventory_movements
         WHERE order_id = ? AND inventory_batch_id = ? AND movement_type = 'Sale Reversal'
         LIMIT 1
         FOR UPDATE"
    );
    $restoreBatchStatement = $pdo->prepare(
        'UPDATE inventory_batches SET quantity = quantity + ? WHERE inventory_batch_id = ?'
    );
    $reversalStatement = $pdo->prepare(
        "INSERT INTO inventory_movements
            (inventory_item_id, inventory_batch_id, order_id, user_id, movement_type,
             quantity_change, unit_cost, reason)
         VALUES (?, ?, ?, ?, 'Sale Reversal', ?, ?, ?)"
    );

    foreach ($sales as $sale) {
        $batchId = (int) $sale['inventory_batch_id'];
        $reversalExistsStatement->execute([$orderId, $batchId]);
        if ($reversalExistsStatement->fetchColumn()) {
            continue;
        }

        $restoredQuantity = abs((float) $sale['quantity_change']);
        $quantityValue = number_format($restoredQuantity, 4, '.', '');
        $restoreBatchStatement->execute([$quantityValue, $batchId]);
        if ($restoreBatchStatement->rowCount() !== 1) {
            throw new RuntimeException('Inventory could not be restored for the voided order.');
        }
        $reversalStatement->execute([
            (int) $sale['inventory_item_id'],
            $batchId,
            $orderId,
            $userId,
            $quantityValue,
            number_format((float) $sale['unit_cost'], 2, '.', ''),
            'Stock restored for voided order #' . $orderId,
        ]);
    }
}
