<?php
session_start();

function escapeOutput(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$receipt = $_SESSION['ordering_last_receipt'] ?? null;

if (!is_array($receipt) || empty($receipt['order_id']) || !is_array($receipt['items'] ?? null)) {
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order Successful | Golden Fish F&amp;B POS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --gold-fish-red: #b73a2f;
            --gold-fish-dark: #262a35;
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

        .receipt-card {
            max-width: 620px;
            margin: 56px auto;
            overflow: hidden;
            border: 1px solid var(--gold-fish-border);
            border-radius: 18px;
            background: #fff;
            box-shadow: 0 10px 30px rgba(38, 42, 53, .06);
        }

        .success-mark {
            width: 64px;
            height: 64px;
            margin: 0 auto 16px;
            border-radius: 50%;
            background: #eaf6ef;
            color: #278256;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
        }

        .receipt-item {
            display: flex;
            justify-content: space-between;
            gap: 16px;
            padding: 12px 0;
            border-bottom: 1px solid #f0eee8;
            font-size: 14px;
        }

        .receipt-item:last-child {
            border-bottom: 0;
        }

        .receipt-meta {
            color: var(--gold-fish-muted);
            font-size: 13px;
        }

        .receipt-total {
            color: var(--gold-fish-red);
            font-size: 22px;
            font-weight: 900;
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

        @media (max-width: 575.98px) {
            .topbar {
                height: 64px;
            }

            .receipt-card {
                margin: 28px auto;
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

    <main class="container px-3">
        <section class="receipt-card">
            <div class="p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="success-mark">
                        <i class="bi bi-check-lg"></i>
                    </div>
                    <h1 class="h3 fw-bold mb-2">Order Successful</h1>
                    <p class="text-secondary mb-0">The order has been saved successfully.</p>
                </div>

                <div class="d-flex justify-content-between receipt-meta border-bottom pb-3 mb-2">
                    <span>Order #<?php echo (int) $receipt['order_id']; ?></span>
                    <span><?php echo escapeOutput((string) $receipt['order_date']); ?></span>
                </div>

                <div class="mb-3">
                    <?php foreach ($receipt['items'] as $item): ?>
                        <div class="receipt-item">
                            <div>
                                <div class="fw-bold"><?php echo escapeOutput((string) $item['product_name']); ?></div>
                                <div class="receipt-meta">
                                    <?php echo (int) $item['quantity']; ?> × RM <?php echo number_format((float) $item['unit_price'], 2); ?>
                                </div>
                                <?php foreach (($item['options'] ?? []) as $option): ?>
                                    <div class="receipt-meta">
                                        <?php echo escapeOutput((string) ($option['group_name'] ?? $option['option_group_name'] ?? '')); ?>:
                                        <?php echo escapeOutput((string) $option['option_value']); ?>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="fw-bold">RM <?php echo number_format((float) $item['line_total'], 2); ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="d-flex justify-content-between align-items-center border-top pt-3">
                    <span class="fw-bold">Total</span>
                    <span class="receipt-total">RM <?php echo number_format((float) $receipt['total'], 2); ?></span>
                </div>

                <?php if (!empty($receipt['payments'])): ?>
                    <div class="border-top mt-3 pt-3">
                        <h2 class="h6 fw-bold mb-2">Payment Breakdown</h2>
                        <?php foreach ($receipt['payments'] as $payment): ?>
                            <div class="d-flex justify-content-between receipt-meta py-1">
                                <span><?php echo escapeOutput((string) $payment['payment_method']); ?></span>
                                <span>RM <?php echo number_format((float) $payment['payment_amount'], 2); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if ((float) ($receipt['change'] ?? 0) > 0): ?>
                    <div class="d-flex justify-content-between border-top pt-3 mt-2">
                        <span class="fw-bold">Change</span>
                        <span class="fw-bold">RM <?php echo number_format((float) $receipt['change'], 2); ?></span>
                    </div>
                <?php endif; ?>

                <div class="d-grid gap-2 mt-4">
                    <a href="index.php" class="btn btn-fish-primary">
                        <i class="bi bi-plus-lg me-1"></i>
                        Start New Order
                    </a>
                    <a href="orders.php" class="btn btn-fish-secondary">Order Management</a>
                </div>
            </div>
        </section>
    </main>
</body>
</html>
