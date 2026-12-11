<?php

declare(strict_types=1);

require __DIR__ . '/Golden Fish POS system/includes/bootstrap.php';
$user = require_authenticated_user($pdo);
if ($user['role'] === 'staff') {
    header('Location: ' . project_url('ProdManage&odering/ordering/index.php'));
    exit;
}
$activeModule = 'dashboard';

$summaryStatement = $pdo->query(
    "SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue
     FROM orders
     WHERE order_status = 'Paid' AND order_date >= CURRENT_DATE()
       AND order_date < CURRENT_DATE() + INTERVAL 1 DAY"
);
$todaySummary = $summaryStatement->fetch();
$pendingCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM orders WHERE order_status = 'Pending'"
)->fetchColumn();
$inventoryAlerts = $pdo->query(
    'SELECT i.inventory_item_id, i.item_name, i.unit, i.reorder_level,
            COALESCE(SUM(CASE
                WHEN b.expiry_date IS NULL OR b.expiry_date >= CURRENT_DATE()
                THEN b.quantity ELSE 0 END), 0) AS usable_stock,
            COALESCE(SUM(CASE
                WHEN b.expiry_date < CURRENT_DATE() THEN b.quantity ELSE 0 END), 0) AS expired_stock,
            MIN(CASE WHEN b.quantity > 0 THEN b.expiry_date ELSE NULL END) AS next_expiry
     FROM inventory_items i
     LEFT JOIN inventory_batches b ON b.inventory_item_id = i.inventory_item_id
     WHERE i.is_active = 1
     GROUP BY i.inventory_item_id, i.item_name, i.unit, i.reorder_level
     HAVING usable_stock <= i.reorder_level OR expired_stock > 0
         OR (next_expiry IS NOT NULL AND next_expiry <= CURRENT_DATE() + INTERVAL 14 DAY)
     ORDER BY usable_stock ASC, next_expiry ASC
     LIMIT 8'
)->fetchAll();
$missingRecipeCount = (int) $pdo->query(
    "SELECT COUNT(*)
     FROM products p
     WHERE p.status = 'Available'
       AND NOT EXISTS (
           SELECT 1
           FROM product_inventory_recipes r
           JOIN inventory_items i ON i.inventory_item_id = r.inventory_item_id
           WHERE r.product_id = p.product_id AND i.is_active = 1
       )"
)->fetchColumn();
$recentOrdersStatement = $pdo->query(
    'SELECT o.order_id, o.order_date, o.total_amount, o.order_status,
            u.full_name AS staff_name
     FROM orders o
     LEFT JOIN users u ON u.id = o.staff_user_id
     ORDER BY o.order_id DESC
     LIMIT 8'
);
$recentOrders = $recentOrdersStatement->fetchAll();
$pageTitle = 'Dashboard';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo escape($pageTitle); ?> | Golden Fish POS</title>
    <link rel="stylesheet" href="<?php echo escape(project_url('theme.css') . '?v=2'); ?>">
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars(project_url('ProdManage&odering/assets/brand/golden-fish-favicon.png'), ENT_QUOTES, 'UTF-8'); ?>">
</head>
<body>
<div class="home-app">
    <?php require __DIR__ . '/Golden Fish POS system/includes/app_sidebar.php'; ?>
    <main class="home-main">
        <header class="home-header">
            <div>
                <h1>Good day, <?php echo escape(explode(' ', $user['full_name'])[0]); ?></h1>
                <p class="note mb-0">Golden Fish POS · Live business overview</p>
            </div>
            <div class="home-user"><?php echo escape(ucfirst($user['role'])); ?> · <?php echo escape($user['full_name']); ?></div>
        </header>

        <?php if ($missingRecipeCount > 0): ?>
            <div class="home-notice">
                <?php echo number_format($missingRecipeCount); ?> available product(s) need inventory recipes.
                Sales for those products will not reduce stock until recipes are configured.
                <a href="<?php echo escape(project_url('Golden Fish POS system/inventory.php')); ?>">Set up inventory</a>
            </div>
        <?php endif; ?>

        <div class="home-stats">
            <a class="home-stat" href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">
                <span class="note">Pending orders</span><b><?php echo number_format($pendingCount); ?></b>
                <span class="note">Review and complete payment</span>
            </a>
            <?php if ($user['role'] === 'admin'): ?>
                <div class="home-stat"><span class="note">Paid orders today</span><b><?php echo number_format((int) $todaySummary['order_count']); ?></b></div>
                <div class="home-stat"><span class="note">Sales today</span><b>RM <?php echo number_format((float) $todaySummary['revenue'], 2); ?></b></div>
            <?php else: ?>
                <a class="home-stat" href="<?php echo escape(project_url('Golden Fish POS system/inventory.php')); ?>">
                    <span class="note">Stock alerts</span><b><?php echo number_format(count($inventoryAlerts)); ?></b>
                    <span class="note">Review low, expired and soon-to-expire stock</span>
                </a>
                <a class="home-stat" href="<?php echo escape(project_url('Golden Fish POS system/members.php')); ?>">
                    <span class="note">Member registration</span><b>Open</b>
                    <span class="note">Find a member or register a new one</span>
                </a>
            <?php endif; ?>
        </div>

        <div class="home-grid">
            <section class="box">
                <h2>Inventory Alerts</h2>
                <?php if ($inventoryAlerts === []): ?>
                    <p class="note">No low-stock or expiry alerts.</p>
                <?php else: ?>
                    <?php foreach ($inventoryAlerts as $item): ?>
                        <?php
                        $usable = (float) $item['usable_stock'];
                        $reorder = (float) $item['reorder_level'];
                        $status = $usable <= 0 ? 'Out of usable stock' : ($usable <= $reorder ? 'Low stock' : 'Expiry alert');
                        ?>
                        <div class="home-alert">
                            <span>
                                <strong><?php echo escape((string) $item['item_name']); ?></strong>
                                <div class="note"><?php echo number_format($usable, 4); ?> <?php echo escape((string) $item['unit']); ?> usable
                                    <?php if ((float) $item['expired_stock'] > 0): ?> · <?php echo number_format((float) $item['expired_stock'], 4); ?> expired<?php endif; ?>
                                </div>
                            </span>
                            <span class="tg <?php echo $usable <= $reorder ? 't-wn' : 't-bd'; ?>"><?php echo escape($status); ?></span>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <a class="btn alt" href="<?php echo escape(project_url('Golden Fish POS system/inventory.php')); ?>" style="display:inline-grid;place-items:center;text-decoration:none;margin-top:12px">Inventory Management</a>
            </section>

            <div class="home-actions">
                <?php if ($user['role'] === 'staff'): ?>
                    <a class="btn" href="<?php echo escape(project_url('ProdManage&odering/ordering/index.php')); ?>">Start New Order</a>
                <?php endif; ?>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="btn alt" href="<?php echo escape(project_url('ProdManage&odering/product_management/list.php')); ?>">Product Management</a>
                <?php endif; ?>
                <a class="btn alt" href="<?php echo escape(project_url('Golden Fish POS system/members.php')); ?>">Member Registration</a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="btn alt" href="<?php echo escape(project_url('Golden Fish POS system/admin/sales_analytics.php')); ?>">Sales Analytics</a>
                <?php endif; ?>
            </div>
        </div>

        <section class="box" style="margin-top:18px">
            <h2>Recent Orders</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Order</th><th>Date</th><th>Handled By</th><th>Total</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php foreach ($recentOrders as $order): ?>
                        <tr>
                            <td><a href="<?php echo escape(project_url('ProdManage&odering/ordering/orders.php')); ?>">#<?php echo (int) $order['order_id']; ?></a></td>
                            <td><?php echo escape((string) $order['order_date']); ?></td>
                            <td><?php echo $order['staff_name'] !== null ? escape((string) $order['staff_name']) : 'Attribution unavailable'; ?></td>
                            <td>RM <?php echo number_format((float) $order['total_amount'], 2); ?></td>
                            <td><?php echo escape((string) $order['order_status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($recentOrders === []): ?>
                        <tr><td colspan="5" class="note">No orders have been recorded.</td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </main>
</div>
</body>
</html>
