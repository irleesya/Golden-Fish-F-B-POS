<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_staff_ordering();

function returnToOrdering(string $message, string $type = 'danger'): void
{
    $_SESSION['ordering_flash'] = [
        'type' => $type,
        'message' => $message
    ];

    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    returnToOrdering('Please submit the order from the Ordering page.');
}

$submittedToken = $_POST['csrf_token'] ?? '';
if (!is_string($submittedToken)
    || !isset($_SESSION['ordering_csrf_token'])
    || !hash_equals($_SESSION['ordering_csrf_token'], $submittedToken)
) {
    returnToOrdering('Your session expired. Please try again.');
}

$cart = $_SESSION['ordering_cart'] ?? [];
if (!is_array($cart) || empty($cart)) {
    returnToOrdering('Your cart is empty. Add products before checkout.');
}

$cartItems = [];
$productIds = [];
foreach ($cart as $cartKey => $cartEntry) {
    if (!is_string($cartKey) || !preg_match('/^[a-f0-9]{64}$/', $cartKey)
        || !is_array($cartEntry)
    ) {
        returnToOrdering('The cart contains an invalid item. Please review it.');
    }

    $productId = filter_var($cartEntry['product_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = filter_var($cartEntry['quantity'] ?? null, FILTER_VALIDATE_INT);
    $options = $cartEntry['options'] ?? [];
    if (!$productId || $productId < 1
        || $quantity === false || $quantity < 1 || $quantity > 4294967295
        || !is_array($options)
    ) {
        returnToOrdering('The cart contains an invalid product or quantity. Please review it.');
    }

    $cartItems[] = [
        'product_id' => (int) $productId,
        'quantity' => (int) $quantity,
        'options' => $options
    ];
    $productIds[] = (int) $productId;
}

$productIds = array_values(array_unique($productIds));
$placeholders = implode(',', array_fill(0, count($productIds), '?'));
$redeemPointsValue = $_POST['redeem_points'] ?? '0';
if (!is_string($redeemPointsValue)) {
    returnToOrdering('Enter a valid number of loyalty points to redeem.');
}
$requestedRedeemPoints = filter_var(trim($redeemPointsValue), FILTER_VALIDATE_INT);
if ($requestedRedeemPoints === false || $requestedRedeemPoints < 0) {
    returnToOrdering('Enter a valid number of loyalty points to redeem.');
}

$selectedMemberId = null;
if (isset($_SESSION['ordering_member_id'])) {
    $memberId = filter_var($_SESSION['ordering_member_id'], FILTER_VALIDATE_INT);
    if (!$memberId || $memberId < 1) {
        unset($_SESSION['ordering_member_id']);
        returnToOrdering('The selected member is invalid. Please select the member again.');
    }
    $selectedMemberId = (int) $memberId;
}
if ($requestedRedeemPoints > 0 && $selectedMemberId === null) {
    returnToOrdering('Select a member before redeeming loyalty points.');
}

try {
    $pdo->beginTransaction();

    $productStatement = $pdo->prepare(
        "SELECT product_id, product_name, price, status
         FROM products
         WHERE product_id IN ($placeholders)
         FOR UPDATE"
    );
    $productStatement->execute($productIds);
    $products = [];
    foreach ($productStatement->fetchAll() as $product) {
        $products[(int) $product['product_id']] = $product;
    }

    if (count($products) !== count($productIds)) {
        throw new RuntimeException('One or more products no longer exist.');
    }

    $maximumAmountCents = 9999999999;
    $subtotalCents = 0;
    $receiptItems = [];
    $maximumQuantity = 4294967295;

    foreach ($cartItems as $cartItem) {
        $productId = $cartItem['product_id'];
        $quantity = $cartItem['quantity'];
        $product = $products[$productId];

        if ($product['status'] !== 'Available') {
            throw new RuntimeException(
                $product['product_name'] . ' is no longer available. Remove it from the cart.'
            );
        }

        $groupStatement = $pdo->prepare(
            "SELECT pog.product_option_group_id, pog.group_name, pog.selection_type,
                    pog.is_required, pov.product_option_value_id, pov.option_value,
                    pov.price_adjustment
             FROM product_option_groups pog
             LEFT JOIN product_option_values pov
               ON pov.product_option_group_id = pog.product_option_group_id
             WHERE pog.product_id = ?
             ORDER BY pog.sort_order, pog.product_option_group_id,
                      pov.sort_order, pov.product_option_value_id
             FOR UPDATE"
        );
        $groupStatement->execute([$productId]);
        $groupRows = $groupStatement->fetchAll();
        $groups = [];
        foreach ($groupRows as $groupRow) {
            $groupId = (int) $groupRow['product_option_group_id'];
            if (!isset($groups[$groupId])) {
                $groups[$groupId] = [
                    'name' => $groupRow['group_name'],
                    'selection_type' => $groupRow['selection_type'],
                    'required' => (bool) $groupRow['is_required'],
                    'values' => []
                ];
            }
            if ($groupRow['product_option_value_id'] !== null) {
                $valueId = (int) $groupRow['product_option_value_id'];
                $groups[$groupId]['values'][$valueId] = [
                    'name' => $groupRow['option_value'],
                    'price_adjustment' => $groupRow['price_adjustment']
                ];
            }
        }

        $selectedByGroup = [];
        foreach ($cartItem['options'] as $groupIdValue => $selectedIds) {
            $groupId = filter_var((string) $groupIdValue, FILTER_VALIDATE_INT);
            if (!$groupId || !isset($groups[$groupId]) || !is_array($selectedIds)) {
                throw new RuntimeException('The selected options have changed. Please add the product again.');
            }

            $normalizedIds = [];
            foreach ($selectedIds as $selectedIdValue) {
                $selectedId = filter_var($selectedIdValue, FILTER_VALIDATE_INT);
                if (!$selectedId || !isset($groups[$groupId]['values'][$selectedId])) {
                    throw new RuntimeException('The selected options have changed. Please add the product again.');
                }
                $normalizedIds[] = (int) $selectedId;
            }
            $normalizedIds = array_values(array_unique($normalizedIds));
            if ($groups[$groupId]['selection_type'] === 'single' && count($normalizedIds) > 1) {
                throw new RuntimeException('Only one choice is allowed for ' . $groups[$groupId]['name'] . '.');
            }
            $selectedByGroup[(int) $groupId] = $normalizedIds;
        }

        foreach ($groups as $groupId => $group) {
            $selectedIds = $selectedByGroup[$groupId] ?? [];
            if ($group['required'] && empty($selectedIds)) {
                throw new RuntimeException('Please choose an option for ' . $group['name'] . '.');
            }
        }
        foreach ($selectedByGroup as $groupId => $unusedIds) {
            if (!isset($groups[$groupId])) {
                throw new RuntimeException('The selected options do not belong to this product.');
            }
        }

        $unitPriceCents = (int) round((float) $product['price'] * 100);
        $selectedOptionSnapshots = [];
        foreach ($selectedByGroup as $groupId => $selectedIds) {
            foreach ($selectedIds as $selectedId) {
                $selectedValue = $groups[$groupId]['values'][$selectedId];
                $unitPriceCents += (int) round((float) $selectedValue['price_adjustment'] * 100);
                $selectedOptionSnapshots[] = [
                    'group_name' => $groups[$groupId]['name'],
                    'option_value' => $selectedValue['name'],
                    'price_adjustment' => number_format(
                        (float) $selectedValue['price_adjustment'],
                        2,
                        '.',
                        ''
                    )
                ];
            }
        }

        $remainingCents = $maximumAmountCents - $subtotalCents;
        if ($unitPriceCents > 0 && $quantity > intdiv($remainingCents, $unitPriceCents)) {
            throw new RuntimeException('The order total is too large to process.');
        }

        $lineTotalCents = $unitPriceCents * $quantity;
        $subtotalCents += $lineTotalCents;
        $receiptItems[] = [
            'product_id' => $productId,
            'product_name' => $product['product_name'],
            'quantity' => $quantity,
            'unit_price' => number_format($unitPriceCents / 100, 2, '.', ''),
            'line_total' => number_format($lineTotalCents / 100, 2, '.', ''),
            'options' => $selectedOptionSnapshots
        ];
    }

    if ($subtotalCents <= 0) {
        throw new RuntimeException('The order total must be greater than zero.');
    }

    $discountCents = 0;
    if ($selectedMemberId !== null) {
        $memberStatement = $pdo->prepare(
            "SELECT id
             FROM members
             WHERE id = ? AND status = 'active'
             FOR UPDATE"
        );
        $memberStatement->execute([$selectedMemberId]);
        if (!$memberStatement->fetchColumn()) {
            unset($_SESSION['ordering_member_id']);
            throw new RuntimeException('The selected member is no longer active. Please select the member again.');
        }

        if ($requestedRedeemPoints > 0) {
            if ($requestedRedeemPoints % 100 !== 0) {
                throw new RuntimeException('Points can only be redeemed in 100-point increments.');
            }

            $balanceStatement = $pdo->prepare(
                'SELECT COALESCE(SUM(points_changed), 0)
                 FROM loyalty_transactions
                 WHERE member_id = ?'
            );
            $balanceStatement->execute([$selectedMemberId]);
            $pointBalance = (int) $balanceStatement->fetchColumn();

            $reservedStatement = $pdo->prepare(
                "SELECT COALESCE(SUM(loyalty_points_redeemed), 0)
                 FROM orders
                 WHERE member_id = ? AND order_status = 'Pending'"
            );
            $reservedStatement->execute([$selectedMemberId]);
            $reservedPoints = (int) $reservedStatement->fetchColumn();
            $availablePoints = max(0, $pointBalance - $reservedPoints);

            if ($requestedRedeemPoints > $availablePoints) {
                throw new RuntimeException('The member does not have enough available loyalty points.');
            }

            $maximumRedeemablePoints = intdiv(max(0, $subtotalCents - 1), 200) * 100;
            if ($requestedRedeemPoints > $maximumRedeemablePoints) {
                throw new RuntimeException('The order total is too low to redeem that many points.');
            }
            $discountCents = intdiv($requestedRedeemPoints, 100) * 200;
        }
    }

    $totalCents = $subtotalCents - $discountCents;
    $subtotal = number_format($subtotalCents / 100, 2, '.', '');
    $discountAmount = number_format($discountCents / 100, 2, '.', '');
    $total = number_format($totalCents / 100, 2, '.', '');
    $orderStatement = $pdo->prepare(
        "INSERT INTO orders
            (customer_id, member_id, staff_user_id, subtotal, discount_amount, total_amount,
             loyalty_points_earned, loyalty_points_redeemed, order_status)
         VALUES
            (NULL, ?, ?, ?, ?, ?, 0, ?, 'Pending')"
    );
    $orderStatement->execute([
        $selectedMemberId,
        (int) $currentUser['id'],
        $subtotal,
        $discountAmount,
        $total,
        $requestedRedeemPoints,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $itemStatement = $pdo->prepare(
        "INSERT INTO order_items
            (order_id, product_id, quantity, unit_price, line_total, item_status)
         VALUES (?, ?, ?, ?, ?, 'Active')"
    );
    $optionItemStatement = $pdo->prepare(
        "INSERT INTO order_item_options
            (order_item_id, option_group_name, option_value, price_adjustment)
         VALUES (?, ?, ?, ?)"
    );

    foreach ($receiptItems as $item) {
        $itemStatement->execute([
            $orderId,
            $item['product_id'],
            $item['quantity'],
            $item['unit_price'],
            $item['line_total']
        ]);
        $orderItemId = (int) $pdo->lastInsertId();

        foreach ($item['options'] as $option) {
            $optionItemStatement->execute([
                $orderItemId,
                $option['group_name'],
                $option['option_value'],
                $option['price_adjustment']
            ]);
        }
    }

    $pdo->commit();
    $_SESSION['ordering_cart'] = [];
    unset($_SESSION['ordering_member_id']);
    header('Location: payment.php?order_id=' . $orderId);
    exit;
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Order creation failed: ' . $error->getMessage());
    returnToOrdering('Unable to create the order. Please try again.');
} catch (RuntimeException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    returnToOrdering($error->getMessage());
}
