<?php
session_start();
require_once __DIR__ . '/../config/database.php';

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function returnToPayment(int $orderId, string $message, string $type = 'danger'): void
{
    $_SESSION['ordering_flash'] = [
        'type' => $type,
        'message' => $message
    ];
    header('Location: payment.php?order_id=' . $orderId);
    exit;
}

function amountToCents(string $amount): ?int
{
    if (!preg_match('/^\d+(?:\.\d{1,2})?$/', $amount)) {
        return null;
    }

    $parts = explode('.', $amount, 2);
    $whole = (int) $parts[0];
    $fraction = isset($parts[1]) ? str_pad($parts[1], 2, '0') : '00';
    if ($whole > 99999999) {
        return null;
    }

    return $whole * 100 + (int) $fraction;
}

$orderIdValue = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['order_id'] ?? null)
    : ($_GET['order_id'] ?? null);
$orderId = filter_var($orderIdValue, FILTER_VALIDATE_INT);
if (!$orderId || $orderId < 1) {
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
        returnToPayment((int) $orderId, 'Your session expired. Please try again.');
    }

    $submittedPayments = $_POST['payments'] ?? [];
    if (!is_array($submittedPayments) || empty($submittedPayments)) {
        returnToPayment((int) $orderId, 'Enter at least one payment amount.');
    }

    $allowedMethods = ['Cash', 'Card', "Touch 'n Go", 'DuitNow'];
    $tenders = [];
    $usedMethods = [];
    foreach ($submittedPayments as $submittedPayment) {
        if (!is_array($submittedPayment)) {
            returnToPayment((int) $orderId, 'Please enter valid payment details.');
        }
        $method = $submittedPayment['method'] ?? '';
        $amountValue = $submittedPayment['amount'] ?? '';
        if (!is_string($method) || !in_array($method, $allowedMethods, true)
            || !is_string($amountValue)
        ) {
            returnToPayment((int) $orderId, 'Please choose a valid payment method.');
        }
        if (isset($usedMethods[$method])) {
            returnToPayment((int) $orderId, 'Each payment method can only be entered once.');
        }
        $usedMethods[$method] = true;
        $tenders[$method] = trim($amountValue);
    }

    try {
        $pdo->beginTransaction();
        $orderStatement = $pdo->prepare(
            'SELECT order_id, total_amount, order_status, order_date
             FROM orders
             WHERE order_id = ?
             FOR UPDATE'
        );
        $orderStatement->execute([$orderId]);
        $order = $orderStatement->fetch();
        if (!$order || $order['order_status'] !== 'Pending') {
            throw new RuntimeException('This order is no longer awaiting payment.');
        }

        $activeTotalStatement = $pdo->prepare(
            "SELECT COALESCE(SUM(line_total), 0)
             FROM order_items
             WHERE order_id = ? AND item_status = 'Active'"
        );
        $activeTotalStatement->execute([$orderId]);
        $totalCents = (int) round((float) $activeTotalStatement->fetchColumn() * 100);
        $storedTotalCents = (int) round((float) $order['total_amount'] * 100);
        if ($totalCents < 1 || $totalCents !== $storedTotalCents) {
            throw new RuntimeException('This order has no payable items. Void the order instead.');
        }

        foreach ($tenders as $method => $amountValue) {
            if ($amountValue === '' && count($tenders) === 1) {
                $tenders[$method] = $totalCents;
                continue;
            }
            $amountCents = amountToCents($amountValue);
            if ($amountCents === null || $amountCents < 1) {
                throw new RuntimeException(
                    count($tenders) === 1
                        ? 'Enter a valid payment amount greater than zero.'
                        : 'Enter an amount for each payment method.'
                );
            }
            $tenders[$method] = $amountCents;
        }

        $nonCashTotalCents = 0;
        foreach ($tenders as $method => $amountCents) {
            if ($method !== 'Cash') {
                if ($amountCents > $totalCents - $nonCashTotalCents) {
                    throw new RuntimeException('Non-cash payments cannot exceed the amount due.');
                }
                $nonCashTotalCents += $amountCents;
            }
        }

        $cashTenderedCents = $tenders['Cash'] ?? null;
        $changeCents = 0;
        $cashAppliedCents = 0;
        if ($cashTenderedCents !== null) {
            $remainingCents = $totalCents - $nonCashTotalCents;
            if ($remainingCents < 1) {
                throw new RuntimeException('Cash is not needed because the other payments cover the order.');
            }
            if ($cashTenderedCents < $remainingCents) {
                throw new RuntimeException('Payment is insufficient. Enter the remaining amount.');
            }
            $cashAppliedCents = $remainingCents;
            $changeCents = $cashTenderedCents - $remainingCents;
        } elseif ($nonCashTotalCents !== $totalCents) {
            throw new RuntimeException('Payment amounts must equal the order total.');
        }

        $paymentInsert = $pdo->prepare(
            'INSERT INTO order_payments
                (order_id, payment_method, payment_amount, cash_received, change_amount)
             VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($tenders as $method => $amountCents) {
            $appliedCents = $method === 'Cash' ? $cashAppliedCents : $amountCents;
            if ($appliedCents < 1) {
                continue;
            }
            $cashReceived = $method === 'Cash' ? $amountCents : 0;
            $change = $method === 'Cash' ? $changeCents : 0;
            $paymentInsert->execute([
                $orderId,
                $method,
                number_format($appliedCents / 100, 2, '.', ''),
                number_format($cashReceived / 100, 2, '.', ''),
                number_format($change / 100, 2, '.', '')
            ]);
        }

        $paidStatement = $pdo->prepare(
            "UPDATE orders SET order_status = 'Paid'
             WHERE order_id = ? AND order_status = 'Pending'"
        );
        $paidStatement->execute([$orderId]);
        if ($paidStatement->rowCount() !== 1) {
            throw new RuntimeException('This order could not be marked as paid.');
        }

        $itemStatement = $pdo->prepare(
            "SELECT oi.order_item_id, p.product_name, oi.quantity, oi.unit_price, oi.line_total
             FROM order_items oi
             JOIN products p ON p.product_id = oi.product_id
             WHERE oi.order_id = ? AND oi.item_status = 'Active'
             ORDER BY oi.order_item_id"
        );
        $itemStatement->execute([$orderId]);
        $receiptItems = $itemStatement->fetchAll();
        $optionStatement = $pdo->prepare(
            'SELECT option_group_name, option_value, price_adjustment
             FROM order_item_options
             WHERE order_item_id = ?
             ORDER BY order_item_option_id'
        );
        foreach ($receiptItems as &$receiptItem) {
            $optionStatement->execute([(int) $receiptItem['order_item_id']]);
            $receiptItem['options'] = $optionStatement->fetchAll();
        }
        unset($receiptItem);

        $paymentStatement = $pdo->prepare(
            'SELECT payment_method, payment_amount, cash_received, change_amount
             FROM order_payments
             WHERE order_id = ?
             ORDER BY order_payment_id'
        );
        $paymentStatement->execute([$orderId]);
        $receiptPayments = $paymentStatement->fetchAll();

        $pdo->commit();
        $_SESSION['ordering_last_receipt'] = [
            'order_id' => (int) $orderId,
            'order_date' => $order['order_date'],
            'items' => $receiptItems,
            'payments' => $receiptPayments,
            'subtotal' => number_format($storedTotalCents / 100, 2, '.', ''),
            'total' => number_format($storedTotalCents / 100, 2, '.', ''),
            'change' => number_format($changeCents / 100, 2, '.', '')
        ];
        header('Location: success.php');
        exit;
    } catch (PDOException $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Order payment failed: ' . $error->getMessage());
        returnToPayment((int) $orderId, 'Unable to save the payment. Please try again.');
    } catch (RuntimeException $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        returnToPayment((int) $orderId, $error->getMessage());
    }
}

$orderStatement = $pdo->prepare(
    "SELECT order_id, total_amount, order_date
     FROM orders
     WHERE order_id = ? AND order_status = 'Pending'"
);
$orderStatement->execute([$orderId]);
$order = $orderStatement->fetch();
if (!$order) {
    $_SESSION['ordering_flash'] = [
        'type' => 'warning',
        'message' => 'This order is not awaiting payment.'
    ];
    header('Location: orders.php');
    exit;
}
if ((float) $order['total_amount'] <= 0) {
    $_SESSION['ordering_flash'] = [
        'type' => 'warning',
        'message' => 'This order has no payable items. Void the order instead.'
    ];
    header('Location: orders.php');
    exit;
}

$itemStatement = $pdo->prepare(
    "SELECT oi.order_item_id, p.product_name, oi.quantity, oi.unit_price, oi.line_total
     FROM order_items oi
     JOIN products p ON p.product_id = oi.product_id
     WHERE oi.order_id = ? AND oi.item_status = 'Active'
     ORDER BY oi.order_item_id"
);
$itemStatement->execute([$orderId]);
$items = $itemStatement->fetchAll();
$optionStatement = $pdo->prepare(
    'SELECT option_group_name, option_value, price_adjustment
     FROM order_item_options WHERE order_item_id = ?
     ORDER BY order_item_option_id'
);
foreach ($items as &$item) {
    $optionStatement->execute([(int) $item['order_item_id']]);
    $item['options'] = $optionStatement->fetchAll();
}
unset($item);

$flash = $_SESSION['ordering_flash'] ?? null;
unset($_SESSION['ordering_flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Payment | Golden Fish F&amp;B POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="../assets/css/golden-fish-brand.css" rel="stylesheet">
    <style>
        body { min-height: 100vh; background: #fffdf7; }
        .topbar { height: 72px; background: #fff; border-bottom: 1px solid var(--gold-fish-border); }
        .payment-card { max-width: 760px; margin: 32px auto; border: 1px solid var(--gold-fish-border); border-radius: 16px; background: #fff; }
        .payment-row { border: 1px solid var(--gold-fish-border); border-radius: 12px; padding: 12px; }
    </style>
</head>
<body>
    <header class="topbar d-flex align-items-center">
        <div class="container d-flex align-items-center gap-3">
            <img src="../assets/brand/golden-fish-logo.png" alt="Golden Fish" class="brand-logo">
            <strong class="brand-name">F&amp;B POS</strong>
        </div>
    </header>
    <main class="container px-3">
        <section class="payment-card p-4 p-md-5">
            <div class="d-flex justify-content-between align-items-start gap-3 mb-4">
                <div>
                    <h1 class="h3 fw-bold mb-1">Payment</h1>
                    <p class="text-secondary mb-0">Order #<?php echo (int) $order['order_id']; ?></p>
                </div>
                <a href="orders.php" class="btn btn-fish-secondary">Order Management</a>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?php echo escapeOutput((string) $flash['type']); ?>" role="alert">
                    <?php echo escapeOutput((string) $flash['message']); ?>
                </div>
            <?php endif; ?>

            <div class="border rounded-3 p-3 mb-4">
                <?php foreach ($items as $item): ?>
                    <div class="d-flex justify-content-between gap-3 py-2">
                        <div>
                            <strong><?php echo escapeOutput((string) $item['product_name']); ?> × <?php echo (int) $item['quantity']; ?></strong>
                            <?php foreach ($item['options'] as $option): ?>
                                <div class="small text-secondary">
                                    <?php echo escapeOutput((string) $option['option_group_name']); ?>:
                                    <?php echo escapeOutput((string) $option['option_value']); ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <span>RM <?php echo number_format((float) $item['line_total'], 2); ?></span>
                    </div>
                <?php endforeach; ?>
                <div class="d-flex justify-content-between border-top pt-3 mt-2 fw-bold">
                    <span>Amount Due</span>
                    <span class="fs-4 text-danger">RM <?php echo number_format((float) $order['total_amount'], 2); ?></span>
                </div>
            </div>

            <form method="POST" action="payment.php">
                <input type="hidden" name="csrf_token" value="<?php echo escapeOutput($_SESSION['ordering_csrf_token']); ?>">
                <input type="hidden" name="order_id" value="<?php echo (int) $order['order_id']; ?>">
                <h2 class="h5 fw-bold mb-3">Payment Methods</h2>
                <div id="payment-rows">
                    <div class="payment-row row g-2 align-items-end mb-2">
                        <div class="col-md-5">
                            <label class="form-label">Payment Method</label>
                            <select class="form-select payment-method" name="payments[0][method]" required>
                                <option value="Cash">Cash</option>
                                <option value="Card">Card</option>
                                <option value="Touch 'n Go">Touch 'n Go</option>
                                <option value="DuitNow">DuitNow</option>
                            </select>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label amount-label">Amount received</label>
                            <input
                                class="form-control payment-amount"
                                type="number"
                                name="payments[0][amount]"
                                min="0.01"
                                step="0.01"
                                value="<?php echo number_format((float) $order['total_amount'], 2, '.', ''); ?>"
                                required
                            >
                        </div>
                        <div class="col-md-2 d-grid">
                            <button type="button" class="btn btn-fish-secondary remove-payment" disabled>Remove</button>
                        </div>
                    </div>
                </div>
                <button type="button" class="btn btn-fish-secondary mb-3" id="add-payment">
                    <i class="bi bi-plus-lg me-1"></i>Add Payment Method
                </button>
                <div class="small text-secondary mb-3">
                    The full order amount is prefilled for one payment method. When splitting, enter an amount to automatically adjust the remaining balance. Cash may exceed the balance; change will be calculated.
                </div>
                <button type="submit" class="btn btn-fish-primary w-100">Complete Payment</button>
            </form>
        </section>
    </main>
    <template id="payment-row-template">
        <div class="payment-row row g-2 align-items-end mb-2">
            <div class="col-md-5">
                <label class="form-label">Payment Method</label>
                <select class="form-select payment-method" required>
                    <option value="Cash">Cash</option>
                    <option value="Card">Card</option>
                    <option value="Touch 'n Go">Touch 'n Go</option>
                    <option value="DuitNow">DuitNow</option>
                </select>
            </div>
            <div class="col-md-5">
                <label class="form-label amount-label">Amount received</label>
                <input class="form-control payment-amount" type="number" min="0.01" step="0.01" required>
            </div>
            <div class="col-md-2 d-grid">
                <button type="button" class="btn btn-fish-secondary remove-payment">Remove</button>
            </div>
        </div>
    </template>
    <script>
        (function () {
            const rows = document.getElementById('payment-rows');
            const template = document.getElementById('payment-row-template');
            const totalCents = <?php echo (int) round((float) $order['total_amount'] * 100); ?>;

            function formatCents(cents) {
                return (cents / 100).toFixed(2);
            }

            function toCents(value) {
                if (value.trim() === '') return null;
                const amount = Number(value);
                return Number.isFinite(amount) && amount >= 0
                    ? Math.round(amount * 100)
                    : null;
            }

            function rebalance(changedAmount) {
                const paymentRows = Array.from(rows.querySelectorAll('.payment-row'));
                if (paymentRows.length < 2) return;

                const changedRow = changedAmount.closest('.payment-row');
                const changedCents = toCents(changedAmount.value);
                if (changedCents === null) return;

                const targetRow = paymentRows[0] !== changedRow
                    ? paymentRows[0]
                    : paymentRows[1];
                const otherRows = paymentRows.filter(function (row) {
                    return row !== changedRow && row !== targetRow;
                });
                const otherTotalCents = otherRows.reduce(function (total, row) {
                    const amount = toCents(row.querySelector('.payment-amount').value);
                    return total + (amount === null ? 0 : amount);
                }, 0);

                if (changedRow.querySelector('.payment-method').value === 'Cash'
                    && changedCents > totalCents - otherTotalCents
                ) {
                    return;
                }

                const targetAmount = targetRow.querySelector('.payment-amount');
                const targetCents = Math.max(
                    0,
                    totalCents - changedCents - otherTotalCents
                );
                targetAmount.value = formatCents(targetCents);
            }

            function updateRows() {
                const paymentRows = Array.from(rows.querySelectorAll('.payment-row'));
                const usedMethods = new Set();
                paymentRows.forEach(function (row, index) {
                    const select = row.querySelector('.payment-method');
                    const amount = row.querySelector('.payment-amount');
                    const label = row.querySelector('.amount-label');
                    if (usedMethods.has(select.value)) {
                        const nextMethod = Array.from(select.options).find(function (option) {
                            return !usedMethods.has(option.value);
                        });
                        if (nextMethod) select.value = nextMethod.value;
                    }
                    usedMethods.add(select.value);
                    select.name = 'payments[' + index + '][method]';
                    amount.name = 'payments[' + index + '][amount]';
                    label.textContent = select.value === 'Cash' ? 'Amount received' : 'Amount to charge';
                    row.querySelector('.remove-payment').disabled = paymentRows.length === 1;
                });
                paymentRows.forEach(function (row) {
                    const select = row.querySelector('.payment-method');
                    const methodsUsedElsewhere = new Set(
                        paymentRows
                            .filter(function (otherRow) { return otherRow !== row; })
                            .map(function (otherRow) { return otherRow.querySelector('.payment-method').value; })
                    );
                    Array.from(select.options).forEach(function (option) {
                        option.disabled = methodsUsedElsewhere.has(option.value);
                    });
                });
                document.getElementById('add-payment').disabled = paymentRows.length >= 4;
            }
            document.getElementById('add-payment').addEventListener('click', function () {
                rows.insertAdjacentHTML('beforeend', template.innerHTML);
                updateRows();
            });
            rows.addEventListener('change', updateRows);
            rows.addEventListener('click', function (event) {
                const button = event.target.closest('.remove-payment');
                if (button && rows.querySelectorAll('.payment-row').length > 1) {
                    button.closest('.payment-row').remove();
                    const remainingRows = rows.querySelectorAll('.payment-row');
                    if (remainingRows.length === 1) {
                        remainingRows[0].querySelector('.payment-amount').value = formatCents(totalCents);
                    }
                    updateRows();
                }
            });
            rows.addEventListener('input', function (event) {
                if (event.target.matches('.payment-amount')) {
                    rebalance(event.target);
                }
            });
            updateRows();
        }());
    </script>
</body>
</html>
