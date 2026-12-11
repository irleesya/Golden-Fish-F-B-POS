<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../../Golden Fish POS system/includes/inventory_ledger.php';

$user = $currentUser;
$activeModule = 'orders';

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function returnToOrders(string $message, string $type = 'danger'): void
{
    $_SESSION['ordering_flash'] = [
        'type' => $type,
        'message' => $message
    ];
    header('Location: orders.php');
    exit;
}

if (!isset($_SESSION['ordering_csrf_token'])) {
    $_SESSION['ordering_csrf_token'] = bin2hex(random_bytes(32));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';
    if (!is_string($submittedToken)
        || !hash_equals($_SESSION['ordering_csrf_token'], $submittedToken)
    ) {
        returnToOrders('Your session expired. Please try again.');
    }

    $action = $_POST['action'] ?? '';
    $orderId = filter_var($_POST['order_id'] ?? null, FILTER_VALIDATE_INT);
    $reasonValue = $_POST['void_reason'] ?? '';
    $reason = is_string($reasonValue) ? trim($reasonValue) : '';
    if (!$orderId || $orderId < 1) {
        returnToOrders('Please select a valid order.');
    }
    if (!in_array($action, ['void_item', 'void_order'], true)) {
        returnToOrders('Invalid order action.');
    }
    if ($currentUser['role'] !== 'admin') {
        http_response_code(403);
        exit('Administrator access is required to void orders.');
    }
    if ($reason === '' || strlen($reason) > 500) {
        returnToOrders('Please enter a void reason of 500 characters or fewer.');
    }

    try {
        $pdo->beginTransaction();
        $orderStatement = $pdo->prepare(
            'SELECT order_id, member_id, loyalty_points_earned, loyalty_points_redeemed,
                    order_status
             FROM orders
             WHERE order_id = ?
             FOR UPDATE'
        );
        $orderStatement->execute([$orderId]);
        $order = $orderStatement->fetch();
        if (!$order) {
            throw new RuntimeException('Order not found.');
        }

        if ($action === 'void_item') {
            if ($order['order_status'] !== 'Pending') {
                throw new RuntimeException('Items can only be voided before payment.');
            }
            $itemId = filter_var($_POST['order_item_id'] ?? null, FILTER_VALIDATE_INT);
            if (!$itemId || $itemId < 1) {
                throw new RuntimeException('Please select a valid order item.');
            }
            $itemStatement = $pdo->prepare(
                "SELECT order_item_id
                 FROM order_items
                 WHERE order_item_id = ? AND order_id = ? AND item_status = 'Active'
                 FOR UPDATE"
            );
            $itemStatement->execute([$itemId, $orderId]);
            if (!$itemStatement->fetchColumn()) {
                throw new RuntimeException('This order item is no longer active.');
            }

            $voidItemStatement = $pdo->prepare(
                "UPDATE order_items
                 SET item_status = 'Void', void_reason = ?, voided_at = CURRENT_TIMESTAMP
                 WHERE order_item_id = ? AND order_id = ? AND item_status = 'Active'"
            );
            $voidItemStatement->execute([$reason, $itemId, $orderId]);

            $totalStatement = $pdo->prepare(
                "SELECT COALESCE(SUM(line_total), 0)
                 FROM order_items
                 WHERE order_id = ? AND item_status = 'Active'"
            );
            $totalStatement->execute([$orderId]);
            $revisedTotal = number_format((float) $totalStatement->fetchColumn(), 2, '.', '');
            $updateTotalStatement = $pdo->prepare(
                "UPDATE orders
                 SET subtotal = ?, discount_amount = 0.00, total_amount = ?,
                     loyalty_points_redeemed = 0
                 WHERE order_id = ? AND order_status = 'Pending'"
            );
            $updateTotalStatement->execute([$revisedTotal, $revisedTotal, $orderId]);
            $pdo->commit();
            $pointsMessage = (int) $order['loyalty_points_redeemed'] > 0
                ? ' Reserved loyalty points were released; add the items to a new order to redeem again.'
                : '';
            returnToOrders(
                'Order item voided. The pending order total has been updated.' . $pointsMessage,
                'success'
            );
        }

        if (!in_array($order['order_status'], ['Pending', 'Paid'], true)) {
            throw new RuntimeException('This order has already been voided.');
        }
        if ($order['order_status'] === 'Paid' && $order['member_id'] !== null) {
            $memberLockStatement = $pdo->prepare('SELECT id FROM members WHERE id = ? FOR UPDATE');
            $memberLockStatement->execute([(int) $order['member_id']]);
            if ($memberLockStatement->fetchColumn()) {
                $reversalPoints = (int) $order['loyalty_points_redeemed']
                    - (int) $order['loyalty_points_earned'];
                if ($reversalPoints !== 0) {
                    $reversalStatement = $pdo->prepare(
                        "INSERT INTO loyalty_transactions
                            (member_id, order_id, points_changed, transaction_type)
                         VALUES (?, ?, ?, 'Reversed')"
                    );
                    $reversalStatement->execute([
                        (int) $order['member_id'],
                        $orderId,
                        $reversalPoints,
                    ]);
                }
            }
        }
        if ($order['order_status'] === 'Paid') {
            restore_inventory_for_voided_order(
                $pdo,
                (int) $orderId,
                (int) $currentUser['id']
            );
        }
        $voidOrderStatement = $pdo->prepare(
            "UPDATE orders
             SET order_status = 'Void', void_reason = ?, voided_at = CURRENT_TIMESTAMP
             WHERE order_id = ? AND order_status IN ('Pending', 'Paid')"
        );
        $voidOrderStatement->execute([$reason, $orderId]);
        $pdo->commit();

        if ($order['order_status'] === 'Paid') {
            returnToOrders(
                'Paid order voided. Loyalty points were reversed; payment records are retained and any refund must be handled separately.',
                'warning'
            );
        }
        returnToOrders('Pending order voided successfully. Any reserved loyalty points have been released.', 'success');
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Order void failed: ' . $error->getMessage());
        returnToOrders('Unable to void this order. Please try again.');
    } catch (RuntimeException $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        returnToOrders($error->getMessage());
    }
}

$ordersStatement = $pdo->query(
    'SELECT o.order_id, o.subtotal, o.discount_amount, o.total_amount,
            o.loyalty_points_earned, o.loyalty_points_redeemed,
            o.order_status, o.order_date,
            o.void_reason, o.voided_at, u.full_name AS staff_name,
            m.full_name AS member_name, m.phone_number AS member_phone
     FROM orders o
     LEFT JOIN users u ON u.id = o.staff_user_id
     LEFT JOIN members m ON m.id = o.member_id
     ORDER BY order_id DESC
     LIMIT 50'
);
$orders = $ordersStatement->fetchAll();
$itemStatement = $pdo->prepare(
    'SELECT oi.order_item_id, oi.quantity, oi.unit_price, oi.line_total,
            oi.item_status, oi.void_reason, oi.voided_at, p.product_name
     FROM order_items oi
     JOIN products p ON p.product_id = oi.product_id
     WHERE oi.order_id = ?
     ORDER BY oi.order_item_id'
);
$optionStatement = $pdo->prepare(
    'SELECT option_group_name, option_value, price_adjustment
     FROM order_item_options
     WHERE order_item_id = ?
     ORDER BY order_item_option_id'
);
$paymentStatement = $pdo->prepare(
    'SELECT payment_method, payment_amount, cash_received, change_amount, payment_date
     FROM order_payments
     WHERE order_id = ?
     ORDER BY order_payment_id'
);

foreach ($orders as &$order) {
    $itemStatement->execute([(int) $order['order_id']]);
    $order['items'] = $itemStatement->fetchAll();
    foreach ($order['items'] as &$item) {
        $optionStatement->execute([(int) $item['order_item_id']]);
        $item['options'] = $optionStatement->fetchAll();
    }
    unset($item);

    $paymentStatement->execute([(int) $order['order_id']]);
    $order['payments'] = $paymentStatement->fetchAll();
}
unset($order);

$flash = $_SESSION['ordering_flash'] ?? null;
unset($_SESSION['ordering_flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order Management | Golden Fish F&amp;B POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?php echo escapeOutput(project_url('theme.css') . '?v=11'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
    <?php if ($currentUser['role'] === 'staff'): ?>
    <div class="staff-page">
        <?php require __DIR__ . '/../../Golden Fish POS system/includes/staff_topbar.php'; ?>
    <?php else: ?>
    <div class="home-app">
        <?php require __DIR__ . '/../../Golden Fish POS system/includes/app_sidebar.php'; ?>
    <?php endif; ?>
        <main class="home-main orders-main">
        <header class="home-header">
            <div>
                <h1>Order Management</h1>
                <p class="note mb-0">Review pending, paid and void orders.</p>
            </div>
        </header>

        <?php if ($flash): ?>
            <div class="alert alert-<?php echo escapeOutput((string) $flash['type']); ?>" role="alert">
                <?php echo escapeOutput((string) $flash['message']); ?>
            </div>
        <?php endif; ?>

        <?php if (empty($orders)): ?>
            <div class="order-card p-5 text-center text-secondary">No orders have been created.</div>
        <?php else: ?>
            <div class="d-grid gap-3">
                <?php foreach ($orders as $order): ?>
                    <?php
                    $statusClass = $order['order_status'] === 'Paid'
                        ? 'text-bg-success'
                        : ($order['order_status'] === 'Void' ? 'text-bg-danger' : 'text-bg-warning');
                    ?>
                    <section class="order-card p-3 p-md-4">
                        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                            <div>
                                <div class="d-flex align-items-center gap-2">
                                    <h2 class="h5 fw-bold mb-0">Order #<?php echo (int) $order['order_id']; ?></h2>
                                    <span class="badge <?php echo $statusClass; ?>"><?php echo escapeOutput((string) $order['order_status']); ?></span>
                                </div>
                                <div class="small text-secondary mt-1">
                                    <?php echo escapeOutput((string) $order['order_date']); ?>
                                    · <?php echo $order['staff_name'] !== null ? 'Handled by ' . escapeOutput((string) $order['staff_name']) : 'Staff attribution unavailable'; ?>
                                    <?php if ($order['member_phone'] !== null): ?>
                                        · Member:
                                        <?php if ($order['member_name'] !== null && trim((string) $order['member_name']) !== ''): ?>
                                            <?php echo escapeOutput((string) $order['member_name']); ?> ·
                                        <?php endif; ?>
                                        <?php echo escapeOutput((string) $order['member_phone']); ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="text-end">
                                <div class="small text-secondary">Order Total</div>
                                <div class="fs-5 fw-bold">RM <?php echo number_format((float) $order['total_amount'], 2); ?></div>
                                <?php if ((float) $order['discount_amount'] > 0): ?>
                                    <div class="small text-secondary">
                                        RM <?php echo number_format((float) $order['subtotal'], 2); ?> subtotal
                                        · RM <?php echo number_format((float) $order['discount_amount'], 2); ?> loyalty discount
                                    </div>
                                <?php endif; ?>
                                <?php if ($order['order_status'] === 'Paid' && (int) $order['loyalty_points_earned'] > 0): ?>
                                    <div class="small text-success">
                                        <?php echo number_format((int) $order['loyalty_points_earned']); ?> points earned
                                    </div>
                                <?php endif; ?>
                                <?php if ((int) $order['loyalty_points_redeemed'] > 0): ?>
                                    <div class="small text-secondary">
                                        <?php echo number_format((int) $order['loyalty_points_redeemed']); ?> points redeemed
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php foreach ($order['items'] as $item): ?>
                            <div class="order-item py-3">
                                <div class="d-flex justify-content-between gap-3">
                                    <div>
                                        <strong><?php echo escapeOutput((string) $item['product_name']); ?> × <?php echo (int) $item['quantity']; ?></strong>
                                        <?php if ($item['item_status'] === 'Void'): ?>
                                            <span class="badge text-bg-secondary ms-1">Void</span>
                                        <?php endif; ?>
                                        <?php foreach ($item['options'] as $option): ?>
                                            <div class="small text-secondary">
                                                <?php echo escapeOutput((string) $option['option_group_name']); ?>:
                                                <?php echo escapeOutput(option_value_label((string) $option['option_group_name'], (string) $option['option_value'])); ?>
                                                <?php if ((float) $option['price_adjustment'] > 0): ?>
                                                    (+ RM <?php echo number_format((float) $option['price_adjustment'], 2); ?>)
                                                <?php endif; ?>
                                            </div>
                                        <?php endforeach; ?>
                                        <?php if ($item['item_status'] === 'Void'): ?>
                                            <div class="small text-secondary">Void reason: <?php echo escapeOutput((string) $item['void_reason']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="text-nowrap">RM <?php echo number_format((float) $item['line_total'], 2); ?></span>
                                </div>
                                <?php if ($currentUser['role'] === 'admin' && $order['order_status'] === 'Pending' && $item['item_status'] === 'Active'): ?>
                                    <form method="POST" class="row g-2 align-items-end mt-2">
                                        <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                        <input type="hidden" name="action" value="void_item">
                                        <input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>">
                                        <input type="hidden" name="order_item_id" value="<?php echo (int) $item['order_item_id']; ?>">
                                        <div class="col-md-9">
                                            <label class="form-label small mb-1">Void reason</label>
                                            <input class="form-control form-control-sm" name="void_reason" maxlength="500" required placeholder="Reason for voiding this item">
                                        </div>
                                        <div class="col-md-3 d-grid">
                                            <button class="btn btn-fish-danger btn-sm" type="submit">Void Item</button>
                                        </div>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>

                        <?php if (!empty($order['payments'])): ?>
                            <div class="border-top pt-3 mt-2">
                                <h3 class="h6 fw-bold">Payment Breakdown</h3>
                                <?php foreach ($order['payments'] as $payment): ?>
                                    <div class="d-flex justify-content-between small py-1">
                                        <span><?php echo escapeOutput((string) $payment['payment_method']); ?></span>
                                        <span>RM <?php echo number_format((float) $payment['payment_amount'], 2); ?></span>
                                    </div>
                                    <?php if ((float) $payment['change_amount'] > 0): ?>
                                        <div class="small text-secondary text-end">
                                            Cash received RM <?php echo number_format((float) $payment['cash_received'], 2); ?> ·
                                            Change RM <?php echo number_format((float) $payment['change_amount'], 2); ?>
                                        </div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ($order['order_status'] === 'Void'): ?>
                            <div class="alert alert-warning mt-3 mb-0">
                                Void reason: <?php echo escapeOutput((string) $order['void_reason']); ?>
                                <?php if (!empty($order['payments'])): ?>
                                    <div class="mt-1">Payment records are retained. Any refund must be processed outside this system.</div>
                                <?php endif; ?>
                            </div>
                        <?php elseif (in_array($order['order_status'], ['Pending', 'Paid'], true)): ?>
                            <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <?php if ($order['order_status'] === 'Pending' && (float) $order['total_amount'] > 0): ?>
                                    <a class="btn btn-fish-primary proceed-pay-btn" href="payment.php?order_id=<?php echo (int) $order['order_id']; ?>">Proceed to Payment</a>
                                <?php endif; ?>
                                <?php if ($currentUser['role'] === 'admin'): ?>
                                    <form method="POST" class="d-flex flex-wrap gap-2 ms-auto">
                                        <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                        <input type="hidden" name="action" value="void_order">
                                        <input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>">
                                        <input class="form-control" name="void_reason" maxlength="500" required placeholder="Reason for voiding this order">
                                        <button class="btn btn-fish-danger" type="submit">Void Order</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                            <?php if ($currentUser['role'] === 'admin' && $order['order_status'] === 'Paid'): ?>
                                <div class="small text-secondary text-end mt-2">
                                    Voiding a paid order does not process a refund. Any refund must be handled outside this system.
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        </main>
    </div>
</body>
</html>
