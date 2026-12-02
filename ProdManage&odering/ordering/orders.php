<?php
session_start();
require_once __DIR__ . '/../config/database.php';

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
    if ($reason === '' || strlen($reason) > 500) {
        returnToOrders('Please enter a void reason of 500 characters or fewer.');
    }

    try {
        $pdo->beginTransaction();
        $orderStatement = $pdo->prepare(
            'SELECT order_id, order_status FROM orders WHERE order_id = ? FOR UPDATE'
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
                 SET subtotal = ?, total_amount = ?
                 WHERE order_id = ? AND order_status = 'Pending'"
            );
            $updateTotalStatement->execute([$revisedTotal, $revisedTotal, $orderId]);
            $pdo->commit();
            returnToOrders('Order item voided. The pending order total has been updated.', 'success');
        }

        if (!in_array($order['order_status'], ['Pending', 'Paid'], true)) {
            throw new RuntimeException('This order has already been voided.');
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
                'Paid order voided. Payment records are retained; process any refund outside this system.',
                'warning'
            );
        }
        returnToOrders('Pending order voided successfully.', 'success');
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
    'SELECT order_id, subtotal, total_amount, order_status, order_date, void_reason, voided_at
     FROM orders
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
    <link href="../assets/css/golden-fish-brand.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; background: #fffdf7; }
        .topbar { height: 72px; background: #fff; border-bottom: 1px solid var(--gold-fish-border); }
        .order-card { border: 1px solid var(--gold-fish-border); border-radius: 16px; background: #fff; }
        .order-item { border-top: 1px solid var(--gold-fish-border); }
    </style>
</head>
<body>
    <header class="topbar d-flex align-items-center">
        <div class="container d-flex align-items-center gap-3">
            <img src="../assets/brand/golden-fish-logo.png" alt="Golden Fish" class="brand-logo">
            <strong class="brand-name">F&amp;B POS</strong>
        </div>
    </header>
    <main class="container py-4">
        <div class="d-flex justify-content-between align-items-center gap-3 mb-4">
            <div>
                <h1 class="h3 fw-bold mb-1">Order Management</h1>
                <p class="text-secondary mb-0">Review pending, paid and void orders.</p>
            </div>
            <a href="index.php" class="btn btn-fish-primary">New Order</a>
        </div>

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
                                <div class="small text-secondary mt-1"><?php echo escapeOutput((string) $order['order_date']); ?></div>
                            </div>
                            <div class="text-end">
                                <div class="small text-secondary">Order Total</div>
                                <div class="fs-5 fw-bold">RM <?php echo number_format((float) $order['total_amount'], 2); ?></div>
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
                                                <?php echo escapeOutput((string) $option['option_value']); ?>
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
                                <?php if ($order['order_status'] === 'Pending' && $item['item_status'] === 'Active'): ?>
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
                            <div class="border-top mt-3 pt-3 d-flex flex-wrap justify-content-between gap-2">
                                <?php if ($order['order_status'] === 'Pending' && (float) $order['total_amount'] > 0): ?>
                                    <a class="btn btn-fish-primary" href="payment.php?order_id=<?php echo (int) $order['order_id']; ?>">Proceed to Payment</a>
                                <?php endif; ?>
                                <form method="POST" class="d-flex flex-wrap gap-2 ms-auto">
                                    <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                                    <input type="hidden" name="action" value="void_order">
                                    <input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>">
                                    <input class="form-control" name="void_reason" maxlength="500" required placeholder="Reason for voiding this order">
                                    <button class="btn btn-fish-danger" type="submit">Void Order</button>
                                </form>
                            </div>
                            <?php if ($order['order_status'] === 'Paid'): ?>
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
</body>
</html>
